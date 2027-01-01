<?php

namespace App\Database\Seeds;

use App\Models\DoctorModel;
use App\Models\UserModel;
use CodeIgniter\Database\Seeder;
use RuntimeException;

class DoctorSeeder extends Seeder
{
    public function run()
    {
        if (!in_array(
            ENVIRONMENT,
            ['development', 'testing'],
            true
        )) {
            throw new RuntimeException(
                'DoctorSeeder is restricted to development and testing.'
            );
        }

        $userModel = new UserModel();

        $doctorModel = new DoctorModel();

        $user = $userModel->findActiveByEmail(
            'doctor@mediassist.test'
        );

        if (!$user || $user['role'] !== 'doctor') {
            throw new RuntimeException(
                'Active demo doctor account not found. Check UserSeeder.'
            );
        }

        $existingDoctor = $doctorModel->findByUserId(
            (int) $user['id']
        );

        if ($existingDoctor) {
            echo "Demo doctor profile already exists. Skipping.\n";

            return;
        }

        $doctorId = $doctorModel->insert([
            'user_id'          => (int) $user['id'],
            'specialization'   => 'General Medicine',
            'qualification'    => 'MBBS, MD',
            'experience_years' => 8,
            'consultation_fee' => '500.00',
            'currency'         => 'INR',
            'slot_duration'    => 30,
        ]);

        if ($doctorId === false) {
            throw new RuntimeException(
                'Unable to create demo doctor profile: '
                . implode(', ', $doctorModel->errors())
            );
        }

        echo "Demo doctor profile created successfully.\n";
    }
}