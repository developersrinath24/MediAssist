<?php

namespace App\Controllers\Api\V1;

use App\Controllers\BaseController;
use App\Models\UserModel;
use CodeIgniter\HTTP\ResponseInterface;
use JsonException;

class AuthController extends BaseController
{
    public function login(): ResponseInterface
    {
        $contentType = strtolower(trim(
            explode(
                ';',
                $this->request->getHeaderLine('Content-Type')
            )[0]
        ));

        if ($contentType !== 'application/json') {
            return $this->errorResponse(
                'Content-Type must be application/json.',
                415
            );
        }

        try {
            $data = json_decode(
                $this->request->getBody(),
                true,
                16,
                JSON_THROW_ON_ERROR
            );
        } catch (JsonException $exception) {
            return $this->errorResponse(
                'Invalid JSON request.',
                400
            );
        }

        if (!is_array($data)) {
            return $this->errorResponse(
                'Invalid request body.',
                400
            );
        }

        $email = $data['email'] ?? null;

        $password = $data['password'] ?? null;

        if (!is_string($email) || !is_string($password)) {
            return $this->errorResponse(
                'Email and password are required.',
                422
            );
        }

        $email = strtolower(trim($email));

        if (
            strlen($email) > 191
            || !filter_var($email, FILTER_VALIDATE_EMAIL)
            || $password === ''
            || strlen($password) > 72
            || str_contains($password, "\0")
        ) {
            return $this->errorResponse(
                'Invalid email or password format.',
                422
            );
        }

        // Share login rate limits with browser authentication.
        $throttler = service('throttler');

        $ipKey = 'login_ip_' . hash(
            'sha256',
            $this->request->getIPAddress()
        );

        $emailKey = 'login_email_' . hash(
            'sha256',
            $email
        );

        if (
            !$throttler->check($ipKey, 20, 300)
            || !$throttler->check($emailKey, 5, 300)
        ) {
            return $this->response
                ->setStatusCode(429)
                ->setHeader(
                    'Retry-After',
                    (string) $throttler->getTokenTime()
                )
                ->setHeader('Cache-Control', 'no-store')
                ->setJSON([
                    'success' => false,
                    'message' => 'Too many login attempts. Please try again later.',
                ]);
        }

        $userModel = new UserModel();

        $user = $userModel->findActiveByEmail($email);

        // Maintain similar password verification work
        // when no active account exists.
        $dummyHash = '$2y$12$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2uheWG/igi.';

        $hash = $user['password_hash'] ?? $dummyHash;

        $passwordValid = password_verify(
            $password,
            $hash
        );

        if (!$user || !$passwordValid) {
            return $this->errorResponse(
                'Invalid email or password.',
                401
            );
        }

        $jwtService = service('jwtService');

        $tokens = $jwtService->issueTokens($user);

        $throttler->remove($emailKey);

        return $this->response
            ->setStatusCode(200)
            ->setHeader('Cache-Control', 'no-store')
            ->setHeader('Pragma', 'no-cache')
            ->setJSON([
                'success' => true,
                'message' => 'Login successful.',
                'data'    => [
                    'user' => [
                        'id'    => (int) $user['id'],
                        'name'  => $user['name'],
                        'email' => $user['email'],
                        'role'  => $user['role'],
                    ],
                    'tokens' => $tokens,
                ],
            ]);
    }

    public function me(): ResponseInterface
    {
        $jwtService = service('jwtService');

        $user = $jwtService->getCurrentUser();

        if (!$user) {
            return $this->errorResponse(
                'Authentication required.',
                401
            );
        }

        return $this->response
            ->setStatusCode(200)
            ->setHeader('Cache-Control', 'no-store')
            ->setJSON([
                'success' => true,
                'message' => 'User retrieved successfully.',
                'data'    => [
                    'user' => $user,
                ],
            ]);
    }

    private function errorResponse(
        string $message,
        int $status
    ): ResponseInterface {
        return $this->response
            ->setStatusCode($status)
            ->setHeader('Cache-Control', 'no-store')
            ->setJSON([
                'success' => false,
                'message' => $message,
            ]);
    }
    public function refresh(): ResponseInterface
    {
        $contentType = strtolower(trim(
            explode(
                ';',
                $this->request->getHeaderLine('Content-Type')
            )[0]
        ));

        if ($contentType !== 'application/json') {
            return $this->errorResponse(
                'Content-Type must be application/json.',
                415
            );
        }

        $throttler = service('throttler');

        $ipKey = 'api_refresh_' . hash(
            'sha256',
            $this->request->getIPAddress()
        );

        if (!$throttler->check($ipKey, 60, 60)) {
            return $this->response
                ->setStatusCode(429)
                ->setHeader(
                    'Retry-After',
                    (string) $throttler->getTokenTime()
                )
                ->setHeader('Cache-Control', 'no-store')
                ->setJSON([
                    'success' => false,
                    'message' => 'Too many refresh requests.',
                ]);
        }

        try {
            $data = json_decode(
                $this->request->getBody(),
                true,
                16,
                JSON_THROW_ON_ERROR
            );
        } catch (JsonException $exception) {
            return $this->errorResponse(
                'Invalid JSON request.',
                400
            );
        }

        if (!is_array($data)) {
            return $this->errorResponse(
                'Invalid request body.',
                400
            );
        }

        $refreshToken = $data['refresh_token'] ?? null;

        if (
            !is_string($refreshToken)
            || $refreshToken === ''
        ) {
            return $this->errorResponse(
                'Refresh token is required.',
                422
            );
        }

        $jwtService = service('jwtService');

        try {
            $tokens = $jwtService->refreshTokens(
                $refreshToken
            );
        } catch (\Throwable $exception) {
            log_message(
                'error',
                'API refresh failed with {type}.',
                [
                    'type' => get_class($exception),
                ]
            );

            return $this->errorResponse(
                'Unable to refresh session. Please try again.',
                500
            );
        }

        if ($tokens === null) {
            return $this->errorResponse(
                'Invalid or expired refresh token.',
                401
            );
        }

        return $this->response
            ->setStatusCode(200)
            ->setHeader('Cache-Control', 'no-store')
            ->setHeader('Pragma', 'no-cache')
            ->setJSON([
                'success' => true,
                'message' => 'Tokens refreshed successfully.',
                'data' => [
                    'tokens' => $tokens,
                ],
            ]);
    }

    public function logout(): ResponseInterface
    {
        $jwtService = service('jwtService');

        try {
            $loggedOut = $jwtService->logoutCurrentSession();
        } catch (\Throwable $exception) {
            log_message(
                'error',
                'API logout failed with {type}.',
                [
                    'type' => get_class($exception),
                ]
            );

            return $this->errorResponse(
                'Unable to complete logout.',
                500
            );
        }

        if (!$loggedOut) {
            return $this->errorResponse(
                'Authentication required.',
                401
            );
        }

        return $this->response
            ->setStatusCode(200)
            ->setHeader('Cache-Control', 'no-store')
            ->setJSON([
                'success' => true,
                'message' => 'Logged out successfully.',
            ]);
    }
}