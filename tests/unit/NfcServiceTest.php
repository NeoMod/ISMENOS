<?php

use App\Models\NfcTagModel;
use App\Models\UserModel;
use App\Services\IntakeService;
use App\Services\NfcService;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * @internal
 */
final class NfcServiceTest extends CIUnitTestCase
{
    public function testCreateCustomUrlTagWithoutCustomUrlFails(): void
    {
        $service = $this->makeService();

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('custom_url is required when action_type is custom_url');

        $service->create(1, [
            'label' => 'Redirect',
            'action_type' => 'custom_url',
        ]);
    }

    public function testCreateCustomUrlTagWithValidCustomUrlSucceeds(): void
    {
        $service = $this->makeService();

        $tag = $service->create(1, [
            'label' => 'Redirect',
            'action_type' => 'custom_url',
            'custom_url' => 'https://example.com/water',
        ]);

        $this->assertSame('custom_url', $tag['action_type']);
        $this->assertSame('https://example.com/water', $tag['custom_url']);
        $this->assertArrayHasKey('token', $tag);
        $this->assertArrayHasKey('short_url', $tag);
    }

    public function testUpdateRemovingCustomUrlWhileActionTypeIsCustomUrlFails(): void
    {
        $service = $this->makeService([
            $this->tag([
                'id' => 10,
                'user_id' => 1,
                'label' => 'Redirect',
                'action_type' => 'custom_url',
                'custom_url' => 'https://example.com/water',
            ]),
        ]);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('custom_url is required when action_type is custom_url');

        $service->update(1, 10, [
            'custom_url' => '',
        ]);
    }

    public function testUpdateChangingActionTypeToCustomUrlWithoutCustomUrlFails(): void
    {
        $service = $this->makeService([
            $this->tag([
                'id' => 10,
                'user_id' => 1,
                'label' => 'Desk glass',
                'action_type' => 'log_intake',
                'custom_url' => null,
            ]),
        ]);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('custom_url is required when action_type is custom_url');

        $service->update(1, 10, [
            'action_type' => 'custom_url',
        ]);
    }

    public function testUpdateWithValidCustomUrlSucceeds(): void
    {
        $service = $this->makeService([
            $this->tag([
                'id' => 10,
                'user_id' => 1,
                'label' => 'Redirect',
                'action_type' => 'custom_url',
                'custom_url' => 'https://example.com/old',
            ]),
        ]);

        $tag = $service->update(1, 10, [
            'custom_url' => 'https://example.com/new',
        ]);

        $this->assertSame('https://example.com/new', $tag['custom_url']);
        $this->assertSame('custom_url', $tag['action_type']);
    }

    public function testScanNeverEncountersMissingCustomUrlForValidCustomUrlTag(): void
    {
        $service = $this->makeService();

        $created = $service->create(1, [
            'label' => 'Redirect',
            'action_type' => 'custom_url',
            'custom_url' => 'https://example.com/water',
        ]);

        $scan = $service->scan($created['token']);

        $this->assertSame('custom_url_redirect', $scan['mode']);
        $this->assertSame('https://example.com/water', $scan['redirect_url']);
    }

    public function testScanValidQuickActionTagLogsIntake(): void
    {
        $intake = new TrackingFakeIntakeService();
        $service = $this->makeService([
            $this->tag([
                'id' => 21,
                'token_hash' => hash('sha256', 'quick-token'),
                'label' => 'Desk glass',
                'mode' => 'confirmation_page',
                'quick_action_id' => 44,
                'volume_ml' => null,
            ]),
        ], $intake);

        $scan = $service->scan('quick-token');

        $this->assertSame('confirmation_page', $scan['mode']);
        $this->assertSame('nfc', $scan['event']['source']);
        $this->assertSame(21, $scan['event']['nfc_tag_id']);
        $this->assertCount(1, $intake->logCalls);
        $this->assertSame(44, $intake->logCalls[0]['payload']['quick_action_id']);
    }

    public function testScanDisabledTagFailsSafely(): void
    {
        $service = $this->makeService([
            $this->tag([
                'token_hash' => hash('sha256', 'disabled-token'),
                'is_enabled' => 0,
            ]),
        ]);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('NFC tag not found or disabled.');

        $service->scan('disabled-token');
    }

    public function testScanUnknownTokenFailsSafely(): void
    {
        $service = $this->makeService();

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('NFC tag not found or disabled.');

        $service->scan('missing-token');
    }

    public function testSilentLogModeReturnsEvent(): void
    {
        $intake = new TrackingFakeIntakeService();
        $service = $this->makeService([
            $this->tag([
                'id' => 31,
                'token_hash' => hash('sha256', 'silent-token'),
                'mode' => 'silent_log',
                'volume_ml' => 300,
            ]),
        ], $intake);

        $scan = $service->scan('silent-token');

        $this->assertSame('silent_log', $scan['mode']);
        $this->assertSame(300, $scan['event']['volume_ml']);
        $this->assertCount(1, $intake->logCalls);
    }

    public function testConfirmationPageModeReturnsEvent(): void
    {
        $intake = new TrackingFakeIntakeService();
        $service = $this->makeService([
            $this->tag([
                'id' => 32,
                'token_hash' => hash('sha256', 'confirm-token'),
                'mode' => 'confirmation_page',
                'volume_ml' => 250,
            ]),
        ], $intake);

        $scan = $service->scan('confirm-token');

        $this->assertSame('confirmation_page', $scan['mode']);
        $this->assertSame(32, $scan['event']['nfc_tag_id']);
        $this->assertCount(1, $intake->logCalls);
    }

