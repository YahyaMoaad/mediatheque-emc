<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\Edition;
use App\Entity\Site;
use Doctrine\ORM\EntityRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\NotBlank;

/** Reservation taken at the desk for a member. */
final class ReservationRequestType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('cardNumber', TextType::class, [
                'label' => 'N° de carte de l\'adhérent',
                'constraints' => [new NotBlank()],
                'attr' => ['autofocus' => true],
            ])
            ->add('edition', EntityType::class, [
                'label' => 'Édition',
                'class' => Edition::class,
                'query_builder' => static fn (EntityRepository $repository) => $repository->createQueryBuilder('e')->orderBy('e.title', 'ASC'),
                'choice_label' => static fn (Edition $edition): string => sprintf('%s (%s%s)', $edition->getTitle(), $edition->getMediaType()->label(), $edition->getIsbn13() ? ', '.$edition->getIsbn13() : ''),
                'placeholder' => 'Choisir une édition',
                'constraints' => [new NotBlank()],
            ])
            ->add('pickupSite', EntityType::class, [
                'label' => 'Site de retrait',
                'class' => Site::class,
                'choice_label' => 'name',
                'constraints' => [new NotBlank()],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['csrf_token_id' => 'admin-reservation']);
    }
}
