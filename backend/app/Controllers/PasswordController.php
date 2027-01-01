<?php

namespace App\Controllers;

use App\Models\PasswordResetModel;
use App\Models\UserModel;

class PasswordController extends BaseController
{
    public function forgot()
    {
        return view('auth/forgot_password');
    }

    public function sendResetLink()
    {
        $email = $this->request->getPost('email');

        $email = is_string($email)
            ? strtolower(trim($email))
            : '';

        $rules = [
            'email' => 'required|valid_email|max_length[191]',
        ];

        if (!$this->validateData(['email' => $email], $rules)) {
            return view('auth/forgot_password', [
                'errors' => $this->validator->getErrors(),
            ]);
        }

        $throttler = service('throttler');

        $ipKey = 'forgot_ip_' . hash(
            'sha256',
            $this->request->getIPAddress()
        );

        $emailKey = 'forgot_email_' . hash('sha256', $email);

        if (
            !$throttler->check($ipKey, 10, 900) ||
            !$throttler->check($emailKey, 3, 900)
        ) {
            return $this->recoveryResponse();
        }

        $userModel = new UserModel();

        $user = $userModel->findActiveByEmail($email);

        if (!$user) {
            return $this->recoveryResponse();
        }

        $resetModel = new PasswordResetModel();

        $token = bin2hex(random_bytes(32));

        $tokenHash = hash('sha256', $token);

        try {
            $saved = $resetModel->storeToken(
                (int) $user['id'],
                $tokenHash
            );

            if (!$saved) {
                log_message('error', 'Unable to store password reset token.');

                return $this->recoveryResponse();
            }

            // The fragment keeps the token out of HTTP request URLs.
            $resetLink = site_url('reset-password') . '#' . $token;

            $mailer = service('email');

            $mailer->setTo($user['email']);

            $mailer->setSubject('Reset your MediAssist password');

            $mailer->setWordWrap(false);

            $message = "Hello,\n\n"
                . "We received a request to reset your MediAssist password.\n\n"
                . "Open the following link to choose a new password:\n\n"
                . $resetLink . "\n\n"
                . "This link expires in 15 minutes and can only be used once.\n\n"
                . "If you did not request this change, you can ignore this email.\n\n"
                . "MediAssist Team";

            $mailer->setMessage($message);

            if (!$mailer->send()) {
                $resetModel->clearToken(
                    (int) $user['id'],
                    $tokenHash
                );

                log_message('error', 'Password reset email delivery failed.');
            }
        } catch (\Throwable $e) {
            log_message('error', 'Password recovery operation failed.');

            try {
                $resetModel->clearToken(
                    (int) $user['id'],
                    $tokenHash
                );
            } catch (\Throwable $cleanupError) {
                log_message('error', 'Reset token cleanup failed.');
            }
        }

        return $this->recoveryResponse();
    }

    public function reset()
    {
        return $this->response
            ->setHeader('Cache-Control', 'no-store')
            ->setHeader('Referrer-Policy', 'no-referrer')
            ->setBody(view('auth/reset_password'));
    }

    public function updatePassword()
    {
        $throttler = service('throttler');

        $key = 'reset_ip_' . hash(
            'sha256',
            $this->request->getIPAddress()
        );

        if (!$throttler->check($key, 10, 300)) {
            return $this->response
                ->setStatusCode(429)
                ->setHeader(
                    'Retry-After',
                    (string) $throttler->getTokenTime()
                )
                ->setBody('Too many attempts. Please try again later.');
        }

        $data = [];

        foreach ([
            'token',
            'password',
            'confirm_password',
        ] as $field) {
            $value = $this->request->getPost($field);

            $data[$field] = is_string($value) ? $value : '';
        }

        if (!preg_match('/\A[a-f0-9]{64}\z/', $data['token'])) {
            return $this->invalidTokenResponse();
        }

        $rules = [
            'password' => [
                'required',
                'min_length[8]',
                'regex_match[/^(?=.*[a-z])(?=.*[A-Z])(?=.*[0-9])(?=.*[^A-Za-z0-9]).+$/]',
            ],

            'confirm_password' => 'required|matches[password]',
        ];

        $messages = [
            'password' => [
                'regex_match' =>
                    'Include uppercase, lowercase, number and special character.',
            ],

            'confirm_password' => [
                'matches' => 'Passwords do not match.',
            ],
        ];

        if (!$this->validateData($data, $rules, $messages)) {
            return $this->resetFormError(
                $this->validator->getErrors(),
                $data['token']
            );
        }

        if (
            strlen($data['password']) > 72 ||
            str_contains($data['password'], "\0")
        ) {
            return $this->resetFormError(
                ['Password must be at most 72 bytes and contain no null bytes.'],
                $data['token']
            );
        }

        $tokenHash = hash('sha256', $data['token']);

        $passwordHash = password_hash(
            $data['password'],
            PASSWORD_BCRYPT
        );

        $resetModel = new PasswordResetModel();

        $updated = $resetModel->resetPassword(
            $tokenHash,
            $passwordHash
        );

        if (!$updated) {
            return $this->invalidTokenResponse();
        }

        // Remove authentication data from the current browser.
        $session = session();

        $session->remove([
            'user_id',
            'user_name',
            'user_email',
            'user_role',
            'session_version',
            'login_at',
            'last_activity',
        ]);

        $session->regenerate(true);

        service('throttler')->remove(
            'login_email_' . hash(
                'sha256',
                ''
            )
        );

        return redirect()->to('/login')
            ->withCookies()
            ->with(
                'success',
                'Password reset successfully. Please log in with your new password.'
            );
    }

    private function recoveryResponse()
    {
        return redirect()->to('/forgot-password')
            ->withCookies()
            ->with(
                'success',
                'If an active account exists for that email, a reset link will be sent.'
            );
    }

    private function invalidTokenResponse()
    {
        return redirect()->to('/forgot-password')
            ->withCookies()
            ->with(
                'error',
                'This password reset link is invalid or expired. Request a new link.'
            );
    }

    private function resetFormError(array $errors, string $token)
    {
        return $this->response
            ->setHeader('Cache-Control', 'no-store')
            ->setHeader('Referrer-Policy', 'no-referrer')
            ->setBody(view('auth/reset_password', [
                'errors' => $errors,
                'token'  => $token,
            ]));
    }
}