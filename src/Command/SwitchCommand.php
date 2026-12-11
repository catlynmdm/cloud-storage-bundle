<?php

declare(strict_types=1);

namespace Catlyn\CloudStorageBundle\Command;

use Catlyn\CloudStorageBundle\Config\SettingsManager;
use Catlyn\CloudStorageBundle\Storage\ConnectionTester;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'catlyn:cloud-storage:switch', description: 'Turn cloud storage on or off (on runs a connection test first)')]
final class SwitchCommand extends Command
{
    public function __construct(
        private readonly SettingsManager $settings,
        private readonly ConnectionTester $tester,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument('state', InputArgument::REQUIRED, 'on or off');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $state = strtolower((string) $input->getArgument('state'));
        if (!\in_array($state, ['on', 'off'], true)) {
            $io->error('Use "on" or "off".');

            return Command::INVALID;
        }

        if ($state === 'on') {
            $candidate = $this->settings->current()->with(['enabled' => true]);
            $this->settings->validate($candidate);
            $test = $this->tester->test($candidate);
            if (!$test['ok']) {
                $io->error('Connection test failed, cloud storage stays off. Run catlyn:cloud-storage:test for details.');

                return Command::FAILURE;
            }
        }

        $this->settings->setEnabled($state === 'on', null, 'console');
        $io->success($state === 'on' ? 'Cloud storage is on.' : 'Cloud storage is off. Files are served from this server again.');

        return Command::SUCCESS;
    }
}
