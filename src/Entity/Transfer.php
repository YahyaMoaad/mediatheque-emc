<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\TransferReason;
use App\Enum\TransferStatus;
use App\Repository\TransferRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Movement of a copy from one site to another, with its full history.
 */
#[ORM\Entity(repositoryClass: TransferRepository::class)]
#[ORM\Index(name: 'idx_transfer_status', columns: ['status'])]
class Transfer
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
    private ?Site $fromSite = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    #[Assert\NotNull]
    #[Assert\Expression('this.getToSite() !== this.getFromSite()', message: 'Les sites de départ et d\'arrivée doivent être différents.')]
    private ?Site $toSite = null;

    /** Reservation that triggered this transfer, if any. */
    #[ORM\OneToOne]
    private ?Reservation $reservation = null;

    #[ORM\Column(length: 20, enumType: TransferReason::class)]
    private TransferReason $reason = TransferReason::Rebalancing;

    #[ORM\Column(length: 20, enumType: TransferStatus::class)]
    private TransferStatus $status = TransferStatus::Requested;

    #[ORM\Column]
    private \DateTimeImmutable $requestedAt;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $shippedAt = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $receivedAt = null;

    public function __construct()
    {
        $this->requestedAt = new \DateTimeImmutable();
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

    public function getFromSite(): ?Site
    {
        return $this->fromSite;
    }

    public function setFromSite(?Site $fromSite): static
    {
        $this->fromSite = $fromSite;

        return $this;
    }

    public function getToSite(): ?Site
    {
        return $this->toSite;
    }

    public function setToSite(?Site $toSite): static
    {
        $this->toSite = $toSite;

        return $this;
    }

    public function getReservation(): ?Reservation
    {
        return $this->reservation;
    }

    public function setReservation(?Reservation $reservation): static
    {
        $this->reservation = $reservation;

        return $this;
    }

    public function getReason(): TransferReason
    {
        return $this->reason;
    }

    public function setReason(TransferReason $reason): static
    {
        $this->reason = $reason;

        return $this;
    }

    public function getStatus(): TransferStatus
    {
        return $this->status;
    }

    public function setStatus(TransferStatus $status): static
    {
        $this->status = $status;

        return $this;
    }

    public function getRequestedAt(): \DateTimeImmutable
    {
        return $this->requestedAt;
    }

    public function setRequestedAt(\DateTimeImmutable $requestedAt): static
    {
        $this->requestedAt = $requestedAt;

        return $this;
    }

    public function getShippedAt(): ?\DateTimeImmutable
    {
        return $this->shippedAt;
    }

    public function setShippedAt(?\DateTimeImmutable $shippedAt): static
    {
        $this->shippedAt = $shippedAt;

        return $this;
    }

    public function getReceivedAt(): ?\DateTimeImmutable
    {
        return $this->receivedAt;
    }

    public function setReceivedAt(?\DateTimeImmutable $receivedAt): static
    {
        $this->receivedAt = $receivedAt;

        return $this;
    }
}
