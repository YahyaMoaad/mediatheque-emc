<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\FineType;
use App\Repository\FineRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * A member's debt (late return, lost or damaged copy). Unpaid = neither paid nor waived.
 */
#[ORM\Entity(repositoryClass: FineRepository::class)]
#[ORM\Index(name: 'idx_fine_member', columns: ['member_id', 'paid_at', 'waived_at'])]
class Fine
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    #[Assert\NotNull]
    private ?Member $member = null;

    #[ORM\ManyToOne]
    private ?Loan $loan = null;

    #[ORM\Column(length: 20, enumType: FineType::class)]
    private FineType $type = FineType::Late;

    #[ORM\Column]
    #[Assert\Positive]
    private int $amountCents = 0;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $paidAt = null;

    /** Set when a librarian cancels the debt. */
    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $waivedAt = null;

    public function __construct()
    {
        $this->createdAt = new \DateTimeImmutable();
    }

    public function __toString(): string
    {
        return sprintf('%s – %s MAD', $this->type->label(), number_format($this->amountCents / 100, 2, ',', ' '));
    }

    public function isOutstanding(): bool
    {
        return null === $this->paidAt && null === $this->waivedAt;
    }

    public function getId(): ?int
    {
        return $this->id;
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

    public function getLoan(): ?Loan
    {
        return $this->loan;
    }

    public function setLoan(?Loan $loan): static
    {
        $this->loan = $loan;

        return $this;
    }

    public function getType(): FineType
    {
        return $this->type;
    }

    public function setType(FineType $type): static
    {
        $this->type = $type;

        return $this;
    }

    public function getAmountCents(): int
    {
        return $this->amountCents;
    }

    public function setAmountCents(int $amountCents): static
    {
        $this->amountCents = $amountCents;

        return $this;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function setCreatedAt(\DateTimeImmutable $createdAt): static
    {
        $this->createdAt = $createdAt;

        return $this;
    }

    public function getPaidAt(): ?\DateTimeImmutable
    {
        return $this->paidAt;
    }

    public function setPaidAt(?\DateTimeImmutable $paidAt): static
    {
        $this->paidAt = $paidAt;

        return $this;
    }

    public function getWaivedAt(): ?\DateTimeImmutable
    {
        return $this->waivedAt;
    }

    public function setWaivedAt(?\DateTimeImmutable $waivedAt): static
    {
        $this->waivedAt = $waivedAt;

        return $this;
    }
}
