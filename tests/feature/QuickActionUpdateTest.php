<?php

use App\Models\QuickActionModel;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\FeatureTestTrait;

/**
 * @internal
 */
final class QuickActionUpdateTest extends CIUnitTestCase
{
    use DatabaseTestTrait;
    use FeatureTestTrait;

    protected $namespace = 'App';
    protected $basePath = APPPATH . 'Database';
    protected $seed = '';

    public function testPartialUpdateKeepsOmittedFields(): void
    {
        $created = $this->send('POST', 'api/quick-actions', ['label' => 'Mug', 'volume_ml' => 300]);
        $this->assertSame([1, 0], [(int) $created['is_enabled'], (int) $created['sort_order']]);
        $id = (int) $created['id'];
        (new QuickActionModel())->update($id, ['is_enabled' => 0, 'sort_order' => 70]);

        $updated = $this->send('PATCH', 'api/quick-actions/' . $id, ['label' => 'Big mug']);

        $this->assertSame('Big mug', $updated['label']);
        $this->assertSame([0, 70], [(int) $updated['is_enabled'], (int) $updated['sort_order']]);
    }

    /**
     * @param array<string, mixed> $payload
     *
     * @return array<string, mixed>
     */
    private function send(string $method, string $path, array $payload): array
    {
        $result = $this
            ->withSession(\App\Services\AuthService::sessionData((new \App\Models\UserModel())->find(1)))
            ->withHeaders([csrf_header() => csrf_hash()])
            ->withBody(json_encode($payload), 'application/json')
            ->call($method, $path);

        return json_decode((string) $result->response()->getBody(), true)['data']['item'];
    }
}
