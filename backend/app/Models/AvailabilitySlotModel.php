<?php

namespace App\Models;

use CodeIgniter\Model;

class AvailabilitySlotModel extends Model
{
    public const STATUS_AVAILABLE = 'available';

    public const STATUS_HELD = 'held';

    public const STATUS_BOOKED = 'booked';

    public const STATUS_BLOCKED = 'blocked';

    protected $table = 'availability_slots';

    protected $primaryKey = 'id';

    protected $useAutoIncrement = true;

    protected $returnType = 'array';

    protected $useSoftDeletes = false;

    protected $protectFields = true;

    protected $allowedFields = [
        'doctor_id',
        'start_time',
        'end_time',
        'status',
    ];

    protected $useTimestamps = true;

    protected $dateFormat = 'datetime';

    protected $createdField = 'created_at';

    protected $updatedField = 'updated_at';

    protected $validationRules = [
        'doctor_id' => 'required|is_natural_no_zero',

        'start_time' => 'required|valid_date[Y-m-d H:i:s]',

        'end_time' => 'required|valid_date[Y-m-d H:i:s]',

        'status' =>
            'required|in_list[available,held,booked,blocked]',
    ];

    public function validate($row): bool
    {
        if ($this->skipValidation) {
            return true;
        }

        if (!parent::validate($row)) {
            return false;
        }

        // Time changes must supply both UTC boundaries. Status-only updates are valid.
        $data = (array) $row;
        if (!array_key_exists('start_time', $data) && !array_key_exists('end_time', $data)) {
            return true;
        }

        $start = $data['start_time'] ?? '';
        $end = $data['end_time'] ?? '';
        if (strlen($start) !== 19 || strlen($end) !== 19 || $start >= $end) {
            $this->validation->setError(
                'end_time',
                'Provide both times in Y-m-d H:i:s format with the end after the start.'
            );

            return false;
        }

        return true;
    }

    public function hasOverlap(
        int $doctorId,
        string $startTime,
        string $endTime,
        ?int $excludeSlotId = null
    ): bool {
        $this->where('doctor_id', $doctorId)
            ->where('start_time <', $endTime)
            ->where('end_time >', $startTime);

        if ($excludeSlotId !== null) {
            $this->where('id !=', $excludeSlotId);
        }

        return $this->countAllResults() > 0;
    }

    public function findDoctorSlot(
        int $slotId,
        int $doctorId
    ): ?array {
        return $this->where('id', $slotId)
            ->where('doctor_id', $doctorId)
            ->first();
    }

    public function getDoctorSlots(
        int $doctorId,
        string $from,
        string $to
    ): array {
        return $this->where('doctor_id', $doctorId)
            ->where('start_time >=', $from)
            ->where('start_time <', $to)
            ->orderBy('start_time', 'ASC')
            ->findAll();
    }

    public function bookable(): self
    {
        // Expired holds can be reclaimed before the cleanup worker next runs.
        $due = $this->db->table('consultations')->select('slot_id')
            ->where(['active' => 1, 'status' => 'PENDING_PAYMENT'])
            ->where('hold_expires_at <=', \CodeIgniter\I18n\Time::now('UTC')->toDateTimeString());

        return $this->where('availability_slots.start_time >=', \App\Services\BookingService::earliestStart())
            ->groupStart()
                ->where('availability_slots.status', self::STATUS_AVAILABLE)
                ->orGroupStart()
                    ->where('availability_slots.status', self::STATUS_HELD)
                    ->whereIn('availability_slots.id', $due)
                ->groupEnd()
            ->groupEnd();
    }

    public function getAvailableSlots(
        string $from,
        string $to,
        ?int $doctorId = null,
        int $limit = 50,
        int $offset = 0
    ): array {
        $this->bookable()->select(
            'availability_slots.id,
             availability_slots.doctor_id,
             availability_slots.start_time,
             availability_slots.end_time,
             doctors.specialization,
             doctors.consultation_fee,
             doctors.currency,
             users.name AS doctor_name'
        )
            ->join(
                'doctors',
                'doctors.id = availability_slots.doctor_id'
            )
            ->join(
                'users',
                'users.id = doctors.user_id'
            )
            ->where('users.role', 'doctor')
            ->where('users.status', 'active')
            ->where('users.deleted_at', null)
            ->where(
                'availability_slots.start_time >=',
                $from
            )
            ->where(
                'availability_slots.start_time <',
                $to
            );

        if ($doctorId !== null) {
            $this->where(
                'availability_slots.doctor_id',
                $doctorId
            );
        }

        return $this->orderBy(
            'availability_slots.start_time',
            'ASC'
        )
            ->orderBy('availability_slots.id', 'ASC')
            ->findAll(
                max(1, min($limit, 100)),
                max(0, $offset)
            );
    }
}
