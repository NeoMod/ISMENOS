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
        $result = $this->call('PATCH', 'api/intake/10', [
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
}
