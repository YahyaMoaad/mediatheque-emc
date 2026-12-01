<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\Copy;
use App\Entity\Site;
use App\Enum\CopyStatus;
use App\Enum\PhysicalState;
use App\Form\IncidentDeclarationType;
use App\Service\IncidentService;
use App\Service\TransferService;
use App\Util\Money;
use Doctrine\ORM\EntityManagerInterface;
use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminRoute;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Filters;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\ChoiceField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use EasyCorp\Bundle\EasyAdminBundle\Field\MoneyField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use EasyCorp\Bundle\EasyAdminBundle\Filter\ChoiceFilter;
use EasyCorp\Bundle\EasyAdminBundle\Filter\EntityFilter;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Copies are created and described here; their circulation status and location only change through the
 * services (loans, reservations, transfers, incidents).
 */
final class CopyCrudController extends AbstractCrudController
{
    use CirculationActionsTrait;

    public function configureActions(Actions $actions): Actions
    {
        $inCollection = static fn (Copy $copy): bool => !\in_array($copy->getStatus(), [CopyStatus::Lost, CopyStatus::Withdrawn], true);
        $onShelf = static fn (Copy $copy): bool => CopyStatus::Available === $copy->getStatus();

        foreach ([Crud::PAGE_INDEX, Crud::PAGE_DETAIL] as $page) {
            $actions
                ->add($page, $this->postAction('sendToOtherSite', 'Envoyer à l\'autre site', 'fa fa-truck', 'admin_copy_send', $onShelf))
                ->add($page, Action::new('declareDamage', 'Déclarer abîmé', 'fa fa-heart-crack')
                    ->linkToRoute('admin_copy_damage', static fn (Copy $copy): array => ['id' => $copy->getId()])
                    ->displayIf($inCollection))
                ->add($page, Action::new('declareLost', 'Déclarer perdu', 'fa fa-triangle-exclamation')
                    ->linkToRoute('admin_copy_lost', static fn (Copy $copy): array => ['id' => $copy->getId()])
                    ->displayIf($inCollection)->asDangerAction());
        }

        return $actions;
    }

    /** Rebalancing: the copy on the shelf is sent to the other site of the network. */
    #[AdminRoute('/{id}/send', 'send', options: ['methods' => ['POST']])]
    public function sendToOtherSite(Copy $copy, Request $request, TransferService $transfers, EntityManagerInterface $em): Response
    {
        $this->denyUnlessCsrfTokenValid($request);
        $otherSite = $em->createQuery('SELECT s FROM App\Entity\Site s WHERE s <> :here ORDER BY s.id ASC')
            ->setParameter('here', $copy->getCurrentSite())->setMaxResults(1)->getOneOrNullResult();
        if ($otherSite instanceof Site) {
            $this->attempt(static function () use ($copy, $otherSite, $transfers): string {
                $transfers->request($copy, $otherSite);

                return sprintf('Transfert de %s vers %s demandé : à expédier depuis la liste des transferts.', $copy->getBarcode(), $otherSite->getName());
            });
        }

        return $this->redirectToRoute('admin_copy_index');
    }

    #[AdminRoute('/{id}/damage', 'damage', options: ['methods' => ['GET', 'POST']])]
    public function declareDamage(Copy $copy, Request $request, IncidentService $incidents): Response
    {
        $form = $this->createForm(IncidentDeclarationType::class, null, ['with_fine' => true]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid() && $this->attempt(static function () use ($copy, $incidents, $form): string {
            $fine = $incidents->declareDamage($copy, $form->get('description')->getData(), $form->get('fineCents')->getData())->getFine();

            return 'Dégradation enregistrée.'.($fine ? sprintf(' Pénalité de %s à la charge de %s.', Money::format($fine->getAmountCents()), $fine->getMember()->getFullName()) : '');
        })) {
            return $this->redirectToRoute('admin_copy_index');
        }

        return $this->renderCirculationForm($form, sprintf('Déclarer abîmé : %s', $copy->getBarcode()), 'Enregistrer la dégradation', 'admin_copy_index', sprintf(
            '« %s ». L\'exemplaire passera à l\'état « Abîmé » et reste empruntable. Prix de remplacement : %s.',
            $copy->getEdition()->getTitle(), Money::format($copy->getReplacementPriceCents()),
        ));
    }

