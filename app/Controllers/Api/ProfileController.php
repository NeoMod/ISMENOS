<?php

namespace App\Controllers\Api;

use App\Models\UserModel;
use App\Services\AuthService;
use DateTimeZone;
use InvalidArgumentException;

class ProfileController extends BaseApiController
{
    public function show()
    {
        return $this->handle(function () {
            $user = $this->userContext->currentUser();

            return [
                'profile' => UserModel::publicProfile($user),
                'account' => ['login_name' => $user['login_name'], 'is_admin' => (int) $user['is_admin'] === 1],
            ];
        });
    }

    public function changePassword()
    {
        return $this->handle(function () {
            $payload = $this->jsonInput();
            (new AuthService())->changeOwnPassword(
                (string) ($payload['current_password'] ?? ''),
                (string) ($payload['new_password'] ?? ''),
            );

            return ['changed' => true];
        });
    }

    public function update()
    {
        return $this->handle(function () {
            $payload = $this->jsonInput();
            $allowed = [];

            if (isset($payload['display_name'])) {
                $allowed['display_name'] = trim((string) $payload['display_name']);
            }

            if (isset($payload['timezone'])) {
                if (! in_array($payload['timezone'], DateTimeZone::listIdentifiers(), true)) {
                    throw new InvalidArgumentException('Invalid timezone.');
                }
                $allowed['timezone'] = $payload['timezone'];
            }

            if (isset($payload['daily_target_ml'])) {
                $target = (int) $payload['daily_target_ml'];
                if ($target < 250 || $target > 10000) {
                    throw new InvalidArgumentException('daily_target_ml must be between 250 and 10000.');
                }
                $allowed['daily_target_ml'] = $target;
            }

            if (isset($payload['preferred_unit'])) {
                if (! in_array($payload['preferred_unit'], ['ml', 'oz'], true)) {
                    throw new InvalidArgumentException('preferred_unit must be ml or oz.');
                }
                $allowed['preferred_unit'] = $payload['preferred_unit'];
            }

            if (isset($payload['theme'])) {
                if (! in_array($payload['theme'], ['light', 'dark', 'system'], true)) {
                    throw new InvalidArgumentException('theme must be light, dark, or system.');
                }
                $allowed['theme'] = $payload['theme'];
            }

            if (array_key_exists('quiet_start', $payload) || array_key_exists('quiet_end', $payload)) {
                $allowed += $this->quietHours($payload['quiet_start'] ?? null, $payload['quiet_end'] ?? null);
            }

            $model = new UserModel();
            $id = $this->userId();
            $model->update($id, $allowed);

            return ['profile' => UserModel::publicProfile($model->find($id))];
        });
    }

    /**
     * @return array{quiet_start: string|null, quiet_end: string|null}
     */
    private function quietHours(mixed $start, mixed $end): array
    {
        if ($start === null && $end === null) {
            return ['quiet_start' => null, 'quiet_end' => null];
        }

        foreach ([$start, $end] as $time) {
            if (! is_string($time) || preg_match('/^([01]\d|2[0-3]):[0-5]\d(:[0-5]\d)?$/', $time) !== 1) {
                throw new InvalidArgumentException('quiet_start and quiet_end must both be HH:MM, or both null.');
            }
        }

        if (substr($start, 0, 5) === substr($end, 0, 5)) {
            throw new InvalidArgumentException('quiet_start and quiet_end must differ.');
        }

        return ['quiet_start' => substr($start, 0, 5) . ':00', 'quiet_end' => substr($end, 0, 5) . ':00'];
    }
}
