<?php

namespace App\Services;

use CodeIgniter\Database\BaseConnection;
use CodeIgniter\I18n\Time;
use DomainException;
use RuntimeException;
use Throwable;

final class CancellationService
{
    use LocksBookings;

    private BaseConnection $db;

    public function __construct(private RazorpayGateway $gateway = new RazorpayGateway())
    {
        $this->db = db_connect();
    }

    public static function policy(string $start, int $now): ?string
    {
        $seconds = strtotime($start . ' UTC') - $now;

        return $seconds <= 0 ? null : ($seconds >= 86400 ? 'FULL' : 'NONE');
    }

    private function audit(int $id, string $action, string $source, ?int $actor = null): void
    {
        $this->db->table('audit_logs')->insert([
            'consultation_id' => $id, 'actor_id' => $actor, 'action' => $action,
            'source' => $source, 'created_at' => Time::now('UTC')->toDateTimeString(),
        ]);
    }

    public function cancel(int $user, string $reference, string $policy): array
    {
        if (!in_array($policy, ['FULL', 'NONE'], true)) {
            throw new DomainException('INVALID_POLICY', 422);
        }
        $target = $this->db->table('consultations')->where(['patient_id' => $user, 'reference' => $reference])
            ->get()->getRowArray();
        if (!$target || $target['reference'] !== $reference) {
            throw new DomainException('BOOKING_NOT_FOUND', 404);
        }

        // One committed cancellation owns the only right to submit a refund.
        $payment = $this->atomic(function () use ($target, $user, $policy) {
            $slot = $this->lock($this->db->table('availability_slots')->where('id', $target['slot_id']));
            $booking = $this->lock($this->db->table('consultations')->where('id', $target['id']));
            $payment = $this->lock($this->db->table('payments')->where('consultation_id', $target['id']));
            $now = Time::now('UTC');
            $current = self::policy($slot['start_time'], $now->getTimestamp());
            if (!$current || $booking['status'] !== 'CONFIRMED' || !$booking['active']
                || $slot['status'] !== 'booked' || !$payment || $payment['status'] !== 'SUCCEEDED'
                || !$payment['payment_id'] || $payment['currency'] !== 'INR') {
                throw new DomainException('CANCELLATION_CLOSED', 409);
            }
            if ($current !== $policy) {
                throw new DomainException('POLICY_CHANGED', 409);
            }
            $time = $now->toDateTimeString();
            $this->db->table('cancellations')->insert([
                'consultation_id' => $target['id'], 'payment_id' => $payment['id'],
                'amount' => $current === 'FULL' ? $payment['amount'] : 0,
                'status' => $current === 'FULL' ? 'REQUESTED' : 'NOT_ELIGIBLE',
                'created_at' => $time, 'updated_at' => $time,
            ]);
            $this->db->table('consultations')->where('id', $target['id'])
                ->update(['active' => null, 'status' => 'CANCELLED', 'updated_at' => $time]);
            $this->db->table('availability_slots')->where('id', $slot['id'])
                ->update(['status' => 'available', 'updated_at' => $time]);
            $this->audit($target['id'], 'CANCELLED', 'patient', $user);
            $this->audit($target['id'], $current === 'FULL' ? 'REFUND_REQUESTED' : 'REFUND_NOT_ELIGIBLE', 'policy');

            return $payment;
        });

        // A timeout can mean the provider already accepted the refund. Never blindly resubmit.
        if ($policy === 'FULL') {
            try {
                $refund = $this->gateway->refund($payment['payment_id'], (int) $payment['amount'], $reference);
                if (($refund['payment_id'] ?? null) !== $payment['payment_id']
                    || !in_array($this->apply($refund, 'gateway'), ['UPDATED', 'IGNORED'], true)) {
                    throw new RuntimeException('Unexpected refund response.');
                }
            } catch (Throwable $e) {
                log_message('error', 'Refund needs reconciliation for payment {id}: {type}',
                    ['id' => $payment['id'], 'type' => get_class($e)]);
                $this->atomic(function () use ($target) {
                    $this->db->table('cancellations')->where(['consultation_id' => $target['id'], 'status' => 'REQUESTED'])
                        ->update(['status' => 'REVIEW', 'updated_at' => Time::now('UTC')->toDateTimeString()]);
                    if ($this->db->affectedRows() === 1) {
                        $this->audit($target['id'], 'REFUND_REVIEW', 'gateway');
                    }
                });
            }
        }

        return (new BookingService())->find($user, 'patient', $reference);
    }

