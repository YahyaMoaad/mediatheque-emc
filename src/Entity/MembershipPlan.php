<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\MembershipPlanRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Subscription plan: holds every numeric lending rule (quotas, durations, fines).
 */
#[ORM\Entity(repositoryClass: MembershipPlanRepository::class)]
#[UniqueEntity(fields: ['code'], message: 'Ce code de formule est déjà utilisé.')]
class MembershipPlan
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 20, unique: true)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 20)]
    private string $code = '';

    #[ORM\Column(length: 100)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 100)]
    private string $name = '';

    #[ORM\Column(type: Types::SMALLINT)]
    #[Assert\Positive]
    private int $maxLoans = 5;

    #[ORM\Column(type: Types::SMALLINT)]
    #[Assert\Positive]
    private int $loanDays = 21;

    #[ORM\Column(type: Types::SMALLINT)]
    #[Assert\PositiveOrZero]
    private int $maxRenewals = 1;

    #[ORM\Column(type: Types::SMALLINT)]
    #[Assert\PositiveOrZero]
    private int $maxReservations = 3;

    #[ORM\Column]
    #[Assert\PositiveOrZero]
    private int $annualFeeCents = 0;

    #[ORM\Column]
    #[Assert\PositiveOrZero]
    private int $dailyFineCents = 0;

    /** Maximum late fine for a single loan. */
    #[ORM\Column]
    #[Assert\PositiveOrZero]
    private int $fineCapCents = 0;

    #[ORM\Column]
    private bool $active = true;

    public function __toString(): string
    {
        return $this->name;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getCode(): string
    {
        return $this->code;
    }

    public function setCode(string $code): static
    {
        $this->code = $code;

        return $this;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function setName(string $name): static
    {
        $this->name = $name;

        return $this;
    }

    public function getMaxLoans(): int
    {
        return $this->maxLoans;
    }

    public function setMaxLoans(int $maxLoans): static
    {
        $this->maxLoans = $maxLoans;

        return $this;
    }

    public function getLoanDays(): int
    {
        return $this->loanDays;
    }

    public function setLoanDays(int $loanDays): static
    {
        $this->loanDays = $loanDays;

        return $this;
    }

    public function getMaxRenewals(): int
    {
        return $this->maxRenewals;
    }

    public function setMaxRenewals(int $maxRenewals): static
    {
        $this->maxRenewals = $maxRenewals;

        return $this;
    }

    public function getMaxReservations(): int
    {
        return $this->maxReservations;
    }

    public function setMaxReservations(int $maxReservations): static
    {
        $this->maxReservations = $maxReservations;

        return $this;
    }

    public function getAnnualFeeCents(): int
    {
        return $this->annualFeeCents;
    }

    public function setAnnualFeeCents(int $annualFeeCents): static
    {
        $this->annualFeeCents = $annualFeeCents;

        return $this;
    }

    public function getDailyFineCents(): int
    {
        return $this->dailyFineCents;
    }

    public function setDailyFineCents(int $dailyFineCents): static
    {
        $this->dailyFineCents = $dailyFineCents;

        return $this;
    }

    public function getFineCapCents(): int
    {
        return $this->fineCapCents;
    }

    public function setFineCapCents(int $fineCapCents): static
    {
        $this->fineCapCents = $fineCapCents;

        return $this;
    }

    public function isActive(): bool
    {
        return $this->active;
    }

    public function setActive(bool $active): static
    {
        $this->active = $active;

        return $this;
    }
}
