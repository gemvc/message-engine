<?php
declare(strict_types=1);

use Composer\InstalledVersions;

$root = dirname(__DIR__);
require $root . '/vendor/autoload.php';

$version = InstalledVersions::getVersion('phpunit/phpunit');
if ($version === null) {
    fwrite(STDERR, "Install development dependencies before running tests.\n");
    exit(1);
}

$arguments = [
    PHP_BINARY,
    $root . '/vendor/bin/phpunit',
    '--bootstrap',
    $root . '/vendor/autoload.php',
    '--display-notices',
    '--fail-on-notice',
];

// PHPUnit-specific notices were introduced in PHPUnit 12. Keep that
// additional quality gate when available without passing unknown flags to 11.
if (version_compare($version, '12.0.0', '>=')) {
    $arguments[] = '--display-phpunit-notices';
    $arguments[] = '--fail-on-phpunit-notice';
}

array_push($arguments, ...array_slice($argv, 1));
$arguments[] = $root . '/tests';
passthru(implode(' ', array_map('escapeshellarg', $arguments)), $status);
exit($status);