    public function apply(array $refund, string $source): string
    {
        return $this->atomic(fn () => $this->applyLocked($refund, $source));
    }

    // Webhooks call this inside the event transaction. Never change the released slot here.
    public function applyLocked(array $refund, string $source): string
    {
        if (!is_string($refund['payment_id'] ?? null) || !is_string($refund['id'] ?? null)
            || !preg_match('/^rfnd_[a-zA-Z0-9]+$/D', $refund['id'])) {
            return 'MISMATCH';
        }
        $payment = $this->db->table('payments')->where('payment_id', $refund['payment_id'])->get()->getRowArray();
        if (!$payment || $payment['payment_id'] !== $refund['payment_id']) {
            return 'UNMATCHED';
        }
        $id = (int) $payment['consultation_id'];
        $booking = $this->lock($this->db->table('consultations')->where('id', $id));
        $row = $this->lock($this->db->table('cancellations')->where('payment_id', $payment['id']));
        if (!$row || !(int) $row['amount']) {
            return 'UNMATCHED';
        }
        $status = strtoupper((string) ($refund['status'] ?? ''));
        if (!in_array($status, ['PENDING', 'PROCESSED', 'FAILED'], true)
            || ($refund['currency'] ?? null) !== $payment['currency']
            || ($refund['amount'] ?? null) !== (int) $row['amount']
            || ($row['refund_id'] && $refund['id'] !== $row['refund_id'])
            || (!empty($refund['receipt']) && $refund['receipt'] !== $booking['reference'])) {
            return 'MISMATCH';
        }
        if ($booking['status'] !== 'CANCELLED' || $row['status'] === $status
            || ($row['status'] === 'FAILED' && $status === 'PENDING')) {
            return 'IGNORED';
        }
        $now = Time::now('UTC')->toDateTimeString();
        $this->db->table('cancellations')->where('id', $row['id'])->update([
            'refund_id' => $refund['id'], 'status' => $status, 'updated_at' => $now,
        ]);
        if ($status === 'PROCESSED') {
            $this->db->table('consultations')->where('id', $id)
                ->update(['status' => 'REFUNDED', 'updated_at' => $now]);
        }
        $this->audit($id, 'REFUND_' . $status, $source);

        return 'UPDATED';
    }

    public function sync(): int
    {
        $rows = $this->db->table('cancellations c')->select('c.*, p.payment_id AS gateway_payment')
            ->join('payments p', 'p.id = c.payment_id')->whereIn('c.status', ['REQUESTED', 'PENDING', 'REVIEW', 'FAILED'])
            ->get()->getResultArray();
        $unresolved = 0;
        foreach ($rows as $row) {
            try {
                foreach ($this->gateway->refunds($row['gateway_payment']) as $refund) {
                    if (($refund['payment_id'] ?? null) === $row['gateway_payment']) {
                        $this->apply($refund, 'sync');
                    }
                }
            } catch (Throwable $e) {
                log_message('error', 'Refund lookup failed for cancellation {id}', ['id' => $row['id']]);
            }
            $status = $this->db->table('cancellations')->where('id', $row['id'])->get()->getRowArray()['status'];
            if ($status !== 'PROCESSED') {
                $unresolved++;
            }
        }

        return $unresolved;
    }
}
