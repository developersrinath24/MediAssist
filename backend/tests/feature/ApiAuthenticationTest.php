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
