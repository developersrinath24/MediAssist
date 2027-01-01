<?php

namespace App\Database\Seeds;

use App\Models\UserModel;
use CodeIgniter\Database\Seeder;
use RuntimeException;

class UserSeeder extends Seeder
{
    public function run()
    {
        if (!in_array(ENVIRONMENT, ['development', 'testing'], true)) {
            throw new RuntimeException(
                'Demo users can only be created in development or testing.'
            );
        }

        $password = env('DEMO_USER_PASSWORD');

        if (
            !is_string($password) ||
            strlen($password) < 12 ||
            strlen($password) > 72
        ) {
            throw new RuntimeException(
                'Set a demo password between 12 and 72 bytes in backend/.env.'
            );
        }

        $userModel = new UserModel();

        $users = [
            [
                'first_name' => 'Demo',
                'last_name'  => 'Admin',
                'email'      => 'admin@mediassist.test',
                'role'       => 'admin',
            ],
            [
                'first_name' => 'Demo',
                'last_name'  => 'Doctor',
                'email'      => 'doctor@mediassist.test',
                'role'       => 'doctor',
            ],
            [
                'first_name' => 'Demo',
                'last_name'  => 'Staff',
                'email'      => 'staff@mediassist.test',
                'role'       => 'staff',
            ],
            [
                'first_name' => 'Demo',
                'last_name'  => 'Patient',
                'email'      => 'patient@mediassist.test',
                'role'       => 'patient',
            ],
        ];

        foreach ($users as $user) {

            $existingUser = $userModel
                ->withDeleted()
                ->where('email', $user['email'])
                ->first();

            if ($existingUser) {
                // Never promote, reactivate or reset an account on an email collision.
                if (
                    $existingUser['role'] !== $user['role']
                    || $existingUser['status'] !== 'active'
                    || $existingUser['deleted_at'] !== null
                    || !password_verify($password, $existingUser['password_hash'])
                ) {
                    throw new RuntimeException(
                        "Demo account conflict for {$user['email']}. "
                        . 'Check its role, status, deletion state and configured demo password. '
                        . 'The existing account was left unchanged.'
                    );
                }

                echo "Skipped existing user: {$user['email']}" . PHP_EOL;

                continue;
            }

            $data = [
                'name' => $user['first_name'] . ' ' . $user['last_name'],

                'first_name' => $user['first_name'],

                'last_name' => $user['last_name'],

                'email' => $user['email'],

                'password_hash' => password_hash(
                    $password,
                    PASSWORD_BCRYPT
                ),

                'role' => $user['role'],

                'status' => 'active',
            ];

            if ($userModel->insert($data) === false) {
                throw new RuntimeException(
                    implode(', ', $userModel->errors())
                );
            }

            echo "Created user: {$user['email']}" . PHP_EOL;
        }
    }
}
