<?php

declare(strict_types=1);

namespace App\Form;

use App\Service\OpenLibrary\Isbn;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Callback;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/** ISBN to look up on Open Library (back-office import). */
final class IsbnLookupType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('isbn', TextType::class, [
            'label' => 'ISBN',
            'help' => '10 ou 13 chiffres, avec ou sans tirets (ex. 978-2-07-061275-8).',
            'attr' => ['autofocus' => true, 'inputmode' => 'numeric', 'autocomplete' => 'off'],
            'constraints' => [
                new NotBlank(),
                new Callback(static function (?string $value, ExecutionContextInterface $context): void {
                    if (null !== $value && '' !== trim($value) && null === Isbn::normalize($value)) {
                        $context->addViolation('ISBN invalide : 10 ou 13 chiffres attendus, avec une clé de contrôle correcte.');
                    }
                }),
            ],
        ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['csrf_token_id' => 'admin-isbn-lookup']);
    }
}
