<?php

use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\FeatureTestTrait;

/**
 * @internal
 */
final class IntakeApiImmutabilityTest extends CIUnitTestCase
{
    use FeatureTestTrait;

    public function testPatchIntakeEndpointReturnsGone(): void
    {
        $result = $this
            ->withSession($this->authSession())
            ->withHeaders($this->csrfHeaders())
            ->call('PATCH', 'api/intake/10', [
                'note' => 'Changed note',
            ]);

        $result->assertStatus(410);
        $result->assertJSONFragment([
            'ok' => false,
            'error' => [
                'code' => 'gone',
                'message' => 'Intake events are immutable. Undo event and create new one instead.',
            ],
        ]);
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
