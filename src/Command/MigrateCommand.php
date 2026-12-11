<?php

declare(strict_types=1);

namespace Catlyn\CloudStorageBundle\Command;

use Catlyn\CloudStorageBundle\Config\SettingsManager;
use Catlyn\CloudStorageBundle\Config\StorageTarget;
use Catlyn\CloudStorageBundle\Log\ActivityLog;
use Catlyn\CloudStorageBundle\Migration\MigrationOptions;
use Catlyn\CloudStorageBundle\Migration\MigrationResult;
use Catlyn\CloudStorageBundle\Migration\MigrationRunRepository;
use Catlyn\CloudStorageBundle\Migration\Migrator;
use Catlyn\CloudStorageBundle\Storage\StorageRouter;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Helper\ProgressBar;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Lock\LockFactory;

#[AsCommand(name: 'catlyn:cloud-storage:migrate', description: 'Copy files between this server and the bucket. Safe to stop and run again.')]
final class MigrateCommand extends Command
{
    public function __construct(
        private readonly Migrator $migrator,
        private readonly MigrationRunRepository $runs,
        private readonly SettingsManager $settings,
        private readonly StorageRouter $router,
        private readonly ActivityLog $log,
        private readonly ?LockFactory $locks = null,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('storage', 's', InputOption::VALUE_REQUIRED, 'asset, thumbnail, version, recycle_bin, asset_cache, or "selected" for every storage chosen in the setup', 'selected')
            ->addOption('direction', 'd', InputOption::VALUE_REQUIRED, 'to-cloud or to-local', MigrationOptions::TO_CLOUD)
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Only report what would be copied')
            ->addOption('verify', null, InputOption::VALUE_NONE, 'Compare MD5 checksums of existing files, not just sizes (slow)')
            ->addOption('delete-source', null, InputOption::VALUE_NONE, 'Delete each source file after it is safely copied')
            ->addOption('path', null, InputOption::VALUE_REQUIRED, 'Only copy this folder, e.g. /Products', '')
            ->addOption('limit', null, InputOption::VALUE_REQUIRED, 'Stop after this many files')
            ->addOption('no-count', null, InputOption::VALUE_NONE, 'Skip counting files first (faster start, no percentage)')
            ->addOption('run-id', null, InputOption::VALUE_REQUIRED, 'Internal: run started from the UI');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $settings = $this->settings->current();
        $this->settings->validate($settings);

        $direction = (string) $input->getOption('direction');
        $storageOpt = (string) $input->getOption('storage');
        $targets = $storageOpt === 'selected' ? $settings->storages() : [StorageTarget::tryFrom($storageOpt)];
        if (\in_array(null, $targets, true) || $targets === []) {
            $io->error('Unknown storage. Use one of: ' . implode(', ', StorageTarget::values()) . ' or "selected".');

            return Command::INVALID;
        }

        if ($input->getOption('delete-source') && !$input->getOption('dry-run') && $input->isInteractive()
            && !$io->confirm('Delete each source file after copying? Make sure you have a backup.', false)) {
            return Command::SUCCESS;
        }

        $options = new MigrationOptions(
            direction: $direction,
            dryRun: (bool) $input->getOption('dry-run'),
            verifyChecksum: (bool) $input->getOption('verify'),
            deleteSource: (bool) $input->getOption('delete-source'),
            path: (string) $input->getOption('path'),
            limit: $input->getOption('limit') !== null ? max(1, (int) $input->getOption('limit')) : null,
            count: !$input->getOption('no-count'),
        );

        $exit = Command::SUCCESS;
        foreach ($targets as $target) {
            if (!$this->router->hasLocal($target)) {
                $io->warning(sprintf('Storage "%s" is not defined in this installation, skipped.', $target->value));
                continue;
            }

            $lock = $this->locks?->createLock('catlyn_cloud_storage_migrate_' . $target->value, 3600 * 12);
            if ($lock && !$lock->acquire()) {
                $io->warning(sprintf('Another copy of "%s" is already running, skipped.', $target->value));
                $exit = Command::FAILURE;
                continue;
            }

            try {
                $exit = max($exit, $this->runOne($io, $output, $target, $options, $input->getOption('run-id') && \count($targets) === 1 ? (int) $input->getOption('run-id') : null));
            } finally {
                $lock?->release();
            }
        }

        return $exit;
    }

    private function runOne(SymfonyStyle $io, OutputInterface $output, StorageTarget $target, MigrationOptions $options, ?int $runId): int
    {
        $runId ??= $this->runs->create($target->value, $options->direction, $options->dryRun, 'running');
        $io->section(sprintf('%s: %s%s', $target->label(), $options->direction === MigrationOptions::TO_CLOUD ? 'local disk → bucket' : 'bucket → local disk', $options->dryRun ? ' (dry run)' : ''));

        $bar = new ProgressBar($output);
        $bar->setFormat(' %current%/%max% [%bar%] %percent:3s%% %elapsed:6s% %message%');
        $bar->setMessage('');
        $bar->minSecondsBetweenRedraws(0.2);

        $onProgress = static function (MigrationResult $r, ?string $path) use ($bar) {
            if ($r->total !== null && $bar->getMaxSteps() !== $r->total) {
                $bar->setMaxSteps($r->total);
            }
            $bar->setProgress($r->processed());
            $bar->setMessage(sprintf('copied %d, skipped %d, failed %d', $r->copied, $r->skipped, $r->failed));
        };

        try {
            $result = $this->migrator->run($target, $options, $runId, $onProgress);
        } catch (\Throwable $e) {
            $bar->clear();
            $io->error($e->getMessage());
            $this->log->record('migration.failed', sprintf('Copy of %s failed (run #%d): %s', $target->value, $runId, $e->getMessage()), 'error', ['run' => $runId], null, 'console');

            return Command::FAILURE;
        }

        $bar->finish();
        $io->newLine(2);
        $io->definitionList(
            ['Copied' => sprintf('%d files (%s)', $result->copied, $this->bytes($result->bytes))],
            ['Already there' => (string) $result->skipped],
            ['Failed' => (string) $result->failed],
        );
        foreach (\array_slice($result->failures, 0, 10) as $f) {
            $io->writeln(sprintf('  <error>✘</error> %s  %s', $f['path'], $f['error']));
        }

        $summary = sprintf('Copy of %s %s: %d copied, %d already there, %d failed (run #%d).', $target->value, $result->stopped ? 'stopped' : 'finished', $result->copied, $result->skipped, $result->failed, $runId);
        $this->log->record('migration.finished', $summary, $result->failed ? 'warning' : 'info', ['run' => $runId], null, 'console');

        if ($result->stopped) {
            $io->note('Stopped on request. Run the same command again to continue.');
        } elseif ($result->failed) {
            $io->warning('Some files failed. Run the same command again to retry them, finished files are skipped.');

            return Command::FAILURE;
        } else {
            $io->success($options->dryRun ? 'Dry run finished, nothing was copied.' : 'Done.');
        }

        return Command::SUCCESS;
    }

    private function bytes(int $b): string
    {
        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        $i = 0;
        for ($v = (float) $b; $v >= 1024 && $i < 4; $v /= 1024) {
            ++$i;
        }

        return sprintf('%.1f %s', $b / (1024 ** $i), $units[$i]);
    }
}
