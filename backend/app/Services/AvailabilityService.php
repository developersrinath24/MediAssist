<?php

namespace App\Services;

use App\Models\AvailabilitySlotModel;
use App\Models\DoctorModel;
use DateTimeImmutable;
use DateTimeZone;
use DomainException;
use RuntimeException;
use Throwable;

final class AvailabilityService
{
    public const ZONE = 'Asia/Kolkata';

    private function local(string $date, string $time): DateTimeImmutable
    {
        $value = "$date $time";
        if (!preg_match('/\A[1-9]\d{3}-\d{2}-\d{2} \d{2}:\d{2}\z/', $value)) {
            throw new DomainException('INVALID_DATE_TIME', 422);
        }

        $instant = DateTimeImmutable::createFromFormat('!Y-m-d H:i', $value, new DateTimeZone(self::ZONE));
        if (!$instant || $instant->format('Y-m-d H:i') !== $value) {
            throw new DomainException('INVALID_DATE_TIME', 422);
        }

        return $instant;
    }

    private function utc(DateTimeImmutable $date): string
    {
        return gmdate('Y-m-d H:i:s', $date->getTimestamp());
    }

    public function day(string $date): array
    {
        $start = $this->local($date, '00:00');

        return [$this->utc($start), $this->utc($start->modify('+1 day'))];
    }

    public function profile(int $userId): array
    {
        return (new DoctorModel())->findActiveDoctorByUserId($userId)
            ?? throw new DomainException('DOCTOR_PROFILE_REQUIRED', 403);
    }

    // All schedule writers lock the same doctor before reading any slots.
    private function change(int $userId, callable $operation): array
    {
        $db = db_connect();
        if (!$db->transBegin()) {
            throw new RuntimeException('Cannot begin schedule transaction.');
        }

        try {
            $sql = $db->table('doctors')
                ->select('doctors.id, doctors.slot_duration')
                ->join('users', 'users.id = doctors.user_id')
                ->where('doctors.user_id', $userId)
                ->where('users.role', 'doctor')
                ->where('users.status', 'active')
                ->where('users.deleted_at', null)
                ->getCompiledSelect();

            $result = $db->query($sql . ($db->DBDriver === 'MySQLi' ? ' FOR UPDATE' : ''));
            if (!$result) {
                throw new RuntimeException('Cannot lock doctor.');
            }
            $doctor = $result->getRowArray();
            if (!$doctor) {
                throw new DomainException('DOCTOR_PROFILE_REQUIRED', 403);
            }

            $data = $operation((int) $doctor['id'], (int) $doctor['slot_duration'], new AvailabilitySlotModel($db));
            if (!$db->transStatus() || !$db->transCommit()) {
                throw new RuntimeException('Cannot save schedule.');
            }

            return $data;
        } catch (Throwable $exception) {
            $db->transRollback();
            throw $exception;
        }
    }

    public function publish(int $userId, string $date, string $startTime, string $endTime): array
    {
        $start = $this->local($date, $startTime);
        $end = $this->local($date, $endTime);
        if ($end <= $start) {
            throw new DomainException('INVALID_TIME_RANGE', 422);
        }

        return $this->change($userId, function (int $id, int $minutes, AvailabilitySlotModel $slots) use ($start, $end) {
            if ($start->getTimestamp() <= time()) {
                throw new DomainException('START_MUST_BE_FUTURE', 422);
            }
            if (!in_array($minutes, [15, 20, 30, 45, 60], true)) {
                throw new DomainException('INVALID_DOCTOR_DURATION', 409);
            }

            $seconds = $end->getTimestamp() - $start->getTimestamp();
            if ($seconds % ($minutes * 60) !== 0) {
                throw new DomainException('INCOMPLETE_SLOT', 422);
            }
            if ($slots->hasOverlap($id, $this->utc($start), $this->utc($end))) {
                throw new DomainException('SLOT_OVERLAP', 409);
            }

            $created = [];
            for ($at = $start; $at < $end; $at = $next) {
                $next = $at->modify("+$minutes minutes");
                $row = [
                    'doctor_id' => $id,
                    'start_time' => $this->utc($at),
                    'end_time' => $this->utc($next),
                    'status' => AvailabilitySlotModel::STATUS_AVAILABLE,
                ];
                $slotId = $slots->insert($row);
                if (!$slotId) {
                    throw new RuntimeException('Slot insert failed.');
                }
                $created[] = ['id' => (int) $slotId] + $row;
            }

            return $created;
        });
    }

    public function setBlocked(int $userId, int $slotId, bool $blocked): array
    {
        return $this->change($userId, static function (int $id, int $minutes, AvailabilitySlotModel $slots) use ($slotId, $blocked) {
            $slot = $slots->findDoctorSlot($slotId, $id);
            if (!$slot) {
                throw new DomainException('SLOT_NOT_FOUND', 404);
            }

            $available = AvailabilitySlotModel::STATUS_AVAILABLE;
            $withdrawn = AvailabilitySlotModel::STATUS_BLOCKED;
            $from = $blocked ? $available : $withdrawn;
            $to = $blocked ? $withdrawn : $available;
            $db = db_connect();

            // Recheck ownership, time and state in the write itself, including races with booking.
            $ok = $db->table('availability_slots')
                ->where('id', $slotId)
                ->where('doctor_id', $id)
                ->where('status', $from)
                ->where('start_time >', gmdate('Y-m-d H:i:s'))
                ->update(['status' => $to, 'updated_at' => gmdate('Y-m-d H:i:s')]);

            if (!$ok) {
                throw new RuntimeException('Slot update failed.');
            }
            if ($db->affectedRows() !== 1) {
                throw new DomainException('SLOT_STATE_CONFLICT', 409);
            }

            return ['id' => $slotId, 'status' => $to];
        });
    }
}
