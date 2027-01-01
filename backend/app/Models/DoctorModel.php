<?php

namespace App\Models;

use CodeIgniter\Model;

class DoctorModel extends Model
{
    protected $table = 'doctors';

    protected $primaryKey = 'id';

    protected $useAutoIncrement = true;

    protected $returnType = 'array';

    protected $useSoftDeletes = false;

    protected $protectFields = true;

    protected $allowedFields = [
        'user_id',
        'specialization',
        'qualification',
        'experience_years',
        'consultation_fee',
        'currency',
        'slot_duration',
    ];

    protected $useTimestamps = true;

    protected $dateFormat = 'datetime';

    protected $createdField = 'created_at';

    protected $updatedField = 'updated_at';

    protected $validationRules = [
        'user_id' => 'required|is_natural_no_zero',

        'specialization' => 'required|max_length[150]',

        'qualification' => 'permit_empty|max_length[200]',

        'experience_years' =>
            'required|is_natural|less_than_equal_to[100]',

        'consultation_fee' =>
            'required|regex_match[/\A[0-9]{1,8}(?:\.[0-9]{1,2})?\z/]|greater_than[0]',

        'currency' => 'required|in_list[INR]',

        'slot_duration' =>
            'required|in_list[15,20,30,45,60]',
    ];

    public function directory(int $limit, int $offset): array
    {
        return $this->select('doctors.id, users.name AS doctor_name, doctors.specialization,
                doctors.qualification, doctors.experience_years, doctors.consultation_fee,
                doctors.currency, doctors.slot_duration')
            ->join('users', 'users.id = doctors.user_id')
            ->where('users.role', 'doctor')->where('users.status', 'active')
            ->where('users.deleted_at', null)
            ->orderBy('users.name')->orderBy('doctors.id')
            ->findAll($limit, $offset);
    }

    public function findByUserId(int $userId): ?array
    {
        return $this->where('user_id', $userId)
            ->first();
    }

    public function findActiveDoctorByUserId(
        int $userId
    ): ?array {
        return $this->select(
            'doctors.*, users.name AS doctor_name'
        )
            ->join(
                'users',
                'users.id = doctors.user_id'
            )
            ->where('doctors.user_id', $userId)
            ->where('users.role', 'doctor')
            ->where('users.status', 'active')
            ->where('users.deleted_at', null)
            ->first();
    }

    public function findActiveDoctor(
        int $doctorId
    ): ?array {
        return $this->select(
            'doctors.*, users.name AS doctor_name'
        )
            ->join(
                'users',
                'users.id = doctors.user_id'
            )
            ->where('doctors.id', $doctorId)
            ->where('users.role', 'doctor')
            ->where('users.status', 'active')
            ->where('users.deleted_at', null)
            ->first();
    }
}
