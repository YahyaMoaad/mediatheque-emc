<?php

declare(strict_types=1);

namespace App\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\MoneyType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Constraints\PositiveOrZero;

/** Loss or damage declaration; the fine field only exists for damage. */
final class IncidentDeclarationType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('description', TextareaType::class, [
            'label' => 'Description (circonstances, état constaté)',
            'constraints' => [new NotBlank()],
        ]);

        if ($options['with_fine']) {
            $builder->add('fineCents', MoneyType::class, [
                'label' => 'Pénalité à facturer à l\'emprunteur (facultatif)',
                'currency' => 'MAD',
                'divisor' => 100,
                'input' => 'integer',
                'required' => false,
                'constraints' => [new PositiveOrZero()],
                'help' => 'Uniquement si l\'exemplaire est en prêt ; au plus le prix de remplacement.',
            ]);
        }
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['with_fine' => false, 'csrf_token_id' => 'admin-incident']);
        $resolver->setAllowedTypes('with_fine', 'bool');
    }
}
