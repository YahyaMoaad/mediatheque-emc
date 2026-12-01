<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Entity\Copy;
use App\Entity\Member;
use App\Enum\CopyStatus;
use App\Enum\LoanStatus;
use App\Exception\ConcurrentOperationException;
use App\Exception\LoanRefusedException;
use App\Service\CopyAllocator;
use App\Service\LoanService;
use Doctrine\DBAL\Configuration;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\ClockInterface;

/**
 * Two desks scan the same copy at the same time: only one loan may exist.
 *
 * Request A runs on the test connection (DAMA keeps its transaction open until the end of the test, so A's row
 * locks stay held, like a request still in progress). Request B runs on a second, independent MySQL connection
 * with its own EntityManager and LoanService. Both use the demo data, committed by tests/bootstrap.php, so
 * that B sees it. Nothing done here is committed.
 */
final class LoanConcurrencyTest extends KernelTestCase
{
    private EntityManagerInterface $em;
    private Connection $otherConnection;
    private EntityManagerInterface $otherEm;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->em = self::getContainer()->get(EntityManagerInterface::class);

        // Plain DBAL configuration: no DAMA middleware, so a real second session.
        $params = $this->em->getConnection()->getParams();
        unset($params['dama.connection_key']);
        $this->otherConnection = DriverManager::getConnection($params, new Configuration());
        $this->otherConnection->executeStatement('SET SESSION innodb_lock_wait_timeout = 1');
        $this->otherEm = new EntityManager($this->otherConnection, $this->em->getConfiguration());
    }

    protected function tearDown(): void
    {
        $this->otherEm->close();
        $this->otherConnection->close();
        parent::tearDown();
    }

    public function testTheSameCopyCannotBeLentTwice(): void
    {
        [$memberA, $memberB] = $this->eligibleMembers();
        $copy = $this->availableCopy();
        $site = $copy->getCurrentSite();

        // Request A: the loan is recorded, its transaction (and the lock on the copy) is still open.
        $loanA = $this->loanService($this->em)->checkout($memberA, $copy, $site);
        self::assertSame(LoanStatus::Ongoing, $loanA->getStatus());

        // Request B, at the same time on another connection: blocked by the lock, then refused after the timeout.
        $serviceB = $this->loanService($this->otherEm);
        $startedAt = microtime(true);
        try {
            $serviceB->checkout(
                $this->otherEm->find(Member::class, $memberB->getId()),
                $this->otherEm->find(Copy::class, $copy->getId()),
                $this->otherEm->find($site::class, $site->getId()),
            );
            self::fail('The second checkout of the same copy must not succeed.');
        } catch (ConcurrentOperationException $e) {
            self::assertGreaterThanOrEqual(0.9, microtime(true) - $startedAt, 'B waited for the lock held by A');
            self::assertStringContainsString('Une autre opération est en cours', $e->getMessage());
        }
        self::assertSame(0, (int) $this->otherConnection->fetchOne(
            'SELECT COUNT(*) FROM loan WHERE copy_id = ? AND status = ?', [$copy->getId(), 'ONGOING']
        ), 'B wrote nothing');

        // Once A is done, a new attempt sees the copy on loan and is refused by the rules.
        $this->expectException(LoanRefusedException::class);
        $this->expectExceptionMessage('non disponible (En prêt)');
        $this->loanService($this->em)->checkout($memberB, $copy, $site);
    }

    private function loanService(EntityManagerInterface $em): LoanService
    {
        $clock = self::getContainer()->get(ClockInterface::class);

        return new LoanService($em, new CopyAllocator($em, $clock, 7), $clock, 5000);
    }

    private function availableCopy(): Copy
    {
        return $this->em->createQuery('SELECT c FROM App\Entity\Copy c WHERE c.status = :available ORDER BY c.id ASC')
            ->setParameter('available', CopyStatus::Available)
            ->setMaxResults(1)
            ->getSingleResult();
    }

    /** @return array{Member, Member} two demo members allowed to borrow today */
    private function eligibleMembers(): array
    {
        $eligible = [];
        foreach ($this->em->getRepository(Member::class)->findBy([], ['id' => 'ASC']) as $member) {
            $plan = $member->getActiveSubscription()?->getPlan();
            if (null === $plan || $this->scalar('SELECT COUNT(*) FROM loan WHERE member_id = ? AND status = \'ONGOING\'', $member) >= $plan->getMaxLoans()
                || $this->scalar('SELECT COALESCE(SUM(amount_cents), 0) FROM fine WHERE member_id = ? AND paid_at IS NULL AND waived_at IS NULL', $member) >= 5000) {
                continue;
            }
            $eligible[] = $member;
            if (2 === \count($eligible)) {
                return $eligible;
            }
        }

        self::fail('The demo data must contain two members allowed to borrow.');
    }

    private function scalar(string $sql, Member $member): int
    {
        return (int) $this->em->getConnection()->fetchOne($sql, [$member->getId()]);
    }
}
