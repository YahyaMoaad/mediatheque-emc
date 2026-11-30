<?php

declare(strict_types=1);

namespace App\DataFixtures;

use App\Entity\Member;
use App\Entity\MembershipPlan;
use App\Entity\Site;
use App\Entity\Subscription;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Common\DataFixtures\DependentFixtureInterface;
use Doctrine\Persistence\ObjectManager;
use Faker\Factory;
use Faker\Generator;

/**
 * ~150 fictitious members. ~85% hold an active subscription (some with a previous, expired one);
 * the others only have an expired subscription.
 */
class MemberFixtures extends Fixture implements DependentFixtureInterface
{
    public const DEMO_MEMBER = 'member-demo';
    private const COUNT = 150;

    private const FIRST_NAMES = ['Youssef', 'Fatima Zahra', 'Mohamed', 'Khadija', 'Amine', 'Salma', 'Omar', 'Imane', 'Hamza', 'Nadia', 'Mehdi', 'Hajar', 'Karim', 'Sanaa', 'Anas', 'Meryem', 'Reda', 'Zineb', 'Ayoub', 'Houda', 'Ilyas', 'Laila', 'Othmane', 'Kenza', 'Yassine', 'Rim', 'Soufiane', 'Ghita', 'Badr', 'Asmae', 'Nabil', 'Wiam', 'Adil', 'Siham', 'Taha', 'Loubna'];
    private const LAST_NAMES = ['Alaoui', 'Bennani', 'El Idrissi', 'Tazi', 'Berrada', 'Amrani', 'Ouazzani', 'Lahlou', 'Naciri', 'Kettani', 'Bouzid', 'Ait Lahcen', 'Oubella', 'Id Brahim', 'Agourram', 'El Fassi', 'Benali', 'Chakir', 'Ezzahraoui', 'Boutaleb', 'Ait Ouahmane', 'Outaleb', 'Elmoudni', 'Haddioui', 'Sabri', 'Rachidi', 'Moussaoui', 'Belkadi', 'Akhiat', 'Bakkali'];
    private const QUARTERS = ['Talborjt', 'Dakhla', 'Hay Mohammadi', 'Les Amicales', 'Founty', 'Charaf', 'Hay Salam', 'Bensergao', 'Anza', 'Tikiouine'];
    private const STREETS = ['rue', 'avenue', 'boulevard', 'impasse'];

    private Generator $faker;

    public function getDependencies(): array
    {
        return [SiteFixtures::class, PlanFixtures::class];
    }

    public function load(ObjectManager $manager): void
    {
        $this->faker = Factory::create('fr_FR');
        $this->faker->seed(2027);
        $today = new \DateTimeImmutable('today');

        $sites = [$this->getReference(SiteFixtures::TALBORJT, Site::class), $this->getReference(SiteFixtures::DAKHLA, Site::class)];
        $standard = $this->getReference(PlanFixtures::STANDARD, MembershipPlan::class);
        $youth = $this->getReference(PlanFixtures::YOUTH, MembershipPlan::class);
        $family = $this->getReference(PlanFixtures::FAMILY, MembershipPlan::class);

        // Demo member linked to adherent@mediatheque.test: Standard plan, active for 4 months.
        $demo = $this->member(1, $sites[0], 'Salma', 'Bennani', $today->modify('-34 years'));
        $demo->setEmail('adherent@mediatheque.test')->setRegisteredAt($today->modify('-16 months'));
        $this->subscribe($manager, $demo, $standard, $today->modify('-16 months'));
        $this->subscribe($manager, $demo, $standard, $today->modify('-4 months'));
        $manager->persist($demo);
        $this->addReference(self::DEMO_MEMBER, $demo);

        for ($i = 2; $i <= self::COUNT; ++$i) {
            $plan = $this->faker->randomElement([$standard, $standard, $standard, $standard, $standard, $standard, $youth, $youth, $youth, $family, $family]);
            $birthDate = $plan === $youth
                ? $today->modify(sprintf('-%d days', $this->faker->numberBetween(8 * 365, 17 * 365)))
                : ($this->faker->boolean(70) ? $today->modify(sprintf('-%d days', $this->faker->numberBetween(19 * 365, 75 * 365))) : null);

            $member = $this->member($i, $this->faker->randomElement($sites), $this->firstName(), $this->lastName(), $birthDate);

            if ($this->faker->boolean(85)) {
                // Active subscription started 0 to 11 months ago, sometimes renewing an older one.
                $start = $today->modify(sprintf('-%d days', $this->faker->numberBetween(0, 330)));
                if ($this->faker->boolean(35)) {
                    $this->subscribe($manager, $member, $plan, $start->modify('-1 year'));
                    $member->setRegisteredAt($start->modify('-1 year'));
                } else {
                    $member->setRegisteredAt($start);
                }
                $this->subscribe($manager, $member, $plan, $start);
            } else {
                // Expired: ended between 1 and 11 months ago.
                $start = $today->modify(sprintf('-%d days', $this->faker->numberBetween(400, 700)));
                $member->setRegisteredAt($start);
                $this->subscribe($manager, $member, $plan, $start);
            }

            $manager->persist($member);
        }

        $manager->flush();
    }

    private function member(int $index, Site $site, string $firstName, string $lastName, ?\DateTimeImmutable $birthDate): Member
    {
        $ascii = transliterator_transliterate('Any-Latin; Latin-ASCII; Lower()', $firstName.'.'.$lastName) ?: 'adherent';
        $slug = preg_replace('/[^a-z.]/', '', $ascii);

        return (new Member())
            ->setHomeSite($site)
            ->setCardNumber(sprintf('A%06d', $index))
            ->setFirstName($firstName)
            ->setLastName($lastName)
            ->setBirthDate($birthDate)
            // example.com is reserved for documentation: no real mailbox can be reached.
            ->setEmail($this->faker->boolean(85) ? sprintf('%s%d@example.com', $slug, $index) : null)
            ->setPhone($this->faker->boolean(80) ? sprintf('06 %02d %02d %02d %02d', ...array_map(fn () => $this->faker->numberBetween(0, 99), range(1, 4))) : null)
            ->setAddress(sprintf('%d %s %s, %s, Agadir', $this->faker->numberBetween(1, 180), $this->faker->randomElement(self::STREETS), $this->faker->lastName(), $this->faker->randomElement(self::QUARTERS)));
    }

    private function subscribe(ObjectManager $manager, Member $member, MembershipPlan $plan, \DateTimeImmutable $start): void
    {
        $subscription = (new Subscription())
            ->setPlan($plan)
            ->setStartsOn($start)
            ->setEndsOn($start->modify('+1 year -1 day'))
            ->setPaidCents($plan->getAnnualFeeCents());
        $member->addSubscription($subscription);
        $manager->persist($subscription);
    }

    /** Mix of Moroccan and French first names (fictitious combinations). */
    private function firstName(): string
    {
        return $this->faker->boolean(75) ? $this->faker->randomElement(self::FIRST_NAMES) : $this->faker->firstName();
    }

    private function lastName(): string
    {
        return $this->faker->boolean(75) ? $this->faker->randomElement(self::LAST_NAMES) : $this->faker->lastName();
    }
}
