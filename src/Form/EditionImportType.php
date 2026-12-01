<?php

declare(strict_types=1);

namespace App\Form;

use App\Enum\MediaType;
use App\Service\OpenLibrary\Model\EditionDraft;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\LanguageType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\Extension\Core\Type\UrlType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/** Catalogue record prefilled from Open Library, checked by the librarian before saving. */
final class EditionImportType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('title', TextType::class, ['label' => 'Titre de l\'édition', 'empty_data' => ''])
            ->add('workTitle', TextType::class, [
                'label' => 'Titre de l\'œuvre',
                'empty_data' => '',
                'help' => 'Sert à retrouver l\'œuvre si elle est déjà au catalogue (avec le premier auteur).',
            ])
            ->add('authors', TextareaType::class, [
                'label' => 'Auteurs',
                'required' => false,
                'help' => 'Un nom complet par ligne, dans l\'ordre (« Tahar Ben Jelloun »). Utilisés seulement pour une nouvelle œuvre.',
                'attr' => ['rows' => 3],
            ])
            ->add('publisher', TextType::class, ['label' => 'Éditeur', 'required' => false])
            ->add('publishedYear', IntegerType::class, ['label' => 'Année de publication', 'required' => false])
            ->add('pages', IntegerType::class, ['label' => 'Nombre de pages', 'required' => false])
            ->add('language', LanguageType::class, [
                'label' => 'Langue',
                'preferred_choices' => ['fr', 'ar', 'en', 'es'],
                'help' => 'Open Library ne la fournit pas toujours : vérifiez-la.',
            ])
            ->add('mediaType', EnumType::class, [
                'label' => 'Support',
                'class' => MediaType::class,
                'choice_label' => static fn (MediaType $type): string => $type->label(),
                'help' => 'Open Library ne distingue pas les BD des livres.',
            ])
            ->add('coverUrl', UrlType::class, ['label' => 'URL de la couverture', 'required' => false, 'default_protocol' => null]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => EditionDraft::class,
            'csrf_token_id' => 'admin-openlibrary-import',
        ]);
    }
}
