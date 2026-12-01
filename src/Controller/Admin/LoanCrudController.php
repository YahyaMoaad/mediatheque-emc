<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\Copy;
use App\Entity\Loan;
use App\Entity\Member;
use App\Enum\LoanStatus;
use App\Form\CheckoutType;
use App\Form\IncidentDeclarationType;
use App\Service\IncidentService;
use App\Service\LoanService;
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
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IntegerField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use EasyCorp\Bundle\EasyAdminBundle\Filter\ChoiceFilter;
use EasyCorp\Bundle\EasyAdminBundle\Filter\DateTimeFilter;
use EasyCorp\Bundle\EasyAdminBundle\Filter\EntityFilter;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Loans are never typed in: checkout, return, renewal and loss go through LoanService / IncidentService.
 */
final class LoanCrudController extends AbstractCrudController
{
    use CirculationActionsTrait;

    public static function getEntityFqcn(): string
    {
        return Loan::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('Prêt')
            ->setEntityLabelInPlural('Prêts')
            ->setSearchFields(['copy.barcode', 'copy.edition.title', 'member.lastName', 'member.firstName', 'member.cardNumber'])
            // LOST, then ONGOING (most overdue first), then RETURNED.
            ->setDefaultSort(['status' => 'ASC', 'dueOn' => 'ASC'])
            ->setHelp('index', 'Les prêts passent par « Prêter » : abonnement, quota, pénalités impayées et disponibilité sont vérifiés.');
    }

    public function configureActions(Actions $actions): Actions
    {
        $ongoing = static fn (Loan $loan): bool => LoanStatus::Ongoing === $loan->getStatus();

        return $actions
            ->disable(Action::NEW, Action::EDIT, Action::DELETE, Action::BATCH_DELETE)
            ->add(Crud::PAGE_INDEX, Action::new('checkout', 'Prêter', 'fa fa-hand-holding')
                ->linkToRoute('admin_loan_checkout')->createAsGlobalAction()->asPrimaryAction())
            ->add(Crud::PAGE_INDEX, $this->postAction('returnLoan', 'Retour', 'fa fa-rotate-left', 'admin_loan_return', $ongoing))
            ->add(Crud::PAGE_INDEX, $this->postAction('renewLoan', 'Prolonger', 'fa fa-calendar-plus', 'admin_loan_renew', $ongoing))
            ->add(Crud::PAGE_INDEX, Action::new('declareLost', 'Déclarer perdu', 'fa fa-triangle-exclamation')
                ->linkToRoute('admin_loan_lost', static fn (Loan $loan): array => ['id' => $loan->getId()])
                ->displayIf($ongoing)->asDangerAction())
            ->add(Crud::PAGE_DETAIL, $this->postAction('returnLoan', 'Retour', 'fa fa-rotate-left', 'admin_loan_return', $ongoing))
            ->add(Crud::PAGE_DETAIL, $this->postAction('renewLoan', 'Prolonger', 'fa fa-calendar-plus', 'admin_loan_renew', $ongoing));
    }

    #[AdminRoute('/checkout', 'checkout', options: ['methods' => ['GET', 'POST']])]
    public function checkout(Request $request, LoanService $loans, EntityManagerInterface $em): Response
    {
        $form = $this->createForm(CheckoutType::class, ['site' => $this->deskSite()]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $data = $form->getData();
            $member = $em->getRepository(Member::class)->findOneBy(['cardNumber' => trim($data['cardNumber'])]);
            $copy = $em->getRepository(Copy::class)->findOneBy(['barcode' => trim($data['barcode'])]);
            if (null === $member) {
                $form->get('cardNumber')->addError(new FormError('Aucun adhérent avec ce numéro de carte.'));
            }
            if (null === $copy) {
                $form->get('barcode')->addError(new FormError('Aucun exemplaire avec ce code-barres.'));
            }

            if ($member && $copy && $this->attempt(static function () use ($loans, $member, $copy, $data): string {
                $loan = $loans->checkout($member, $copy, $data['site']);

                return sprintf('Prêt enregistré : « %s » pour %s, retour le %s.', $copy->getEdition()->getTitle(), $member->getFullName(), $loan->getDueOn()->format('d/m/Y'));
            })) {
                return $this->redirectToRoute('admin_loan_checkout'); // ready for the next item at the desk
            }
        }

        return $this->renderCirculationForm($form, 'Prêter un document', 'Enregistrer le prêt', 'admin_loan_index');
    }

