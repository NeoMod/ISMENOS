<?php

namespace App\Services;

use App\Models\RememberTokenModel;
use App\Models\UserModel;
use App\Exceptions\NotFoundException;
use CodeIgniter\Session\Session;
use InvalidArgumentException;
use RuntimeException;

class AuthService
{
    public const SESSION_USER_ID = 'ismenos_auth_user_id';
    /** Fingerprint of the password in use at sign-in, so changing it signs out every other session. */
    public const SESSION_STAMP = 'ismenos_auth_stamp';
    public const REMEMBER_COOKIE = 'ismenos_remember';
    public const REMEMBER_DAYS = 30;
    public const MIN_PASSWORD_LENGTH = 12;
    private const DUMMY_HASH = '$2y$12$xRuEBKA3FNW98UkFeWK70e/AVkeXqKsEGSMukEkQ8kVF22xo4D.la';

    private string $lastError = 'Invalid login.';

    public function __construct(
        private readonly UserModel $users = new UserModel(),
        ?Session $session = null,
        private readonly RememberTokenModel $rememberTokens = new RememberTokenModel(),
    ) {
        $this->session = $session ?? service('session');
    }

    private readonly Session $session;

    public function currentUser(): ?array
    {
        $userId = (int) $this->session->get(self::SESSION_USER_ID);
        if ($userId < 1) {
            return $this->restoreRememberedUser();
        }

        $user = $this->users->where('is_enabled', 1)->find($userId);
        if ($user === null || ! hash_equals(self::stamp($user), (string) $this->session->get(self::SESSION_STAMP))) {
            $this->session->remove([self::SESSION_USER_ID, self::SESSION_STAMP]);

            return null;
        }

        return $user;
    }

    public function check(): bool
    {
        return $this->currentUser() !== null;
    }

    public function attemptLogin(string $loginName, string $password, bool $remember = false): bool
    {
        $this->bootstrapAdminFromEnv();

        $loginName = trim($loginName);
        if ($loginName === '' || $password === '') {
            $this->lastError = 'Login name and password are required.';

            return false;
        }

        $user = $this->users->where('login_name', $loginName)->first();
        // Verify against a dummy hash too, so response time does not reveal which names exist.
        $valid = password_verify($password, (string) ($user['password_hash'] ?? '') ?: self::DUMMY_HASH);

        if ($user === null || ! $valid) {
            $this->lastError = $this->adminConfigured()
                ? 'Invalid login.'
                : 'Admin login not configured. Set ISMENOS_ADMIN_USERNAME and ISMENOS_ADMIN_PASSWORD or ISMENOS_ADMIN_PASSWORD_HASH.';

            return false;
        }

        if ((int) $user['is_enabled'] !== 1) {
            $this->lastError = 'This account is turned off. Ask your admin to turn it on.';

            return false;
        }

        // Drop this browser's earlier token, or it could later bring back a different person.
        $this->forgetBrowser();
        $this->startSession($user);
        if ($remember) {
            $this->rememberBrowser($user);
        }

        return true;
    }

    /**
     * @param array<string, mixed> $user
     *
     * @return array<string, int|string>
     */
    public static function sessionData(array $user): array
    {
        return [
            self::SESSION_USER_ID => (int) $user['id'],
            self::SESSION_STAMP   => self::stamp($user),
        ];
    }

