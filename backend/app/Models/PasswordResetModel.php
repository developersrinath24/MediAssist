<?php

namespace App\Models;

use CodeIgniter\Model;

class PasswordResetModel extends Model
{
    protected $table = 'users';

    protected $primaryKey = 'id';

    protected $returnType = 'array';

    protected $useSoftDeletes = true;

    protected $allowedFields = [
        'reset_token_hash',
        'reset_token_expires_at',
    ];

    public function storeToken(
        int $userId,
        string $tokenHash
    ): bool {
        return $this->update($userId, [
            'reset_token_hash' => $tokenHash,

            'reset_token_expires_at' => gmdate(
                'Y-m-d H:i:s',
                time() + 900
            ),
        ]);
    }

    public function clearToken(
        int $userId,
        string $tokenHash
    ): void {
        $this->db->table('users')
            ->where('id', $userId)
            ->where('reset_token_hash', $tokenHash)
            ->update([
                'reset_token_hash'       => null,
                'reset_token_expires_at' => null,
            ]);
    }

    public function resetPassword(
        string $tokenHash,
        string $passwordHash
    ): bool {
        $updated = $this->db->table('users')
            ->where('reset_token_hash', $tokenHash)
            ->where(
                'reset_token_expires_at >',
                gmdate('Y-m-d H:i:s')
            )
            ->where('status', 'active')
            ->where('deleted_at', null)
            ->set('password_hash', $passwordHash)
            ->set('reset_token_hash', null)
            ->set('reset_token_expires_at', null)
            ->set(
                'session_version',
                'session_version + 1',
                false
            )
            ->set('updated_at', date('Y-m-d H:i:s'))
            ->update();

        return $updated && $this->db->affectedRows() === 1;
    }
}