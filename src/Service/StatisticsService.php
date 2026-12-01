<?php

declare(strict_types=1);

namespace App\Service;

use App\Enum\MediaType;
use App\Pagination\Page;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;

/**
 * Figures for the librarians. Every number comes from an aggregated SQL query (COUNT / SUM / GROUP BY): rows are
 * never loaded one by one into PHP.
 *
 * Turnover = loans started during the period ÷ copies in the collection. The collection is every copy acquired
 * before the end of the period and not withdrawn. Per site, both loans and copies are counted on the copy's home
 * site (the library that owns it), wherever it was lent.
 */
final class StatisticsService
{
    public function __construct(private readonly Connection $db)
    {
    }

    /**
     * Counters of the dashboard.
     *
     * @return list<array{label: string, value: int, tone: string|null}>
     */
    public function dashboardCounters(): array
    {
        $row = $this->db->fetchAssociative(
            "SELECT
                (SELECT COUNT(*) FROM copy) AS copies,
                (SELECT COUNT(*) FROM loan WHERE status = 'ONGOING') AS ongoing,
                (SELECT COUNT(*) FROM loan WHERE status = 'ONGOING' AND due_on < CURDATE()) AS overdue,
                (SELECT COUNT(*) FROM reservation WHERE status = 'PENDING') AS pending,
                (SELECT COUNT(*) FROM reservation WHERE status = 'READY') AS ready,
                (SELECT COUNT(*) FROM transfer WHERE status IN ('REQUESTED', 'IN_TRANSIT')) AS transfers,
                (SELECT COUNT(DISTINCT member_id) FROM subscription WHERE CURDATE() BETWEEN starts_on AND ends_on) AS members,
                (SELECT COALESCE(SUM(amount_cents), 0) FROM fine WHERE paid_at IS NULL AND waived_at IS NULL) AS unpaid"
        );

        return [
            ['label' => 'Exemplaires', 'value' => (int) $row['copies'], 'tone' => null],
            ['label' => 'Prêts en cours', 'value' => (int) $row['ongoing'], 'tone' => null],
            ['label' => 'Prêts en retard', 'value' => (int) $row['overdue'], 'tone' => 'danger'],
            ['label' => 'Réservations en attente', 'value' => (int) $row['pending'], 'tone' => null],
            ['label' => 'Documents à retirer', 'value' => (int) $row['ready'], 'tone' => null],
            ['label' => 'Transferts en cours', 'value' => (int) $row['transfers'], 'tone' => null],
            ['label' => 'Adhérents actifs', 'value' => (int) $row['members'], 'tone' => null],
            ['label' => 'Pénalités impayées (MAD)', 'value' => intdiv((int) $row['unpaid'], 100), 'tone' => 'danger'],
        ];
    }

    /**
     * Turnover over [from, to] (whole days, both included): global, per home site and per media type.
     *
     * @return array{
     *     global: array{label: string, loans: int, copies: int, rate: float},
     *     bySite: list<array{label: string, loans: int, copies: int, rate: float}>,
     *     byType: list<array{label: string, loans: int, copies: int, rate: float}>
     * }
     */
    public function turnover(\DateTimeImmutable $from, \DateTimeImmutable $to): array
    {
        $period = $this->period($from, $to);

        // At most (sites × media types) cells: the totals below add up these few aggregated rows.
        $loans = $this->db->fetchAllAssociative(
            'SELECT c.home_site_id AS site, e.media_type AS type, COUNT(*) AS n
             FROM loan l
             JOIN copy c ON c.id = l.copy_id
             JOIN edition e ON e.id = c.edition_id
             WHERE l.loaned_at >= :start AND l.loaned_at < :end
             GROUP BY c.home_site_id, e.media_type',
            $period,
        );
        $copies = $this->db->fetchAllAssociative(
            "SELECT c.home_site_id AS site, e.media_type AS type, COUNT(*) AS n
             FROM copy c
             JOIN edition e ON e.id = c.edition_id
             WHERE c.status <> 'WITHDRAWN' AND c.acquired_on <= :lastDay
             GROUP BY c.home_site_id, e.media_type",
            ['lastDay' => $to->format('Y-m-d')],
        );
        $sites = $this->db->fetchAllKeyValue('SELECT id, name FROM site ORDER BY name');

        $sum = static function (array $cells, string $key, string|int|null $value): int {
            $total = 0;
            foreach ($cells as $cell) {
                if (null === $value || (string) $cell[$key] === (string) $value) {
                    $total += (int) $cell['n'];
                }
            }

            return $total;
        };
        $line = static fn (string $label, int $l, int $c): array => ['label' => $label, 'loans' => $l, 'copies' => $c, 'rate' => $c > 0 ? round($l / $c, 2) : 0.0];

        return [
            'global' => $line('Réseau', $sum($loans, 'site', null), $sum($copies, 'site', null)),
            'bySite' => array_map(
                static fn (int|string $id, string $name): array => $line($name, $sum($loans, 'site', $id), $sum($copies, 'site', $id)),
                array_keys($sites),
                array_values($sites),
            ),
            'byType' => array_map(
                static fn (MediaType $type): array => $line($type->label(), $sum($loans, 'type', $type->value), $sum($copies, 'type', $type->value)),
                MediaType::cases(),
            ),
        ];
    }

