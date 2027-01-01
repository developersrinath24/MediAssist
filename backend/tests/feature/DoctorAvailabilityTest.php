<?php

use App\Database\Seeds\DoctorSeeder;
use App\Models\AvailabilitySlotModel;
use App\Models\DoctorModel;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\FeatureTestTrait;

final class DoctorAvailabilityTest extends CIUnitTestCase
{
    use DatabaseTestTrait;
    use FeatureTestTrait;

    protected $namespace = 'App';
    private int $userId;
    private int $doctorId;
    private string $day;

    protected function setUp(): void
    {
        parent::setUp();
        $this->db->table('users')->insert([
            'name' => 'Demo Doctor', 'email' => 'doctor@mediassist.test',
            'password_hash' => 'unused', 'role' => 'doctor', 'status' => 'active',
        ]);
        $this->userId = (int) $this->db->insertID();
        $this->seedDoctor();
        $this->doctorId = (int) (new DoctorModel())->findByUserId($this->userId)['id'];
        $this->day = gmdate('Y-m-d', time() + 86400);
    }

    private function seedDoctor(): void
    {
        ob_start();
        try {
            $this->seed(DoctorSeeder::class);
        } finally {
            ob_end_clean();
        }
    }

    private function signedIn(int $id): self
    {
        return $this->withSession(['user_id' => $id, 'last_activity' => time(), 'session_version' => 1]);
    }

    public function testWebPublicationAndPatientVisibility(): void
    {
        $this->db->table('users')->insert([
            'name' => 'Patient', 'email' => 'visit@example.test', 'password_hash' => 'unused',
            'role' => 'patient', 'status' => 'active',
        ]);
        $patient = (int) $this->db->insertID();
        $path = 'doctor/availability';
        $browse = "patient/doctors?date=$this->day";
        $this->signedIn($this->userId)->get("$path?date=$this->day")->assertSee('Publish slots');
        $this->signedIn($this->userId)->post($path, [
            csrf_token() => csrf_hash(), 'date' => $this->day, 'start_time' => '10:00', 'end_time' => '10:30',
        ])->assertRedirect();
        $slot = (new AvailabilitySlotModel())->first();
        $this->assertSame("$this->day 04:30:00", $slot['start_time']);
        $this->signedIn($patient)->get($browse)->assertSee('10:00 AM');
        foreach (['block', 'unblock'] as $action) {
            $this->signedIn($this->userId)->post("$path/{$slot['id']}/$action", [
                csrf_token() => csrf_hash(), 'date' => $this->day,
            ])->assertRedirect();
            $result = $this->signedIn($patient)->get($browse);
            if ($action === 'block') {
                $result->assertDontSee('10:00 AM');
            } else {
                $result->assertSee('10:00 AM');
            }
        }
    }

    public function testWebScheduleIsDoctorOnlyEvenOnSharedDashboard(): void
    {
        $this->get('doctor/availability')->assertRedirect();
        $this->signedIn($this->userId)->get('patient/doctors')->assertStatus(403);
        foreach (['staff', 'admin', 'patient'] as $role) {
            $this->db->table('users')->where('id', $this->userId)->update(['role' => $role]);
            $this->signedIn($this->userId)->get('doctor/availability')->assertStatus(403);
            $this->signedIn($this->userId)->post('doctor/availability', [
                csrf_token() => csrf_hash(), 'date' => $this->day, 'start_time' => '10:00', 'end_time' => '11:00',
            ])->assertStatus(403);
        }
        $this->assertSame(0, $this->db->table('availability_slots')->countAll());
    }

    public function testOverlapPreservesOnlyTheTimesForCorrection(): void
    {
        $form = ['date' => $this->day, 'start_time' => '10:00', 'end_time' => '10:30'];
        foreach ([1, 2] as $attempt) {
            $response = $this->signedIn($this->userId)->post('doctor/availability', [
                csrf_token() => csrf_hash(),
            ] + $form);
            $response->assertRedirect();
        }
        $response->assertSessionHas('scheduleTimes', ['start_time' => '10:00', 'end_time' => '10:30']);
        $this->assertSame(1, $this->db->table('availability_slots')->countAll());
    }

    private function slot(): array
    {
        return [
            'doctor_id' => $this->doctorId,
            'start_time' => "$this->day 10:00:00",
            'end_time' => "$this->day 10:30:00",
            'status' => 'available',
        ];
    }

    public function testSeederPreservesExistingProfileAndBothLookupsAgree(): void
    {
        $model = new DoctorModel();
        $profile = $model->findActiveDoctor($this->doctorId);
        $this->assertSame('General Medicine', $profile['specialization']);
        $this->assertSame($profile, $model->findActiveDoctorByUserId($this->userId));
        $this->assertTrue($model->update($this->doctorId, ['consultation_fee' => '725.50']));
        $this->seedDoctor();
        $this->assertSame(1, $model->countAllResults());
        $this->assertSame(725.5, (float) $model->find($this->doctorId)['consultation_fee']);
    }

    public function testFeeCannotRoundToZeroOrLosePrecision(): void
    {
        $model = new DoctorModel();
        foreach (['0.001', '500.129', '0', '-10'] as $fee) {
            $this->assertFalse($model->update($this->doctorId, ['consultation_fee' => $fee]));
        }
    }

    public function testSlotRequiresOrderedTimesAndAllowsStatusChanges(): void
    {
        $model = new AvailabilitySlotModel();
        $slot = $this->slot();
        foreach (['09:59:00', '10:00:00'] as $end) {
            $this->assertFalse($model->insert(['end_time' => "$this->day $end"] + $slot));
        }
        $id = $model->insert($slot);
        $this->assertFalse($model->update($id, ['start_time' => "$this->day 11:00:00"]));
        $this->assertTrue($model->update($id, ['status' => 'blocked']));
    }

    public function testOwnershipAndOverlapBoundaries(): void
    {
        $model = new AvailabilitySlotModel();
        $id = $model->insert($this->slot());
        $this->assertNull($model->findDoctorSlot($id, $this->doctorId + 1));
        $this->assertNotNull($model->findDoctorSlot($id, $this->doctorId));
        $this->assertTrue($model->hasOverlap($this->doctorId, "$this->day 10:15:00", "$this->day 10:45:00"));
        $this->assertFalse($model->hasOverlap($this->doctorId, "$this->day 10:30:00", "$this->day 11:00:00"));
        $this->assertFalse($model->hasOverlap($this->doctorId, "$this->day 09:30:00", "$this->day 10:00:00"));
    }

    public function testPatientSearchRequiresAvailableSlotAndActiveDoctor(): void
    {
        $model = new AvailabilitySlotModel();
        $id = $model->insert($this->slot());
        $search = fn () => $model->getAvailableSlots("$this->day 00:00:00", "$this->day 23:59:59");
        $this->assertSame('Demo Doctor', $search()[0]['doctor_name']);
        foreach (['held', 'booked', 'blocked'] as $status) {
            $model->update($id, ['status' => $status]);
            $this->assertSame([], $search());
        }
        $model->update($id, ['status' => 'available']);
        foreach (['status' => 'inactive', 'role' => 'staff', 'deleted_at' => gmdate('Y-m-d H:i:s')] as $key => $value) {
            $this->db->table('users')->where('id', $this->userId)->update(
                [$key => $value] + ['status' => 'active', 'role' => 'doctor', 'deleted_at' => null]
            );
            $this->assertNull((new DoctorModel())->findActiveDoctor($this->doctorId));
            $this->assertSame([], $search());
        }
    }
}
