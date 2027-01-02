<?php

namespace App\Controllers\Api\V1;

use App\Controllers\BaseController;
use DomainException;
use JsonException;
use Throwable;

final class CancellationController extends BaseController
{
    private function submit(int $user, string $reference, mixed $policy): array
    {
        if (!service('throttler')->check('cancel_' . $user, 15, 60)) {
            throw new DomainException('RATE_LIMITED', 429);
        }
        if (!is_string($policy)) {
            throw new DomainException('INVALID_POLICY', 422);
        }

        return service('cancellations')->cancel($user, $reference, $policy);
    }

    private function message(string $code): string
    {
        return match ($code) {
            'INVALID_POLICY' => 'Confirm the cancellation terms before continuing.',
            'POLICY_CHANGED' => 'The refund window changed. Review the current terms and confirm again.',
            'CANCELLATION_CLOSED' => 'Only future confirmed appointments can be cancelled.',
            'BOOKING_NOT_FOUND' => 'Appointment not found.',
            'RATE_LIMITED' => 'Wait a minute and try again.',
            'INVALID_FIELDS' => 'Provide only the policy field.',
            'JSON_REQUIRED' => 'Use application/json.',
            'INVALID_JSON' => 'Invalid JSON.',
            default => 'Check the appointment status before trying again.',
        };
    }

    public function browser(string $reference)
    {
        $redirect = redirect()->to('patient/appointments')->withCookies();
        try {
            $this->submit((int) session('user_id'), $reference, $this->request->getPost('policy'));

            return $redirect->with('success', 'Appointment cancelled. See the refund details below.');
        } catch (DomainException $e) {
            return $redirect->with('error', $this->message($e->getMessage()));
        } catch (Throwable $e) {
            log_message('error', 'Cancellation failed: {type}', ['type' => get_class($e)]);

            return $redirect->with('error', $this->message('ERROR'));
        }
    }

    public function cancel(string $reference)
    {
        $response = $this->response->setHeader('Cache-Control', 'no-store');
        try {
            if (strtolower(trim(explode(';', $this->request->getHeaderLine('Content-Type'))[0])) !== 'application/json') {
                throw new DomainException('JSON_REQUIRED', 415);
            }
            $input = json_decode($this->request->getBody(), true, 8, JSON_THROW_ON_ERROR);
            if (!is_array($input) || array_keys($input) !== ['policy'] || $this->request->getGet()) {
                throw new DomainException('INVALID_FIELDS', 422);
            }
            $result = $this->submit(service('jwtService')->getCurrentUser()['id'], $reference, $input['policy']);

            return $response->setJSON(['success' => true, 'data' => $result]);
        } catch (DomainException $e) {
            $status = $e->getCode();
            $code = $e->getMessage();
        } catch (JsonException) {
            $status = 400;
            $code = 'INVALID_JSON';
        } catch (Throwable $e) {
            log_message('error', 'Cancellation failed: {type}', ['type' => get_class($e)]);
            $status = 500;
            $code = 'CANCELLATION_ERROR';
        }

        return $response->setStatusCode($status)->setJSON(['success' => false, 'code' => $code, 'message' => $this->message($code)]);
    }
}
