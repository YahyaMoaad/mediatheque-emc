<?php

declare(strict_types=1);

namespace App\Tests\Controller\Admin;

use App\Entity\User;
use App\Service\OpenLibrary\OpenLibraryClient;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\HttpClient\Exception\TransportException;
use Symfony\Component\HttpClient\MockHttpClient;

/**
 * Import of one ISBN in the back-office, with the recorded Open Library answers (no network).
 */
final class OpenLibraryImportTest extends WebTestCase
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

    public function testInvalidIsbnIsRefusedOnTheField(): void
    {
        $this->client->request('GET', '/admin/edition/import-isbn');
        $this->client->submitForm('Rechercher', ['isbn_lookup[isbn]' => '978-2-07-061275-9']); // wrong check digit

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', 'ISBN invalide');
    }

    public function testNewIsbnGivesAPrefilledFormThenCreatesTheRecord(): void
    {
        $this->client->request('GET', '/admin/edition/import-isbn');
        $this->client->submitForm('Rechercher', ['isbn_lookup[isbn]' => '2-07-061275-9']); // ISBN-10

        self::assertResponseRedirects('/admin/edition/import-isbn/9782070612758');
        $crawler = $this->client->followRedirect();
        self::assertSame('Le Petit Prince', $crawler->filter('#edition_import_title')->attr('value'));
        self::assertSame('2007', $crawler->filter('#edition_import_publishedYear')->attr('value'));
        self::assertSelectorTextContains('#catalogue-matches', 'existant Antoine de Saint-Exupéry');
        self::assertSelectorTextContains('#catalogue-matches', 'existant Gallimard');
        self::assertSelectorNotExists('#missing-fields');
        self::assertSame(0, (int) $this->db->fetchOne("SELECT COUNT(*) FROM edition WHERE isbn13 = '9782070612758'"), 'Nothing saved before validation.');

        $this->client->submitForm('Enregistrer la fiche', ['edition_import[pages]' => '121']);

        self::assertResponseRedirects();
        $this->client->followRedirect();
        self::assertSelectorTextContains('body', 'créée depuis Open Library');
        $row = $this->db->fetchAssociative("SELECT id, pages, to_complete, cover_url FROM edition WHERE isbn13 = '9782070612758'");
        self::assertSame(121, (int) $row['pages'], 'The value corrected by the librarian is kept.');
        self::assertSame(0, (int) $row['to_complete']);

        // The cover is shown in the public catalogue.
        $this->client->request('GET', '/catalogue/edition/'.$row['id']);
        self::assertSelectorExists('img[src="https://covers.openlibrary.org/b/id/2137711-M.jpg"]');
    }

    public function testIncompleteRecordIsFlaggedToComplete(): void
    {
        $this->client->request('GET', '/admin/edition/import-isbn/9782020107952');

        self::assertSelectorTextContains('#missing-fields', 'année, nombre de pages');
        $this->client->submitForm('Enregistrer la fiche');

        $this->client->followRedirect();
        self::assertSelectorTextContains('body', 'marquée « à compléter »');
        self::assertSame(1, (int) $this->db->fetchOne("SELECT to_complete FROM edition WHERE isbn13 = '9782020107952'"));
    }

    public function testUnknownIsbnLeadsToManualEntry(): void
    {
        $this->client->request('GET', '/admin/edition/import-isbn/9782020118699');

        self::assertResponseRedirects('/admin/edition/import-isbn');
        $this->client->followRedirect();
        self::assertSelectorTextContains('body', 'introuvable sur Open Library');
        self::assertSelectorExists('a[href="/admin/edition/new"]');
    }

    public function testNetworkErrorGivesACleanMessage(): void
    {
        $this->client->disableReboot();
        self::getContainer()->set(OpenLibraryClient::class, new OpenLibraryClient(
            new MockHttpClient(static fn () => throw new TransportException('Idle timeout reached')),
            new ArrayAdapter(),
            new NullLogger(),
        ));

        $this->client->request('GET', '/admin/edition/import-isbn/9782070612758');

        self::assertResponseRedirects('/admin/edition/import-isbn');
        $this->client->followRedirect();
        self::assertSelectorTextContains('body', 'Open Library ne répond pas');
        self::assertSelectorTextNotContains('body', 'Idle timeout');
    }

    public function testBatchFromTheTextAreaShowsAReport(): void
    {
        $this->client->request('GET', '/admin/edition/import-batch');
        $crawler = $this->client->submitForm('Importer le lot', ['batch_import[isbns]' => "978-2-02-009716-1\n9782020107952\n\n123\n9782020118699"]);

        self::assertResponseIsSuccessful();
        self::assertSame(['CREATED', 'INCOMPLETE', 'INVALID_ISBN', 'NOT_FOUND'], $crawler->filter('#batch-report tr[data-status]')->each(static fn ($row) => $row->attr('data-status')));
        self::assertSelectorTextContains('#batch-report', 'Manque : année, nombre de pages');
        self::assertSelectorExists('#batch-report a[href="/admin/edition/new"]');
    }

    public function testBatchFromAFile(): void
    {
        $this->client->request('GET', '/admin/edition/import-batch');
        $crawler = $this->client->submitForm('Importer le lot', [
            'batch_import[file]' => __DIR__.'/../../Fixtures/openlibrary/batch.txt',
        ]);

        self::assertResponseIsSuccessful();
        self::assertCount(6, $crawler->filter('#batch-report tr[data-status]'));
    }

    public function testBatchOverFiftyIsbnIsRefused(): void
    {
        $this->client->request('GET', '/admin/edition/import-batch');
        $this->client->submitForm('Importer le lot', ['batch_import[isbns]' => implode("\n", range(1, 51))]);

        self::assertSelectorTextContains('body', 'Un lot est limité à 50 ISBN (51 reçus)');
        self::assertSelectorNotExists('#batch-report');
    }

    public function testEmptyBatchIsRefused(): void
    {
        $this->client->request('GET', '/admin/edition/import-batch');
        $this->client->submitForm('Importer le lot');

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', 'Saisissez des ISBN ou choisissez un fichier.');
    }

    public function testExistingIsbnShowsDifferencesAndUpdatesOnlyTickedFields(): void
    {
        $id = (int) $this->db->fetchOne("SELECT e.id FROM edition e JOIN work w ON w.id = e.work_id WHERE w.title = 'Le Petit Prince' LIMIT 1");
        $this->db->update('edition', ['isbn13' => '9782070612758', 'title' => 'Le Petit Prince', 'published_year' => 1999, 'pages' => 90, 'cover_url' => null], ['id' => $id]);

        $crawler = $this->client->request('GET', '/admin/edition/import-isbn/978-2-07-061275-8');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'est déjà au catalogue');
        self::assertCount(0, $crawler->filter('#diffs input[type=checkbox]:checked'), 'The catalogue prevails by default.');
        self::assertSame(['publishedYear', 'pages', 'coverUrl'], $crawler->filter('#diffs tr[data-field]')->each(static fn ($row) => $row->attr('data-field')));

        $form = $crawler->selectButton('Mettre à jour les champs cochés')->form();
        $form['form[fields]'][1]->tick(); // pages
        $this->client->submit($form);

        self::assertResponseRedirects('/admin/edition/'.$id);
        $row = $this->db->fetchAssociative('SELECT published_year, pages, cover_url, open_library_key FROM edition WHERE id = ?', [$id]);
        self::assertSame(['published_year' => 1999, 'pages' => 120, 'cover_url' => null, 'open_library_key' => '/books/OL9567312M'], array_map(
            static fn ($value) => is_numeric($value) ? (int) $value : $value,
            $row,
        ));
    }
}
