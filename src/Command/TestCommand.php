<?php

declare(strict_types=1);

namespace Catlyn\CloudStorageBundle\Command;

use Catlyn\CloudStorageBundle\Config\SettingsManager;
use Catlyn\CloudStorageBundle\Exception\ValidationException;
use Catlyn\CloudStorageBundle\Storage\ConnectionTester;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'catlyn:cloud-storage:test', description: 'Upload, read and delete a test file with the saved settings')]
final class TestCommand extends Command
{
    public function __construct(
        private readonly SettingsManager $settings,
        private readonly ConnectionTester $tester,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $s = $this->settings->current();

        try {
            $this->settings->validate($s);
        } catch (ValidationException $e) {
            $io->error(array_values($e->getErrors()));

            return Command::INVALID;
        }

        $result = $this->tester->test($s);
        foreach ($result['steps'] as $step) {
            $mark = match ($step['status']) { 'ok' => '<info>✔</info>', 'warning' => '<comment>!</comment>', default => '<error>✘</error>' };
            $io->writeln(sprintf(' %s %s <fg=gray>(%d ms)</>', $mark, $step['label'], $step['ms']));
            if ($step['status'] !== 'ok' || $output->isVerbose()) {
                foreach (array_filter([$step['message'] ?? null, isset($step['fix']) ? 'Fix: ' . $step['fix'] : null, $output->isVerbose() ? ($step['detail'] ?? null) : null]) as $line) {
                    $io->writeln('     ' . $line);
                }
            }
        }

        $result['ok'] ? $io->success(sprintf('Connection works (%d ms).', $result['durationMs'])) : $io->error('Connection test failed.');

        return $result['ok'] ? Command::SUCCESS : Command::FAILURE;
    }
}