    public function testDashboardRedirectModeDoesNotLogIntake(): void
    {
        $intake = new TrackingFakeIntakeService();
        $service = $this->makeService([
            $this->tag([
                'token_hash' => hash('sha256', 'dash-token'),
                'mode' => 'dashboard_redirect',
            ]),
        ], $intake);

        $scan = $service->scan('dash-token');

        $this->assertSame('dashboard_redirect', $scan['mode']);
        $this->assertStringEndsWith('/', $scan['redirect_url']);
        $this->assertCount(1, $intake->logCalls);
    }

    /**
     * @param array<int, array<string, mixed>> $tags
     */
    private function makeService(array $tags = [], ?TrackingFakeIntakeService $intakeService = null): NfcService
    {
        return new NfcService(
            new InMemoryNfcTagModel($tags),
            $intakeService ?? new TrackingFakeIntakeService(),
            new EnabledUserModel(),
        );
    }

    /**
     * @param array<string, mixed> $override
     * @return array<string, mixed>
     */
    private function tag(array $override = []): array
    {
        return $override + [
            'id' => 1,
            'user_id' => 1,
            'label' => 'NFC tag',
            'token_hash' => hash('sha256', 'seed-token'),
            'action_type' => 'log_intake',
            'mode' => 'confirmation_page',
            'quick_action_id' => null,
            'volume_ml' => 250,
            'drink_type_id' => null,
            'container_id' => null,
            'custom_url' => null,
            'is_enabled' => 1,
            'last_scanned_at' => null,
        ];
    }
}

final class EnabledUserModel extends UserModel
{
    public function __construct()
    {
    }

    public function where($key, $value = null, ?bool $escape = null)
    {
        return $this;
    }

    public function find($id = null)
    {
        return ['id' => $id, 'is_enabled' => 1];
    }
}

final class InMemoryNfcTagModel extends NfcTagModel
{
    /** @var array<int, array<string, mixed>> */
    private array $tags;

    /** @var list<array{0:string,1:mixed}> */
    private array $filters = [];

    /**
     * @param array<int, array<string, mixed>> $tags
     */
    public function __construct(array $tags = [])
    {
        $this->tags = array_values($tags);
    }

    public function where($key, $value = null, ?bool $escape = null)
    {
        $this->filters[] = [(string) $key, $value];

        return $this;
    }

    public function orderBy(string $orderBy, string $direction = '')
    {
        return $this;
    }

    public function findAll(?int $limit = null, int $offset = 0)
    {
        $items = array_values($this->filtered());
        $this->filters = [];

        return $items;
    }

    public function insert($row = null, bool $returnID = true)
    {
        $row = (array) $row;
        $id = $this->nextId();
        $row['id'] = $id;
        $this->tags[] = $row;

        return $returnID ? $id : true;
    }

    public function find($id = null)
    {
        $items = $this->filtered();
        $this->filters = [];

        foreach ($items as $tag) {
            if ((int) $tag['id'] === (int) $id) {
                return $tag;
            }
        }

        return null;
    }

    public function update($id = null, $row = null): bool
    {
        foreach ($this->tags as &$tag) {
            if ((int) $tag['id'] === (int) $id) {
                foreach ((array) $row as $field => $value) {
                    $tag[$field] = $value;
                }
            }
        }
        unset($tag);

        return true;
    }

    public function delete($id = null, bool $purge = false)
    {
        $this->tags = array_values(array_filter(
            $this->tags,
            static fn (array $tag): bool => (int) $tag['id'] !== (int) $id,
        ));

        return true;
    }

    public function findByToken(string $token): ?array
    {
        foreach ($this->tags as $tag) {
            if (($tag['token_hash'] ?? null) === hash('sha256', $token)) {
                return $tag;
            }
        }

        return null;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function filtered(): array
    {
        return array_values(array_filter($this->tags, function (array $tag): bool {
            foreach ($this->filters as [$key, $value]) {
                if (($tag[$key] ?? null) !== $value) {
                    return false;
                }
            }

            return true;
        }));
    }

    private function nextId(): int
    {
        $ids = array_map(static fn (array $tag): int => (int) $tag['id'], $this->tags);

        return $ids === [] ? 1 : max($ids) + 1;
    }
}

final class TrackingFakeIntakeService extends IntakeService
{
    /** @var list<array<string, mixed>> */
    public array $logCalls = [];

    /** @var list<array<string, mixed>> */
    public array $undoCalls = [];

    public function __construct()
    {
    }

    public function logIntake(int $userId, array $payload, string $source = 'manual', ?int $nfcTagId = null): array
    {
        $this->logCalls[] = [
            'user_id' => $userId,
            'payload' => $payload,
            'source' => $source,
            'nfc_tag_id' => $nfcTagId,
        ];

        $volumeMl = (int) ($payload['volume_ml'] ?? 250);

        return [
            'id' => 800 + count($this->logCalls),
            'user_id' => $userId,
            'volume_ml' => $volumeMl,
            'effective_volume_ml' => $volumeMl,
            'source' => $source,
            'nfc_tag_id' => $nfcTagId,
            'quick_action_id' => $payload['quick_action_id'] ?? null,
            'note' => $payload['note'] ?? null,
        ];
    }

    public function undoLast(int $userId, string $source = 'undo', ?int $nfcTagId = null): array
    {
        $this->undoCalls[] = [
            'user_id' => $userId,
            'source' => $source,
            'nfc_tag_id' => $nfcTagId,
        ];

        return [
            'id' => 900 + count($this->undoCalls),
            'user_id' => $userId,
            'volume_ml' => -250,
            'effective_volume_ml' => -250,
            'source' => $source,
            'nfc_tag_id' => $nfcTagId,
        ];
    }
}
