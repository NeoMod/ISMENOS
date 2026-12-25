<?php

use App\Services\NfcService;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\FeatureTestTrait;

/**
 * @internal
 */
final class AuthBoundaryTest extends CIUnitTestCase
{
    use FeatureTestTrait;
    use DatabaseTestTrait;

    protected $namespace = 'App';
    protected $basePath = APPPATH . 'Database';
    protected $seed = '';

    protected function setUp(): void
    {
        parent::setUp();
        putenv('ISMENOS_ADMIN_USERNAME=admin');
        putenv('ISMENOS_ADMIN_PASSWORD=secret-pass');
        putenv('ISMENOS_ADMIN_PASSWORD_HASH');
    }

    protected function tearDown(): void
    {
        putenv('ISMENOS_ADMIN_USERNAME');
        putenv('ISMENOS_ADMIN_PASSWORD');
        putenv('ISMENOS_ADMIN_PASSWORD_HASH');
        putenv('APP_BASE_URL');
        putenv('APP_PROXY_IPS');
        putenv('app.forceGlobalSecureRequests');
        putenv('app.indexPage');
        service('superglobals')->unsetServer('REMOTE_ADDR');
        parent::tearDown();
    }

    public function testAppRequiresLogin(): void
    {
        $result = $this->call('GET', 'app');

        $result->assertRedirectTo('/login');
        $this->assertStringNotContainsString('/index.php/', (string) $result->getRedirectUrl());
    }

    public function testApiMeRequiresLogin(): void
    {
        $result = $this->call('GET', 'api/me');

        $result->assertStatus(401);
        $result->assertJSONFragment([
            'ok' => false,
            'error' => [
                'code' => 'unauthenticated',
            ],
        ]);
    }

    public function testLoginSucceedsWithValidAdminCredentials(): void
    {
        $result = $this
            ->withHeaders($this->csrfHeaders())
            ->call('POST', 'login', [
                'login_name' => 'admin',
                'password' => 'secret-pass',
            ]);

        $result->assertRedirectTo('/app');
        $this->assertSame(1, session('ismenos_auth_user_id'));
        $this->assertTrue(session('ismenos_auth_is_admin'));
        $this->seeInDatabase('users', [
            'id' => 1,
            'login_name' => 'admin',
            'is_admin' => 1,
        ]);
    }

    public function testLogoutBlocksAccessAgain(): void
    {
        $logout = $this
            ->withSession($this->authSession())
            ->call('GET', 'logout');

        $logout->assertRedirectTo('/login');
        $this->assertNull(session('ismenos_auth_user_id'));

        $api = $this
            ->withSession([
                'ismenos_auth_user_id' => null,
                'ismenos_auth_is_admin' => false,
            ])
            ->call('GET', 'api/me');
        $api->assertStatus(401);
    }

    public function testProtectedApiReturns401JsonWhenUnauthenticated(): void
    {
        $result = $this
            ->withHeaders($this->csrfHeaders())
            ->withBody(json_encode(['volume_ml' => 250]), 'application/json')
            ->call('POST', 'api/intake');

        $result->assertStatus(401);
        $result->assertJSONFragment([
            'ok' => false,
            'error' => [
                'code' => 'unauthenticated',
            ],
        ]);
    }

    public function testExportRequiresLogin(): void
    {
        $result = $this->call('GET', 'api/export.json');

        $result->assertStatus(401);
    }

    public function testLoginFormRecognizesForwardedHttpsWithoutIndexPhpUrls(): void
    {
        putenv('APP_BASE_URL=https://water.example.test');
        putenv('APP_PROXY_IPS=127.0.0.1');
        putenv('app.forceGlobalSecureRequests=false');
        putenv('app.indexPage=');

        service('superglobals')->setServer('REMOTE_ADDR', '127.0.0.1');

        $result = $this
            ->withHeaders([
                'Host' => 'water.example.test',
                'X-Forwarded-Proto' => 'https',
            ])
            ->call('GET', 'login');

        $result->assertStatus(200);
        $result->assertCookie('ismenos_csrf_cookie');
        $this->assertTrue(service('request')->isSecure());
        $body = (string) $result->response()->getBody();
        $this->assertStringContainsString('action="/login"', $body);
        $this->assertStringNotContainsString('/index.php/', $body);

    }

    public function testPublicNfcRouteStillWorksWithoutLoginAndDoesNotExposeProtectedUndoApi(): void
    {
        $tag = (new NfcService())->create(1, [
            'label' => 'Desk glass',
            'mode' => 'confirmation_page',
            'action_type' => 'log_intake',
            'volume_ml' => 250,
            'drink_type_id' => 1,
        ]);

        $scan = $this->call('GET', 's/' . (string) ($tag['token'] ?? 'missing'));
        $scan->assertRedirect();
        $result = $this->call('GET', ltrim((string) parse_url((string) $scan->getRedirectUrl(), PHP_URL_PATH), '/'));

        $result->assertStatus(200);
        $body = (string) $result->response()->getBody();
        $this->assertStringContainsString('Logged', $body);
        $this->assertStringNotContainsString('/api/intake/', $body);
        $this->assertStringNotContainsString('Undo', $body);
    }

    /**
     * @return array<string, mixed>
     */
    private function authSession(): array
    {
        return [
            'ismenos_auth_user_id' => 1,
            'ismenos_auth_is_admin' => true,
        ];
    }

    /**
     * @return array<string, string>
     */
    private function csrfHeaders(): array
    {
        return [
            csrf_header() => csrf_hash(),
        ];
    }
}
