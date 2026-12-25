<?php

use App\Commands\ResetAdminPassword;
use App\Models\UserModel;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;

/**
 * @internal
 */
final class ResetAdminPasswordCommandTest extends CIUnitTestCase
{
    use DatabaseTestTrait;

    protected $namespace = 'App';
    protected $basePath = APPPATH . 'Database';
    protected $seed = '';

    private string $originalSavePath;
    private string $sessionDir;
    private string $sessionFile;

    protected function setUp(): void
    {
        parent::setUp();
        (new UserModel())->update(1, [
            'login_name' => 'admin',
            'password_hash' => password_hash('old-password-123', PASSWORD_DEFAULT),
            'is_admin' => 1,
        ]);

        $config = config('Session');
        $this->originalSavePath = $config->savePath;
        $this->sessionDir = sys_get_temp_dir() . '/ismenos-sessions-' . bin2hex(random_bytes(6));
        mkdir($this->sessionDir);
        $config->savePath = $this->sessionDir;
        $this->sessionFile = $this->sessionDir . '/' . $config->cookieName . 'abc123';
        touch($this->sessionFile);
        touch($this->sessionDir . '/index.html');
    }

    protected function tearDown(): void
    {
        config('Session')->savePath = $this->originalSavePath;
        array_map('unlink', glob($this->sessionDir . '/*') ?: []);
        rmdir($this->sessionDir);
        parent::tearDown();
    }

    public function testResetChangesPasswordAndSignsOutSessions(): void
    {
        $command = new FakeResetAdminPasswordCommand(['new-password-456', 'new-password-456']);

        $this->assertSame(EXIT_SUCCESS, $command->run([]));
        $this->assertPasswordIs('new-password-456');
        $this->assertFileDoesNotExist($this->sessionFile);
        $this->assertFileExists($this->sessionDir . '/index.html');
    }

    public function testMismatchShortPasswordAndArgumentChangeNothing(): void
    {
        $this->assertSame(EXIT_ERROR, (new FakeResetAdminPasswordCommand(['new-password-456', 'typo-password-456']))->run([]));
        $this->assertSame(EXIT_ERROR, (new FakeResetAdminPasswordCommand(['short', 'short']))->run([]));
        $this->assertSame(EXIT_ERROR, (new FakeResetAdminPasswordCommand([]))->run(['new-password-456']));

        $this->assertPasswordIs('old-password-123');
        $this->assertFileExists($this->sessionFile);
    }

    public function testMissingAdminIsReported(): void
    {
        (new UserModel())->update(1, ['is_admin' => 0]);
        $command = new FakeResetAdminPasswordCommand(['new-password-456', 'new-password-456']);

        $this->assertSame(EXIT_ERROR, $command->run([]));
        $this->assertStringContainsString('No admin account exists yet', $command->messages[0]);
    }

    private function assertPasswordIs(string $password): void
    {
        $this->assertTrue(password_verify($password, (new UserModel())->find(1)['password_hash']));
    }
}

final class FakeResetAdminPasswordCommand extends ResetAdminPassword
{
    /** @var list<string> */
    public array $messages = [];

    /**
     * @param list<string> $inputs
     */
    public function __construct(private array $inputs)
    {
    }

    protected function isInteractive(): bool
    {
        return true;
    }

    protected function readPassword(string $prompt): string
    {
        return (string) array_shift($this->inputs);
    }

    protected function write(string $text, ?string $foreground = null): void
    {
        $this->messages[] = $text;
    }
}
