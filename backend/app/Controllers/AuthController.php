<?php

namespace App\Controllers;

use App\Models\UserModel;
use CodeIgniter\Database\Exceptions\DatabaseException;

class AuthController extends BaseController
{
    public function login()
    {
        if (session()->has('user_id')) {
            return redirect()->to('/dashboard');
        }

        return view('auth/login');
    }

    public function register()
    {
        return view('auth/register');
    }

    public function logout()
    {
        session()->destroy();

        return redirect()->to('/login')
            ->withCookies();
    }

    public function authenticate()
    {
        $session = session();

        if ($session->has('user_id')) {
            return redirect()->to('/dashboard')->withCookies();
        }

        $email = $this->request->getPost('email');
        $password = $this->request->getPost('password');

        $email = is_string($email)
            ? strtolower(trim($email))
            : '';

        $password = is_string($password)
            ? $password
            : '';

        $data = [
            'email'    => $email,
            'password' => $password,
        ];

        $rules = [
            'email'    => 'required|valid_email|max_length[191]',
            'password' => 'required',
        ];

        if (!$this->validateData($data, $rules)) {
            return view('auth/login', [
                'errors' => $this->validator->getErrors(),
                'email'  => $email,
            ]);
        }

        // Limit repeated login attempts.
        $throttler = service('throttler');

        $ipKey = 'login_ip_' . hash(
            'sha256',
            $this->request->getIPAddress()
        );

        $emailKey = 'login_email_' . hash('sha256', $email);

        if (
            !$throttler->check($ipKey, 20, 300)
            || !$throttler->check($emailKey, 5, 300)
        ) {
            $wait = $throttler->getTokenTime();

            return $this->response
                ->setStatusCode(429)
                ->setHeader('Retry-After', (string) $wait)
                ->setBody(view('auth/login', [
                    'errors' => [
                        "Too many login attempts. Try again in {$wait} seconds.",
                    ],
                    'email' => $email,
                ]));
        }

        $userModel = new UserModel();

        $user = $userModel->findActiveByEmail($email);

        // Use a fallback hash when no active account exists.
        $dummyHash = '$2y$12$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2uheWG/igi.';

        $hash = $user['password_hash'] ?? $dummyHash;

        $passwordValid = strlen($password) <= 72
            && !str_contains($password, "\0")
            && password_verify($password, $hash);

        if (!$user || !$passwordValid) {
            return view('auth/login', [
                'errors' => [
                    'Invalid email or password.',
                ],
                'email' => $email,
            ]);
        }

        // Clear account-specific throttling after successful login.
        $throttler->remove($emailKey);

        // Generate a new session ID.
        $session->regenerate(true);

        // Store only the required authentication information.
        $now = time();
        $session->set([
            'user_id'         => (int) $user['id'],
            'login_at'        => $now,
            'last_activity'   => $now,
            'session_version' => (int) $user['session_version'],
        ]);

        return redirect()->to('/dashboard')
            ->withCookies()
            ->with('success', 'Login successful!');
    }