    /**
     * Most borrowed works over the period, all editions together.
     *
     * @return list<array{workId: int, title: string, loans: int}>
     */
    public function topWorks(\DateTimeImmutable $from, \DateTimeImmutable $to, int $limit = 10): array
    {
        $rows = $this->db->fetchAllAssociative(
            'SELECT w.id AS workId, w.title AS title, COUNT(*) AS loans
             FROM loan l
             JOIN copy c ON c.id = l.copy_id
             JOIN edition e ON e.id = c.edition_id
             JOIN work w ON w.id = e.work_id
             WHERE l.loaned_at >= :start AND l.loaned_at < :end
             GROUP BY w.id, w.title
             ORDER BY loans DESC, w.title ASC, w.id ASC
             LIMIT :limit',
            $this->period($from, $to) + ['limit' => $limit],
            ['limit' => ParameterType::INTEGER],
        );

        return array_map(static fn (array $r): array => ['workId' => (int) $r['workId'], 'title' => $r['title'], 'loans' => (int) $r['loans']], $rows);
    }

    /**
     * Editions never lent since they entered the catalogue (candidates for promotion or weeding).
     *
     * @return Page<array{id: int, title: string, mediaType: MediaType, publishedYear: int|null, copies: int, acquiredOn: string|null}>
     */
    public function neverBorrowed(int $page, int $perPage = 20): Page
    {
        $never = 'NOT EXISTS (SELECT 1 FROM loan l JOIN copy lc ON lc.id = l.copy_id WHERE lc.edition_id = e.id)';
        $total = (int) $this->db->fetchOne("SELECT COUNT(*) FROM edition e WHERE $never");

        $rows = $this->db->fetchAllAssociative(
            "SELECT e.id, e.title, e.media_type, e.published_year,
                    COUNT(c.id) AS copies, MIN(c.acquired_on) AS acquired_on
             FROM edition e
             LEFT JOIN copy c ON c.edition_id = e.id AND c.status <> 'WITHDRAWN'
             WHERE $never
             GROUP BY e.id, e.title, e.media_type, e.published_year
             ORDER BY acquired_on ASC, e.title ASC, e.id ASC
             LIMIT :limit OFFSET :offset",
            ['limit' => $perPage, 'offset' => ($page - 1) * $perPage],
            ['limit' => ParameterType::INTEGER, 'offset' => ParameterType::INTEGER],
        );

        return new Page(array_map(static fn (array $r): array => [
            'id' => (int) $r['id'],
            'title' => $r['title'],
            'mediaType' => MediaType::from($r['media_type']),
            'publishedYear' => null === $r['published_year'] ? null : (int) $r['published_year'],
            'copies' => (int) $r['copies'],
            'acquiredOn' => $r['acquired_on'],
        ], $rows), $page, $perPage, $total);
    }

    /** @return array{start: string, end: string} half-open interval of datetimes covering whole days */
    private function period(\DateTimeImmutable $from, \DateTimeImmutable $to): array
    {
        return [
            'start' => $from->format('Y-m-d 00:00:00'),
            'end' => $to->modify('+1 day')->format('Y-m-d 00:00:00'),
        ];
    }
}
