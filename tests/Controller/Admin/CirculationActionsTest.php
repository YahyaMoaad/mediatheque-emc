<?php

declare(strict_types=1);

namespace App\Tests\Controller\Admin;

use App\Entity\User;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * The back-office goes through the business services: rules are applied and reported as flash messages.
 * Uses the demo data (the librarian works at Talborjt); DAMA rolls everything back.
 */
final class CirculationActionsTest extends WebTestCase
{
    private KernelBrowser $client;
    private Connection $db;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        $this->db = self::getContainer()->get(Connection::class);
        $user = self::getContainer()->get(EntityManagerInterface::class)->getRepository(User::class)->findOneBy(['email' => 'biblio@mediatheque.test']);
        $this->client->loginUser($user);
    }

    public function testCheckoutAtTheDesk(): void
    {
        [$cardNumber, $barcode, $copyId] = [$this->eligibleCardNumber(), ...$this->availableCopyAtTalborjt()];

        $this->client->request('GET', '/admin/loan/checkout');
        self::assertResponseIsSuccessful();
        $this->client->submitForm('Enregistrer le prêt', ['checkout[cardNumber]' => $cardNumber, 'checkout[barcode]' => $barcode]);

        self::assertResponseRedirects('/admin/loan/checkout');
        $this->client->followRedirect();
        self::assertSelectorTextContains('body', 'Prêt enregistré');
        self::assertSame(1, (int) $this->db->fetchOne("SELECT COUNT(*) FROM loan WHERE copy_id = ? AND status = 'ONGOING'", [$copyId]));
    }

    public function testRefusedCheckoutExplainsTheRule(): void
    {
        $blockedCard = $this->db->fetchOne(
            'SELECT m.card_number FROM `member` m JOIN fine f ON f.member_id = m.id AND f.paid_at IS NULL AND f.waived_at IS NULL
             GROUP BY m.id, m.card_number HAVING SUM(f.amount_cents) >= 5000'
        );
        [$barcode, $copyId] = $this->availableCopyAtTalborjt();

        $this->client->request('GET', '/admin/loan/checkout');
        $this->client->submitForm('Enregistrer le prêt', ['checkout[cardNumber]' => $blockedCard, 'checkout[barcode]' => $barcode]);

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.alert-danger', 'pénalités impayées');
        self::assertSame(0, (int) $this->db->fetchOne("SELECT COUNT(*) FROM loan WHERE copy_id = ? AND status = 'ONGOING'", [$copyId]));
    }

    public function testUnknownCardIsReportedOnTheField(): void
    {
        $this->client->request('GET', '/admin/loan/checkout');
        $this->client->submitForm('Enregistrer le prêt', ['checkout[cardNumber]' => 'INCONNU', 'checkout[barcode]' => 'INCONNU']);

        self::assertSelectorTextContains('body', 'Aucun adhérent avec ce numéro de carte.');
        self::assertSelectorTextContains('body', 'Aucun exemplaire avec ce code-barres.');
    }

    public function testReturnFromTheLoanList(): void
    {
        $crawler = $this->client->request('GET', '/admin/loan?filters[status][comparison]=%3D&filters[status][value]=ONGOING');
        $returnUrl = $crawler->filter('form[action*="/return?_token="]')->first()->attr('action');
        preg_match('#/admin/loan/(\d+)/return#', $returnUrl, $match);

        $this->client->request('POST', $returnUrl);

        self::assertResponseRedirects('/admin/loan');
        $this->client->followRedirect();
        self::assertSelectorTextContains('body', 'Retour enregistré');
        self::assertSame('RETURNED', $this->db->fetchOne('SELECT status FROM loan WHERE id = ?', [$match[1]]));
    }

    public function testRowActionWithoutValidTokenIsRejected(): void
    {
        $loanId = $this->db->fetchOne("SELECT id FROM loan WHERE status = 'ONGOING' ORDER BY id LIMIT 1");

        $this->client->request('POST', sprintf('/admin/loan/%d/return?_token=invalide', $loanId));

        self::assertResponseStatusCodeSame(403);
        self::assertSame('ONGOING', $this->db->fetchOne('SELECT status FROM loan WHERE id = ?', [$loanId]));
    }

    public function testOtherActionFormsRender(): void
    {
        $copyId = $this->availableCopyAtTalborjt()[1];
        $loanId = $this->db->fetchOne("SELECT id FROM loan WHERE status = 'ONGOING' ORDER BY id LIMIT 1");
        $editionId = $this->db->fetchOne('SELECT id FROM edition ORDER BY id LIMIT 1');

        foreach ([
            '/admin/reservation/reserve?edition='.$editionId => 'Enregistrer la réservation',
            '/admin/copy/'.$copyId.'/damage' => 'Enregistrer la dégradation',
            '/admin/copy/'.$copyId.'/lost' => 'Déclarer la perte',
            '/admin/loan/'.$loanId.'/lost' => 'Déclarer la perte',
        ] as $url => $button) {
            $this->client->request('GET', $url);
            self::assertResponseIsSuccessful($url);
            self::assertSelectorTextContains('button[type=submit]', $button);
        }
    }

    public function testRawCreationOfLoansIsDisabled(): void
    {
        $this->client->request('GET', '/admin/loan/new');

        self::assertResponseStatusCodeSame(403);
    }

    private function eligibleCardNumber(): string
    {
        return $this->db->fetchOne(
            "SELECT m.card_number FROM `member` m
             JOIN subscription s ON s.member_id = m.id AND CURDATE() BETWEEN s.starts_on AND s.ends_on
             JOIN membership_plan p ON p.id = s.plan_id
             WHERE (SELECT COUNT(*) FROM loan l WHERE l.member_id = m.id AND l.status = 'ONGOING') < p.max_loans
               AND (SELECT COALESCE(SUM(f.amount_cents), 0) FROM fine f WHERE f.member_id = m.id AND f.paid_at IS NULL AND f.waived_at IS NULL) < 5000
             ORDER BY m.id LIMIT 1"
        );
    }

    /** @return array{string, int} barcode and id of a copy on the shelf at Talborjt */
    private function availableCopyAtTalborjt(): array
    {
        $row = $this->db->fetchAssociative(
            "SELECT c.barcode, c.id FROM copy c JOIN site s ON s.id = c.current_site_id
             WHERE c.status = 'AVAILABLE' AND s.code = 'TAL' ORDER BY c.id LIMIT 1"
        );

        return [$row['barcode'], (int) $row['id']];
    }
}
