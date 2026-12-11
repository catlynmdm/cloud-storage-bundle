<?php

declare(strict_types=1);

namespace Catlyn\CloudStorageBundle\Command;

use Catlyn\CloudStorageBundle\Health\HealthChecker;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'catlyn:cloud-storage:health', description: 'Health check for monitoring. Exit code 0 = ok, 1 = warning, 2 = error')]
final class HealthCommand extends Command
{
    public function __construct(private readonly HealthChecker $health)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('no-live', null, InputOption::VALUE_NONE, 'Skip the round trip to the bucket')
            ->addOption('json', null, InputOption::VALUE_NONE, 'Print the result as JSON');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $report = $this->health->check(!$input->getOption('no-live'));

        if ($input->getOption('json')) {
            $output->writeln(json_encode($report, \JSON_PRETTY_PRINT | \JSON_UNESCAPED_SLASHES));
        } else {
            $io = new SymfonyStyle($input, $output);
            foreach ($report['checks'] as $c) {
                $tag = match ($c['status']) { 'ok' => '<info>OK  </info>', 'info' => '<fg=cyan>INFO</>', 'warning' => '<comment>WARN</comment>', default => '<error>FAIL</error>' };
                $io->writeln(sprintf('%s  %s: %s', $tag, $c['label'], $c['message']));
                if (!empty($c['fix'])) {
                    $io->writeln('      Fix: ' . $c['fix']);
                }
            }
        }

        return match ($report['status']) { 'ok' => 0, 'warning' => 1, default => 2 };
    }
}
