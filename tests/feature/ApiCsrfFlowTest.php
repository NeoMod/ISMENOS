<?php

use App\Controllers\Api\BaseApiController;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\FeatureTestTrait;
use Config\Services;

/**
 * @internal
 */
final class ApiCsrfFlowTest extends CIUnitTestCase
{
    use FeatureTestTrait;
    use DatabaseTestTrait;

    protected $namespace = 'App';
    protected $basePath = APPPATH . 'Database';
    protected $seed = '';

    protected function setUp(): void
    {
        parent::setUp();

        Services::resetSingle('response');
        Services::resetSingle('security');
        Services::resetSingle('redirectresponse');
    }

    public function testAuthenticatedWriteFailsWithoutCsrfHeader(): void
    {
        $result = $this
            ->withSession($this->authSession())
            ->withBody(json_encode([
                'timestamp' => '2026-04-26T08:30:00',
                'volume_ml' => 250,
                'drink_type_id' => 1,
            ]), 'application/json')
            ->call('POST', 'api/intake');

        $result->assertStatus(403);
        $result->assertJSONFragment([
            'ok' => false,
            'error' => [
                'code' => 'csrf_failed',
            ],
        ]);
        $result->assertHeader(BaseApiController::CSRF_REFRESH_HEADER);
    }

    public function testAuthenticatedWriteSucceedsWithCsrfAndRotatesToken(): void
    {
        $initialToken = csrf_hash();

        $create = $this
            ->withSession($this->authSession())
            ->withHeaders([
                csrf_header() => $initialToken,
            ])
            ->withBody(json_encode([
                'timestamp' => '2026-04-26T08:30:00',
                'volume_ml' => 250,
                'drink_type_id' => 1,
                'note' => 'First write',
            ]), 'application/json')
            ->call('POST', 'api/intake');

        $create->assertStatus(201);
        $create->assertHeader(BaseApiController::CSRF_REFRESH_HEADER);

        $rotatedToken = $create->response()->getHeaderLine(BaseApiController::CSRF_REFRESH_HEADER);
        $this->assertNotSame('', $rotatedToken);
        $this->assertNotSame($initialToken, $rotatedToken);

        $staleRetry = $this
            ->withSession($this->authSession())
            ->withHeaders([
                csrf_header() => $initialToken,
            ])
            ->withBody(json_encode([
                'timestamp' => '2026-04-26T08:45:00',
                'volume_ml' => 150,
                'drink_type_id' => 1,
                'note' => 'Stale token',
            ]), 'application/json')
            ->call('POST', 'api/intake');

        $staleRetry->assertStatus(403);
        $staleRetry->assertJSONFragment([
            'ok' => false,
            'error' => [
                'code' => 'csrf_failed',
            ],
        ]);

        $freshRetry = $this
            ->withSession($this->authSession())
            ->withHeaders([
                csrf_header() => $rotatedToken,
            ])
            ->withBody(json_encode([
                'timestamp' => '2026-04-26T09:00:00',
                'volume_ml' => 200,
                'drink_type_id' => 1,
                'note' => 'Fresh token',
            ]), 'application/json')
            ->call('POST', 'api/intake');

        $freshRetry->assertStatus(201);
        $freshRetry->assertHeader(BaseApiController::CSRF_REFRESH_HEADER);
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
}
