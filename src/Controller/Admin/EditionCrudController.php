<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\Edition;
use App\Enum\MediaType;
use App\Exception\ImportException;
use App\Exception\OpenLibraryUnavailableException;
use App\Form\BatchImportType;
use App\Form\EditionImportType;
use App\Form\IsbnLookupType;
use App\Service\OpenLibrary\BatchImporter;
use App\Service\OpenLibrary\EditionImporter;
use App\Service\OpenLibrary\Isbn;
use App\Service\OpenLibrary\Model\EditionDraft;
use App\Service\OpenLibrary\Model\OpenLibraryBook;
use App\Service\OpenLibrary\OpenLibraryClient;
use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminRoute;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Filters;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\BooleanField;
use EasyCorp\Bundle\EasyAdminBundle\Field\ChoiceField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use EasyCorp\Bundle\EasyAdminBundle\Field\ImageField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IntegerField;
use EasyCorp\Bundle\EasyAdminBundle\Field\LanguageField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use EasyCorp\Bundle\EasyAdminBundle\Field\UrlField;
use EasyCorp\Bundle\EasyAdminBundle\Filter\BooleanFilter;
use EasyCorp\Bundle\EasyAdminBundle\Filter\ChoiceFilter;
use EasyCorp\Bundle\EasyAdminBundle\Filter\EntityFilter;
use EasyCorp\Bundle\EasyAdminBundle\Filter\LanguageFilter;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

final class EditionCrudController extends AbstractCrudController
{
    use CirculationActionsTrait;

    public static function getEntityFqcn(): string
    {
        return Edition::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('Édition')
            ->setEntityLabelInPlural('Éditions')
            ->setSearchFields(['title', 'isbn13', 'work.title', 'publisher.name'])
            ->setDefaultSort(['title' => 'ASC']);
    }

    public function configureActions(Actions $actions): Actions
    {
        return $actions
            // Shortcut to the reservation form, with this edition preselected.
            ->add(Crud::PAGE_INDEX, Action::new('reserve', 'Réserver', 'fa fa-bookmark')
                ->linkToRoute('admin_reservation_reserve', static fn (Edition $edition): array => ['edition' => $edition->getId()]))
            ->add(Crud::PAGE_INDEX, Action::new('importIsbn', 'Importer depuis un ISBN', 'fa fa-cloud-arrow-down')
                ->linkToRoute('admin_edition_import_isbn')->createAsGlobalAction())
            ->add(Crud::PAGE_INDEX, Action::new('importBatch', 'Importer un lot', 'fa fa-list')
                ->linkToRoute('admin_edition_import_batch')->createAsGlobalAction())
            ->add(Crud::PAGE_DETAIL, Action::new('compareOpenLibrary', 'Comparer avec Open Library', 'fa fa-code-compare')
                ->linkToRoute('admin_edition_import_review', static fn (Edition $edition): array => ['isbn' => $edition->getIsbn13()])
                ->displayIf(static fn (Edition $edition): bool => null !== $edition->getIsbn13()));
    }

    /** Step 1 of the import: the ISBN, normalized and checked. */
    #[AdminRoute('/import-isbn', 'import_isbn', options: ['methods' => ['GET', 'POST']])]
    public function importIsbn(Request $request): Response
    {
        $form = $this->createForm(IsbnLookupType::class);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            return $this->redirectToRoute('admin_edition_import_review', ['isbn' => Isbn::normalize($form->get('isbn')->getData())]);
        }

