<?php

use App\Models\RememberTokenModel;
use App\Models\UserModel;
use App\Services\AuthService;
use CodeIgniter\Config\Services;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\FeatureTestTrait;
use CodeIgniter\Test\TestResponse;

/**
 * @internal
 */
final class RememberMeTest extends CIUnitTestCase
{
    use DatabaseTestTrait;
    use FeatureTestTrait;

    private const PASSWORD = 'admin-password-1';

    protected $namespace = 'App';
    protected $basePath = APPPATH . 'Database';
    protected $seed = '';

    protected function setUp(): void
    {
        parent::setUp();
        // Start with a full login allowance, whatever earlier tests used.
        Services::resetSingle('throttler');
        (new UserModel())->update(1, [
            'login_name' => 'admin', 'password_hash' => password_hash(self::PASSWORD, PASSWORD_DEFAULT), 'is_admin' => 1,
        ]);
    }

    protected function tearDown(): void
    {
        service('superglobals')->unsetCookie(AuthService::REMEMBER_COOKIE);
        parent::tearDown();
    }

    public function testLoginPageOffersTheCheckboxUnticked(): void
    {
        $body = (string) $this->call('GET', 'login')->response()->getBody();

        $this->assertStringContainsString('<input type="checkbox" name="remember" value="1">', $body);
    }

    public function testLoginWithoutTheCheckboxIsNotRemembered(): void
    {
        $this->assertFalse($this->login()->response()->hasCookie(AuthService::REMEMBER_COOKIE));
        $this->assertSame(0, (new RememberTokenModel())->countAllResults());
    }

    public function testRememberedBrowserIsSignedInWithoutASession(): void
    {
        $cookie = $this->login(['remember' => '1'])->response()->getCookie(AuthService::REMEMBER_COOKIE);

        $this->assertTrue($cookie->isHTTPOnly());
        $this->assertEqualsWithDelta(time() + 30 * DAY, $cookie->getExpiresTimestamp(), 10);
        $this->dontSeeInDatabase('remember_tokens', ['token_hash' => $cookie->getValue()]);
        $this->seeInDatabase('remember_tokens', ['token_hash' => hash('sha256', $cookie->getValue())]);

        $this->sendCookie($cookie->getValue());
        $this->me()->assertStatus(200);

        $this->sendCookie('wrong-token');
        $this->me()->assertStatus(401);
    }

    public function testLogoutForgetsTheBrowser(): void
    {
        $this->remember();
        $response = $this->withSession([])->call('GET', 'logout')->response();

        $this->assertSame('', $response->getCookie(AuthService::REMEMBER_COOKIE)->getValue());
        $this->assertSame(0, (new RememberTokenModel())->countAllResults());
        $this->me()->assertStatus(401);
    }

    public function testExpiredTokenAndDisabledUserAreRefused(): void
    {
        $this->remember();
        (new UserModel())->update(1, ['is_enabled' => 0]);
        $this->me()->assertStatus(401);
        (new UserModel())->update(1, ['is_enabled' => 1]);
        $this->me()->assertStatus(200);

        $this->db->table('remember_tokens')->update(['expires_at' => gmdate('Y-m-d H:i:s', time() - 1)]);
        $this->me()->assertStatus(401);
    }

    public function testPasswordChangeKeepsOnlyThisBrowserRemembered(): void
    {
        $other = $this->remember();
        service('superglobals')->unsetCookie(AuthService::REMEMBER_COOKIE);
        $this->remember();

        $this->withSession([])->withHeaders([csrf_header() => csrf_hash()])
            ->withBody(json_encode(['current_password' => self::PASSWORD, 'new_password' => 'second-password-2']), 'application/json')
            ->call('POST', 'api/me/password')->assertStatus(200);

        $this->me()->assertStatus(200);
        $this->sendCookie($other);
        $this->me()->assertStatus(401);
    }

    public function testPasswordResetForgetsEveryBrowser(): void
    {
        $this->remember();
        (new AuthService())->resetAdminPassword('reset-password-3');

        $this->me()->assertStatus(401);
    }

    private function remember(): string
    {
        $token = $this->login(['remember' => '1'])->response()->getCookie(AuthService::REMEMBER_COOKIE)->getValue();
        $this->sendCookie($token);

        return $token;
    }

    private function sendCookie(string $token): void
    {
        service('superglobals')->setCookie(AuthService::REMEMBER_COOKIE, $token);
    }

    private function login(array $extra = []): TestResponse
    {
        $response = $this->post('login', ['login_name' => 'admin', 'password' => self::PASSWORD] + $extra);
        $this->assertStringEndsWith('/app', (string) $response->getRedirectUrl());

        return $response;
    }

    private function post(string $path, array $payload = []): TestResponse
    {
        return $this->withSession([])->withHeaders([csrf_header() => csrf_hash()])->withBody('')->call('POST', $path, $payload);
    }

    private function me(): TestResponse
    {
        return $this->withSession([])->withBody('')->call('GET', 'api/me');
    }
}
