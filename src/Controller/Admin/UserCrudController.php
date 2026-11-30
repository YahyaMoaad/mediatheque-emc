<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Filters;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\BooleanField;
use EasyCorp\Bundle\EasyAdminBundle\Field\ChoiceField;
use EasyCorp\Bundle\EasyAdminBundle\Field\EmailField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use EasyCorp\Bundle\EasyAdminBundle\Filter\BooleanFilter;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Validator\Constraints\Length;

/**
 * Online accounts: administrators only. The password is typed in clear in an unmapped
 * field and hashed before saving; leaving it empty on edit keeps the current one.
 */
final class UserCrudController extends AbstractCrudController
{
    private const ROLE_CHOICES = [
        'Adhérent' => User::ROLE_MEMBER,
        'Bibliothécaire' => User::ROLE_LIBRARIAN,
        'Administrateur' => User::ROLE_ADMIN,
    ];

    public function __construct(private readonly UserPasswordHasherInterface $hasher)
    {
    }

    public static function getEntityFqcn(): string
    {
        return User::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('Utilisateur')
            ->setEntityLabelInPlural('Utilisateurs')
            ->setSearchFields(['email'])
            ->setDefaultSort(['email' => 'ASC'])
            ->setEntityPermission(User::ROLE_ADMIN);
    }

    public function configureActions(Actions $actions): Actions
    {
        return AdminOnly::restrict($actions);
    }

    public function configureFilters(Filters $filters): Filters
    {
        return $filters->add(BooleanFilter::new('active', 'Actif'));
    }

    public function configureFields(string $pageName): iterable
    {
        yield IdField::new('id')->hideOnForm();
        yield EmailField::new('email', 'Email');
        yield ChoiceField::new('roles', 'Rôles')
            ->setChoices(self::ROLE_CHOICES)
            ->allowMultipleChoices()
            ->renderExpanded()
            ->renderAsBadges();
        yield AssociationField::new('member', 'Fiche adhérent')->autocomplete()->setHelp('Pour un compte adhérent.');
        yield AssociationField::new('site', 'Site')->setHelp('Pour un bibliothécaire.');
        yield TextField::new('plainPassword', Crud::PAGE_NEW === $pageName ? 'Mot de passe' : 'Nouveau mot de passe')
            ->onlyOnForms()
            ->setFormType(PasswordType::class)
            ->setFormTypeOptions([
                'mapped' => false,
                'required' => Crud::PAGE_NEW === $pageName,
                'constraints' => [new Length(min: 8)],
            ])
            ->setHelp(Crud::PAGE_EDIT === $pageName ? 'Laisser vide pour conserver le mot de passe actuel.' : '8 caractères minimum.');
        yield BooleanField::new('active', 'Actif')->renderAsSwitch(false);
    }

    public function persistEntity(EntityManagerInterface $entityManager, $entityInstance): void
    {
        $this->hashSubmittedPassword($entityInstance);
        parent::persistEntity($entityManager, $entityInstance);
    }

    public function updateEntity(EntityManagerInterface $entityManager, $entityInstance): void
    {
        $this->hashSubmittedPassword($entityInstance);
        parent::updateEntity($entityManager, $entityInstance);
    }

    private function hashSubmittedPassword(User $user): void
    {
        $plain = $this->getContext()?->getRequest()->request->all()['User']['plainPassword'] ?? null;
        if (is_string($plain) && '' !== $plain) {
            $user->setPassword($this->hasher->hashPassword($user, $plain));
        }
    }
}
