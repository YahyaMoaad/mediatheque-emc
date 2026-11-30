<?php

declare(strict_types=1);

namespace App\DataFixtures;

use App\Entity\MembershipPlan;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Persistence\ObjectManager;

class PlanFixtures extends Fixture
{
    public const STANDARD = 'plan-STANDARD';
    public const YOUTH = 'plan-JEUNE';
    public const FAMILY = 'plan-FAMILLE';

    public function load(ObjectManager $manager): void
    {
        // [code, name, maxLoans, loanDays, maxRenewals, maxReservations, annualFee, dailyFine, fineCap] (amounts in cents)
        $plans = [
            self::STANDARD => ['STANDARD', 'Standard', 6, 21, 1, 3, 10000, 200, 3000],
            self::YOUTH => ['JEUNE', 'Jeune (moins de 18 ans)', 4, 21, 1, 2, 0, 0, 0],
            self::FAMILY => ['FAMILLE', 'Famille', 12, 28, 2, 6, 20000, 200, 3000],
        ];

        foreach ($plans as $reference => [$code, $name, $maxLoans, $loanDays, $maxRenewals, $maxReservations, $fee, $dailyFine, $cap]) {
            $plan = (new MembershipPlan())
                ->setCode($code)
                ->setName($name)
                ->setMaxLoans($maxLoans)
                ->setLoanDays($loanDays)
                ->setMaxRenewals($maxRenewals)
                ->setMaxReservations($maxReservations)
                ->setAnnualFeeCents($fee)
                ->setDailyFineCents($dailyFine)
                ->setFineCapCents($cap);
            $manager->persist($plan);
            $this->addReference($reference, $plan);
        }

        $manager->flush();
    }
}
