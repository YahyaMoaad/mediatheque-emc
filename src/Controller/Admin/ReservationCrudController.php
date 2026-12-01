<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\Edition;
use App\Entity\Member;
use App\Entity\Reservation;
use App\Enum\ReservationStatus;
use App\Form\ReservationRequestType;
use App\Service\ReservationService;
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
use EasyCorp\Bundle\EasyAdminBundle\Filter\ChoiceFilter;
use EasyCorp\Bundle\EasyAdminBundle\Filter\EntityFilter;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Reservations are taken and cancelled through ReservationService (quotas, FIFO queue, transfers).
 */
final class ReservationCrudController extends AbstractCrudController
{
    use CirculationActionsTrait;

    public static function getEntityFqcn(): string
    {
        return Reservation::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('Réservation')
            ->setEntityLabelInPlural('Réservations')
            ->setSearchFields(['edition.title', 'member.lastName', 'member.cardNumber'])
            // FIFO: queue order of each edition = creation date.
            ->setDefaultSort(['edition' => 'ASC', 'createdAt' => 'ASC']);
    }

    public function configureActions(Actions $actions): Actions
    {
        $active = static fn (Reservation $reservation): bool => \in_array(
            $reservation->getStatus(),
            [ReservationStatus::Pending, ReservationStatus::InTransit, ReservationStatus::Ready],
            true,
        );

        return $actions
            ->disable(Action::NEW, Action::EDIT, Action::DELETE, Action::BATCH_DELETE)
            ->add(Crud::PAGE_INDEX, Action::new('reserve', 'Réserver', 'fa fa-bookmark')
                ->linkToRoute('admin_reservation_reserve')->createAsGlobalAction()->asPrimaryAction())
            ->add(Crud::PAGE_INDEX, $this->postAction('cancelReservation', 'Annuler', 'fa fa-xmark', 'admin_reservation_cancel', $active)->asDangerAction())
            ->add(Crud::PAGE_DETAIL, $this->postAction('cancelReservation', 'Annuler', 'fa fa-xmark', 'admin_reservation_cancel', $active)->asDangerAction());
    }

    /** ?edition={id} preselects the edition (link from the editions list). */
    #[AdminRoute('/reserve', 'reserve', options: ['methods' => ['GET', 'POST']])]
    public function reserve(Request $request, ReservationService $reservations, EntityManagerInterface $em): Response
    {
        $edition = $request->query->getInt('edition') ? $em->find(Edition::class, $request->query->getInt('edition')) : null;
        $form = $this->createForm(ReservationRequestType::class, ['edition' => $edition, 'pickupSite' => $this->deskSite()]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $data = $form->getData();
            $member = $em->getRepository(Member::class)->findOneBy(['cardNumber' => trim($data['cardNumber'])]);
            if (null === $member) {
                $form->get('cardNumber')->addError(new FormError('Aucun adhérent avec ce numéro de carte.'));
            } elseif ($this->attempt(static function () use ($reservations, $member, $data): string {
                $reservation = $reservations->reserve($member, $data['edition'], $data['pickupSite']);

                return ReservationStatus::InTransit === $reservation->getStatus()
                    ? sprintf('Réservation enregistrée : l\'exemplaire %s est demandé à l\'autre site (transfert créé).', $reservation->getCopy()->getBarcode())
                    : sprintf('Réservation enregistrée pour %s : « %s », retrait à %s.', $member->getFullName(), $data['edition']->getTitle(), $data['pickupSite']->getName());
            })) {
                return $this->redirectToRoute('admin_reservation_index');
            }
        }

        return $this->renderCirculationForm($form, 'Réserver un document', 'Enregistrer la réservation', 'admin_reservation_index');
    }

    #[AdminRoute('/{id}/cancel', 'cancel', options: ['methods' => ['POST']])]
    public function cancelReservation(Reservation $reservation, Request $request, ReservationService $reservations): Response
    {
        $this->denyUnlessCsrfTokenValid($request);
        $this->attempt(static function () use ($reservation, $reservations): string {
            $wasReady = ReservationStatus::Ready === $reservation->getStatus();
            $reservations->cancel($reservation);

            return 'Réservation annulée.'.($wasReady ? ' L\'exemplaire mis de côté a été attribué au suivant de la file, ou remis en rayon.' : '');
        });

        return $this->redirectToRoute('admin_reservation_index');
    }

    public function configureFilters(Filters $filters): Filters
    {
        return $filters
            ->add(ChoiceFilter::new('status', 'Statut')->setChoices(ReservationStatus::cases()))
            ->add(EntityFilter::new('edition', 'Édition'))
            ->add(EntityFilter::new('member', 'Adhérent'))
            ->add(EntityFilter::new('pickupSite', 'Site de retrait'));
    }

    public function configureFields(string $pageName): iterable
    {
        yield IdField::new('id')->hideOnForm();
        yield AssociationField::new('edition', 'Édition')->autocomplete();
        yield AssociationField::new('member', 'Adhérent')->autocomplete();
        yield AssociationField::new('pickupSite', 'Site de retrait');
        yield DateTimeField::new('createdAt', 'Demandée le');
        yield ChoiceField::new('status', 'Statut')->renderAsBadges([
            ReservationStatus::Pending->value => 'secondary',
            ReservationStatus::InTransit->value => 'primary',
            ReservationStatus::Ready->value => 'warning',
            ReservationStatus::Fulfilled->value => 'success',
            ReservationStatus::Cancelled->value => 'dark',
            ReservationStatus::Expired->value => 'danger',
        ]);
        yield AssociationField::new('copy', 'Exemplaire attribué')->autocomplete();
        yield DateTimeField::new('readyAt', 'Disponible depuis')->hideOnIndex();
        yield DateField::new('holdUntil', 'Mis de côté jusqu\'au');
    }
}
