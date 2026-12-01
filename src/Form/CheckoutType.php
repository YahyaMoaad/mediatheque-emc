<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\Site;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\NotBlank;

/** Desk checkout: the member's card and the copy's barcode, as scanned. */
final class CheckoutType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('cardNumber', TextType::class, [
                'label' => 'N° de carte de l\'adhérent',
                'constraints' => [new NotBlank()],
                'attr' => ['autofocus' => true],
            ])
            ->add('barcode', TextType::class, [
                'label' => 'Code-barres de l\'exemplaire',
                'constraints' => [new NotBlank()],
            ])
            ->add('site', EntityType::class, [
                'label' => 'Site de prêt',
                'class' => Site::class,
                'choice_label' => 'name',
                'constraints' => [new NotBlank()],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['csrf_token_id' => 'admin-checkout']);
    }
}
