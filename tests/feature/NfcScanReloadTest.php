<?php

use App\Models\IntakeEventModel;
use App\Services\NfcService;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\FeatureTestTrait;

/**
 * @internal
 */
final class NfcScanReloadTest extends CIUnitTestCase
{
    use DatabaseTestTrait;
    use FeatureTestTrait;

    protected $namespace = 'App';
    protected $basePath = APPPATH . 'Database';
    protected $seed = '';

    public function testReloadingResultPageDoesNotRepeatAction(): void
    {
        foreach (['confirmation_page', 'silent_log'] as $mode) {
            $before = $this->eventCount();
            $path = $this->scan($this->createTag(['mode' => $mode]));
            $this->assertSame($before + 1, $this->eventCount(), $mode);

            for ($i = 0; $i < 3; $i++) {
                $page = $this->call('GET', $path);
                $page->assertStatus(200);
                $this->assertStringContainsString('250 ml', (string) $page->response()->getBody());
            }

            $this->assertSame($before + 1, $this->eventCount(), $mode);
        }
    }

    public function testReloadingUndoResultDoesNotUndoAnotherDrink(): void
    {
        $logTag = $this->createTag();
        $this->scan($logTag);
        $this->scan($logTag);
        $path = $this->scan($this->createTag(['action_type' => 'undo_last']));
        $afterUndo = $this->eventCount();

        $this->call('GET', $path)->assertStatus(200);
        $this->call('GET', $path)->assertStatus(200);

        $this->assertSame($afterUndo, $this->eventCount());
    }

    public function testANewAddressReplacesTheOldOneAndKeepsTheTag(): void
    {
        $service = new NfcService();
        $tag = $service->create(1, ['label' => 'Glass', 'volume_ml' => 250, 'drink_type_id' => 1]);
        $session = \App\Services\AuthService::sessionData((new \App\Models\UserModel())->find(1));

        $response = $this->withSession($session)->withHeaders([csrf_header() => csrf_hash()])->post('api/nfc-tags/' . $tag['id'] . '/address');
        $response->assertStatus(200);
        $new = json_decode((string) $response->response()->getBody(), true)['data']['item'];

        $this->assertNotSame($tag['token'], $new['token']);
        $this->assertStringEndsWith('/s/' . $new['token'], $new['short_url']);
        $this->assertSame([$tag['id'], 'Glass', $tag['volume_ml']], [$new['id'], $new['label'], $new['volume_ml']]);
        $this->assertArrayNotHasKey('token_hash', $new);
        $this->seeInDatabase('nfc_tags', ['id' => $tag['id'], 'token_hash' => hash('sha256', $new['token'])]);

        $before = $this->eventCount();
        $this->call('GET', 's/' . $tag['token'])->assertStatus(404);
        $this->assertSame($before, $this->eventCount());
        $this->scan($new['token']);
        $this->assertSame($before + 1, $this->eventCount());

        $this->expectException(\App\Exceptions\NotFoundException::class);
        $service->replaceAddress(2, (int) $tag['id']);
    }

    public function testEachRealScanStillLogs(): void
    {
        $token = $this->createTag();
        $before = $this->eventCount();

        $this->assertNotSame($this->scan($token), $this->scan($token));
        $this->assertSame($before + 2, $this->eventCount());
    }

    public function testDashboardModeRunsActionThenOpensDashboard(): void
    {
        $before = $this->eventCount();

        foreach (['log_intake', 'undo_last'] as $i => $action) {
            $token = $this->createTag(['mode' => 'dashboard_redirect', 'action_type' => $action]);
            $result = $this->call('GET', 's/' . $token);

            $result->assertRedirect();
            $this->assertSame('/', parse_url((string) $result->getRedirectUrl(), PHP_URL_PATH));
            $this->assertSame($before + $i + 1, $this->eventCount(), $action);
        }
    }

    public function testResultPageRejectsEventsFromOtherTags(): void
    {
        $eventId = basename($this->scan($this->createTag()));

        $this->call('GET', 's/' . $this->createTag() . '/' . $eventId)->assertStatus(404);
        $this->call('GET', 's/unknown-token/' . $eventId)->assertStatus(404);
    }

    /**
     * @param array<string, mixed> $override
     */
    private function createTag(array $override = []): string
    {
        return (new NfcService())->create(1, $override + ['label' => 'Glass', 'volume_ml' => 250, 'drink_type_id' => 1])['token'];
    }

    private function scan(string $token): string
    {
        $result = $this->call('GET', 's/' . $token);
        $result->assertRedirect();
        $path = ltrim((string) parse_url((string) $result->getRedirectUrl(), PHP_URL_PATH), '/');
        $this->assertStringStartsWith('s/' . $token . '/', $path);

        return $path;
    }

    private function eventCount(): int
    {
        return (new IntakeEventModel())->countAllResults();
    }
}
