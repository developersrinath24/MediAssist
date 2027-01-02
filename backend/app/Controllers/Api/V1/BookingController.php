<?php

namespace App\Controllers\Api\V1;

use App\Controllers\BaseController;
use App\Services\BookingRequests;
use App\Services\BookingService;
use CodeIgniter\HTTP\ResponseInterface;
use DomainException;
use JsonException;
use Throwable;

final class BookingController extends BaseController
{
    public function create(): ResponseInterface
    {
        return $this->respond(function (BookingService $service, array $user) {
            $type = explode(';', $this->request->getHeaderLine('Content-Type'))[0];
            if (strtolower(trim($type)) !== 'application/json') {
                throw new DomainException('JSON_REQUIRED', 415);
            }
            $input = json_decode($this->request->getBody(), true, 8, JSON_THROW_ON_ERROR);
            if (!is_array($input) || array_keys($input) !== ['slot_id'] || $this->request->getGet()) {
                throw new DomainException('INVALID_FIELDS', 422);
            }

            return $service->reserve($user['id'], BookingRequests::slotId($input['slot_id']));
        }, true);
    }

    public function index(): ResponseInterface
    {
        return $this->respond(fn (BookingService $service, array $user) =>
            $service->history($user['id'], $user['role'], BookingRequests::page($this->request->getGet())));
    }

    public function show(string $reference): ResponseInterface
    {
        return $this->respond(function (BookingService $service, array $user) use ($reference) {
            if (!preg_match('/\A[a-f0-9]{32}\z/', $reference) || $this->request->getGet()) {
                throw new DomainException('BOOKING_NOT_FOUND', 404);
            }

            return $service->find($user['id'], $user['role'], $reference);
        });
    }

    private function respond(callable $action, bool $write = false): ResponseInterface
    {
        $response = $this->response->setHeader('Cache-Control', 'no-store');
        try {
            $user = service('jwtService')->getCurrentUser();
            BookingRequests::allow($user['id'], $write);
            $data = $action(new BookingService(), $user);

            return $response->setStatusCode($write ? 201 : 200)->setJSON(['success' => true, 'data' => $data]);
        } catch (DomainException $e) {
            $status = $e->getCode();
            $code = $e->getMessage();
            if ($status === 429) {
                $response->setHeader('Retry-After', (string) max(1, service('throttler')->getTokenTime()));
            }
        } catch (JsonException) {
            $status = 400;
            $code = 'INVALID_JSON';
        } catch (Throwable $e) {
            log_message('error', 'Booking request failed with {type}', ['type' => get_class($e)]);
            $status = 500;
            $code = 'BOOKING_ERROR';
        }

        return $response->setStatusCode($status)->setJSON([
            'success' => false, 'code' => $code, 'message' => BookingRequests::message($code),
        ]);
    }
}
