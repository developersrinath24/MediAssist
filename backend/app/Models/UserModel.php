<?php

namespace App\Models;

use CodeIgniter\Model;

class UserModel extends Model
{
    protected $table = 'users';
    protected $primaryKey = 'id';

    protected $useAutoIncrement = true;
    protected $returnType = 'array';
    protected $useSoftDeletes = true;
    protected $protectFields = true;

    protected $allowedFields = [
        'name',
        'first_name',
        'last_name',
        'email',
        'dob',
        'gender',
        'profile_picture',
        'address',
        'password_hash',
        'role',
        'status',
    ];

    // Timestamps
    protected $useTimestamps = true;
    protected $dateFormat = 'datetime';
    protected $createdField = 'created_at';
    protected $updatedField = 'updated_at';
    protected $deletedField = 'deleted_at';

    // Validation
    protected $validationRules = [
        'id' => 'permit_empty|is_natural_no_zero',

        'name' => 'required|min_length[2]|max_length[150]',

        'first_name' => 'permit_empty|max_length[75]',

        'last_name' => 'permit_empty|max_length[75]',

        'email' => 'required|valid_email|max_length[191]|is_unique[users.email,id,{id}]',

        'dob' => 'permit_empty|valid_date[Y-m-d]',

        'gender' => 'permit_empty|in_list[male,female,other]',

        'profile_picture' => 'permit_empty|max_length[255]',

        'address' => 'permit_empty|max_length[500]',

        'password_hash' => 'required|max_length[255]',

        'role' => 'in_list[admin,doctor,staff,patient]',

        'status' => 'in_list[active,inactive]',
    ];

    protected $skipValidation = false;
    protected $cleanValidationRules = true;

    /**
     * Find a user by email address.
     */
    public function findByEmail(string $email): ?array
    {
        return $this->where('email', $email)->first();
    }

    /**
     * Find an active user by email address.
     */
    public function findActiveByEmail(string $email): ?array
    {
        return $this->where('email', $email)
                    ->where('status', 'active')
                    ->first();
    }
}