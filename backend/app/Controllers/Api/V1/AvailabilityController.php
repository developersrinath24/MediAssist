<?php

namespace App\Controllers\Api\V1;

use App\Controllers\BaseController;
use App\Models\AvailabilitySlotModel;
use App\Models\DoctorModel;
use App\Services\AvailabilityService;
use CodeIgniter\HTTP\ResponseInterface;
use DomainException;
use JsonException;
use Throwable;

final class AvailabilityController extends BaseController
{
    private function respond(callable $action, int $status = 200): ResponseInterface
    {
        $response = $this->response->setHeader('Cache-Control', 'no-store');
        try {
            $user = service('jwtService')->getCurrentUser();
            if (!$user) {
                throw new DomainException('UNAUTHENTICATED', 401);
            }
            $data = $action($user['id'], new AvailabilityService());

            return $response->setStatusCode($status)->setJSON([
                'success' => true, 'timezone' => AvailabilityService::ZONE, 'data' => $data,
            ]);
        } catch (DomainException $e) {
            $status = $e->getCode();
            $code = $e->getMessage();
        } catch (JsonException) {
            $status = 400;
            $code = 'INVALID_JSON';
        } catch (Throwable $e) {
            log_message('error', 'Availability request failed with {type}', ['type' => get_class($e)]);
            $status = 500;
            $code = 'AVAILABILITY_ERROR';
        }

        return $response->setStatusCode($status)->setJSON([
            'success' => false, 'code' => $code,
            'message' => ucfirst(strtolower(str_replace('_', ' ', $code))) . '.',
        ]);
    }

    private function positiveId(mixed $value): int
    {
        if (!is_string($value) || !preg_match('/\A[1-9]\d{0,9}\z/', $value) || (int) $value > 4294967295) {
            throw new DomainException('INVALID_ID', 422);
        }

        return (int) $value;
    }

    private function query(array $allowed): array
    {
        $params = $this->request->getGet();
        if (array_diff(array_keys($params), $allowed)) {
            throw new DomainException('UNKNOWN_PARAMETER', 422);
        }

        return $params;
    }

    private function offset(array $params): int
    {
        $page = $this->positiveId($params['page'] ?? '1');
        if ($page > 10000) {
            throw new DomainException('INVALID_PAGE', 422);
        }

        return ($page - 1) * 50;
    }

    private function rows(array $records): array
    {
        foreach ($records as &$record) {
            unset($record['created_at'], $record['updated_at']);
            foreach (['start_time', 'end_time'] as $key) {
                $record[$key] = str_replace(' ', 'T', $record[$key]) . 'Z';
            }
            $record['id'] = (int) $record['id'];
            $record['doctor_id'] = (int) $record['doctor_id'];
        }

        return $records;
    }

    public function doctors(): ResponseInterface
    {
        return $this->respond(function () {
            $params = $this->query(['page']);

            return (new DoctorModel())
                ->select('doctors.id, users.name AS doctor_name, doctors.specialization,
                    doctors.qualification, doctors.experience_years, doctors.consultation_fee,
                    doctors.currency, doctors.slot_duration')
                ->join('users', 'users.id = doctors.user_id')
                ->where('users.role', 'doctor')->where('users.status', 'active')
                ->where('users.deleted_at', null)
                ->orderBy('users.name')->orderBy('doctors.id')
                ->findAll(50, $this->offset($params));
        });
    }

    public function available(): ResponseInterface
    {
        return $this->respond(function (int $userId, AvailabilityService $service) {
            $params = $this->query(['date', 'doctor_id', 'page']);
            [$from, $to] = $service->day($this->dateParam($params));
            $id = isset($params['doctor_id']) ? $this->positiveId($params['doctor_id']) : null;

            return $this->rows((new AvailabilitySlotModel())->getAvailableSlots(
                $from, $to, $id, 50, $this->offset($params)
            ));
        });
    }

    private function dateParam(array $params): string
    {
        if (!is_string($params['date'] ?? null)) {
            throw new DomainException('DATE_REQUIRED', 422);
        }

        return $params['date'];
    }

    public function mine(): ResponseInterface
    {
        return $this->respond(function (int $userId, AvailabilityService $service) {
            [$from, $to] = $service->day($this->dateParam($this->query(['date'])));
            $doctor = $service->profile($userId);

            return $this->rows((new AvailabilitySlotModel())->getDoctorSlots((int) $doctor['id'], $from, $to));
        });
    }

    public function publish(): ResponseInterface
    {
        return $this->respond(function (int $userId, AvailabilityService $service) {
            $type = strtolower(trim(explode(';', $this->request->getHeaderLine('Content-Type'))[0]));
            if ($type !== 'application/json') {
                throw new DomainException('JSON_REQUIRED', 415);
            }
            $data = json_decode($this->request->getBody(), true, 8, JSON_THROW_ON_ERROR);
            $fields = ['date', 'start_time', 'end_time'];
            if (!is_array($data) || array_diff(array_keys($data), $fields)) {
                throw new DomainException('INVALID_FIELDS', 422);
            }
            foreach ($fields as $field) {
                if (!is_string($data[$field] ?? null)) {
                    throw new DomainException('INVALID_FIELDS', 422);
                }
            }

            return $this->rows($service->publish($userId, $data['date'], $data['start_time'], $data['end_time']));
        }, 201);
    }

    public function block(string $id): ResponseInterface
    {
        return $this->changeStatus($id, true);
    }

    public function unblock(string $id): ResponseInterface
    {
        return $this->changeStatus($id, false);
    }

    private function changeStatus(string $id, bool $blocked): ResponseInterface
    {
        return $this->respond(fn (int $userId, AvailabilityService $service) =>
            $service->setBlocked($userId, $this->positiveId($id), $blocked));
    }
}
