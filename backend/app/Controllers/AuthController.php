<?php

namespace App\Controllers;

use App\Models\UserModel;
use CodeIgniter\Database\Exceptions\DatabaseException;

class AuthController extends BaseController
{
    public function register()
    {
        return view('auth/register');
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

        return redirect()->to('/register')
            ->withCookies()
            ->with('success', 'Registration successful!');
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
