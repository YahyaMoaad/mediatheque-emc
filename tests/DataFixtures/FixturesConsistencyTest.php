<?php

declare(strict_types=1);

namespace App\Tests\DataFixtures;

use App\DataFixtures\UserFixtures;
use App\Entity\Copy;
use App\Entity\Edition;
use App\Entity\Member;
use App\Entity\User;
use App\Tests\Support\LoadsDemoFixtures;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/**
 * The demo data must respect the business invariants it is meant to illustrate.
 */
final class FixturesConsistencyTest extends KernelTestCase
{
    use LoadsDemoFixtures;

    private Connection $db;

    protected function setUp(): void
    {
        self::bootKernel();
        self::loadDemoFixtures(self::getContainer());
        $this->db = self::getContainer()->get(Connection::class);
    }

    public function testVolumesAreRealistic(): void
    {
        self::assertSame(2, $this->scalar('SELECT COUNT(*) FROM site'));
        self::assertSame(3, $this->scalar('SELECT COUNT(*) FROM membership_plan'));
        self::assertGreaterThanOrEqual(300, $this->scalar('SELECT COUNT(*) FROM edition'));
        self::assertGreaterThanOrEqual(550, $this->scalar('SELECT COUNT(*) FROM copy'));
        self::assertSame(150, $this->scalar('SELECT COUNT(*) FROM `member`'));
        self::assertGreaterThanOrEqual(100, $this->scalar("SELECT COUNT(*) FROM loan WHERE status = 'ONGOING'"));
        self::assertGreaterThan(0, $this->scalar("SELECT COUNT(*) FROM loan WHERE status = 'ONGOING' AND due_on < CURDATE()"), 'some loans are overdue');
        self::assertGreaterThan(0, $this->scalar("SELECT COUNT(*) FROM reservation WHERE status = 'PENDING'"));
        self::assertSame(1, $this->scalar("SELECT COUNT(*) FROM transfer WHERE status = 'IN_TRANSIT'"));
        self::assertSame(1, $this->scalar("SELECT COUNT(*) FROM copy WHERE status = 'LOST'"));
        self::assertSame(1, $this->scalar("SELECT COUNT(*) FROM copy WHERE physical_state = 'DAMAGED'"));
        self::assertGreaterThan(0, $this->scalar('SELECT COUNT(*) FROM fine WHERE paid_at IS NOT NULL'));
        self::assertGreaterThan(0, $this->scalar('SELECT COUNT(*) FROM fine WHERE paid_at IS NULL AND waived_at IS NULL'));
    }

    public function testCopyStatusesMatchLoansAndReservations(): void
    {
        self::assertSame(
            $this->scalar("SELECT COUNT(*) FROM loan WHERE status = 'ONGOING'"),
            $this->scalar("SELECT COUNT(*) FROM copy WHERE status = 'ON_LOAN'"),
        );
        self::assertSame(0, $this->scalar("SELECT COUNT(*) FROM copy c WHERE c.status = 'ON_LOAN' AND NOT EXISTS (SELECT 1 FROM loan l WHERE l.copy_id = c.id AND l.status = 'ONGOING')"));
        self::assertSame(0, $this->scalar("SELECT COUNT(*) FROM (SELECT copy_id FROM loan WHERE status = 'ONGOING' GROUP BY copy_id HAVING COUNT(*) > 1) x"));
        self::assertSame(0, $this->scalar("SELECT COUNT(*) FROM copy c WHERE c.status = 'ON_HOLD' AND NOT EXISTS (SELECT 1 FROM reservation r WHERE r.copy_id = c.id AND r.status = 'READY')"));
        self::assertSame(
            $this->scalar("SELECT COUNT(*) FROM reservation WHERE status = 'READY'"),
            $this->scalar("SELECT COUNT(*) FROM copy WHERE status = 'ON_HOLD'"),
        );
        self::assertSame(0, $this->scalar("SELECT COUNT(*) FROM copy c JOIN reservation r ON r.copy_id = c.id AND r.status = 'IN_TRANSIT' WHERE c.status <> 'IN_TRANSIT'"));
    }

    public function testLoansNeverOverlapOnACopy(): void
    {
        self::assertSame(0, $this->scalar(
            'SELECT COUNT(*) FROM loan a JOIN loan b ON a.copy_id = b.copy_id AND a.id < b.id
             AND a.loaned_at < COALESCE(b.returned_at, NOW()) AND b.loaned_at < COALESCE(a.returned_at, NOW())'
        ));
        self::assertSame(0, $this->scalar('SELECT COUNT(*) FROM loan WHERE loaned_at > NOW() OR returned_at > NOW()'));
    }

