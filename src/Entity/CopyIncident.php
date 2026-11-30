<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\IncidentType;
use App\Repository\CopyIncidentRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Loss or damage of a copy, possibly noticed outside any loan. May produce a fine.
 */
#[ORM\Entity(repositoryClass: CopyIncidentRepository::class)]
class CopyIncident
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
    private ?Loan $loan = null;

    #[ORM\OneToOne]
    private ?Fine $fine = null;

    #[ORM\Column(length: 20, enumType: IncidentType::class)]
    private IncidentType $type = IncidentType::Damaged;

    #[ORM\Column(type: Types::TEXT)]
    #[Assert\NotBlank]
    private string $description = '';

    #[ORM\Column]
    private \DateTimeImmutable $declaredAt;

    public function __construct()
    {
        $this->declaredAt = new \DateTimeImmutable();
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

    public function getLoan(): ?Loan
    {
        return $this->loan;
    }

    public function setLoan(?Loan $loan): static
    {
        $this->loan = $loan;

        return $this;
    }

    public function getFine(): ?Fine
    {
        return $this->fine;
    }

    public function setFine(?Fine $fine): static
    {
        $this->fine = $fine;

        return $this;
    }

    public function getType(): IncidentType
    {
        return $this->type;
    }

    public function setType(IncidentType $type): static
    {
        $this->type = $type;

        return $this;
    }

    public function getDescription(): string
    {
        return $this->description;
    }

    public function setDescription(string $description): static
    {
        $this->description = $description;

        return $this;
    }

    public function getDeclaredAt(): \DateTimeImmutable
    {
        return $this->declaredAt;
    }

    public function setDeclaredAt(\DateTimeImmutable $declaredAt): static
    {
        $this->declaredAt = $declaredAt;

        return $this;
    }
}
