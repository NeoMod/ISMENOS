<?php

namespace App\Services;

use App\Models\UserModel;
use App\Exceptions\NotFoundException;
use CodeIgniter\Session\Session;
use InvalidArgumentException;
use RuntimeException;

class AuthService
{
    public const SESSION_USER_ID = 'ismenos_auth_user_id';
    public const SESSION_IS_ADMIN = 'ismenos_auth_is_admin';
    public const MIN_PASSWORD_LENGTH = 12;

    private string $lastError = 'Invalid login.';

    public function __construct(
        private readonly UserModel $users = new UserModel(),
        ?Session $session = null,
    ) {
        $this->session = $session ?? service('session');
    }

    private readonly Session $session;

    public function currentUser(): ?array
    {
        $userId = (int) $this->session->get(self::SESSION_USER_ID);
        $isAdmin = $this->session->get(self::SESSION_IS_ADMIN) === true;

        if ($userId < 1 || ! $isAdmin) {
            return null;
        }

        $user = $this->users->find($userId);
        if ($user === null) {
            $this->logout();

            return null;
        }

        return $user;
    }

    public function check(): bool
    {
        return $this->currentUser() !== null;
    }

    public function attemptLogin(string $loginName, string $password): bool
    {
        $this->bootstrapAdminFromEnv();

        $loginName = trim($loginName);
        if ($loginName === '' || $password === '') {
            $this->lastError = 'Login name and password are required.';

            return false;
        }

        $user = $this->users
            ->where('login_name', $loginName)
            ->where('is_admin', 1)
            ->first();

        if ($user === null || empty($user['password_hash'])) {
            $this->lastError = $this->adminConfigured()
                ? 'Invalid login.'
                : 'Admin login not configured. Set ISMENOS_ADMIN_USERNAME and ISMENOS_ADMIN_PASSWORD or ISMENOS_ADMIN_PASSWORD_HASH.';

            return false;
        }

        if (! password_verify($password, (string) $user['password_hash'])) {
            $this->lastError = 'Invalid login.';

            return false;
        }

        $this->session->regenerate();
        $this->session->set([
            self::SESSION_USER_ID => (int) $user['id'],
            self::SESSION_IS_ADMIN => true,
        ]);

        return true;
    }

    public function logout(): void
    {
        $this->session->remove([self::SESSION_USER_ID, self::SESSION_IS_ADMIN]);
        $this->session->destroy();
    }

    public function adminConfigured(): bool
    {
        $this->bootstrapAdminFromEnv();

        return $this->configuredAdmin() !== null;
    }

    public function lastError(): string
    {
        return $this->lastError;
    }

    public function bootstrapAdminFromEnv(): void
    {
        if ($this->configuredAdmin() !== null) {
            return;
        }

        $loginName = trim((string) (getenv('ISMENOS_ADMIN_USERNAME') ?: ''));
        $passwordHash = trim((string) (getenv('ISMENOS_ADMIN_PASSWORD_HASH') ?: ''));
        $password = (string) (getenv('ISMENOS_ADMIN_PASSWORD') ?: '');

        if ($loginName === '' || ($passwordHash === '' && $password === '')) {
            return;
        }

        if ($passwordHash === '') {
            $passwordHash = password_hash($password, PASSWORD_DEFAULT);
        }

        $user = $this->users->where('login_name', $loginName)->first() ?? $this->users->orderBy('id', 'ASC')->first();
        $payload = [
            'display_name' => $user['display_name'] ?? $loginName,
            'login_name' => $loginName,
            'password_hash' => $passwordHash,
            'is_admin' => 1,
            'timezone' => $user['timezone'] ?? 'UTC',
            'daily_target_ml' => $user['daily_target_ml'] ?? 2000,
            'preferred_unit' => $user['preferred_unit'] ?? 'ml',
            'theme' => $user['theme'] ?? 'system',
        ];

        if ($user !== null) {
            $this->users->update((int) $user['id'], $payload);

            return;
        }

        $this->users->insert($payload, true);
    }

    /**
     * Sets a new admin password and signs out every existing session.
     *
     * @return string login name of the updated admin
     */
    public function resetAdminPassword(string $password): string
    {
        if (mb_strlen($password) < self::MIN_PASSWORD_LENGTH) {
            throw new InvalidArgumentException(sprintf('Password must be at least %d characters.', self::MIN_PASSWORD_LENGTH));
        }

        $admin = $this->configuredAdmin();
        if ($admin === null) {
            throw new NotFoundException('No admin account exists yet. The first login creates it from the ISMENOS_ADMIN_* environment values.');
        }

        if (! $this->users->update((int) $admin['id'], ['password_hash' => password_hash($password, PASSWORD_DEFAULT)])) {
            throw new RuntimeException('Failed to save the new password.');
        }

        $this->destroyAllSessions();

        return (string) $admin['login_name'];
    }

    private function destroyAllSessions(): void
    {
        $config = config('Session');
        foreach (glob($config->savePath . '/' . $config->cookieName . '*') ?: [] as $file) {
            if (! @unlink($file) && is_file($file)) {
                throw new RuntimeException('Password changed, but some sessions could not be signed out. Check permissions on the session directory and run the command again.');
            }
        }
    }

    private function configuredAdmin(): ?array
    {
        $user = $this->users->where('is_admin', 1)->first();
        if ($user === null || empty($user['password_hash'])) {
            return null;
        }

        return $user;
    }
}
