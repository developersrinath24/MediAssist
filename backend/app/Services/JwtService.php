<?php

namespace App\Services;

use App\Models\RefreshTokenModel;
use App\Models\UserModel;
use Config\Jwt;
use DomainException;
use Firebase\JWT\JWT as JwtLibrary;
use Firebase\JWT\Key;
use RuntimeException;
use UnexpectedValueException;

class JwtService
{
    private const ALGORITHM = 'HS256';

    private Jwt $config;

    private ?array $currentUser = null;
    private ?string $currentFamilyId = null;

    public function __construct()
    {
        $this->config = config('Jwt');

        $this->validateConfiguration();
    }

    private function validateConfiguration(): void
    {
        if (
            strlen($this->config->secret) < 32
            || trim($this->config->issuer) === ''
            || trim($this->config->audience) === ''
            || $this->config->accessTTL <= 0
            || $this->config->refreshTTL <= $this->config->accessTTL
        ) {
            throw new RuntimeException(
                'Invalid JWT configuration.'
            );
        }
    }

    public function issueTokens(array $user): array
    {
        $now = time();

        return $this->createTokenPair(
            $user,
            bin2hex(random_bytes(16)),
            $now + $this->config->refreshTTL,
            $now
        );
    }

    private function createTokenPair(
        array $user,
        string $familyId,
        int $refreshExpiresAt,
        int $now
    ): array {
        $refreshToken = bin2hex(random_bytes(64));

        $accessToken = $this->generateAccessToken(
            $user,
            $familyId,
            $now,
            $refreshExpiresAt
        );

        $refreshTokenModel = new RefreshTokenModel();

        $inserted = $refreshTokenModel->insert([
            'user_id'         => (int) $user['id'],
            'family_id'       => $familyId,
            'token_hash'      => hash('sha256', $refreshToken),
            'session_version' => (int) $user['session_version'],
            'expires_at'      => gmdate(
                'Y-m-d H:i:s',
                $refreshExpiresAt
            ),
        ]);

        if ($inserted === false) {
            throw new RuntimeException(
                'Unable to store refresh token.'
            );
        }

        return [
            'token_type'    => 'Bearer',
            'access_token'  => $accessToken,
            'expires_in'    => min(
                $this->config->accessTTL,
                $refreshExpiresAt - $now
            ),
            'refresh_token' => $refreshToken,
            'refresh_expires_in' => $refreshExpiresAt - $now,
        ];
    }

    private function generateAccessToken(
        array $user,
        string $familyId,
        int $now,
        int $refreshExpiresAt
    ): string {
        $payload = [
            'iss' => $this->config->issuer,

            'aud' => $this->config->audience,

            'sub' => (string) $user['id'],

            'iat' => $now,

            'nbf' => $now,

            'exp' => min(
                $now + $this->config->accessTTL,
                $refreshExpiresAt
            ),

            'jti' => bin2hex(random_bytes(16)),

            'sid' => $familyId,

            'token_type' => 'access',

            'role' => $user['role'],

            'session_version' => (int) $user['session_version'],
        ];

        return JwtLibrary::encode(
            $payload,
            $this->config->secret,
            self::ALGORITHM
        );
    }

    private function decodeAccessToken(string $token): object
    {
        $payload = JwtLibrary::decode(
            $token,
            new Key(
                $this->config->secret,
                self::ALGORITHM
            )
        );

        if (
            ($payload->iss ?? null) !== $this->config->issuer
            || ($payload->aud ?? null) !== $this->config->audience
            || ($payload->token_type ?? null) !== 'access'
            || !is_string($payload->sub ?? null)
            || !preg_match('/^[1-9][0-9]*$/D', $payload->sub)
            || !is_int($payload->iat ?? null)
            || !is_int($payload->nbf ?? null)
            || !is_int($payload->exp ?? null)
            || $payload->iat > time()
            || $payload->exp <= $payload->iat
            || !is_int($payload->session_version ?? null)
            || !is_string($payload->role ?? null)
            || !is_string($payload->sid ?? null)
            || !preg_match('/^[a-f0-9]{32}$/D', $payload->sid)
            || !is_string($payload->jti ?? null)
            || !preg_match('/^[a-f0-9]{32}$/D', $payload->jti)
        ) {
            throw new UnexpectedValueException(
                'Invalid access token.'
            );
        }

        return $payload;
    }

