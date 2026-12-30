<?php

use App\Models\PushSubscriptionModel;
use App\Models\UserModel;
use App\Services\AuthService;
use App\Services\NfcService;
use App\Services\PushNotificationService;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\FeatureTestTrait;
use CodeIgniter\Test\TestResponse;

/**
 * @internal
 */
final class UserAccountsTest extends CIUnitTestCase
{
    use DatabaseTestTrait;
    use FeatureTestTrait;

    private const PASSWORD = 'first-password-1';

    protected $namespace = 'App';
    protected $basePath = APPPATH . 'Database';
    protected $seed = '';

    private int $userId;

    protected function setUp(): void
    {
        parent::setUp();
        cache()->clean();
        (new UserModel())->update(1, [
            'login_name' => 'admin', 'password_hash' => password_hash('admin-password-1', PASSWORD_DEFAULT), 'is_admin' => 1, 'timezone' => 'Europe/Rome',
        ]);
        $created = $this->api(1, 'POST', 'users', ['login_name' => 'sam', 'display_name' => 'Sam', 'password' => self::PASSWORD]);
        $created->assertStatus(201);
        $this->userId = $this->data($created)['item']['id'];
    }

    public function testNewUserCanSignInAndLogWithOwnDefaults(): void
    {
        $this->assertTrue($this->canSignIn(self::PASSWORD));

        $me = $this->data($this->api($this->userId, 'GET', 'me'));
        $this->assertSame(['login_name' => 'sam', 'is_admin' => false], $me['account']);
        $this->assertSame('Europe/Rome', $me['profile']['timezone']);

        $actions = $this->data($this->api($this->userId, 'GET', 'quick-actions'))['items'];
        $this->assertSame(['Sip', 'Glass', 'Bottle', 'Custom'], array_column($actions, 'label'));
        $this->api($this->userId, 'POST', 'intake', ['quick_action_id' => $actions[1]['id']])->assertStatus(201);

        $this->assertSame(250, $this->data($this->api($this->userId, 'GET', 'today'))['totals']['volume_ml']);
        $this->assertSame(0, $this->data($this->api(1, 'GET', 'today'))['totals']['volume_ml']);
    }

    public function testNobodyCanReadOrChangeAnotherPersonsData(): void
    {
        $made = [
            'quick-actions'        => ['label' => 'Private action', 'volume_ml' => 300],
            'containers'           => ['name' => 'Private cup', 'capacity_ml' => 200],
            'drink-types'          => ['name' => 'Private drink'],
            'nfc-tags'             => ['label' => 'Private tag', 'volume_ml' => 300],
            'notification-targets' => ['label' => 'Private target', 'service_url' => 'json://example.test'],
            'notification-rules'   => ['send_time' => '20:00'],
            'push-subscriptions'   => ['endpoint' => 'https://push.example.test/private', 'keys' => ['p256dh' => 'k', 'auth' => 'a']],
        ];

        // Both directions: the admin gets no special access to a user's data either.
        foreach ([[$this->userId, 1], [1, $this->userId]] as [$owner, $other]) {
            foreach ($made as $path => $payload) {
                $id = $this->data($this->api($owner, 'POST', $path, $payload))['item']['id'];
                $this->assertContains($id, $this->ids($owner, $path), $path);
                $this->assertNotContains($id, $this->ids($other, $path), $path);
                if ($path !== 'push-subscriptions') {
                    $this->api($other, 'PATCH', $path . '/' . $id, $payload)->assertStatus($path === 'containers' ? 422 : 404);
                }
                $this->api($other, 'DELETE', $path . '/' . $id)->assertStatus(404);
                $this->assertContains($id, $this->ids($owner, $path), $path);
            }

            $event = $this->data($this->api($owner, 'POST', 'intake', ['volume_ml' => 333, 'note' => 'private-note-' . $owner]))['event'];
            $this->api($other, 'POST', 'intake/' . $event['id'] . '/undo')->assertStatus(404);
            $this->api($other, 'DELETE', 'intake/' . $event['id'])->assertStatus(404);
            foreach (['today', 'history', 'stats/weekly', 'stats/monthly', 'export.json', 'export.csv'] as $path) {
                $events = (string) $this->api($other, 'GET', $path)->response()->getBody();
                $this->assertStringNotContainsString('private-note-' . $owner, $events, $path);
            }
            $this->assertStringContainsString('private-note-' . $owner, (string) $this->api($owner, 'GET', 'export.json')->response()->getBody());
            $this->api($owner, 'POST', 'intake/' . $event['id'] . '/undo')->assertStatus(200);
        }
    }

    public function testRecordsCannotPointAtAnotherPersonsRecords(): void
    {
        $action = $this->data($this->api($this->userId, 'POST', 'quick-actions', ['label' => 'Mine', 'volume_ml' => 300]))['item'];

        $this->api(1, 'POST', 'nfc-tags', ['label' => 'Tag', 'quick_action_id' => $action['id']])->assertStatus(422);
        $this->api(1, 'POST', 'quick-actions', ['label' => 'A', 'drink_type_id' => $this->ids($this->userId, 'drink-types')[0]])->assertStatus(422);
        $this->api(1, 'POST', 'quick-actions', ['label' => 'A', 'container_id' => $this->ids($this->userId, 'containers')[0]])->assertStatus(422);
        $this->api(1, 'POST', 'intake', ['quick_action_id' => $action['id']])->assertStatus(422);
    }