    #[AdminRoute('/{id}/return', 'return', options: ['methods' => ['POST']])]
    public function returnLoan(Loan $loan, Request $request, LoanService $loans): Response
    {
        $this->denyUnlessCsrfTokenValid($request);
        $this->attempt(function () use ($loan, $loans): string {
            $outcome = $loans->return($loan, $this->deskSite($loan->getCopy()->getCurrentSite()));
            $message = sprintf('Retour enregistré : « %s ».', $loan->getCopy()->getEdition()->getTitle());
            if (null !== $outcome->fine) {
                $message .= sprintf(' Pénalité de retard : %s (%d jour(s)).', Money::format($outcome->fine->getAmountCents()), $loan->getDaysLate());
            }
            $reservation = $outcome->reservation;
            if (null !== $reservation) {
                $message .= null !== $reservation->getHoldUntil()
                    ? sprintf(' À mettre de côté pour %s jusqu\'au %s.', $reservation->getMember()->getFullName(), $reservation->getHoldUntil()->format('d/m/Y'))
                    : sprintf(' À envoyer à %s pour %s (transfert créé).', $reservation->getPickupSite()->getName(), $reservation->getMember()->getFullName());
            }

            return $message;
        });

        return $this->redirectToRoute('admin_loan_index');
    }

    #[AdminRoute('/{id}/renew', 'renew', options: ['methods' => ['POST']])]
    public function renewLoan(Loan $loan, Request $request, LoanService $loans): Response
    {
        $this->denyUnlessCsrfTokenValid($request);
        $this->attempt(static fn (): string => sprintf('Prêt prolongé jusqu\'au %s.', $loans->renew($loan)->getDueOn()->format('d/m/Y')));

        return $this->redirectToRoute('admin_loan_index');
    }

    #[AdminRoute('/{id}/lost', 'lost', options: ['methods' => ['GET', 'POST']])]
    public function declareLost(Loan $loan, Request $request, IncidentService $incidents): Response
    {
        $form = $this->createForm(IncidentDeclarationType::class);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid() && $this->attempt(static function () use ($loan, $incidents, $form): string {
            $fine = $incidents->declareLost($loan->getCopy(), $form->get('description')->getData())->getFine();

            return 'Perte déclarée.'.($fine ? sprintf(' Pénalité de %s à la charge de %s.', Money::format($fine->getAmountCents()), $fine->getMember()->getFullName()) : '');
        })) {
            return $this->redirectToRoute('admin_loan_index');
        }

        $copy = $loan->getCopy();

        return $this->renderCirculationForm($form, sprintf('Déclarer perdu : %s', $copy->getBarcode()), 'Déclarer la perte', 'admin_loan_index', sprintf(
            '« %s », prêté à %s. Le prêt et l\'exemplaire passeront « Perdu » et le prix de remplacement (%s) sera facturé.',
            $copy->getEdition()->getTitle(), $loan->getMember()->getFullName(), Money::format($copy->getReplacementPriceCents()),
        ));
    }

    public function configureFilters(Filters $filters): Filters
    {
        return $filters
            ->add(ChoiceFilter::new('status', 'Statut')->setChoices(LoanStatus::cases()))
            ->add(DateTimeFilter::new('dueOn', 'Échéance'))
            ->add(EntityFilter::new('member', 'Adhérent'))
            ->add(EntityFilter::new('checkoutSite', 'Site de prêt'));
    }

    public function configureFields(string $pageName): iterable
    {
        yield IdField::new('id')->hideOnForm();
        yield AssociationField::new('copy', 'Exemplaire')->autocomplete();
        yield TextField::new('copy.edition.title', 'Titre')->onlyOnIndex();
        yield AssociationField::new('member', 'Adhérent')->autocomplete();
        yield AssociationField::new('checkoutSite', 'Site de prêt')->hideOnIndex();
        yield DateTimeField::new('loanedAt', 'Prêté le');
        yield DateField::new('dueOn', 'Échéance');
        yield IntegerField::new('daysLate', 'Jours de retard')->onlyOnIndex()
            ->formatValue(static fn (int $days, Loan $loan) => LoanStatus::Ongoing === $loan->getStatus() && $days > 0 ? $days : '—');
        yield IntegerField::new('renewalCount', 'Prolongations')->hideOnIndex();
        yield ChoiceField::new('status', 'Statut')->renderAsBadges([
            LoanStatus::Ongoing->value => 'info',
            LoanStatus::Returned->value => 'success',
            LoanStatus::Lost->value => 'danger',
        ]);
        yield DateTimeField::new('returnedAt', 'Rendu le')->hideOnIndex();
        yield AssociationField::new('returnSite', 'Site de retour')->hideOnIndex();
        yield AssociationField::new('renewals', 'Historique des prolongations')->onlyOnDetail();
    }
}