    public function authenticate(string $token): ?array
    {
        $this->currentUser = null;

        $this->currentFamilyId = null;

        try {
            $payload = $this->decodeAccessToken($token);
        } catch (UnexpectedValueException | DomainException) {
            // The JWT library reports malformed JSON segments as DomainException.
            return null;
        }

        $userModel = new UserModel();

        $user = $userModel
            ->select(
                'id, name, email, role, status, session_version'
            )
            ->find((int) $payload->sub);

        if (
            !$user
            || $user['status'] !== 'active'
            || $user['role'] !== $payload->role
            || (int) $user['session_version']
                !== $payload->session_version
        ) {
            return null;
        }

        // Confirm that this API session is still active.
        $refreshTokenModel = new RefreshTokenModel();

        $session = $refreshTokenModel
            ->select('id')
            ->where('user_id', $user['id'])
            ->where('family_id', $payload->sid)
            ->where('session_version', $payload->session_version)
            ->where('revoked_at', null)
            ->where('expires_at >', gmdate('Y-m-d H:i:s'))
            ->first();

        if (!$session) {
            return null;
        }

        $this->currentUser = [
            'id'    => (int) $user['id'],
            'name'  => $user['name'],
            'email' => $user['email'],
            'role'  => $user['role'],
        ];

        $this->currentFamilyId = $payload->sid;

        return $this->currentUser;
    }

    public function getCurrentUser(): ?array
    {
        return $this->currentUser;
    }
    private function lockUser(int $userId): ?array
    {
        $db = db_connect();

        $builder = $db->table('users')
            ->select(
                'id, name, email, role, status, session_version'
            )
            ->where('id', $userId)
            ->where('deleted_at', null);

        $sql = $builder->getCompiledSelect();

        if ($db->DBDriver === 'MySQLi') {
            $sql .= ' FOR UPDATE';
        }

        $result = $db->query($sql);

        if ($result === false) {
            throw new RuntimeException(
                'Unable to lock user account.'
            );
        }

        return $result->getRowArray();
    }
    public function refreshTokens(
        string $refreshToken
    ): ?array {
        if (!preg_match('/^[a-f0-9]{128}$/D', $refreshToken)) {
            return null;
        }

        $tokenHash = hash('sha256', $refreshToken);

        $model = new RefreshTokenModel();

        // Initial lookup to identify the account to lock.
        $existingToken = $model->findByTokenHash($tokenHash);

        if (!$existingToken) {
            return null;
        }

        $db = db_connect();

        if (!$db->transBegin()) {
            throw new RuntimeException(
                'Unable to start refresh transaction.'
            );
        }

        try {
            $user = $this->lockUser(
                (int) $existingToken['user_id']
            );

            // Read the token again after obtaining the lock.
            $token = $model->findByTokenHash($tokenHash);

            $tokens = null;

            if (!$user || !$token) {
                // The account or token no longer exists.
                $tokens = null;
            } elseif ($token['revoked_at'] !== null) {
                // Previously used or revoked refresh token.
                if (!$model->revokeFamily($token['family_id'])) {
                    throw new RuntimeException(
                        'Unable to revoke token family.'
                    );
                }

                log_message(
                    'warning',
                    'Revoked refresh token presented for user {id}.',
                    [
                        'id' => $token['user_id'],
                    ]
                );
            } elseif (
                $user['status'] !== 'active'
                || (int) $user['session_version']
                    !== (int) $token['session_version']
            ) {
                if (!$model->revokeFamily($token['family_id'])) {
                    throw new RuntimeException(
                        'Unable to revoke invalid session.'
                    );
                }
            } else {
                $expiresAt = strtotime(
                    $token['expires_at'] . ' UTC'
                );

                if ($expiresAt !== false && $expiresAt > time()) {
                    if (!$model->revokeToken((int) $token['id'])) {
                        throw new RuntimeException(
                            'Unable to revoke previous refresh token.'
                        );
                    }

                    // The session can expire while the update waits for a lock.
                    $now = time();
                    if ($expiresAt <= $now) {
                        $db->transRollback();

                        return null;
                    }

                    $tokens = $this->createTokenPair(
                        $user,
                        $token['family_id'],
                        $expiresAt,
                        $now
                    );
                }
            }

            if (!$db->transStatus() || !$db->transCommit()) {
                throw new RuntimeException(
                    'Unable to complete token rotation.'
                );
            }

            return $tokens;
        } catch (\Throwable $exception) {
            $db->transRollback();

            throw $exception;
        }
    }

    public function logoutCurrentSession(): bool
    {
        if (
            $this->currentUser === null
            || $this->currentFamilyId === null
        ) {
            return false;
        }

        $db = db_connect();

        if (!$db->transBegin()) {
            throw new RuntimeException(
                'Unable to start logout transaction.'
            );
        }

        try {
            $this->lockUser(
                (int) $this->currentUser['id']
            );

            $model = new RefreshTokenModel();

            $revoked = $model->revokeFamily(
                $this->currentFamilyId
            );

            if (
                !$revoked
                || !$db->transStatus()
                || !$db->transCommit()
            ) {
                throw new RuntimeException(
                    'Unable to revoke API session.'
                );
            }

            $this->currentUser = null;

            $this->currentFamilyId = null;

            return true;
        } catch (\Throwable $exception) {
            $db->transRollback();

            throw $exception;
        }
    }
}
