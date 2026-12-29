<?php

namespace App\Command;

use App\Notification\WebPushKeys;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'app:push:generate-keys', description: 'Print a new private WEB_PUSH_KEYS setting for the server and worker')]
final class GeneratePushKeys
{
    public function __invoke(OutputInterface $output): int
    {
        $output->writeln('WEB_PUSH_KEYS='.WebPushKeys::generate());
        return Command::SUCCESS;
    }
}
