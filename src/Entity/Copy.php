<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\CopyStatus;
use App\Enum\PhysicalState;
use App\Repository\CopyRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * A physical item identified by its barcode.
 *
 * status = circulation state; physicalState = wear (a damaged copy may still be lent).
 * homeSite = owning site; currentSite = where the item actually is.
 */
#[ORM\Entity(repositoryClass: CopyRepository::class)]
#[ORM\Index(name: 'idx_copy_edition_status', columns: ['edition_id', 'status'])]
#[UniqueEntity(fields: ['barcode'], message: 'Ce code-barres est déjà utilisé.')]
class Copy
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'copies')]
    #[ORM\JoinColumn(nullable: false)]
    #[Assert\NotNull]
    private ?Edition $edition = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    #[Assert\NotNull]
    private ?Site $homeSite = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    #[Assert\NotNull]
    private ?Site $currentSite = null;

    #[ORM\Column(length: 30, unique: true)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 30)]
    private string $barcode = '';

    #[ORM\Column(length: 50)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 50)]
    private string $shelfMark = '';

    #[ORM\Column(length: 20, enumType: CopyStatus::class)]
    private CopyStatus $status = CopyStatus::Available;

    #[ORM\Column(length: 20, enumType: PhysicalState::class)]
    private PhysicalState $physicalState = PhysicalState::Good;

    #[ORM\Column]
    #[Assert\PositiveOrZero]
    private int $replacementPriceCents = 0;

    #[ORM\Column(type: Types::DATE_IMMUTABLE)]
    #[Assert\NotNull]
    private \DateTimeImmutable $acquiredOn;

    #[ORM\Version]
    #[ORM\Column(type: Types::INTEGER)]
    private int $version = 1;

    public function __construct()
    {
        $this->acquiredOn = new \DateTimeImmutable('today');
    }

    public function __toString(): string
    {
        return $this->barcode;
    }

    public function getId(): ?int
    {
        return $this->id;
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

    public function getHomeSite(): ?Site
    {
        return $this->homeSite;
    }

    public function setHomeSite(?Site $homeSite): static
    {
        $this->homeSite = $homeSite;

        return $this;
    }

    public function getCurrentSite(): ?Site
    {
        return $this->currentSite;
    }

    public function setCurrentSite(?Site $currentSite): static
    {
        $this->currentSite = $currentSite;

        return $this;
    }

    public function getBarcode(): string
    {
        return $this->barcode;
    }

    public function setBarcode(string $barcode): static
    {
        $this->barcode = $barcode;

        return $this;
    }

    public function getShelfMark(): string
    {
        return $this->shelfMark;
    }

    public function setShelfMark(string $shelfMark): static
    {
        $this->shelfMark = $shelfMark;

        return $this;
    }

    public function getStatus(): CopyStatus
    {
        return $this->status;
    }

    public function setStatus(CopyStatus $status): static
    {
        $this->status = $status;

        return $this;
    }

    public function getPhysicalState(): PhysicalState
    {
        return $this->physicalState;
    }

    public function setPhysicalState(PhysicalState $physicalState): static
    {
        $this->physicalState = $physicalState;

        return $this;
    }

    public function getReplacementPriceCents(): int
    {
        return $this->replacementPriceCents;
    }

    public function setReplacementPriceCents(int $replacementPriceCents): static
    {
        $this->replacementPriceCents = $replacementPriceCents;

        return $this;
    }

    public function getAcquiredOn(): \DateTimeImmutable
    {
        return $this->acquiredOn;
    }

    public function setAcquiredOn(\DateTimeImmutable $acquiredOn): static
    {
        $this->acquiredOn = $acquiredOn;

        return $this;
    }

    public function getVersion(): int
    {
        return $this->version;
    }
}
