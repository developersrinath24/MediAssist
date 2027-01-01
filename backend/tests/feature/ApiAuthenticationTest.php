<?php

use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\FeatureTestTrait;
use PHPUnit\Framework\Attributes\DataProvider;

final class ApiAuthenticationTest extends CIUnitTestCase
{
    use DatabaseTestTrait;
    use FeatureTestTrait;

    protected $namespace = 'App';

    protected function setUp(): void
    {
        parent::setUp();
        $config = clone config('Jwt');
        $config->secret = bin2hex(random_bytes(64));
        \CodeIgniter\Config\Factories::injectMock('config', \Config\Jwt::class, $config);
        \Config\Services::resetSingle('jwtService');
    }

    public function testMalformedJwtReturnsUnauthorized(): void
    {
        $response = $this->withHeaders(['Authorization' => 'Bearer abc.def.ghi'])
            ->get('api/v1/auth/me');
        $response->assertStatus(401);
        $response->assertHeader('WWW-Authenticate', 'Bearer');
        $response->assertJSONFragment(['success' => false]);
    }

    public static function roles(): iterable
    {
        foreach (['admin', 'doctor', 'staff', 'patient'] as $role) {
            yield $role => [$role];
        }
    }

    private function account(string $role = 'patient'): array
    {
        $this->db->table('users')->insert([
            'name' => 'Demo', 'email' => "$role@example.test",
            'role' => $role, 'password_hash' => 'unused',
        ]);

        return (new \App\Models\UserModel())->find($this->db->insertID());
    }

    private function tokenRow(array $pair): array
    {
        return (new \App\Models\RefreshTokenModel())->findByTokenHash(
            hash('sha256', $pair['refresh_token'])
        );
    }

    private function rotate(array $pair, int $status): ?array
    {
        $response = $this->withHeaders([])->withBodyFormat('json')
            ->post('api/v1/auth/refresh', ['refresh_token' => $pair['refresh_token']]);
        $response->assertStatus($status);

        return json_decode($response->getJSON(), true, 16, JSON_THROW_ON_ERROR)['data']['tokens'] ?? null;
    }

    private function bearer(array $pair): self
    {
        return $this->withHeaders(['Authorization' => 'Bearer ' . $pair['access_token']]);
    }

    #[DataProvider('roles')]
    public function testRotationReplayAndLogoutAreScopedToOneDevice(string $role): void
    {
        $user = $this->account($role);
        $first = service('jwtService')->issueTokens($user);
        $other = service('jwtService')->issueTokens($user);
        $next = $this->rotate($first, 200);
        $oldRow = $this->tokenRow($first);
        $newRow = $this->tokenRow($next);
        $this->assertNotNull($oldRow['revoked_at']);
        $this->assertNull($newRow['revoked_at']);
        $this->assertSame($oldRow['family_id'], $newRow['family_id']);
        $this->assertSame($oldRow['expires_at'], $newRow['expires_at']);
        $this->assertNotSame($first['access_token'], $next['access_token']);
        $this->bearer($next)->get('api/v1/auth/me')->assertStatus(200);

        $this->rotate($first, 401);
        $this->assertNotNull($this->tokenRow($next)['revoked_at']);
        $this->bearer($next)->get('api/v1/auth/me')->assertStatus(401);
        $this->rotate($next, 401);

        $this->bearer($other)->get('api/v1/auth/me')->assertStatus(200);
        $this->bearer($other)->post('api/v1/auth/logout')->assertStatus(200);
        $this->bearer($other)->get('api/v1/auth/me')->assertStatus(401);
        $this->rotate($other, 401);
    }

    public function testExpiredRefreshCannotCreateAnotherSession(): void
    {
        $pair = service('jwtService')->issueTokens($this->account());
        $this->db->table('refresh_tokens')->where('id', $this->tokenRow($pair)['id'])
            ->update(['expires_at' => '2000-01-01 00:00:00']);
        $this->rotate($pair, 401);
        $this->bearer($pair)->get('api/v1/auth/me')->assertStatus(401);
        $this->assertSame(1, $this->db->table('refresh_tokens')->countAll());
    }

    public function testChangedSessionVersionBlocksRefresh(): void
    {
        $user = $this->account();
        $pair = service('jwtService')->issueTokens($user);
        $this->db->table('users')->where('id', $user['id'])
            ->update(['session_version' => $user['session_version'] + 1]);
        $this->rotate($pair, 401);
        $this->assertNotNull($this->tokenRow($pair)['revoked_at']);
    }

    public function testFailedReplacementRollsBackRevocation(): void
    {
        $pair = service('jwtService')->issueTokens($this->account());
        $table = $this->db->prefixTable('refresh_tokens');
        $this->db->query("CREATE TEMP TRIGGER reject_pair BEFORE INSERT ON $table
            BEGIN SELECT RAISE(ABORT, 'simulated failure'); END");
        try {
            $this->rotate($pair, 500);
        } finally {
            // Clear the intentional SQL failure on PHPUnit's shared SQLite connection.
            $this->db->resetTransStatus();
            $this->db->query('DROP TRIGGER reject_pair');
        }
        $this->assertNull($this->tokenRow($pair)['revoked_at']);
        $this->assertSame(1, $this->db->table('refresh_tokens')->countAll());
    }

    public function testUnknownRefreshAndUnauthenticatedLogoutFail(): void
    {
        $this->rotate(['refresh_token' => bin2hex(random_bytes(64))], 401);
        $this->withHeaders([])->post('api/v1/auth/logout')->assertStatus(401);
        $this->assertSame(0, $this->db->table('refresh_tokens')->countAll());
    }

    #[DataProvider('roles')]
    public function testLoginIdentityAndRevocation(string $role): void
    {
        $email = $role . '@example.test';
        $password = bin2hex(random_bytes(16));
        $this->db->table('users')->insert([
            'name' => 'Demo', 'email' => $email, 'role' => $role,
            'password_hash' => password_hash($password, PASSWORD_BCRYPT, ['cost' => 4]),
        ]);
        $id = (int) $this->db->insertID();
        $login = $this->withBodyFormat('json')
            ->post('api/v1/auth/login', compact('email', 'password'));
        $login->assertStatus(200);
        $tokens = json_decode($login->getJSON(), true, 16, JSON_THROW_ON_ERROR)['data']['tokens'];
        $hash = hash('sha256', $tokens['refresh_token']);
        $this->seeInDatabase('refresh_tokens', ['user_id' => $id, 'token_hash' => $hash]);

        $headers = ['Authorization' => 'Bearer ' . $tokens['access_token']];
        $me = $this->withHeaders($headers)->get('api/v1/auth/me');
        $me->assertStatus(200);
        $this->assertSame(
            ['id' => $id, 'name' => 'Demo', 'email' => $email, 'role' => $role],
            json_decode($me->getJSON(), true, 16, JSON_THROW_ON_ERROR)['data']['user']
        );

        $this->db->table('refresh_tokens')->where('token_hash', $hash)
            ->update(['revoked_at' => gmdate('Y-m-d H:i:s')]);
        $this->withHeaders($headers)->get('api/v1/auth/me')->assertStatus(401);
    }
}
