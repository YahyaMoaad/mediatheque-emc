<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\LoanRenewalRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * History entry of a loan renewal.
 */
#[ORM\Entity(repositoryClass: LoanRenewalRepository::class)]
class LoanRenewal
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'renewals')]
    #[ORM\JoinColumn(nullable: false)]
    #[Assert\NotNull]
    private ?Loan $loan = null;

    #[ORM\Column]
    private \DateTimeImmutable $renewedAt;

    #[ORM\Column(type: Types::DATE_IMMUTABLE)]
    private \DateTimeImmutable $previousDueOn;

    #[ORM\Column(type: Types::DATE_IMMUTABLE)]
    #[Assert\GreaterThan(propertyPath: 'previousDueOn')]
    private \DateTimeImmutable $newDueOn;

    public function __construct(\DateTimeImmutable $previousDueOn, \DateTimeImmutable $newDueOn, ?\DateTimeImmutable $renewedAt = null)
    {
        $this->renewedAt = $renewedAt ?? new \DateTimeImmutable();
        $this->previousDueOn = $previousDueOn;
        $this->newDueOn = $newDueOn;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getLoan(): ?Loan
    {
        return $this->loan;
    }

    public function setLoan(?Loan $loan): static
    {
        $this->loan = $loan;

        return $this;
    }

    public function getRenewedAt(): \DateTimeImmutable
    {
        return $this->renewedAt;
    }

    public function getPreviousDueOn(): \DateTimeImmutable
    {
        return $this->previousDueOn;
    }

    public function getNewDueOn(): \DateTimeImmutable
    {
        return $this->newDueOn;
    }
}
