<?php

use App\Models\AvailabilitySlotModel;
use App\Models\DoctorModel;
use App\Models\UserModel;
use App\Services\BookingService;
use CodeIgniter\I18n\Time;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\FeatureTestTrait;

final class BookingTest extends CIUnitTestCase
{
    use DatabaseTestTrait;
    use FeatureTestTrait;

    protected $namespace = 'App';
    private array $accounts = [];
    private int $slot;
    private BookingService $bookings;

    protected function setUp(): void
    {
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

    private function api(string $name): self
    {
        $token = service('jwtService')->issueTokens($this->accounts[$name])['access_token'];

        return $this->withHeaders(['Authorization' => "Bearer $token"])->withBodyFormat('json');
    }

    private function hold(string $name = 'patient'): array
    {
        return $this->bookings->reserve($this->accounts[$name]['id'], $this->slot);
    }

    public function testExactExpiryAndRebookingPreserveHistory(): void
    {
        $booking = $this->hold();
        $deadline = strtotime($booking['hold_expires_at']);
        $this->assertSame(600, $deadline - strtotime($booking['created_at']));
        Time::setTestNow(gmdate('Y-m-d H:i:s', $deadline - 1), 'UTC');
        $this->assertSame(0, $this->bookings->expireDue());
        $this->seeInDatabase('availability_slots', ['id' => $this->slot, 'status' => 'held']);
        Time::setTestNow(gmdate('Y-m-d H:i:s', $deadline), 'UTC');
        $this->assertSame(1, $this->bookings->expireDue());
        $this->assertSame(0, $this->bookings->expireDue());
        $this->seeInDatabase('availability_slots', ['id' => $this->slot, 'status' => 'available']);
        $this->assertNotSame($booking['reference'], $this->hold('second')['reference']);
        $this->seeInDatabase('consultations', ['reference' => $booking['reference'], 'status' => 'EXPIRED', 'active' => null]);
        $this->assertSame(0, $this->bookings->expireDue());
    }

    public function testExpiredHoldReclaimedBeforeNextSchedulerTick(): void
    {
        $old = $this->hold();
        $slots = new AvailabilitySlotModel();
        $this->assertNull($slots->bookable()->find($this->slot));
        Time::setTestNow($old['hold_expires_at']);
        $this->assertNotNull($slots->bookable()->find($this->slot));
        $new = $this->hold('second');
        $this->assertNull($slots->bookable()->find($this->slot));
        $this->assertSame('PENDING_PAYMENT', $new['status']);
        $this->assertSame(1, $this->db->table('consultations')->where('active', 1)->countAllResults());
        $this->seeInDatabase('consultations', ['reference' => $old['reference'], 'status' => 'EXPIRED']);
    }

    public function testApiAccessAndOwnership(): void
    {
        $url = 'api/v1/bookings';
        $input = ['slot_id' => $this->slot];
        $this->withBodyFormat('json')->post($url, $input)->assertStatus(401);
        foreach (['admin', 'staff', 'doctor'] as $name) {
            $this->api($name)->post($url, $input)->assertStatus(403);
        }
        $created = $this->api('patient')->post($url, $input);
        $created->assertStatus(201);
        $row = json_decode($created->getJSON(), true)['data'];
        $this->assertSame('765.25', $row['fee']);
        $this->assertSame('PENDING_PAYMENT', $row['status']);
        $this->api('second')->post($url, $input)->assertStatus(409);
        $detail = $url . '/' . $row['reference'];
        foreach (['patient', 'doctor'] as $name) {
            $this->api($name)->get($detail)->assertStatus(200);
            $list = $this->api($name)->get($url);
            $list->assertStatus(200);
            $this->assertSame($row['reference'], json_decode($list->getJSON(), true)['data']['bookings'][0]['reference']);
        }
        foreach (['second', 'other'] as $name) {
            $this->api($name)->get($detail)->assertStatus(404);
            $list = $this->api($name)->get($url);
            $list->assertStatus(200);
            $this->assertSame([], json_decode($list->getJSON(), true)['data']['bookings']);
        }
        $this->api('staff')->get($url)->assertStatus(403);
        $this->api('admin')->get($detail)->assertStatus(403);
    }

    public function testInputAndRateLimit(): void
    {
        $url = 'api/v1/bookings';
        foreach (['fee', 'patient_id', 'status', 'hold_expires_at'] as $field) {
            $this->api('patient')->post($url, ['slot_id' => $this->slot, $field => 1])->assertStatus(422);
        }
        foreach ([null, [], true, -1, 1.5, '1x'] as $value) {
            $this->api('patient')->post($url, ['slot_id' => $value])->assertStatus(422);
        }
        $this->api('patient')->post($url, ['slot_id' => $this->slot])->assertStatus(429);
        $this->assertSame(0, $this->db->table('consultations')->countAll());
    }

    public function testBlockedBookedAndImminentSlotsAreRejected(): void
    {
        $model = new AvailabilitySlotModel();
        foreach (['blocked', 'booked', 'held'] as $status) {
            $model->update($this->slot, ['status' => $status]);
            $this->api('patient')->post('api/v1/bookings', ['slot_id' => $this->slot])->assertStatus(409);
        }
        $model->update($this->slot, ['status' => 'available', 'start_time' => gmdate('Y-m-d H:i:s', time()+300),
            'end_time' => gmdate('Y-m-d H:i:s', time()+2100)]);
        $this->api('patient')->post('api/v1/bookings', ['slot_id' => $this->slot])->assertStatus(409);
    }

    public function testInactiveDoctorCannotReceiveNewBookings(): void
    {
        $this->db->table('users')->where('id', $this->accounts['doctor']['id'])->update(['status' => 'inactive']);
        $this->api('patient')->post('api/v1/bookings', ['slot_id' => $this->slot])->assertStatus(404);
        $this->assertSame(0, $this->db->table('consultations')->countAll());
        $this->seeInDatabase('availability_slots', ['id' => $this->slot, 'status' => 'available']);
    }

    public function testExpirySkipsConfirmedConsultations(): void
    {
        $hold = $this->hold();
        $this->db->table('consultations')->where('reference', $hold['reference'])->update(['status' => 'CONFIRMED']);
        (new AvailabilitySlotModel())->update($this->slot, ['status' => 'booked']);
        Time::setTestNow($hold['hold_expires_at']);
        $this->assertSame(0, $this->bookings->expireDue());
        $this->seeInDatabase('availability_slots', ['id' => $this->slot, 'status' => 'booked']);
        $this->seeInDatabase('consultations', ['reference' => $hold['reference'], 'status' => 'CONFIRMED', 'active' => 1]);
    }

    public function testInsertFailureDoesNotLeaveHeldSlot(): void
    {
        $table = $this->db->prefixTable('consultations');
        $this->db->query("CREATE TEMP TRIGGER fail_booking BEFORE INSERT ON $table
            BEGIN SELECT RAISE(ABORT, 'simulated failure'); END");
        try {
            $this->api('patient')->post('api/v1/bookings', ['slot_id' => $this->slot])->assertStatus(500);
        } finally {
            $this->db->resetTransStatus();
            $this->db->query('DROP TRIGGER fail_booking');
        }
        $this->seeInDatabase('availability_slots', ['id' => $this->slot, 'status' => 'available']);
    }

    public function testWebReservationAndHistory(): void
    {
        $as = fn ($role) => $this->withSession(['user_id' => $this->accounts[$role]['id'],
            'last_activity' => time(), 'session_version' => 1]);
        $as('patient')->post('patient/appointments', [
            csrf_token() => csrf_hash(), 'slot_id' => $this->slot,
        ])->assertRedirect();
        $as('patient')->get('patient/appointments')->assertSee('Pending payment');
        $as('doctor')->get('doctor/appointments')->assertSee('Pending payment');
        $as('second')->get('patient/appointments')->assertDontSee('Pending payment');
        $as('staff')->get('doctor/appointments')->assertStatus(403);
    }
}
