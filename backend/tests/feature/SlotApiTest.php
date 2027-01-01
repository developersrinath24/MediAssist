<?php

use App\Models\AvailabilitySlotModel;
use App\Models\DoctorModel;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\FeatureTestTrait;

final class SlotApiTest extends CIUnitTestCase
{
    use DatabaseTestTrait;
    use FeatureTestTrait;

    protected $namespace = 'App';
    private array $roleHeaders = [];
    private string $date;
    private int $doctor;

    protected function setUp(): void
    {
        parent::setUp();
        $config = clone config('Jwt');
        $config->secret = bin2hex(random_bytes(64));
        \CodeIgniter\Config\Factories::injectMock('config', \Config\Jwt::class, $config);
        \Config\Services::resetSingle('jwtService');
        $this->date = gmdate('Y-m-d', time() + 172800);

        foreach (['doctor', 'other', 'patient', 'staff', 'admin'] as $name) {
            $role = $name === 'other' ? 'doctor' : $name;
            $this->db->table('users')->insert([
                'name' => $name, 'email' => "$name@example.test", 'role' => $role,
                'password_hash' => 'unused', 'status' => 'active',
            ]);
            $user = (new \App\Models\UserModel())->find($this->db->insertID());
            if ($role === 'doctor') {
                $id = (new DoctorModel())->insert([
                    'user_id' => $user['id'], 'specialization' => 'General Medicine',
                    'experience_years' => 3, 'consultation_fee' => '500.00',
                    'currency' => 'INR', 'slot_duration' => 30,
                ]);
                if ($name === 'doctor') {
                    $this->doctor = (int) $id;
                }
            }
            $token = service('jwtService')->issueTokens($user)['access_token'];
            $this->roleHeaders[$name] = ['Authorization' => "Bearer $token"];
        }
    }

    private function publish(array $override = [], string $as = 'doctor')
    {
        return $this->withHeaders($this->roleHeaders[$as])->withBodyFormat('json')
            ->post('api/v1/doctor/slots', $override + [
                'date' => $this->date, 'start_time' => '10:00', 'end_time' => '12:00',
            ]);
    }

    public function testPublishAndBrowse(): void
    {
        $response = $this->publish();
        $response->assertStatus(201);
        $rows = json_decode($response->getJSON(), true)['data'];
        $this->assertCount(4, $rows);
        $this->assertSame($this->date . 'T04:30:00Z', $rows[0]['start_time']);
        $directory = $this->withHeaders($this->roleHeaders['patient'])->get('api/v1/doctors');
        $directory->assertStatus(200);
        $doctor = json_decode($directory->getJSON(), true)['data'][0];
        $this->assertSame($rows[0]['doctor_id'], $doctor['id']);
        $this->assertSame(30, $doctor['slot_duration']);
        $this->assertSame(3, $doctor['experience_years']);
        $this->withHeaders($this->roleHeaders['doctor'])->get("api/v1/doctor/slots?date=$this->date")->assertStatus(200);
        $list = $this->withHeaders($this->roleHeaders['patient'])
            ->get("api/v1/slots?doctor_id=$this->doctor&date=$this->date");
        $list->assertStatus(200);
        $this->assertCount(4, json_decode($list->getJSON(), true)['data']);
    }

    public function testOverlapRejectsWholeRangeButAllowsAdjacentOrOtherDoctor(): void
    {
        $this->publish()->assertStatus(201);
        $this->publish(['start_time' => '09:45', 'end_time' => '10:15'])->assertStatus(409);
        $this->assertSame(4, $this->db->table('availability_slots')->countAll());
        $this->publish(['start_time' => '12:00', 'end_time' => '12:30'])->assertStatus(201);
        $this->publish([], 'other')->assertStatus(201);
    }

