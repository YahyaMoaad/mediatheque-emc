<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Entity\Edition;
use App\Entity\Loan;
use App\Enum\CopyStatus;
use App\Service\StatisticsService;

/**
 * The aggregated SQL figures agree with counts made independently through the ORM on the demo data.
 */
final class StatisticsServiceTest extends ServiceTestCase
{
    private StatisticsService $statistics;
    private \DateTimeImmutable $from;
    private \DateTimeImmutable $to;

    protected function setUp(): void
    {
        parent::setUp();
        $this->statistics = $this->service(StatisticsService::class);
        // Fixture dates are relative to the real day they were loaded: cover it widely.
        $this->to = new \DateTimeImmutable('today');
        $this->from = $this->to->modify('-12 months +1 day');
    }

    public function testGlobalTurnoverMatchesLoansAndCopiesCountedThroughTheOrm(): void
    {
        $turnover = $this->statistics->turnover($this->from, $this->to);

        $loans = $this->countRows(
            'SELECT COUNT(l.id) FROM App\Entity\Loan l WHERE l.loanedAt >= :start AND l.loanedAt < :end',
            ['start' => $this->from, 'end' => $this->to->modify('+1 day')],
        );
        $copies = $this->countRows(
            'SELECT COUNT(c.id) FROM App\Entity\Copy c WHERE c.status <> :withdrawn AND c.acquiredOn <= :to',
            ['withdrawn' => CopyStatus::Withdrawn->value, 'to' => $this->to],
        );

        self::assertGreaterThan(0, $loans, 'the demo data has loans over the last 12 months');
        self::assertSame($loans, $turnover['global']['loans']);
        self::assertSame($copies, $turnover['global']['copies']);
        self::assertSame(round($loans / $copies, 2), $turnover['global']['rate']);
    }

    public function testSitesAndMediaTypesAddUpToTheGlobalFigures(): void
    {
        $turnover = $this->statistics->turnover($this->from, $this->to);

        self::assertCount(2, $turnover['bySite']);
        self::assertCount(3, $turnover['byType']);
        foreach (['loans', 'copies'] as $key) {
            self::assertSame($turnover['global'][$key], array_sum(array_column($turnover['bySite'], $key)));
            self::assertSame($turnover['global'][$key], array_sum(array_column($turnover['byType'], $key)));
        }
    }

    public function testPeriodBoundsAreWholeDaysBothIncluded(): void
    {
        $member = $this->member();
        $edition = $this->edition();
        $loan = $this->loan($member, $this->copy($edition, 'TAL', CopyStatus::OnLoan));
        $loan->setLoanedAt(new \DateTimeImmutable('2020-03-15 18:30:00'));
        $this->em->flush();

        $day = new \DateTimeImmutable('2020-03-15');
        self::assertSame(1, $this->statistics->turnover($day, $day)['global']['loans']);
        self::assertSame(0, $this->statistics->turnover($day->modify('+1 day'), $day->modify('+10 days'))['global']['loans']);
        self::assertSame(0, $this->statistics->turnover($day->modify('-10 days'), $day->modify('-1 day'))['global']['loans']);
    }

    public function testTopWorksIsSortedAndMatchesAnOrmRecount(): void
    {
        $top = $this->statistics->topWorks($this->from, $this->to);

        self::assertCount(10, $top);
        $counts = array_column($top, 'loans');
        $sorted = $counts;
        rsort($sorted);
        self::assertSame($sorted, $counts);

        $first = $top[0];
        $recount = $this->countRows(
            'SELECT COUNT(l.id) FROM App\Entity\Loan l JOIN l.copy c JOIN c.edition e
             WHERE e.work = :work AND l.loanedAt >= :start AND l.loanedAt < :end',
            ['work' => $first['workId'], 'start' => $this->from, 'end' => $this->to->modify('+1 day')],
        );
        self::assertSame($recount, $first['loans']);
    }

    public function testNeverBorrowedListsOnlyEditionsWithoutLoans(): void
    {
        $before = $this->statistics->neverBorrowed(1)->total;
        $fresh = $this->edition();
        $this->copy($fresh);

        $never = $this->statistics->neverBorrowed(1, 1000);

        self::assertSame($before + 1, $never->total);
        self::assertContains($fresh->getId(), array_column($never->items, 'id'));
        $borrowed = $this->countRows('SELECT COUNT(DISTINCT e.id) FROM App\Entity\Loan l JOIN l.copy c JOIN c.edition e');
        self::assertSame($this->em->getRepository(Edition::class)->count([]), $never->total + $borrowed);

        $ids = array_column($never->items, 'id');
        self::assertSame(0, $this->countRows('SELECT COUNT(l.id) FROM App\Entity\Loan l JOIN l.copy c WHERE c.edition IN (:ids)', ['ids' => $ids]));
    }

    public function testNeverBorrowedIsPaginated(): void
    {
        for ($i = 0; $i < 3; ++$i) {
            $this->copy($this->edition());
        }
        $total = $this->statistics->neverBorrowed(1)->total;

        $page = $this->statistics->neverBorrowed(2, 2);

        self::assertSame((int) ceil($total / 2), $page->pages);
        self::assertCount(min(2, $total - 2), $page->items);
    }

    public function testDashboardCountersMatchTheOrm(): void
    {
        $counters = array_column($this->statistics->dashboardCounters(), 'value', 'label');

        self::assertSame($this->em->getRepository(\App\Entity\Copy::class)->count([]), $counters['Exemplaires']);
        self::assertSame($this->em->getRepository(Loan::class)->count(['status' => \App\Enum\LoanStatus::Ongoing]), $counters['Prêts en cours']);
    }
}