    #[AdminRoute('/{id}/lost', 'lost', options: ['methods' => ['GET', 'POST']])]
    public function declareLost(Copy $copy, Request $request, IncidentService $incidents): Response
    {
        $form = $this->createForm(IncidentDeclarationType::class);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid() && $this->attempt(static function () use ($copy, $incidents, $form): string {
            $fine = $incidents->declareLost($copy, $form->get('description')->getData())->getFine();

            return 'Perte déclarée.'.($fine ? sprintf(' Pénalité de %s à la charge de %s.', Money::format($fine->getAmountCents()), $fine->getMember()->getFullName()) : '');
        })) {
            return $this->redirectToRoute('admin_copy_index');
        }

        return $this->renderCirculationForm($form, sprintf('Déclarer perdu : %s', $copy->getBarcode()), 'Déclarer la perte', 'admin_copy_index', sprintf(
            '« %s ». S\'il est en prêt, l\'emprunteur devra le prix de remplacement (%s).',
            $copy->getEdition()->getTitle(), Money::format($copy->getReplacementPriceCents()),
        ));
    }

    public static function getEntityFqcn(): string
    {
        return Copy::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('Exemplaire')
            ->setEntityLabelInPlural('Exemplaires')
            ->setSearchFields(['barcode', 'shelfMark', 'edition.title', 'edition.isbn13'])
            ->setDefaultSort(['barcode' => 'ASC']);
    }

    public function configureFilters(Filters $filters): Filters
    {
        return $filters
            ->add(ChoiceFilter::new('status', 'Statut')->setChoices(CopyStatus::cases()))
            ->add(ChoiceFilter::new('physicalState', 'État')->setChoices(PhysicalState::cases()))
            ->add(EntityFilter::new('homeSite', 'Site de rattachement'))
            ->add(EntityFilter::new('currentSite', 'Localisation'));
    }

    public function configureFields(string $pageName): iterable
    {
        yield IdField::new('id')->hideOnForm();
        yield TextField::new('barcode', 'Code-barres');
        yield AssociationField::new('edition', 'Édition')->autocomplete();
        yield TextField::new('shelfMark', 'Cote');
        // Circulation fields change only through the services: read-only in the forms.
        yield ChoiceField::new('status', 'Statut')->hideOnForm()->renderAsBadges([
            CopyStatus::Available->value => 'success',
            CopyStatus::OnLoan->value => 'info',
            CopyStatus::OnHold->value => 'warning',
            CopyStatus::InTransit->value => 'primary',
            CopyStatus::Lost->value => 'danger',
            CopyStatus::Withdrawn->value => 'secondary',
        ]);
        yield ChoiceField::new('physicalState', 'État')->renderAsBadges([
            PhysicalState::Good->value => 'success',
            PhysicalState::Worn->value => 'warning',
            PhysicalState::Damaged->value => 'danger',
        ]);
        yield AssociationField::new('homeSite', 'Site de rattachement');
        yield AssociationField::new('currentSite', 'Localisation')
            ->setFormTypeOption('disabled', Crud::PAGE_EDIT === $pageName)
            ->setHelp('Modifiable à la création ; ensuite, elle change par les transferts et les retours.');
        yield MoneyField::new('replacementPriceCents', 'Prix de remplacement')->setCurrency('MAD')->setStoredAsCents()->hideOnIndex();
        yield DateField::new('acquiredOn', 'Acquis le')->hideOnIndex();
    }
}
