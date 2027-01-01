<?php

use App\Models\PasswordResetModel;
use App\Models\UserModel;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\FeatureTestTrait;
use PHPUnit\Framework\Attributes\DataProvider;

final class AuthenticationTest extends CIUnitTestCase
{
    use DatabaseTestTrait;
    use FeatureTestTrait;

    protected $namespace = 'App';

    private function createUser(string $role = 'patient'): int
    {
        $id = (new UserModel())->insert([
            'name' => 'Test User',
            'email' => 'test@example.test',
            'password_hash' => password_hash(bin2hex(random_bytes(16)), PASSWORD_BCRYPT, ['cost' => 4]),
            'role' => $role,
            'status' => 'active',
        ]);
        self::assertNotFalse($id);
        return (int) $id;
    }

    public static function permissions(): iterable
    {
        foreach (['admin', 'doctor', 'staff', 'patient'] as $role) {
            foreach (['admin', 'doctor', 'patient'] as $path) {
                $allowed = ($role === 'staff' ? 'doctor' : $role) === $path;
                yield "$role on $path" => [$role, $path, $allowed ? 200 : 403];
            }
        }
    }

    #[DataProvider('permissions')]
    public function testDashboardPermissions(string $role, string $path, int $status): void
    {
        $this->withSession([
            'user_id' => $this->createUser($role),
            'user_role' => 'admin', // The current database role must take precedence.
            'session_version' => 1,
            'last_activity' => time(),
        ])->get($path)->assertStatus($status);
    }

    public function testGuestMustLogIn(): void
    {
        $this->get('admin')->assertRedirectTo(site_url('login'));
    }

    public function testIdleSessionMustLogInAgain(): void
    {
        $this->withSession([
            'user_id' => $this->createUser(),
            'session_version' => 1,
            'last_activity' => time() - config('Session')->expiration - 1,
        ])->get('patient')->assertRedirectTo(site_url('login'));
    }

    public function testInactiveUserLosesAccess(): void
    {
        $id = $this->createUser();
        $users = new UserModel();
        $users->update($id, ['status' => 'inactive']);
        self::assertNull($users->findActiveByEmail('test@example.test'));
        $this->withSession([
            'user_id' => $id, 'last_activity' => time(), 'session_version' => 1,
        ])->get('patient')->assertRedirectTo(site_url('login'));
    }

    public function testDeletedAccountCannotLogInOrResetPassword(): void
    {
        $id = $this->createUser();
        $model = new PasswordResetModel();
        $token = hash('sha256', random_bytes(32));
        self::assertTrue($model->storeToken($id, $token));
        $users = new UserModel();
        $users->delete($id);
        self::assertNull($users->findActiveByEmail('test@example.test'));
        self::assertFalse($model->resetPassword($token, 'unused'));
    }

    public function testPasswordResetRevokesSessionsAndConsumesOnlyNewestToken(): void
    {
        $id = $this->createUser();
        $model = new PasswordResetModel();
        $old = hash('sha256', random_bytes(32));
        $new = hash('sha256', random_bytes(32));
        $hash = password_hash(bin2hex(random_bytes(16)), PASSWORD_BCRYPT, ['cost' => 4]);
        self::assertTrue($model->storeToken($id, $old));
        self::assertTrue($model->storeToken($id, $new));
        $model->clearToken($id, $old);
        self::assertFalse($model->resetPassword($old, $hash));
        self::assertTrue($model->resetPassword($new, $hash));
        self::assertFalse($model->resetPassword($new, $hash));
        $user = $model->find($id);
        self::assertSame($hash, $user['password_hash']);
        self::assertNull($user['reset_token_hash']);
        self::assertNull($user['reset_token_expires_at']);
        self::assertSame(2, (int) $user['session_version']);
        $this->withSession([
            'user_id' => $id, 'last_activity' => time(), 'session_version' => 1,
        ])->get('patient')->assertRedirectTo(site_url('login'));
    }

    public function testExpiredTokenCannotChangePassword(): void
    {
        $id = $this->createUser();
        $model = new PasswordResetModel();
        $token = hash('sha256', random_bytes(32));
        $model->update($id, [
            'reset_token_hash' => $token,
            'reset_token_expires_at' => gmdate('Y-m-d H:i:s', time() - 60),
        ]);
        self::assertFalse($model->resetPassword($token, 'unused'));
        self::assertSame(1, (int) $model->find($id)['session_version']);
    }
}
