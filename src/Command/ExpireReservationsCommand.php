<?php

declare(strict_types=1);

namespace App\Command;

use App\Service\ReservationService;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * To run once a day (cron / scheduled task), e.g. at opening time.
 */
#[AsCommand(
    name: 'app:reservations:expire',
    description: 'Expire les mises de côté dépassées et attribue les exemplaires aux réservants suivants',
)]
final class ExpireReservationsCommand
{
    public function __construct(
        private readonly ReservationService $reservations,
        private readonly ClockInterface $clock,
    ) {
    }

    public function __invoke(SymfonyStyle $io): int
    {
        $count = $this->reservations->expireHolds();

        $io->success(sprintf(
            '%d réservation(s) expirée(s) au %s.',
            $count,
            $this->clock->now()->format('d/m/Y'),
        ));

        return Command::SUCCESS;
    }
}
