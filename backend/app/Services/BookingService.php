<?php

namespace App\Services;

use CodeIgniter\Database\BaseBuilder;
use CodeIgniter\Database\BaseConnection;
use CodeIgniter\I18n\Time;
use DomainException;
use RuntimeException;
use Throwable;

final class BookingService
{
    public const HOLD_SECONDS = 600;
    public const PAGE_SIZE = 20;
    private BaseConnection $db;

    public function __construct()
    {
        $this->db = db_connect();
    }

    private static function now(): int
    {
        return Time::now('UTC')->getTimestamp();
    }

    public static function earliestStart(): string
    {
        return gmdate('Y-m-d H:i:s', self::now() + self::HOLD_SECONDS);
    }

    private function atomic(callable $operation): mixed
    {
        if (!$this->db->transBegin()) {
            throw new RuntimeException('Cannot start booking transaction.');
        }
        try {
            $result = $operation();
            if (!$this->db->transStatus() || !$this->db->transCommit()) {
                throw new RuntimeException('Booking transaction failed.');
            }

            return $result;
        } catch (Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }
    }

    private function lock(BaseBuilder $query): ?array
    {
        $sql = $query->getCompiledSelect();
        $result = $this->db->query($sql . ($this->db->DBDriver === 'MySQLi' ? ' FOR UPDATE' : ''));
        if (!$result) {
            throw new RuntimeException('Booking lock failed.');
        }

        return $result->getRowArray();
    }

    private function setSlot(int $id, string $from, string $to, string $utc): void
    {
        $ok = $this->db->table('availability_slots')->where(['id' => $id, 'status' => $from])
            ->update(['status' => $to, 'updated_at' => $utc]);
        if (!$ok || $this->db->affectedRows() !== 1) {
            throw new DomainException('SLOT_UNAVAILABLE', 409);
        }
    }

    // Both expiry and reservation must own the slot lock before changing a consultation.
    private function releaseDue(int $slotId, string $utc): bool
    {
        $ok = $this->db->table('consultations')
            ->where(['slot_id' => $slotId, 'status' => 'PENDING_PAYMENT', 'active' => 1])
            ->where('hold_expires_at <=', $utc)
            ->update(['active' => null, 'status' => 'EXPIRED', 'updated_at' => $utc]);
        if (!$ok) {
            throw new RuntimeException('Expiry failed.');
        }
        if ($this->db->affectedRows() !== 1) {
            return false;
        }
        $this->setSlot($slotId, 'held', 'available', $utc);

        return true;
    }

    public function reserve(int $patientId, int $slotId): array
    {
        $reference = $this->atomic(function () use ($patientId, $slotId) {
            $patient = $this->lock($this->db->table('users')->select('id')->where([
                'id' => $patientId, 'role' => 'patient', 'status' => 'active', 'deleted_at' => null,
            ]));
            if (!$patient) {
                throw new DomainException('PATIENT_REQUIRED', 403);
            }

            $slot = $this->lock($this->db->table('availability_slots s')
                ->select('s.start_time, s.status, d.consultation_fee, d.currency')
                ->join('doctors d', 'd.id = s.doctor_id')
                ->join('users u', 'u.id = d.user_id')
                ->where(['s.id' => $slotId, 'u.role' => 'doctor', 'u.status' => 'active', 'u.deleted_at' => null]));
            if (!$slot) {
                throw new DomainException('SLOT_NOT_FOUND', 404);
            }

            // Read the clock after waiting for locks. Every accepted hold gets ten full minutes.
            $now = self::now();
            $utc = gmdate('Y-m-d H:i:s', $now);
            $expires = gmdate('Y-m-d H:i:s', $now + self::HOLD_SECONDS);
            if ($slot['start_time'] < $expires) {
                throw new DomainException('SLOT_TOO_SOON', 409);
            }
            if ($slot['status'] === 'held') {
                $this->releaseDue($slotId, $utc);
            }
            $this->setSlot($slotId, 'available', 'held', $utc);
            $reference = bin2hex(random_bytes(16));
            if (!$this->db->table('consultations')->insert([
                'reference' => $reference, 'slot_id' => $slotId, 'patient_id' => $patientId,
                'status' => 'PENDING_PAYMENT', 'active' => 1,
                'fee' => $slot['consultation_fee'], 'currency' => $slot['currency'],
                'hold_expires_at' => $expires, 'created_at' => $utc, 'updated_at' => $utc,
            ])) {
                throw new RuntimeException('Cannot save booking.');
            }

            return $reference;
        });

        return $this->find($patientId, 'patient', $reference);
    }

    public function expireDue(int $limit = 100): int
    {
        $due = $this->db->table('consultations')->select('slot_id')
            ->where(['status' => 'PENDING_PAYMENT', 'active' => 1])
            ->where('hold_expires_at <=', gmdate('Y-m-d H:i:s', self::now()))
            ->orderBy('hold_expires_at')->limit($limit)->get()->getResultArray();
        $count = 0;
        foreach ($due as $item) {
            $slotId = (int) $item['slot_id'];
            $count += (int) $this->atomic(function () use ($slotId) {
                $this->lock($this->db->table('availability_slots')->select('id')->where('id', $slotId));

                return $this->releaseDue($slotId, gmdate('Y-m-d H:i:s', self::now()));
            });
        }

        return $count;
    }

    private function owned(int $userId, string $role): BaseBuilder
    {
        $query = $this->db->table('consultations c')
            ->select('c.reference, c.slot_id, c.status, c.fee, c.currency, c.hold_expires_at,
                c.created_at, s.start_time, s.end_time, u.name AS doctor_name')
            ->join('availability_slots s', 's.id = c.slot_id')
            ->join('doctors d', 'd.id = s.doctor_id')
            ->join('users u', 'u.id = d.user_id');
        if ($role === 'patient') {
            return $query->where('c.patient_id', $userId);
        }
        if ($role === 'doctor') {
            return $query->join('users p', 'p.id = c.patient_id')
                ->select('p.name AS patient_name')->where('d.user_id', $userId);
        }

        throw new DomainException('FORBIDDEN', 403);
    }

    private function present(array $row): array
    {
        // The deadline applies even between scheduler runs.
        if ($row['status'] === 'PENDING_PAYMENT' && $row['hold_expires_at'] <= gmdate('Y-m-d H:i:s', self::now())) {
            $row['status'] = 'EXPIRED';
        }
        foreach (['start_time', 'end_time', 'hold_expires_at', 'created_at'] as $key) {
            $row[$key] = str_replace(' ', 'T', $row[$key]) . 'Z';
        }
        $row['slot_id'] = (int) $row['slot_id'];
        $row['fee'] = number_format((float) $row['fee'], 2, '.', '');

        return $row;
    }

    public function find(int $userId, string $role, string $reference): array
    {
        $row = $this->owned($userId, $role)->where('c.reference', $reference)->get()->getRowArray();
        if (!$row) {
            throw new DomainException('BOOKING_NOT_FOUND', 404);
        }

        return $this->present($row);
    }

    public function history(int $userId, string $role, int $page): array
    {
        $rows = $this->owned($userId, $role)->orderBy('c.id', 'DESC')
            ->get(self::PAGE_SIZE + 1, ($page - 1) * self::PAGE_SIZE)->getResultArray();

        return [
            'bookings' => array_map($this->present(...), array_slice($rows, 0, self::PAGE_SIZE)),
            'page' => $page,
            'has_more' => count($rows) > self::PAGE_SIZE,
        ];
    }
}