    public function testPlanQuotasAndActiveSubscriptionsAreRespected(): void
    {
        $activePlan = 'JOIN subscription s ON s.member_id = %1$s.member_id AND CURDATE() BETWEEN s.starts_on AND s.ends_on
                       JOIN membership_plan p ON p.id = s.plan_id';

        self::assertSame(0, $this->scalar(sprintf(
            "SELECT COUNT(*) FROM (SELECT l.member_id FROM loan l $activePlan WHERE l.status = 'ONGOING'
             GROUP BY l.member_id, p.max_loans HAVING COUNT(*) > p.max_loans) x", 'l'
        )), 'maxLoans exceeded');
        self::assertSame(0, $this->scalar(sprintf(
            "SELECT COUNT(*) FROM (SELECT r.member_id FROM reservation r $activePlan WHERE r.status IN ('PENDING', 'IN_TRANSIT', 'READY')
             GROUP BY r.member_id, p.max_reservations HAVING COUNT(*) > p.max_reservations) x", 'r'
        )), 'maxReservations exceeded');
        self::assertSame(0, $this->scalar(
            "SELECT COUNT(*) FROM loan l WHERE l.status = 'ONGOING' AND NOT EXISTS
             (SELECT 1 FROM subscription s WHERE s.member_id = l.member_id AND CURDATE() BETWEEN s.starts_on AND s.ends_on)"
        ), 'ongoing loan without active subscription');
    }

    public function testReservationRulesAreRespected(): void
    {
        self::assertSame(0, $this->scalar(
            "SELECT COUNT(*) FROM (SELECT member_id, edition_id FROM reservation WHERE status IN ('PENDING', 'IN_TRANSIT', 'READY')
             GROUP BY member_id, edition_id HAVING COUNT(*) > 1) x"
        ), 'two active reservations on the same edition');
        self::assertSame(0, $this->scalar(
            "SELECT COUNT(*) FROM reservation r JOIN loan l ON l.member_id = r.member_id AND l.status = 'ONGOING'
             JOIN copy c ON c.id = l.copy_id AND c.edition_id = r.edition_id WHERE r.status IN ('PENDING', 'IN_TRANSIT', 'READY')"
        ), 'reservation of an edition already borrowed');
        self::assertSame(0, $this->scalar(
            "SELECT COUNT(*) FROM reservation r WHERE r.status = 'PENDING' AND EXISTS
             (SELECT 1 FROM copy c WHERE c.edition_id = r.edition_id AND c.status = 'AVAILABLE' AND c.current_site_id = r.pickup_site_id)"
        ), 'pending reservation while a copy is on the shelf at the pickup site');
        self::assertSame(0, $this->scalar("SELECT COUNT(*) FROM reservation WHERE status = 'READY' AND hold_until < CURDATE()"));
    }

    public function testOnlyOneMemberIsBlockedByUnpaidFines(): void
    {
        self::assertSame(1, $this->scalar(
            'SELECT COUNT(*) FROM (SELECT member_id FROM fine WHERE paid_at IS NULL AND waived_at IS NULL
             GROUP BY member_id HAVING SUM(amount_cents) >= 5000) x'
        ));
    }

    public function testDemoAccountsCanLogIn(): void
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $hasher = self::getContainer()->get(UserPasswordHasherInterface::class);

        foreach (['admin@mediatheque.test' => 'ROLE_ADMIN', 'biblio@mediatheque.test' => 'ROLE_LIBRARIAN', 'adherent@mediatheque.test' => 'ROLE_MEMBER'] as $email => $role) {
            $user = $em->getRepository(User::class)->findOneBy(['email' => $email]);
            self::assertNotNull($user, $email);
            self::assertContains($role, $user->getRoles());
            self::assertTrue($hasher->isPasswordValid($user, UserFixtures::DEMO_PASSWORD), $email);
        }

        $demo = $em->getRepository(User::class)->findOneBy(['email' => 'adherent@mediatheque.test'])->getMember();
        self::assertNotNull($demo?->getActiveSubscription());
        self::assertSame(2, $this->scalar("SELECT COUNT(*) FROM loan WHERE status = 'ONGOING' AND member_id = ".$demo->getId()));
    }

    public function testFixturesPassEntityValidation(): void
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $validator = self::getContainer()->get(ValidatorInterface::class);

        foreach ([Edition::class, Copy::class, Member::class] as $class) {
            foreach ($em->getRepository($class)->findAll() as $entity) {
                $violations = $validator->validate($entity);
                self::assertCount(0, $violations, sprintf('%s #%d: %s', $class, $entity->getId(), (string) $violations));
            }
        }
    }

    private function scalar(string $sql): int
    {
        return (int) $this->db->fetchOne($sql);
    }
}
