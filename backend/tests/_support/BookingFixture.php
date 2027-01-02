<?php

namespace Tests\Support;

use App\Models\AvailabilitySlotModel;
use App\Models\DoctorModel;
use App\Models\UserModel;
use App\Services\BookingService;
use CodeIgniter\I18n\Time;

trait BookingFixture
{
    protected array $accounts = [];
    protected int $slot;
    protected BookingService $bookings;

    protected function setUp(): void
    {
        $this->namespace = 'App';
        parent::setUp();
        $config = clone config('Jwt');
        $config->secret = bin2hex(random_bytes(64));
        \CodeIgniter\Config\Factories::injectMock('config', \Config\Jwt::class, $config);
        \Config\Services::resetSingle('jwtService');
        foreach (['doctor', 'patient', 'second', 'other', 'staff', 'admin'] as $name) {
            $role = ['second' => 'patient', 'other' => 'doctor'][$name] ?? $name;
            $this->db->table('users')->insert([
                'name' => $name, 'email' => "$name@example.test",
                'password_hash' => 'unused', 'role' => $role, 'status' => 'active',
            ]);
            $this->accounts[$name] = (new UserModel())->find($this->db->insertID());
        }
        $doctor = (new DoctorModel())->insert([
            'user_id' => $this->accounts['doctor']['id'], 'specialization' => 'General',
            'experience_years' => 2, 'consultation_fee' => '765.25', 'currency' => 'INR', 'slot_duration' => 30,
        ]);
        $this->slot = (new AvailabilitySlotModel())->insert([
            'doctor_id' => $doctor, 'status' => 'available',
            'start_time' => gmdate('Y-m-d H:i:s', time() + 86400),
            'end_time' => gmdate('Y-m-d H:i:s', time() + 88200),
        ]);
        $this->bookings = new BookingService();
        service('throttler')->remove('reserve_' . $this->accounts['patient']['id']);
    }

    protected function tearDown(): void
    {
        Time::setTestNow();
        parent::tearDown();
    }

    protected function api(string $name): self
    {
        $token = service('jwtService')->issueTokens($this->accounts[$name])['access_token'];

        return $this->withHeaders(['Authorization' => "Bearer $token"])->withBodyFormat('json');
    }

    protected function hold(string $name = 'patient'): array
    {
        return $this->bookings->reserve($this->accounts[$name]['id'], $this->slot);
    }
}
