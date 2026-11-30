<?php

declare(strict_types=1);

namespace App\DataFixtures;

use App\Entity\Member;
use App\Entity\Site;
use App\Entity\User;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Common\DataFixtures\DependentFixtureInterface;
use Doctrine\Persistence\ObjectManager;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Demo accounts documented in README.md (password: demo1234).
 */
class UserFixtures extends Fixture implements DependentFixtureInterface
{
    public const DEMO_PASSWORD = 'demo1234';

    public function __construct(private readonly UserPasswordHasherInterface $hasher)
    {
    }

    public function getDependencies(): array
    {
        return [SiteFixtures::class, MemberFixtures::class];
    }

    public function load(ObjectManager $manager): void
    {
        $accounts = [
            ['admin@mediatheque.test', [User::ROLE_ADMIN], null, null],
            ['biblio@mediatheque.test', [User::ROLE_LIBRARIAN], $this->getReference(SiteFixtures::TALBORJT, Site::class), null],
            ['adherent@mediatheque.test', [User::ROLE_MEMBER], null, $this->getReference(MemberFixtures::DEMO_MEMBER, Member::class)],
        ];

        foreach ($accounts as [$email, $roles, $site, $member]) {
            $user = (new User())->setEmail($email)->setRoles($roles)->setSite($site)->setMember($member);
            $user->setPassword($this->hasher->hashPassword($user, self::DEMO_PASSWORD));
            $manager->persist($user);
        }

        $manager->flush();
    }
}
