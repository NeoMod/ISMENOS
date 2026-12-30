<?php

use App\Models\UserModel;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\FeatureTestTrait;

/**
 * @internal
 */
final class ProfileExposureTest extends CIUnitTestCase
{
    use FeatureTestTrait;
    use DatabaseTestTrait;

    private const PUBLIC_FIELDS = ['id', 'display_name', 'timezone', 'daily_target_ml', 'preferred_unit', 'quiet_end', 'quiet_start', 'theme'];

    protected $namespace = 'App';
    protected $basePath = APPPATH . 'Database';
    protected $seed = '';

    protected function setUp(): void
    {
        parent::setUp();
        (new UserModel())->update(1, ['login_name' => 'admin', 'password_hash' => 'secret-hash', 'is_admin' => 1]);
    }

    public function testResponsesExposeOnlyPublicProfileFields(): void
    {
        foreach (['me', 'today', 'history', 'stats/weekly', 'stats/monthly', 'export.json'] as $path) {
            $result = $this->withSession($this->authSession())->call('GET', 'api/' . $path);
            $result->assertStatus(200);
            $this->assertPublicProfile((string) $result->response()->getBody(), $path);
        }

        $result = $this
            ->withSession($this->authSession())
            ->withHeaders([csrf_header() => csrf_hash()])
            ->withBody(json_encode(['theme' => 'dark']), 'application/json')
            ->call('PATCH', 'api/me');
        $result->assertStatus(200);
        $this->assertPublicProfile((string) $result->response()->getBody(), 'PATCH me');
    }

    private function assertPublicProfile(string $body, string $context): void
    {
        $json = json_decode($body, true);
        $profile = $json['data']['profile'] ?? $json['profile'] ?? null;

        $this->assertIsArray($profile, $context);
        $this->assertEqualsCanonicalizing(self::PUBLIC_FIELDS, array_keys($profile), $context);
        $this->assertStringNotContainsString('secret-hash', $body, $context);
    }

    /**
     * @return array<string, mixed>
     */
    private function authSession(): array
    {
        return \App\Services\AuthService::sessionData((new \App\Models\UserModel())->find(1));
    }
}
