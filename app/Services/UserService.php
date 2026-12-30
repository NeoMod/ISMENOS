<?php

namespace App\Services;

use App\Exceptions\NotFoundException;
use App\Models\ContainerModel;
use App\Models\DrinkTypeModel;
use App\Models\QuickActionModel;
use App\Models\UserModel;
use InvalidArgumentException;

/**
 * Accounts as the admin sees them. Never returns drinks, targets, or other personal data.
 */
class UserService
{
    private const DRINK_TYPES = [
        ['name' => 'Water', 'hydration_factor' => 1.00, 'color' => '#2563eb', 'is_default' => 1, 'sort_order' => 10],
        ['name' => 'Tea', 'hydration_factor' => 0.95, 'color' => '#16a34a', 'is_default' => 0, 'sort_order' => 20],
        ['name' => 'Coffee', 'hydration_factor' => 0.90, 'color' => '#92400e', 'is_default' => 0, 'sort_order' => 30],
        ['name' => 'Sports drink', 'hydration_factor' => 1.05, 'color' => '#ea580c', 'is_default' => 0, 'sort_order' => 40],
    ];

    private const CONTAINERS = [
        ['name' => 'Glass', 'capacity_ml' => 250, 'is_enabled' => 1, 'sort_order' => 10],
        ['name' => 'Bottle', 'capacity_ml' => 750, 'is_enabled' => 1, 'sort_order' => 20],
    ];

    private const QUICK_ACTIONS = [
        ['label' => 'Sip', 'volume_ml' => 100, 'icon' => 'sip', 'sort_order' => 10],
        ['label' => 'Glass', 'volume_ml' => 250, 'icon' => 'glass-water', 'sort_order' => 20],
        ['label' => 'Bottle', 'volume_ml' => 500, 'icon' => 'bottle', 'sort_order' => 30],
        ['label' => 'Custom', 'volume_ml' => null, 'icon' => 'plus', 'sort_order' => 40],
    ];

    public function __construct(
        private readonly UserModel $users = new UserModel(),
        private readonly AuthService $auth = new AuthService(),
    ) {
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function list(): array
    {
        return array_map($this->present(...), $this->users->where('login_name IS NOT NULL')->orderBy('id', 'ASC')->findAll());
    }

    /**
     * @param array<string, mixed> $admin   creates the account; a household usually shares its timezone and unit
     * @param array<string, mixed> $payload
     *
     * @return array<string, mixed>
     */
    public function create(array $admin, array $payload): array
    {
        $loginName = trim((string) ($payload['login_name'] ?? ''));
        if (preg_match('/^[A-Za-z0-9._@-]{2,64}$/', $loginName) !== 1) {
            throw new InvalidArgumentException('login_name must be 2 to 64 letters, digits, or . _ @ - characters.');
        }
        if ($this->users->where('LOWER(login_name)', strtolower($loginName))->first() !== null) {
            throw new InvalidArgumentException('login_name is already taken.');
        }

        $passwordHash = AuthService::hashPassword((string) ($payload['password'] ?? ''));
        $displayName = trim((string) ($payload['display_name'] ?? '')) ?: $loginName;

        $db = $this->users->db;
        $db->transException(true)->transStart();
        $userId = (int) $this->users->insert([
            'display_name'   => mb_substr($displayName, 0, 120),
            'login_name'     => $loginName,
            'password_hash'  => $passwordHash,
            'is_admin'       => 0,
            'is_enabled'     => 1,
            'timezone'       => $admin['timezone'],
            'preferred_unit' => $admin['preferred_unit'],
        ], true);
        $this->addDefaults($userId);
        $db->transComplete();

        return $this->present($this->users->find($userId));
    }

    /**
     * @param array<string, mixed> $payload
     *
     * @return array<string, mixed>
     */
    public function update(int $id, array $payload): array
    {
        $user = $this->users->find($id) ?? throw new NotFoundException('User not found.');
        if ((int) $user['is_admin'] === 1) {
            throw new InvalidArgumentException('The admin account cannot be turned off or reset here.');
        }

        if (array_key_exists('password', $payload)) {
            $this->auth->setPassword($id, (string) $payload['password']);
        }
        if (array_key_exists('is_enabled', $payload)) {
            $this->users->update($id, ['is_enabled' => filter_var($payload['is_enabled'], FILTER_VALIDATE_BOOL) ? 1 : 0]);
        }

        return $this->present($this->users->find($id));
    }

    private function addDefaults(int $userId): void
    {
        $drinkTypes = new DrinkTypeModel();
        $waterId = null;
        foreach (self::DRINK_TYPES as $drinkType) {
            $id = $drinkTypes->insert($drinkType + ['user_id' => $userId], true);
            $waterId ??= $id;
        }
        foreach (self::CONTAINERS as $container) {
            (new ContainerModel())->insert($container + ['user_id' => $userId]);
        }
        foreach (self::QUICK_ACTIONS as $action) {
            (new QuickActionModel())->insert($action + [
                'user_id' => $userId, 'drink_type_id' => $waterId, 'color' => '#2563eb', 'is_enabled' => 1,
            ]);
        }
    }

    /**
     * @param array<string, mixed> $user
     *
     * @return array<string, mixed>
     */
    private function present(array $user): array
    {
        return [
            'id'           => (int) $user['id'],
            'login_name'   => $user['login_name'],
            'display_name' => $user['display_name'],
            'is_admin'     => (int) $user['is_admin'] === 1,
            'is_enabled'   => (int) $user['is_enabled'] === 1,
        ];
    }
}