    public function testRolesAndOwnership(): void
    {
        $this->get('api/v1/doctors')->assertStatus(401);
        foreach (['admin', 'staff', 'patient'] as $role) {
            $this->publish([], $role)->assertStatus(403);
        }
        $r = $this->publish();
        $id = json_decode($r->getJSON(), true)['data'][0]['id'];
        $path = "api/v1/doctor/slots/$id";
        $this->withHeaders($this->roleHeaders['other'])->patch("$path/block")->assertStatus(404);
        $this->withHeaders($this->roleHeaders['doctor'])->patch("$path/block")->assertStatus(200);
        $this->seeInDatabase('availability_slots', ['id' => $id, 'status' => 'blocked']);
        $this->withHeaders($this->roleHeaders['other'])->patch("$path/unblock")->assertStatus(404);
        $this->withHeaders($this->roleHeaders['doctor'])->patch("$path/block")->assertStatus(409);
        $this->publish()->assertStatus(409);
        $this->withHeaders($this->roleHeaders['doctor'])->patch("$path/unblock")->assertStatus(200);
        foreach (['held', 'booked'] as $status) {
            (new AvailabilitySlotModel())->update($id, ['status' => $status]);
            $this->withHeaders($this->roleHeaders['doctor'])->patch("$path/block")->assertStatus(409);
            $this->withHeaders($this->roleHeaders['doctor'])->patch("$path/unblock")->assertStatus(409);
        }
    }

    public function testEveryRouteRejectsGuestsAndWrongRoles(): void
    {
        $routes = [
            ['get', 'doctors', 'patient'],
            ['get', 'slots', 'patient'],
            ['get', 'doctor/slots', 'doctor'],
            ['post', 'doctor/slots', 'doctor'],
            ['patch', 'doctor/slots/1/block', 'doctor'],
            ['patch', 'doctor/slots/1/unblock', 'doctor'],
        ];
        foreach ($routes as [$method, $path, $allowed]) {
            $url = "api/v1/$path";
            $this->withHeaders([])->$method($url)->assertStatus(401);
            foreach (['admin', 'staff', 'doctor', 'patient'] as $role) {
                if ($role !== $allowed) {
                    $this->withHeaders($this->roleHeaders[$role])->$method($url)->assertStatus(403);
                }
            }
        }
    }

    public function testMidnightUsesLocalCalendarDayAndRespectsBlocking(): void
    {
        $response = $this->publish(['start_time' => '00:00', 'end_time' => '00:30']);
        $response->assertStatus(201);
        $slot = json_decode($response->getJSON(), true)['data'][0];
        $previous = gmdate('Y-m-d', strtotime("$this->date UTC") - 86400);
        $this->assertSame($previous . 'T18:30:00Z', $slot['start_time']);
        $search = function (string $date) {
            $result = $this->withHeaders($this->roleHeaders['patient'])
                ->get("api/v1/slots?date=$date&doctor_id=$this->doctor");
            $result->assertStatus(200);

            return array_column(json_decode($result->getJSON(), true)['data'], 'id');
        };
        $this->assertSame([], $search($previous));
        $this->assertSame([$slot['id']], $search($this->date));
        $path = 'api/v1/doctor/slots/' . $slot['id'];
        $this->withHeaders($this->roleHeaders['doctor'])->patch("$path/block")->assertStatus(200);
        $this->assertSame([], $search($this->date));
        $this->withHeaders($this->roleHeaders['doctor'])->patch("$path/unblock")->assertStatus(200);
        $this->assertSame([$slot['id']], $search($this->date));
    }

    public function testFailureDuringPublicationRollsBackEarlierSlots(): void
    {
        $table = $this->db->prefixTable('availability_slots');
        $this->db->query("CREATE TEMP TRIGGER reject_second_slot BEFORE INSERT ON $table
            WHEN (SELECT COUNT(*) FROM $table) = 1
            BEGIN SELECT RAISE(ABORT, 'simulated failure'); END");
        try {
            $this->publish()->assertStatus(500);
        } finally {
            $this->db->resetTransStatus();
            $this->db->query('DROP TRIGGER reject_second_slot');
        }
        $this->assertSame(0, $this->db->table('availability_slots')->countAll());
    }

    public function testInvalidRangesAndInjectedOwner(): void
    {
        foreach ([
            ['date' => '2000-01-01'], ['date' => '2030-02-30'], ['start_time' => '9:00'],
            ['end_time' => '09:30'], ['end_time' => '10:45'], ['doctor_id' => 3],
        ] as $input) {
            $this->publish($input)->assertStatus(422);
        }
        $this->assertSame(0, $this->db->table('availability_slots')->countAll());
    }
}
