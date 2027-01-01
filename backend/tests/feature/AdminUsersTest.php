<?php

use App\Models\UserModel;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\FeatureTestTrait;

final class AdminUsersTest extends CIUnitTestCase
{
    use DatabaseTestTrait;
    use FeatureTestTrait;

    protected $namespace = 'App';

    public function testGuestAjaxGetsUnauthorized(): void
    {
        $result = $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
            ->get('admin/users/data');
        $result->assertStatus(401);
        $result->assertJSONFragment(['success' => false]);
    }

    public function testPatientCannotReadUsers(): void
    {
        $this->db->table('users')->insert([
            'name' => 'Test Patient', 'email' => 'patient@example.test',
            'password_hash' => 'unused', 'role' => 'patient',
        ]);
        $result = $this->withSession([
            'user_id' => $this->db->insertID(), 'last_activity' => time(), 'session_version' => 1,
        ])->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])->get('admin/users/data');
        $result->assertStatus(403);
        $result->assertJSONFragment(['success' => false]);
    }

    public function testFilteredPagesAndDeletedRows(): void
    {
        for ($i = 1; $i <= 9; $i++) {
            $this->db->table('users')->insert([
                'name' => 'Demo ' . $i, 'email' => "demo$i@example.test",
                'password_hash' => 'unused',
                'role' => $i === 7 ? 'doctor' : 'patient',
                'status' => $i === 8 ? 'inactive' : 'active',
                'deleted_at' => $i === 9 ? date('Y-m-d H:i:s') : null,
            ]);
        }
        $model = new UserModel();
        $filters = [
            'search' => 'demo', 'role' => 'patient', 'status' => 'active',
            'per_page' => 5, 'page' => 2, 'sort_by' => 'name', 'sort_order' => 'asc',
        ];
        $page = $model->getPaginatedUsers($filters);
        self::assertSame(6, $page['pagination']['total']);
        self::assertSame(['Demo 6'], array_column($page['users'], 'name'));
        self::assertSame(['id', 'name', 'email', 'role', 'status', 'created_at', 'deleted_at'],
            array_keys($page['users'][0]));
        $deleted = $model->getPaginatedUsers(['deleted' => '1']);
        self::assertSame(['Demo 9'], array_column($deleted['users'], 'name'));
    }
}
