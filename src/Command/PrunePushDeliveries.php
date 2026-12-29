<?php

namespace App\Command;

use Doctrine\DBAL\Connection;
use Psr\Clock\ClockInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'app:push:prune', description: 'Remove push delivery claims older than seven days')]
final readonly class PrunePushDeliveries
{
    public function __construct(private Connection $db, private ClockInterface $clock) {}

    public function __invoke(SymfonyStyle $io): int
    {
        $count = $this->db->executeStatement(
            'DELETE FROM push_delivery WHERE created_at < ?',
            [$this->clock->now()->modify('-7 days')->getTimestamp()],
        );
        $io->success(sprintf('Removed %d expired push claims.', $count));

        return Command::SUCCESS;
    }
}
