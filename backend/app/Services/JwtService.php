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

        $familyId = bin2hex(random_bytes(16));

        $refreshToken = bin2hex(random_bytes(64));

        $accessToken = $this->generateAccessToken(
            $user,
            $familyId,
            $now
        );

        $refreshTokenModel = new RefreshTokenModel();

        $inserted = $refreshTokenModel->insert([
            'user_id'         => (int) $user['id'],
            'family_id'       => $familyId,
            'token_hash'      => hash('sha256', $refreshToken),
            'session_version' => (int) $user['session_version'],
            'expires_at'      => gmdate(
                'Y-m-d H:i:s',
                $now + $this->config->refreshTTL
            ),
        ]);

        if ($inserted === false) {
            throw new RuntimeException(
                'Unable to store refresh token.'
            );
        }

        return [
            'token_type'         => 'Bearer',
            'access_token'       => $accessToken,
            'expires_in'         => $this->config->accessTTL,
            'refresh_token'      => $refreshToken,
            'refresh_expires_in' => $this->config->refreshTTL,
        ];
    }

    private function generateAccessToken(
        array $user,
        string $familyId,
        int $now
    ): string {
        $payload = [
            'iss' => $this->config->issuer,

            'aud' => $this->config->audience,

            'sub' => (string) $user['id'],

            'iat' => $now,

            'nbf' => $now,

            'exp' => $now + $this->config->accessTTL,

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

        return $this->currentUser;
    }

    public function getCurrentUser(): ?array
    {
        return $this->currentUser;
    }
}
