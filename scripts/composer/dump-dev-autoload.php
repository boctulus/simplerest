<?php
declare(strict_types=1);

/*
 * Root-only post-autoload-dump hook for the canonical development checkout.
 * scripts/pack/build-core.php removes the "scripts" section from the curated
 * core manifest, so this file never reaches installed consumers.
 *
 * A plain `composer dump-autoload` (or install/update) in this checkout would
 * generate a core-only autoloader with no local packages under packages/, and
 * the application would fatal on the first split package (i18n, ACL, ...).
 * Re-dump with composer-dev.json so the effective autoloader matches the
 * monorepo. No-op outside the monorepo (no packages/ tree) and when the
 * caller already selected composer-dev.json.
 */

if (getenv('SIMPLEREST_DEV_AUTOLOAD_DONE') === '1') {
    exit(0);
}

$root = dirname(__DIR__, 2);

if (!is_dir($root . '/packages/boctulus/simplerest-i18n')
    || !is_file($root . '/composer-dev.json')) {
    exit(0);
}

$composerFile = str_replace('\\', '/', (string) (getenv('COMPOSER') ?: ''));
if ($composerFile !== '' && basename($composerFile) === 'composer-dev.json') {
    exit(0);
}

putenv('COMPOSER=composer-dev.json');
putenv('SIMPLEREST_DEV_AUTOLOAD_DONE=1');
chdir($root);

echo "[dev] Re-dumping autoload with composer-dev.json (local packages)\n";
passthru('composer dump-autoload --no-interaction', $exitCode);

if ($exitCode !== 0) {
    fwrite(STDERR, "[dev] composer-dev.json autoload dump failed with exit code {$exitCode}\n");
}

exit($exitCode);
