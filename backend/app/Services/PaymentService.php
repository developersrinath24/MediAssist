<?php

namespace App\Services;

use CodeIgniter\Database\BaseConnection;
use CodeIgniter\I18n\Time;
use DomainException;
use RuntimeException;

final class PaymentService
{
    use LocksBookings;

    private BaseConnection $db;

    public function __construct(private RazorpayGateway $gateway = new RazorpayGateway())
    {
        $this->db = db_connect();
    }

    private function now(): string
    {
        return Time::now('UTC')->toDateTimeString();
    }

    private function owned(int $user, string $reference): array
    {
        $row = $this->db->table('consultations')->where(['patient_id' => $user, 'reference' => $reference])
            ->get()->getRowArray();
        if (!$row || $row['reference'] !== $reference) {
            throw new DomainException('BOOKING_NOT_FOUND', 404);
        }

        return $row;
    }

    public function status(int $user, string $reference): array
    {
        $booking = $this->owned($user, $reference);
        $row = $this->db->table('payments p')->select('p.amount, p.currency, p.status,
                x.status AS refund_status, x.amount AS refund_amount, x.refund_id')
            ->join('cancellations x', 'x.payment_id = p.id', 'left')
            ->where('p.consultation_id', $booking['id'])->get()->getRowArray();
        if (!$row) {
            throw new DomainException('PAYMENT_NOT_FOUND', 404);
        }
        $row['amount'] = (int) $row['amount'];
        if ($row['refund_amount'] !== null) {
            $row['refund_amount'] = (int) $row['refund_amount'];
        }

        return $row;
    }

    // Keep the same lock order as expiry. Never hold database locks during gateway calls.
    private function locked(array $booking): array
    {
        $slot = $this->lock($this->db->table('availability_slots')->where('id', $booking['slot_id']));
        $current = $this->lock($this->db->table('consultations')->where('id', $booking['id']));
        $payment = $this->lock($this->db->table('payments')->where('consultation_id', $booking['id']));
        $valid = $slot['status'] === 'held' && $current['status'] === 'PENDING_PAYMENT'
            && $current['active'] && $current['hold_expires_at'] > $this->now();

        return [$payment, $valid];
    }

    public function checkout(int $user, string $reference): array
    {
        $booking = $this->owned($user, $reference);
        $key = $this->gateway->publicKey();
        [$whole, $fraction] = array_pad(explode('.', $booking['fee']), 2, '');
        $amount = (int) $whole * 100 + (int) str_pad($fraction, 2, '0');
        if ($booking['currency'] !== 'INR' || $amount < 100 || $amount > 99999999) {
            throw new DomainException('INVALID_FEE', 409);
        }
        $id = $this->atomic(function () use ($booking, $amount) {
            [$payment, $valid] = $this->locked($booking);
            if (!$valid || ($payment && !in_array($payment['status'], ['PENDING', 'FAILED'], true))) {
                throw new DomainException('PAYMENT_CLOSED', 409);
            }
            if (!$payment) {
                $this->db->table('payments')->insert([
                    'consultation_id' => $booking['id'], 'amount' => $amount, 'currency' => 'INR',
                    'status' => 'CREATING', 'created_at' => $this->now(), 'updated_at' => $this->now(),
                ]);
            }

            if ($payment && !$payment['order_id']) {
                $this->db->table('payments')->where('id', $payment['id'])->update(['status' => 'CREATING']);
            }

            return $payment['order_id'] ?? null;
        });
        try {
            $order = $id ? $this->gateway->retrieve($id) : $this->gateway->create($reference, $amount);
            if ($order['amount'] !== $amount || $order['currency'] !== 'INR' || $order['receipt'] !== $reference
                || ($id && $id !== $order['id']) || !preg_match('/^order_[a-zA-Z0-9]+$/D', $order['id'])) {
                throw new RuntimeException('Gateway mismatch.');
            }
        } catch (\Throwable $e) {
            $this->db->table('payments')->where(['consultation_id' => $booking['id'], 'status' => 'CREATING'])
                ->update(['status' => 'FAILED', 'updated_at' => $this->now()]);
            throw $e;
        }
        $ready = $this->atomic(function () use ($booking, $order) {
            [$payment, $valid] = $this->locked($booking);
            if (!$payment['order_id']) {
                $this->db->table('payments')->where('id', $payment['id'])->update([
                    'order_id' => $order['id'], 'status' => $valid ? 'PENDING' : 'ABANDONED', 'updated_at' => $this->now(),
                ]);
                $payment['status'] = 'PENDING';
            } elseif ($payment['order_id'] !== $order['id']) {
                throw new RuntimeException('Payment conflict.');
            }

            return $valid && in_array($payment['status'], ['PENDING', 'FAILED'], true)
                && in_array($order['status'], ['created', 'attempted'], true);
        });
        if (!$ready) {
            throw new DomainException('PAYMENT_CLOSED', 409);
        }

        return ['key_id' => $key, 'order_id' => $order['id'],
            'amount' => $amount, 'currency' => 'INR', 'expires_at' => strtotime($booking['hold_expires_at'] . ' UTC')];
    }

    public function abandon(): void
    {
        $expired = $this->db->table('consultations')->select('id')->where('status', 'EXPIRED');
        $this->db->table('payments')->whereIn('consultation_id', $expired)
            ->whereIn('status', ['PENDING', 'FAILED', 'CREATING'])
            ->update(['status' => 'ABANDONED', 'updated_at' => $this->now()]);
    }

    public function mismatches(): \Generator
    {
        $after = 0;
        do {
            $rows = $this->db->table('payments p')->select('p.*, c.reference, c.status AS booking_status,
                    x.refund_id, x.status AS refund_status, x.amount AS refund_amount')
                ->join('cancellations x', 'x.payment_id = p.id', 'left')
                ->join('consultations c', 'c.id = p.consultation_id')->where('p.id >', $after)
                ->orderBy('p.id')->limit(100)->get()->getResultArray();
            foreach ($rows as $row) {
                $after = $row['id'];
                if (!$row['order_id']) {
                    yield "Payment $after has no gateway ID";
                    continue;
                }
                try {
                    $order = $this->gateway->retrieve($row['order_id']);
                    $expected = match ($row['status']) {
                        'SUCCEEDED' => ['paid'],
                        'FAILED', 'PENDING', 'ABANDONED' => ['created', 'attempted'],
                        default => [],
                    };
                    if (!in_array($order['status'], $expected, true) || $order['amount'] !== (int) $row['amount']
                        || $order['currency'] !== $row['currency'] || $order['id'] !== $row['order_id']
                        || ($order['receipt'] ?? null) !== $row['reference']
                        || ($order['status'] === 'paid' && ($order['amount_paid'] !== (int) $row['amount']
                            || !in_array($row['booking_status'], ['CONFIRMED', 'COMPLETED', 'CANCELLED', 'REFUNDED'], true)))) {
                        yield "Payment $after mismatch, local {$row['status']}, Razorpay {$order['status']}";
                    }
                    if ($row['refund_status'] !== null) {
                        $refunds = $this->gateway->refunds($row['payment_id']);
                        $expectedCount = $row['refund_status'] === 'NOT_ELIGIBLE' ? 0 : 1;
                        if (count($refunds) !== $expectedCount || ($expectedCount && (
                            $refunds[0]['id'] !== $row['refund_id'] || $refunds[0]['amount'] !== (int) $row['refund_amount']
                            || $refunds[0]['currency'] !== $row['currency'] || $refunds[0]['payment_id'] !== $row['payment_id']
                            || strtoupper($refunds[0]['status']) !== $row['refund_status']
                            || ($row['booking_status'] === 'REFUNDED') !== ($row['refund_status'] === 'PROCESSED')
                        ))) {
                            yield "Payment $after refund mismatch, local {$row['refund_status']}";
                        }
                    }
                } catch (\Throwable $e) {
                    yield "Payment $after could not be retrieved";
                }
            }
        } while (count($rows) === 100);
    }

    public function verifyCheckout(int $user, string $reference, array $data): void
    {
        $booking = $this->owned($user, $reference);
        $row = $this->db->table('payments')->where('consultation_id', $booking['id'])->get()->getRowArray();
        if (empty($row['order_id']) || ($data['razorpay_order_id'] ?? null) !== $row['order_id']
            || !is_string($data['razorpay_payment_id'] ?? null) || !is_string($data['razorpay_signature'] ?? null)
            || !env('RAZORPAY_KEY_SECRET')) {
            throw new DomainException('INVALID_CHECKOUT', 400);
        }
        // Verify the receipt before requesting the authoritative capture state.
        (new \Razorpay\Api\Utility())->verifySignature($row['order_id'] . '|' . $data['razorpay_payment_id'],
            $data['razorpay_signature'], (string) env('RAZORPAY_KEY_SECRET'));
        if (!in_array($row['status'], ['SUCCEEDED', 'REVIEW'], true)) {
            $this->checkCapture($row['order_id'], $data['razorpay_payment_id']);
        }
    }

    public function checkCapture(string $orderId, string $paymentId): string
    {
        if (!preg_match('/^pay_[A-Za-z0-9]+$/D', $paymentId)) {
            throw new DomainException('INVALID_PAYMENT', 400);
        }
        $object = $this->gateway->payment($paymentId);
        if (($object['id'] ?? null) !== $paymentId || ($object['order_id'] ?? null) !== $orderId) {
            throw new DomainException('PAYMENT_MISMATCH', 409);
        }
        if (($object['status'] ?? null) !== 'captured' || ($object['captured'] ?? false) !== true) {
            return 'PENDING';
        }

        return $this->atomic(fn () => $this->apply($object, 'SUCCEEDED'));
    }

    public function receive(string $body, string $signature, string $eventId): void
    {
        $secret = (string) env('RAZORPAY_WEBHOOK_SECRET');
        if ($secret === '') {
            throw new DomainException('PAYMENT_UNAVAILABLE', 503);
        }
        (new \Razorpay\Api\Utility())->verifyWebhookSignature($body, $signature, $secret);
        $event = json_decode($body, true, 64, JSON_THROW_ON_ERROR);
        $refund = in_array($event['event'] ?? null, ['refund.created', 'refund.processed', 'refund.failed'], true);
        $object = $event['payload'][$refund ? 'refund' : 'payment']['entity'] ?? [];
        if (!preg_match('/^[a-zA-Z0-9_-]{1,128}$/D', $eventId) || !is_string($event['event'] ?? null)) {
            throw new DomainException('INVALID_EVENT', 400);
        }

        $this->atomic(function () use ($event, $object, $eventId, $refund) {
            $this->db->table('payment_events')->ignore(true)->insert([
                'event_id' => $eventId, 'event_type' => $event['event'], 'object_id' => $object['id'] ?? '',
                'outcome' => 'IGNORED', 'created_at' => $this->now(),
            ]);
            if ($this->db->affectedRows() !== 1) {
                return;
            }
            $status = match ($event['event']) {
                'payment.captured', 'order.paid' => 'SUCCEEDED',
                'payment.failed' => 'FAILED',
                default => null,
            };
            if ($status || $refund) {
                $result = match ($event['event']) {
                    'refund.failed', 'refund.processed' => $event['event'] === 'refund.' . ($object['status'] ?? '')
                        ? service('cancellations')->applyLocked($object, 'webhook') : 'MISMATCH',
                    'refund.created' => service('cancellations')->applyLocked($object, 'webhook'),
                    default => $this->apply($object, $status),
                };
                $this->db->table('payment_events')->where('event_id', $eventId)->update(['outcome' => $result]);
            }
        });
    }

    private function apply(array $object, string $status): string
    {
        if (empty($object['order_id']) || empty($object['id'])) {
            return 'UNMATCHED';
        }
        $booking = $this->db->table('consultations c')->select('c.*')
            ->join('payments p', 'p.consultation_id = c.id')->where('p.order_id', $object['order_id'])->get()->getRowArray();
        if (!$booking) {
            return 'UNMATCHED';
        }
        [$payment, $valid] = $this->locked($booking);
        if ($object['order_id'] !== $payment['order_id'] || ($object['currency'] ?? null) !== 'INR'
            || ($object['amount'] ?? null) !== (int) $payment['amount']
            || ($object['status'] ?? null) !== ($status === 'SUCCEEDED' ? 'captured' : 'failed')
            || ($status === 'SUCCEEDED' && ($object['captured'] ?? null) !== true)) {
            return 'MISMATCH';
        }
        if (in_array($payment['status'], ['SUCCEEDED', 'REVIEW'], true)
            || ($payment['status'] === 'ABANDONED' && $status !== 'SUCCEEDED')) {
            return 'IGNORED';
        }
        if ($status === 'SUCCEEDED') {
            if (!$valid) {
                $status = 'REVIEW';
            } else {
                $this->db->table('consultations')->where('id', $booking['id'])
                    ->update(['status' => 'CONFIRMED', 'updated_at' => $this->now()]);
                $this->db->table('availability_slots')->where('id', $booking['slot_id'])
                    ->update(['status' => 'booked', 'updated_at' => $this->now()]);
            }
        }
        $this->db->table('payments')->where('id', $payment['id'])
            ->update(['status' => $status, 'payment_id' => $object['id'], 'updated_at' => $this->now()]);

        return $status;
    }
}