    public function store()
    {
        $userModel = new UserModel();

        $data = [];

        foreach ([
            'first_name',
            'last_name',
            'email',
            'dob',
            'gender',
            'address',
            'password',
            'confirm_password',
        ] as $field) {
            $value = $this->request->getPost($field);

            $data[$field] = is_string($value) ? $value : '';
        }

        foreach (['first_name', 'last_name', 'email', 'address'] as $field) {
            $data[$field] = trim($data[$field]);
        }

        $data['email'] = strtolower($data['email']);

        $rules = [
            'first_name' => 'required|min_length[2]|max_length[75]',
            'last_name'  => 'required|min_length[2]|max_length[75]',

            'email' => 'required|valid_email|max_length[191]|is_unique[users.email]',

            'dob' => 'required|valid_date[Y-m-d]',

            'gender' => 'required|in_list[male,female,other]',

            'address' => 'required|min_length[5]|max_length[500]',

            'password' => [
                'required',
                'min_length[8]',
                'regex_match[/^(?=.*[a-z])(?=.*[A-Z])(?=.*[0-9])(?=.*[^A-Za-z0-9]).+$/]',
            ],

            'confirm_password' => 'required|matches[password]',

            'profile_picture' => [
                'uploaded[profile_picture]',
                'is_image[profile_picture]',
                'mime_in[profile_picture,image/jpeg,image/png]',
                'ext_in[profile_picture,jpg,jpeg,png]',
                'max_size[profile_picture,2048]',
                'max_dims[profile_picture,4000,4000]',
            ],
        ];

        $messages = [
            'email' => [
                'is_unique' => 'This email is already registered.',
            ],
            'password' => [
                'regex_match' => 'Use uppercase, lowercase, number and special character.',
            ],
            'confirm_password' => [
                'matches' => 'Passwords do not match.',
            ],
        ];

        if (!$this->validateData($data, $rules, $messages)) {
            return $this->registrationError(
                $this->validator->getErrors(),
                $data
            );
        }

        $dob = new \DateTimeImmutable($data['dob']);
        $today = new \DateTimeImmutable('today');

        if ($dob > $today || $dob->diff($today)->y < 18) {
            return $this->registrationError(
                ['dob' => 'You must be at least 18 years old.'],
                $data
            );
        }

        if (str_contains($data['password'], "\0") || strlen($data['password']) > 72) {
            return $this->registrationError(
                ['password' => 'Password must be at most 72 bytes and contain no null bytes.'],
                $data
            );
        }

        $fullName = $data['first_name'] . ' ' . $data['last_name'];

        if (mb_strlen($fullName) > 150) {
            return $this->registrationError(
                ['name' => 'Full name must not exceed 150 characters.'],
                $data
            );
        }

        $file = $this->request->getFile('profile_picture');

        $fileName = bin2hex(random_bytes(16))
            . '.' . $file->guessExtension();

        $directory = WRITEPATH . 'uploads/profiles';

        $userData = [
            'name'            => $fullName,
            'first_name'      => $data['first_name'],
            'last_name'       => $data['last_name'],
            'email'           => $data['email'],
            'dob'             => $data['dob'],
            'gender'          => $data['gender'],
            'address'         => $data['address'],
            'profile_picture' => $fileName,
            'password_hash'   => password_hash(
                $data['password'],
                PASSWORD_BCRYPT
            ),
            'role'            => 'patient',
            'status'          => 'active',
        ];

        try {
            if (!$file->move($directory, $fileName)) {
                return $this->registrationError(
                    ['profile_picture' => 'Image upload failed.'],
                    $data
                );
            }

            if ($userModel->insert($userData) === false) {
                $this->removeUpload($directory, $fileName);

                return $this->registrationError(
                    $userModel->errors() ?: ['Registration failed.'],
                    $data
                );
            }
        } catch (DatabaseException $e) {
            $this->removeUpload($directory, $fileName);

            log_message('error', 'Registration database operation failed.');

            return $this->registrationError(
                ['Registration failed. Check your email and try again.'],
                $data
            );
        } catch (\Throwable $e) {
            $this->removeUpload($directory, $fileName);

            log_message('error', 'Registration upload operation failed.');

            return $this->registrationError(
                ['Unable to complete registration. Please try again.'],
                $data
            );
        }

        return redirect()->to('/login')
            ->withCookies()
            ->with('success', 'Registration successful! Please log in.');
    }

    public function checkEmail()
    {
        $email = $this->request->getPost('email');

        $email = is_string($email)
            ? strtolower(trim($email))
            : '';

        $valid = $this->validateData(['email' => $email], [
            'email' => 'required|valid_email|max_length[191]',
        ]);

        $available = $valid
            && (new UserModel())
                ->withDeleted()
                ->where('email', $email)
                ->countAllResults() === 0;

        return $this->response->setJSON([
            'available' => $available,
            'csrf'      => csrf_hash(),
        ]);
    }

    private function registrationError(array $errors, array $data)
    {
        unset($data['password'], $data['confirm_password']);

        return view('auth/register', [
            'errors' => $errors,
            'fields' => $data,
        ]);
    }

    private function removeUpload(string $directory, string $fileName): void
    {
        $path = $directory . DIRECTORY_SEPARATOR . $fileName;

        if (is_file($path)) {
            unlink($path);
        }
    }
}