        return $this->render('admin/openlibrary/lookup.html.twig', ['form' => $form]);
    }

    /**
     * Step 2: a new ISBN gives a form prefilled from Open Library, checked by the librarian before saving;
     * an ISBN already in the catalogue gives the differing fields, the catalogue prevailing unless ticked.
     */
    #[AdminRoute('/import-isbn/{isbn}', 'import_review', options: ['methods' => ['GET', 'POST']])]
    public function importReview(string $isbn, Request $request, OpenLibraryClient $openLibrary, EditionImporter $importer): Response
    {
        $isbn13 = Isbn::normalize($isbn);
        if (null === $isbn13) {
            $this->addFlash('danger', sprintf('ISBN invalide : %s.', $isbn));

            return $this->redirectToRoute('admin_edition_import_isbn');
        }

        try {
            $book = $openLibrary->fetch($isbn13);
        } catch (OpenLibraryUnavailableException $e) {
            $this->addFlash('danger', $e->getMessage());

            return $this->redirectToRoute('admin_edition_import_isbn');
        }

        $existing = $importer->findByIsbn($isbn13);
        if (null === $book) {
            $this->addFlash('warning', sprintf('L\'ISBN %s est introuvable sur Open Library. Saisissez la fiche à la main.', $isbn13));

            return null !== $existing
                ? $this->redirectToRoute('admin_edition_detail', ['entityId' => $existing->getId()])
                : $this->redirectToRoute('admin_edition_import_isbn');
        }

        if (null !== $existing) {
            return $this->reviewExisting($existing, $book, $request, $importer);
        }

        $draft = EditionDraft::fromBook($book);
        $form = $this->createForm(EditionImportType::class, $draft);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $edition = null;
            $this->attempt(static function () use ($importer, $draft, &$edition): string {
                $edition = $importer->create($draft);

                return $edition->isToComplete()
                    ? sprintf('Fiche « %s » créée et marquée « à compléter » (manque : %s).', $edition->getTitle(), implode(', ', $draft->missingFields()))
                    : sprintf('Fiche « %s » créée depuis Open Library.', $edition->getTitle());
            });
            if (null !== $edition) {
                return $this->redirectToRoute('admin_edition_detail', ['entityId' => $edition->getId()]);
            }
        }

        return $this->render('admin/openlibrary/review.html.twig', [
            'form' => $form,
            'book' => $book,
            'missing' => $book->missingFields(),
            'preview' => $importer->preview($draft),
        ]);
    }

    /** Batch import: list typed or uploaded, report per ISBN. Records are created without review. */
    #[AdminRoute('/import-batch', 'import_batch', options: ['methods' => ['GET', 'POST']])]
    public function importBatch(Request $request, BatchImporter $batch): Response
    {
        $form = $this->createForm(BatchImportType::class);
        $form->handleRequest($request);
        $report = null;

        if ($form->isSubmitted() && $form->isValid()) {
            $file = $form->get('file')->getData();
            $text = $file instanceof UploadedFile ? (string) file_get_contents($file->getPathname()) : (string) $form->get('isbns')->getData();

            try {
                $report = $batch->import(BatchImporter::parse($text));
            } catch (ImportException $e) {
                $form->get('isbns')->addError(new FormError($e->getMessage()));
            }
        }

        return $this->render('admin/openlibrary/batch.html.twig', ['form' => $form, 'report' => $report]);
    }

    /** ISBN already in the catalogue: differing fields, none ticked (the catalogue prevails by default). */
    private function reviewExisting(Edition $edition, OpenLibraryBook $book, Request $request, EditionImporter $importer): Response
    {
        $diffs = $importer->diff($edition, $book);
        $choices = [];
        foreach ($diffs as $diff) {
            $choices[$diff->label] = $diff->field;
        }
        $form = $this->createFormBuilder(null, ['csrf_token_id' => 'admin-openlibrary-diff'])
            ->add('fields', ChoiceType::class, ['choices' => $choices, 'expanded' => true, 'multiple' => true, 'required' => false, 'label' => false])
            ->getForm();
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $fields = $form->get('fields')->getData();
            $importer->apply($edition, $book, $fields);
            $this->addFlash('success', [] === $fields
                ? 'Aucun champ coché : la fiche du catalogue est conservée.'
                : sprintf('Fiche mise à jour depuis Open Library (%d champ%s).', \count($fields), \count($fields) > 1 ? 's' : ''));

            return $this->redirectToRoute('admin_edition_detail', ['entityId' => $edition->getId()]);
        }

        return $this->render('admin/openlibrary/diff.html.twig', ['edition' => $edition, 'book' => $book, 'diffs' => $diffs, 'form' => $form]);
    }

    public function configureFilters(Filters $filters): Filters
    {
        return $filters
            ->add(ChoiceFilter::new('mediaType', 'Support')->setChoices(MediaType::cases()))
            ->add(EntityFilter::new('publisher', 'Éditeur'))
            ->add(LanguageFilter::new('language', 'Langue'))
            ->add(BooleanFilter::new('toComplete', 'À compléter'));
    }

    public function configureFields(string $pageName): iterable
    {
        yield IdField::new('id')->hideOnForm();
        yield TextField::new('title', 'Titre');
        yield AssociationField::new('work', 'Œuvre')->autocomplete();
        yield ChoiceField::new('mediaType', 'Support')->renderAsBadges();
        yield TextField::new('isbn13', 'ISBN')->setHelp('13 chiffres, sans tiret (vide pour un DVD).');
        yield AssociationField::new('publisher', 'Éditeur')->autocomplete();
        yield IntegerField::new('publishedYear', 'Année')->setThousandsSeparator('');
        yield LanguageField::new('language', 'Langue');
        yield IntegerField::new('pages', 'Pages')->hideOnIndex();
        yield IntegerField::new('durationMinutes', 'Durée (min)')->hideOnIndex();
        yield AssociationField::new('copies', 'Exemplaires')->onlyOnIndex();
        yield BooleanField::new('toComplete', 'À compléter')->renderAsSwitch(false)
            ->setHelp('Fiche importée avec des données manquantes. Décochez une fois la fiche complétée.');
        yield UrlField::new('coverUrl', 'URL de la couverture')->onlyOnForms();
        yield ImageField::new('coverUrl', 'Couverture')->onlyOnDetail();
        yield TextField::new('openLibraryKey', 'Clé Open Library')->hideOnIndex();
    }
}
