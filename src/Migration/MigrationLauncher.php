<?php

declare(strict_types=1);

namespace Catlyn\CloudStorageBundle\Migration;

use Catlyn\CloudStorageBundle\Config\StorageTarget;
use Catlyn\Tool\Console;

/**
 * Starts a copy run as a background console process, so the browser never waits on it.
 */
class MigrationLauncher
{
    public function __construct(
        private readonly MigrationRunRepository $runs,
        private readonly string $projectDir,
        private readonly string $logDir,
    ) {
    }

    public function launch(StorageTarget $target, string $direction, bool $dryRun): array
    {
        $id = $this->runs->create($target->value, $direction, $dryRun);
        $args = ['catlyn:cloud-storage:migrate', '--storage=' . $target->value, '--direction=' . $direction, '--run-id=' . $id, '--no-interaction'];
        if ($dryRun) {
            $args[] = '--dry-run';
        }

        Console::runPhpScriptInBackground($this->projectDir . '/bin/console', $args, $this->logDir . '/catlyn-cloud-storage-migrate.log');

        return $this->runs->find($id) ?? ['id' => $id];
    }

    public function command(StorageTarget $target, string $direction, bool $dryRun): string
    {
        return sprintf('bin/console catlyn:cloud-storage:migrate --storage=%s --direction=%s%s', $target->value, $direction, $dryRun ? ' --dry-run' : '');
    }
}
