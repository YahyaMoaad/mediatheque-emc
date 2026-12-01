<?php

declare(strict_types=1);

namespace App\Form;

use App\Service\OpenLibrary\BatchImporter;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Callback;
use Symfony\Component\Validator\Constraints\File;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/** List of ISBN to import from Open Library: typed or pasted, or a text / CSV file. */
final class BatchImportType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('isbns', TextareaType::class, [
                'label' => 'ISBN, un par ligne',
                'required' => false,
                'help' => sprintf('%d ISBN au maximum par lot. Les lignes vides sont ignorées.', BatchImporter::MAX_ISBNS),
                'attr' => ['rows' => 10, 'placeholder' => "978-2-07-061275-8\n2020097162"],
            ])
            ->add('file', FileType::class, [
                'label' => 'Ou un fichier',
                'required' => false,
                'help' => 'Fichier .txt ou .csv : un ISBN par ligne (première colonne pour un CSV).',
                'constraints' => [new File(maxSize: '100k', extensions: ['txt', 'csv'])],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'csrf_token_id' => 'admin-openlibrary-batch',
            'constraints' => [new Callback(static function (?array $data, ExecutionContextInterface $context): void {
                if (null === ($data['file'] ?? null) && '' === trim((string) ($data['isbns'] ?? ''))) {
                    $context->buildViolation('Saisissez des ISBN ou choisissez un fichier.')->atPath('[isbns]')->addViolation();
                }
            })],
        ]);
    }
}
