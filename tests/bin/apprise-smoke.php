<?php

declare(strict_types=1);

$enabled = filter_var(getenv('APPRISE_INTEGRATION_TESTS') ?: 'false', FILTER_VALIDATE_BOOL) === true;

if (! $enabled) {
    fwrite(STDOUT, "Apprise smoke test skipped\n");
    exit(0);
}

$apiUrl = trim((string) (getenv('APPRISE_API_URL') ?: ''));
$target = trim((string) (getenv('APPRISE_TEST_TARGET') ?: ''));

$missing = [];
if ($apiUrl === '') {
    $missing[] = 'APPRISE_API_URL';
}
if ($target === '') {
    $missing[] = 'APPRISE_TEST_TARGET';
}

if ($missing !== []) {
    fwrite(STDERR, 'Apprise smoke test requires: ' . implode(', ', $missing) . PHP_EOL);
    exit(1);
}

$phpunit = __DIR__ . '/../../vendor/bin/phpunit';
if (! is_file($phpunit)) {
    fwrite(STDERR, "phpunit binary not found at vendor/bin/phpunit\n");
    exit(1);
}

$command = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($phpunit) . ' --no-coverage --group apprise-integration';
passthru($command, $exitCode);
exit($exitCode);
