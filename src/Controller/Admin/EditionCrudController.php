<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\Edition;
use App\Enum\MediaType;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Filters;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\ChoiceField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use EasyCorp\Bundle\EasyAdminBundle\Field\ImageField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IntegerField;
use EasyCorp\Bundle\EasyAdminBundle\Field\LanguageField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use EasyCorp\Bundle\EasyAdminBundle\Field\UrlField;
use EasyCorp\Bundle\EasyAdminBundle\Filter\ChoiceFilter;
use EasyCorp\Bundle\EasyAdminBundle\Filter\EntityFilter;
use EasyCorp\Bundle\EasyAdminBundle\Filter\LanguageFilter;

final class EditionCrudController extends AbstractCrudController
{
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
        // Shortcut to the reservation form, with this edition preselected.
        return $actions->add(Crud::PAGE_INDEX, Action::new('reserve', 'Réserver', 'fa fa-bookmark')
            ->linkToRoute('admin_reservation_reserve', static fn (Edition $edition): array => ['edition' => $edition->getId()]));
    }

    public function configureFilters(Filters $filters): Filters
    {
        return $filters
            ->add(ChoiceFilter::new('mediaType', 'Support')->setChoices(MediaType::cases()))
            ->add(EntityFilter::new('publisher', 'Éditeur'))
            ->add(LanguageFilter::new('language', 'Langue'));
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
        yield UrlField::new('coverUrl', 'URL de la couverture')->onlyOnForms();
        yield ImageField::new('coverUrl', 'Couverture')->onlyOnDetail();
        yield TextField::new('openLibraryKey', 'Clé Open Library')->hideOnIndex();
    }
}
