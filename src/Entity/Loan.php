<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\LoanStatus;
use App\Repository\LoanRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * A copy lent to a member. The due date is computed at checkout and frozen here,
 * so a later plan change does not affect ongoing loans.
 */
#[ORM\Entity(repositoryClass: LoanRepository::class)]
#[ORM\Index(name: 'idx_loan_member_status', columns: ['member_id', 'status'])]
#[ORM\Index(name: 'idx_loan_copy_status', columns: ['copy_id', 'status'])]
#[ORM\Index(name: 'idx_loan_status_due', columns: ['status', 'due_on'])]
class Loan
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    #[Assert\NotNull]
    private ?Copy $copy = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    #[Assert\NotNull]
    private ?Member $member = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    #[Assert\NotNull]
    private ?Site $checkoutSite = null;

    #[ORM\ManyToOne]
    private ?Site $returnSite = null;

    #[ORM\Column]
    private \DateTimeImmutable $loanedAt;

    #[ORM\Column(type: Types::DATE_IMMUTABLE)]
    #[Assert\NotNull]
    private \DateTimeImmutable $dueOn;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $returnedAt = null;

    /** Denormalised so the renewal rule can be checked under lock; history in LoanRenewal. */
    #[ORM\Column(type: Types::SMALLINT)]
    #[Assert\PositiveOrZero]
    private int $renewalCount = 0;

    #[ORM\Column(length: 20, enumType: LoanStatus::class)]
    private LoanStatus $status = LoanStatus::Ongoing;

    /** @var Collection<int, LoanRenewal> */
    #[ORM\OneToMany(targetEntity: LoanRenewal::class, mappedBy: 'loan')]
    #[ORM\OrderBy(['renewedAt' => 'ASC'])]
    private Collection $renewals;

    public function __construct()
    {
        $this->loanedAt = new \DateTimeImmutable();
        $this->dueOn = new \DateTimeImmutable('today');
        $this->renewals = new ArrayCollection();
    }

    public function __toString(): string
    {
        return sprintf('Prêt #%d – %s (échéance %s)', $this->id, $this->copy?->getBarcode(), $this->dueOn->format('d/m/Y'));
    }

    /** Calendar days late on the given day (0 if not overdue). Computed, never stored. */
    public function getDaysLate(?\DateTimeImmutable $on = null): int
    {
        $on = ($on ?? $this->returnedAt ?? new \DateTimeImmutable())->setTime(0, 0);
        if ($on <= $this->dueOn) {
            return 0;
        }

        return (int) $this->dueOn->diff($on)->days;
    }

    public function isOverdue(?\DateTimeImmutable $on = null): bool
    {
        return LoanStatus::Ongoing === $this->status && $this->getDaysLate($on) > 0;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getCopy(): ?Copy
    {
        return $this->copy;
    }

    public function setCopy(?Copy $copy): static
    {
        $this->copy = $copy;

        return $this;
    }

    public function getMember(): ?Member
    {
        return $this->member;
    }

    public function setMember(?Member $member): static
    {
        $this->member = $member;

        return $this;
    }

    public function getCheckoutSite(): ?Site
    {
        return $this->checkoutSite;
    }

    public function setCheckoutSite(?Site $checkoutSite): static
    {
        $this->checkoutSite = $checkoutSite;

        return $this;
    }

    public function getReturnSite(): ?Site
    {
        return $this->returnSite;
    }

    public function setReturnSite(?Site $returnSite): static
    {
        $this->returnSite = $returnSite;

        return $this;
    }

    public function getLoanedAt(): \DateTimeImmutable
    {
        return $this->loanedAt;
    }

    public function setLoanedAt(\DateTimeImmutable $loanedAt): static
    {
        $this->loanedAt = $loanedAt;

        return $this;
    }

    public function getDueOn(): \DateTimeImmutable
    {
        return $this->dueOn;
    }

    public function setDueOn(\DateTimeImmutable $dueOn): static
    {
        $this->dueOn = $dueOn->setTime(0, 0);

        return $this;
    }

    public function getReturnedAt(): ?\DateTimeImmutable
    {
        return $this->returnedAt;
    }

    public function setReturnedAt(?\DateTimeImmutable $returnedAt): static
    {
        $this->returnedAt = $returnedAt;

        return $this;
    }

    public function getRenewalCount(): int
    {
        return $this->renewalCount;
    }

    public function setRenewalCount(int $renewalCount): static
    {
        $this->renewalCount = $renewalCount;

        return $this;
    }

    public function getStatus(): LoanStatus
    {
        return $this->status;
    }

    public function setStatus(LoanStatus $status): static
    {
        $this->status = $status;

        return $this;
    }

    /** @return Collection<int, LoanRenewal> */
    public function getRenewals(): Collection
    {
        return $this->renewals;
    }

    public function addRenewal(LoanRenewal $renewal): static
    {
        if (!$this->renewals->contains($renewal)) {
            $this->renewals->add($renewal);
            $renewal->setLoan($this);
        }

        return $this;
    }
}