    public function testOnlyTheAdminManagesUsersAndSeesNoPersonalData(): void
    {
        $this->api($this->userId, 'GET', 'users')->assertStatus(403);
        $this->api($this->userId, 'POST', 'users', ['login_name' => 'eve', 'password' => self::PASSWORD])->assertStatus(403);
        $this->api($this->userId, 'PATCH', 'users/1', ['is_enabled' => false])->assertStatus(403);
        $this->api($this->userId, 'PATCH', 'me', ['is_admin' => 1, 'display_name' => 'Sam'])->assertStatus(200);
        $this->seeInDatabase('users', ['id' => $this->userId, 'is_admin' => 0]);
        $this->dontSeeInDatabase('users', ['login_name' => 'eve']);

        foreach ($this->data($this->api(1, 'GET', 'users'))['items'] as $item) {
            $this->assertSame(['id', 'login_name', 'display_name', 'is_admin', 'is_enabled'], array_keys($item));
        }
    }

    public function testInvalidAccountsAreRejected(): void
    {
        foreach ([['login_name' => 'SAM'], ['login_name' => 'a b'], ['login_name' => ''], ['login_name' => 'kim', 'password' => 'short']] as $payload) {
            $this->api(1, 'POST', 'users', $payload + ['password' => self::PASSWORD])->assertStatus(422);
        }
        $this->api(1, 'PATCH', 'users/1', ['is_enabled' => false])->assertStatus(422);
        $this->api(1, 'PATCH', 'users/999', ['is_enabled' => false])->assertStatus(404);
    }

    public function testTurningAUserOffStopsSessionLoginAndTagsUntilTurnedOn(): void
    {
        $token = (new NfcService())->create($this->userId, ['label' => 'Glass', 'volume_ml' => 250])['token'];
        $session = AuthService::sessionData((new UserModel())->find($this->userId));

        $this->api(1, 'PATCH', 'users/' . $this->userId, ['is_enabled' => false])->assertStatus(200);
        $this->withSession($session)->call('GET', 'api/today')->assertStatus(401);
        $this->assertFalse($this->canSignIn(self::PASSWORD));
        $this->call('GET', 's/' . $token)->assertStatus(404);
        $this->dontSeeInDatabase('intake_events', ['user_id' => $this->userId]);

        $this->api(1, 'PATCH', 'users/' . $this->userId, ['is_enabled' => true])->assertStatus(200);
        $this->assertTrue($this->canSignIn(self::PASSWORD));
        $this->call('GET', 's/' . $token)->assertRedirect();
        $this->seeInDatabase('intake_events', ['user_id' => $this->userId, 'volume_ml' => 250]);
    }

    public function testPasswordChangeNeedsTheCurrentOneAndSignsOutOtherDevices(): void
    {
        $otherDevice = AuthService::sessionData((new UserModel())->find($this->userId));

        $this->api($this->userId, 'POST', 'me/password', ['current_password' => 'wrong', 'new_password' => 'second-password-2'])->assertStatus(422);
        $this->api($this->userId, 'POST', 'me/password', ['current_password' => self::PASSWORD, 'new_password' => 'short'])->assertStatus(422);
        $this->assertTrue($this->canSignIn(self::PASSWORD));

        $this->api($this->userId, 'POST', 'me/password', ['current_password' => self::PASSWORD, 'new_password' => 'second-password-2'])->assertStatus(200);
        $this->assertNotNull((new AuthService())->currentUser(), 'this device stays signed in');
        $this->withSession($otherDevice)->call('GET', 'api/me')->assertStatus(401);
        $this->assertTrue($this->canSignIn('second-password-2'));
    }

    public function testAdminResetSignsOutOnlyThatUser(): void
    {
        $session = AuthService::sessionData((new UserModel())->find($this->userId));
        $adminSession = AuthService::sessionData((new UserModel())->find(1));

        $this->api(1, 'PATCH', 'users/' . $this->userId, ['password' => 'reset-password-3'])->assertStatus(200);

        $this->withSession($session)->call('GET', 'api/me')->assertStatus(401);
        $this->withSession($adminSession)->call('GET', 'api/me')->assertStatus(200);
        $this->assertTrue($this->canSignIn('reset-password-3'));
    }

    public function testSharedBrowserNotifiesOnlyTheLastPersonWhoSubscribed(): void
    {
        $payload = ['endpoint' => 'https://push.example.test/shared', 'keys' => ['p256dh' => 'k', 'auth' => 'a']];
        $push = new PushNotificationService();
        $push->saveSubscription(1, $payload);
        $push->saveSubscription(1, ['endpoint' => 'https://push.example.test/own'] + $payload);
        $push->saveSubscription($this->userId, $payload);

        $this->assertSame(['https://push.example.test/own'], array_column((new PushSubscriptionModel())->where('user_id', 1)->findAll(), 'endpoint'));
        $this->assertCount(1, (new PushSubscriptionModel())->where('user_id', $this->userId)->findAll());
    }

    private function canSignIn(string $password): bool
    {
        return (new AuthService())->attemptLogin('sam', $password);
    }

    /**
     * @return list<int>
     */
    private function ids(int $userId, string $path): array
    {
        return array_map(intval(...), array_column($this->data($this->api($userId, 'GET', $path))['items'], 'id'));
    }

    private function data(TestResponse $response): array
    {
        return json_decode((string) $response->response()->getBody(), true)['data'];
    }

    private function api(int $userId, string $method, string $path, array $payload = []): TestResponse
    {
        return $this
            ->withSession(AuthService::sessionData((new UserModel())->find($userId)))
            ->withHeaders([csrf_header() => csrf_hash()])
            ->withBody($payload === [] ? '' : json_encode($payload), 'application/json')
            ->call($method, 'api/' . $path);
    }
}
