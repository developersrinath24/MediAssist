<?php

namespace App\Models;

use CodeIgniter\Model;

class RefreshTokenModel extends Model
{
    protected $table = 'refresh_tokens';

    protected $primaryKey = 'id';

    protected $useAutoIncrement = true;

    protected $returnType = 'array';

    protected $useSoftDeletes = false;

    protected $protectFields = true;

    protected $allowedFields = [
        'user_id',
        'family_id',
        'token_hash',
        'session_version',
        'expires_at',
        'revoked_at',
    ];

    protected $useTimestamps = true;

    protected $dateFormat = 'datetime';

    protected $createdField = 'created_at';

    protected $updatedField = 'updated_at';

    public function findByTokenHash(string $hash): ?array
    {
        return $this->where('token_hash', $hash)
                    ->first();
    }

    public function revokeFamily(string $familyId): bool
    {
        return $this->builder()
            ->where('family_id', $familyId)
            ->where('revoked_at', null)
            ->update([
                'revoked_at' => gmdate('Y-m-d H:i:s'),
                'updated_at' => gmdate('Y-m-d H:i:s'),
            ]);
    }

    public function revokeAllForUser(int $userId): bool
    {
        return $this->builder()
            ->where('user_id', $userId)
            ->where('revoked_at', null)
            ->update([
                'revoked_at' => gmdate('Y-m-d H:i:s'),
                'updated_at' => gmdate('Y-m-d H:i:s'),
            ]);
    }
    public function revokeToken(int $tokenId): bool
    {
        $now = gmdate('Y-m-d H:i:s');

        $updated = $this->builder()
            ->where('id', $tokenId)
            ->where('revoked_at', null)
            ->update([
                'revoked_at' => $now,
                'updated_at' => $now,
            ]);

        return $updated && $this->db->affectedRows() === 1;
    }
}