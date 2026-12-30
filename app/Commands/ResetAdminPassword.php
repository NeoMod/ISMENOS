<?php

namespace App\Commands;

use App\Exceptions\NotFoundException;
use App\Services\AuthService;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use InvalidArgumentException;
use RuntimeException;

class ResetAdminPassword extends BaseCommand
{
    protected $group = 'Ismenos';
    protected $name = 'ismenos:reset-admin-password';
    protected $description = 'Set a new admin password and sign the admin out everywhere. Reads the password from a prompt or stdin.';
    protected $usage = 'ismenos:reset-admin-password';

    public function run(array $params)
    {
        // Not accepted as an argument: it would end up in shell history and process lists.
        if ($params !== []) {
            return $this->failure('Do not pass the password as an argument. Run the command without arguments and enter it when asked.');
        }

        $password = $this->readPassword('New admin password: ');
        if ($this->isInteractive() && $this->readPassword('Repeat password: ') !== $password) {
            return $this->failure('Passwords do not match. Nothing changed.');
        }

        try {
            $loginName = (new AuthService())->resetAdminPassword($password);
        } catch (InvalidArgumentException | NotFoundException | RuntimeException $exception) {
            return $this->failure($exception->getMessage());
        }

        $this->write(sprintf('Password updated for "%s". Signed out everywhere.', $loginName), 'green');

        return EXIT_SUCCESS;
    }

    protected function isInteractive(): bool
    {
        return stream_isatty(STDIN);
    }

    protected function readPassword(string $prompt): string
    {
        if (! $this->isInteractive()) {
            return rtrim((string) fgets(STDIN), "\r\n");
        }

        $canHide = PHP_OS_FAMILY !== 'Windows';
        fwrite(STDOUT, $prompt);
        if ($canHide) {
            shell_exec('stty -echo');
        }

        try {
            return rtrim((string) fgets(STDIN), "\r\n");
        } finally {
            if ($canHide) {
                shell_exec('stty echo');
                fwrite(STDOUT, PHP_EOL);
            }
        }
    }

    protected function write(string $text, ?string $foreground = null): void
    {
        CLI::write($text, $foreground);
    }

    private function failure(string $message): int
    {
        $this->write($message, 'red');

        return EXIT_ERROR;
    }
}