    public function logout(): void
    {
        $this->forgetBrowser();
        $this->session->remove([self::SESSION_USER_ID, self::SESSION_STAMP]);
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
     * Sets a new admin password and signs the admin out everywhere.
     *
     * @return string login name of the updated admin
     */
    public function resetAdminPassword(string $password): string
    {
        $admin = $this->configuredAdmin();
        if ($admin === null) {
            throw new NotFoundException('No admin account exists yet. The first login creates it from the ISMENOS_ADMIN_* environment values.');
        }

        $this->setPassword((int) $admin['id'], $password);

        return (string) $admin['login_name'];
    }

    /**
     * Changes the signed-in user's own password and keeps only this browser signed in.
     */
    public function changeOwnPassword(string $currentPassword, string $newPassword): void
    {
        $user = $this->currentUser() ?? throw new RuntimeException('Authentication required.');
        if (! password_verify($currentPassword, (string) $user['password_hash'])) {
            throw new InvalidArgumentException('current_password is incorrect.');
        }

        $this->setPassword((int) $user['id'], $newPassword);
        $updated = $this->users->find((int) $user['id']);
        $this->startSession($updated);

        $tokenHash = $this->browserTokenHash();
        if ($tokenHash !== null) {
            $this->rememberTokens
                ->where(['token_hash' => $tokenHash, 'user_id' => (int) $user['id'], 'auth_stamp' => self::stamp($user)])
                ->set('auth_stamp', self::stamp($updated))
                ->update();
        }
    }

    /**
     * Existing sessions and remembered browsers stop working because their password fingerprint no longer matches.
     */
    public function setPassword(int $userId, string $password): void
    {
        if (! $this->users->update($userId, ['password_hash' => self::hashPassword($password)])) {
            throw new RuntimeException('Failed to save the new password.');
        }
    }

    public static function hashPassword(string $password): string
    {
        if (mb_strlen($password) < self::MIN_PASSWORD_LENGTH) {
            throw new InvalidArgumentException(sprintf('Password must be at least %d characters.', self::MIN_PASSWORD_LENGTH));
        }

        return password_hash($password, PASSWORD_DEFAULT);
    }

    /**
     * @param array<string, mixed> $user
     */
    private static function stamp(array $user): string
    {
        return hash('sha256', (string) ($user['password_hash'] ?? ''));
    }

    /**
     * @param array<string, mixed> $user
     */
    private function startSession(array $user): void
    {
        $this->session->regenerate();
        $this->session->set(self::sessionData($user));
    }

    /**
     * Signs in from the "remember me" cookie once the session is gone. The token is not rotated,
     * so requests the app sends in parallel can all use it.
     */
    private function restoreRememberedUser(): ?array
    {
        $tokenHash = $this->browserTokenHash();
        if ($tokenHash === null) {
            return null;
        }

        $token = $this->rememberTokens
            ->where('token_hash', $tokenHash)
            ->where('expires_at >', gmdate('Y-m-d H:i:s'))
            ->first();
        if ($token === null) {
            return null;
        }

        $user = $this->users->where('is_enabled', 1)->find((int) $token['user_id']);
        if ($user === null || ! hash_equals(self::stamp($user), (string) $token['auth_stamp'])) {
            return null;
        }

        $this->startSession($user);

        return $user;
    }

    /**
     * @param array<string, mixed> $user
     */
    private function rememberBrowser(array $user): void
    {
        $this->rememberTokens->where('expires_at <=', gmdate('Y-m-d H:i:s'))->delete();

        $token = bin2hex(random_bytes(32));
        $lifetime = self::REMEMBER_DAYS * DAY;
        $this->rememberTokens->insert([
            'user_id'    => (int) $user['id'],
            'token_hash' => hash('sha256', $token),
            'auth_stamp' => self::stamp($user),
            'expires_at' => gmdate('Y-m-d H:i:s', time() + $lifetime),
        ]);
        // Secure, HttpOnly and SameSite come from Config\Cookie.
        service('response')->setCookie(self::REMEMBER_COOKIE, $token, $lifetime);
    }

    private function forgetBrowser(): void
    {
        $tokenHash = $this->browserTokenHash();
        if ($tokenHash === null) {
            return;
        }

        $this->rememberTokens->where('token_hash', $tokenHash)->delete();
        service('response')->deleteCookie(self::REMEMBER_COOKIE);
    }

    private function browserTokenHash(): ?string
    {
        $token = service('request')->getCookie(self::REMEMBER_COOKIE);

        return is_string($token) && $token !== '' ? hash('sha256', $token) : null;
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
