<?php

namespace App\Services;

use DomainException;
use Razorpay\Api\Api;

class RazorpayGateway
{
    public function publicKey(): string
    {
        $id = (string) env('RAZORPAY_KEY_ID');
        if (!str_starts_with($id, 'rzp_test_') || !env('RAZORPAY_KEY_SECRET') || !env('RAZORPAY_WEBHOOK_SECRET')) {
            throw new DomainException('PAYMENT_UNAVAILABLE', 503);
        }

        return $id;
    }

    private function client(): Api
    {
        return new Api($this->publicKey(), (string) env('RAZORPAY_KEY_SECRET'));
    }

    public function create(string $reference, int $amount): array
    {
        return $this->client()->order->create([
            'amount' => $amount, 'currency' => 'INR', 'receipt' => $reference, 'partial_payment' => false,
        ])->toArray();
    }

    public function retrieve(string $id): array
    {
        return $this->client()->order->fetch($id)->toArray();
    }

    public function payment(string $id): array
    {
        return $this->client()->payment->fetch($id)->toArray();
    }

    public function refund(string $payment, int $amount, string $reference): array
    {
        $capture = $this->client()->payment->fetch($payment);
        if ($capture->status !== 'captured' || $capture->amount !== $amount
            || $capture->currency !== 'INR' || $capture->amount_refunded !== 0) {
            throw new DomainException('CAPTURE_MISMATCH', 409);
        }

        return $capture->refund(['amount' => $amount, 'speed' => 'normal', 'receipt' => $reference])->toArray();
    }

    public function refunds(string $payment): array
    {
        return $this->client()->payment->fetch($payment)->fetchMultipleRefund(['count' => 100])->toArray()['items'];
    }
}
