<?php

namespace App\Controllers\Api\V1;

use App\Controllers\BaseController;
use DomainException;
use JsonException;
use Razorpay\Api\Errors\SignatureVerificationError;
use Throwable;

final class PaymentController extends BaseController
{
    private function start(int $id, string $reference): array
    {
        if (!service('throttler')->check('payment_' . $id, 10, 60)) {
            throw new DomainException('RATE_LIMITED', 429);
        }

        return service('payments')->checkout($id, $reference);
    }

    public function browser(string $reference)
    {
        try {
            $data = $this->start((int) session('user_id'), $reference);

            return $this->response->setHeader('Cache-Control', 'no-store')
                ->setBody(view('schedule/payment', $data + ['reference' => $reference]));
        } catch (Throwable $e) {
            $message = match ($e->getMessage()) {
                'PAYMENT_CLOSED' => 'Checkout closed. Refresh your appointments to check the latest status.',
                'RATE_LIMITED' => 'Please wait a minute before trying again.',
                default => 'Razorpay test checkout is unavailable. Check your appointment before retrying.',
            };

            return redirect()->to('patient/appointments')->withCookies()->with('error', $message);
        }
    }

    public function verify(string $reference)
    {
        try {
            service('payments')->verifyCheckout((int) session('user_id'), $reference, $this->request->getPost());
            $status = service('payments')->status((int) session('user_id'), $reference)['status'];
            $message = match ($status) {
                'SUCCEEDED' => 'Payment received. Your appointment is confirmed.',
                'REVIEW' => 'Payment received after the hold expired. Contact support for review.',
                default => 'Payment verification is pending. Refresh before attempting another payment.',
            };

            return redirect()->to('patient/appointments')->withCookies()
                ->with('success', $message);
        } catch (Throwable $e) {
            return redirect()->to('patient/appointments')->withCookies()
                ->with('error', 'Could not verify the payment response. Check your appointments before retrying.');
        }
    }

    public function create(string $reference)
    {
        return $this->respond(function () use ($reference) {
            if ($this->request->getGet() || trim((string) $this->request->getBody()) !== '') {
                throw new DomainException('INVALID_FIELDS', 422);
            }

            return $this->start(service('jwtService')->getCurrentUser()['id'], $reference);
        });
    }

    public function show(string $reference)
    {
        return $this->respond(fn () => service('payments')->status(service('jwtService')->getCurrentUser()['id'], $reference));
    }

    public function webhook()
    {
        return $this->respond(function () {
            service('payments')->receive((string) $this->request->getBody(), $this->request->getHeaderLine('X-Razorpay-Signature'),
                $this->request->getHeaderLine('X-Razorpay-Event-Id'));

            return ['received' => true];
        });
    }

    private function respond(callable $action)
    {
        $response = $this->response->setHeader('Cache-Control', 'no-store');
        try {
            return $response->setJSON(['success' => true, 'data' => $action()]);
        } catch (SignatureVerificationError|JsonException) {
            $status = 400;
            $code = 'INVALID_EVENT';
        } catch (DomainException $e) {
            $status = $e->getCode();
            $code = $e->getMessage();
        } catch (Throwable $e) {
            log_message('error', 'Razorpay operation failed with {class}', ['class' => get_class($e)]);
            $status = 503;
            $code = 'PAYMENT_UNAVAILABLE';
        }

        return $response->setStatusCode($status)->setJSON(['success' => false, 'code' => $code,
            'message' => str_replace('_', ' ', ucfirst(strtolower($code))) . '.']);
    }
}
