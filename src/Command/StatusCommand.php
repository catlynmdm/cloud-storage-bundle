<?php

declare(strict_types=1);

namespace Catlyn\CloudStorageBundle\Command;

use Catlyn\CloudStorageBundle\Config\SettingsManager;
use Catlyn\CloudStorageBundle\Migration\MigrationRunRepository;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'catlyn:cloud-storage:status', description: 'Show the cloud storage setup and recent copy runs')]
final class StatusCommand extends Command
{
    public function __construct(
        private readonly SettingsManager $settings,
        private readonly MigrationRunRepository $runs,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $s = $this->settings->current();

        $io->title('Catlyn cloud storage');
        $io->definitionList(
            ['Status' => $s->isEnabled() ? '<info>On</info>' : '<comment>Off (local disk)</comment>'],
            ['Provider' => $s->provider()->label() . ($s->provider()->isInstalled() ? '' : ' <error>package missing</error>')],
            ['Bucket / container' => $s->bucket() ?: '-'],
            ['Prefix' => $s->prefix() ?: '(bucket root)'],
            ['In the cloud' => implode(', ', array_map(static fn ($t) => $t->value, $s->storages())) ?: '-'],
            ['Local read fallback' => $s->readFallback() ? 'on' : 'off'],
            ['Delivery' => $s->deliveryMode()->value . ($s->cdnBaseUrl() ? ' (' . $s->cdnBaseUrl() . ')' : '')],
        );

        $rows = array_map(static fn ($r) => [
            $r['id'], $r['storage'], $r['direction'], $r['status'] . ($r['dry_run'] ? ' (dry run)' : ''),
            $r['copied'], $r['skipped'], $r['failed'], $r['percent'] !== null ? $r['percent'] . '%' : '-', $r['updated_at'],
        ], $this->runs->latest(10));
        if ($rows) {
            $io->section('Recent copy runs');
            $io->table(['#', 'Storage', 'Direction', 'Status', 'Copied', 'Skipped', 'Failed', 'Done', 'Updated'], $rows);
        }

        return Command::SUCCESS;
    }
}
