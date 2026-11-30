<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\ContributionRole;
use App\Repository\ContributionRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * Credits a contributor with a role, either on a work or on an edition (never both).
 *
 * The XOR is enforced by the validator below and by a CHECK constraint added in the migration.
 * No onDelete on work/edition: MySQL forbids referential actions on columns used in a CHECK.
 */
#[ORM\Entity(repositoryClass: ContributionRepository::class)]
class Contribution
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    #[Assert\NotNull]
    private ?Contributor $contributor = null;

    #[ORM\ManyToOne(inversedBy: 'contributions')]
    private ?Work $work = null;

    #[ORM\ManyToOne(inversedBy: 'contributions')]
    private ?Edition $edition = null;

    #[ORM\Column(length: 20, enumType: ContributionRole::class)]
    #[Assert\NotNull]
    private ContributionRole $role = ContributionRole::Author;

    #[ORM\Column(type: Types::SMALLINT)]
    #[Assert\PositiveOrZero]
    private int $position = 0;

    #[Assert\Callback]
    public function validateTarget(ExecutionContextInterface $context): void
    {
        if ((null === $this->work) === (null === $this->edition)) {
            $context->buildViolation('Une contribution doit être rattachée soit à une œuvre, soit à une édition (pas les deux).')
                ->atPath('work')
                ->addViolation();
        }
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getContributor(): ?Contributor
    {
        return $this->contributor;
    }

    public function setContributor(?Contributor $contributor): static
    {
        $this->contributor = $contributor;

        return $this;
    }

    public function getWork(): ?Work
    {
        return $this->work;
    }

    public function setWork(?Work $work): static
    {
        $this->work = $work;

        return $this;
    }

    public function getEdition(): ?Edition
    {
        return $this->edition;
    }

    public function setEdition(?Edition $edition): static
    {
        $this->edition = $edition;

        return $this;
    }

    public function getRole(): ContributionRole
    {
        return $this->role;
    }

    public function setRole(ContributionRole $role): static
    {
        $this->role = $role;

        return $this;
    }

    public function getPosition(): int
    {
        return $this->position;
    }

    public function setPosition(int $position): static
    {
        $this->position = $position;

        return $this;
    }
}
