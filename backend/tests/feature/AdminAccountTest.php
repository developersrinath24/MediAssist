<?php

use App\Models\UserModel;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\FeatureTestTrait;
use PHPUnit\Framework\Attributes\DataProvider;

final class AdminAccountTest extends CIUnitTestCase
{
    use DatabaseTestTrait;
    use FeatureTestTrait;

    protected $namespace = 'App';

    private int $admin;
    private int $patient;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['admin', 'patient'] as $role) {
            $this->db->table('users')->insert([
                'name' => "Demo $role", 'email' => "$role@example.test",
                'role' => $role, 'password_hash' => 'unchanged',
                'reset_token_hash' => hash('sha256', $role),
                'reset_token_expires_at' => '2030-01-01 00:00:00',
            ]);
            $this->{$role} = (int) $this->db->insertID();
        }
    }

    private function loginAs(int $id): self
    {
        return $this->withSession([
            'user_id' => $id, 'last_activity' => time(), 'session_version' => 1,
        ]);
    }

    private function change(int $id, string $action, int $version, array $fields = [])
    {
        return $this->loginAs($this->admin)->post("admin/users/$id/$action", [
            csrf_token() => csrf_hash(),
            'session_version' => (string) $version,
        ] + $fields);
    }

    public static function protectedPaths(): iterable
    {
        foreach (['', '/edit', '/picture', '/export/excel', '/export/pdf'] as $path) {
            yield "deny $path" => [$path];
        }
    }

    #[DataProvider('protectedPaths')]
    public function testPatientCannotAccessAdminResources(string $suffix): void
    {
        $base = str_starts_with($suffix, '/export') ? 'admin/users' : "admin/users/$this->patient";
        $this->loginAs($this->patient)->get($base . $suffix)->assertStatus(403);
    }

    public function testAdminCannotDisableOrDeleteSelf(): void
    {
        foreach (['status', 'delete', 'update'] as $action) {
            $this->change($this->admin, $action, 1, [
                'status' => 'inactive', 'role' => 'staff', 'first_name' => 'Demo',
                'last_name' => 'Staff', 'email' => 'changed@example.test',
            ])->assertRedirect();
        }
        $admin = (new UserModel())->find($this->admin);
        self::assertSame('active', $admin['status']);
        self::assertSame('admin', $admin['role']);
        self::assertSame(1, (int) $admin['session_version']);
    }

    public function testEditValidatesEmailAndRevokesCredentials(): void
    {
        $fields = [
            'first_name' => 'Edited', 'last_name' => 'User', 'role' => 'doctor',
            'password_hash' => 'ignored', 'status' => 'inactive',
        ];
        $this->change($this->patient, 'update', 1, $fields + ['email' => 'admin@example.test'])
            ->assertSee('Email is already registered.');
        $this->change($this->patient, 'update', 1, $fields + ['email' => 'patient@example.test'])
            ->assertRedirect();
        $user = (new UserModel())->find($this->patient);
        self::assertSame('Edited User', $user['name']);
        self::assertSame('doctor', $user['role']);
        self::assertSame('active', $user['status']);
        self::assertSame('unchanged', $user['password_hash']);
        self::assertNull($user['reset_token_hash']);
        self::assertNull($user['reset_token_expires_at']);
        self::assertSame(2, (int) $user['session_version']);
    }

    public function testDeleteRestoreAndStaleSubmission(): void
    {
        $model = new UserModel();
        $this->change($this->patient, 'delete', 1)->assertRedirect();
        self::assertNull($model->find($this->patient));
        $this->change($this->patient, 'restore', 2)->assertRedirect();
        self::assertSame('inactive', $model->find($this->patient)['status']);
        $this->change($this->patient, 'status', 1, ['status' => 'active'])->assertRedirect();
        self::assertSame('inactive', $model->find($this->patient)['status']);
        $this->change($this->patient, 'status', 3, ['status' => 'active'])->assertRedirect();
        self::assertSame('active', $model->find($this->patient)['status']);
    }
}
