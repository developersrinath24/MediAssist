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

    public function getFilteredQuery(array $filters = [])
    {
        $builder = $this->db->table($this->table);

        $builder->select([
            'id',
            'name',
            'email',
            'role',
            'status',
            'created_at',
            'deleted_at',
        ]);

        // Filter deleted and non-deleted accounts.
        if (($filters['deleted'] ?? '0') === '1') {
            $builder->where('deleted_at !=', null);
        } else {
            $builder->where('deleted_at', null);
        }

        // Search by name or email.
        if (($filters['search'] ?? '') !== '') {
            $builder
                ->groupStart()
                ->like('name', $filters['search'])
                ->orLike('email', $filters['search'])
                ->groupEnd();
        }

        // Filter by role.
        if (($filters['role'] ?? '') !== '') {
            $builder->where('role', $filters['role']);
        }

        // Filter by account status.
        if (($filters['status'] ?? '') !== '') {
            $builder->where('status', $filters['status']);
        }

        return $builder;
    }
    public function getSortedQuery(array $filters = [])
    {
        $allowedColumns = [
            'id',
            'name',
            'email',
            'role',
            'status',
            'created_at',
        ];

        $sortBy = $filters['sort_by'] ?? 'id';

        $sortOrder = strtolower(
            $filters['sort_order'] ?? 'desc'
        );

        if (!in_array($sortBy, $allowedColumns, true)) {
            $sortBy = 'id';
        }

        if (!in_array($sortOrder, ['asc', 'desc'], true)) {
            $sortOrder = 'desc';
        }

        $builder = $this->getFilteredQuery($filters);

        $builder->orderBy($sortBy, $sortOrder);

        // Keep pagination stable when sorted values are equal.
        if ($sortBy !== 'id') {
            $builder->orderBy('id', 'desc');
        }

        return $builder;
    }
    public function getPaginatedUsers(array $filters = []): array
    {
        $page = max(1, (int) ($filters['page'] ?? 1));

        $perPage = (int) ($filters['per_page'] ?? 10);

        if (!in_array($perPage, [5, 10, 25, 50, 100], true)) {
            $perPage = 10;
        }

        $total = $this->getFilteredQuery($filters)
            ->countAllResults();

        $totalPages = max(
            1,
            (int) ceil($total / $perPage)
        );

        $page = min($page, $totalPages);

        $offset = ($page - 1) * $perPage;

        $users = $this->getSortedQuery($filters)
            ->limit($perPage, $offset)
            ->get()
            ->getResultArray();

        return [
            'users' => $users,

            'pagination' => [
                'total'       => $total,
                'page'        => $page,
                'per_page'    => $perPage,
                'total_pages' => $totalPages,
            ],
        ];
    }

    public function getUserDetails(int $id): ?array
    {
        return $this->withDeleted()
            ->select([
                'id',
                'name',
                'first_name',
                'last_name',
                'email',
                'dob',
                'gender',
                'address',
                'profile_picture',
                'role',
                'status',
                'created_at',
                'updated_at',
                'deleted_at',
                'session_version',
            ])
            ->find($id);
    }
    public function updateManagedUser(
        int $id,
        array $data,
        int $sessionVersion,
        bool $deleted = false
    ): bool {
        $allowedFields = [
            'name',
            'first_name',
            'last_name',
            'email',
            'dob',
            'gender',
            'address',
            'role',
            'status',
            'deleted_at',
        ];

        $data = array_intersect_key(
            $data,
            array_flip($allowedFields)
        );

        if (empty($data)) {
            return false;
        }

        $builder = $this->db->table($this->table);

        $builder->where('id', $id);

        $builder->where('session_version', $sessionVersion);

        if ($deleted) {
            $builder->where('deleted_at !=', null);
        } else {
            $builder->where('deleted_at', null);
        }

        $builder->set($data);

        $builder->set('updated_at', date('Y-m-d H:i:s'));

        $builder->set(
            'session_version',
            'session_version + 1',
            false
        );

        $builder->set('reset_token_hash', null);

        $builder->set('reset_token_expires_at', null);

        $updated = $builder->update();

        return $updated && $this->db->affectedRows() === 1;
    }
    public function emailExistsForOtherUser(
        string $email,
        int $userId
    ): bool {
        return $this->withDeleted()
            ->where('email', $email)
            ->where('id !=', $userId)
            ->countAllResults() > 0;
    }
    public function getExportChunks(
        array $filters = [],
        int $chunkSize = 250
    ): \Generator {
        $offset = 0;

        $chunkSize = max(1, min($chunkSize, 1000));

        do {
            $query = $this->getSortedQuery($filters)
                ->limit($chunkSize, $offset)
                ->get();

            $rows = $query->getResultArray();

            $query->freeResult();

            $count = count($rows);

            if ($count === 0) {
                break;
            }

            yield $rows;

            $offset += $count;

            unset($rows);

        } while ($count === $chunkSize);
    }
}