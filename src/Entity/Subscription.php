<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\SubscriptionRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * A membership period linking a member to a plan. History is kept.
 */
#[ORM\Entity(repositoryClass: SubscriptionRepository::class)]
#[ORM\Index(name: 'idx_subscription_period', columns: ['member_id', 'starts_on', 'ends_on'])]
class Subscription
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'subscriptions')]
    #[ORM\JoinColumn(nullable: false)]
    #[Assert\NotNull]
    private ?Member $member = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    #[Assert\NotNull]
    private ?MembershipPlan $plan = null;

    #[ORM\Column(type: Types::DATE_IMMUTABLE)]
    #[Assert\NotNull]
    private \DateTimeImmutable $startsOn;

    #[ORM\Column(type: Types::DATE_IMMUTABLE)]
    #[Assert\NotNull]
    #[Assert\GreaterThan(propertyPath: 'startsOn', message: 'La fin de l\'abonnement doit être postérieure à son début.')]
    private \DateTimeImmutable $endsOn;

    #[ORM\Column]
    #[Assert\PositiveOrZero]
    private int $paidCents = 0;

    public function __construct()
    {
        $this->startsOn = new \DateTimeImmutable('today');
        $this->endsOn = $this->startsOn->modify('+1 year');
    }

    /** True when the given day falls within the period (bounds included). */
    public function covers(\DateTimeImmutable $day): bool
    {
        $day = $day->setTime(0, 0);

        return $day >= $this->startsOn && $day <= $this->endsOn;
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

    public function getPlan(): ?MembershipPlan
    {
        return $this->plan;
    }

    public function setPlan(?MembershipPlan $plan): static
    {
        $this->plan = $plan;

        return $this;
    }

    public function getStartsOn(): \DateTimeImmutable
    {
        return $this->startsOn;
    }

    public function setStartsOn(\DateTimeImmutable $startsOn): static
    {
        $this->startsOn = $startsOn->setTime(0, 0);

        return $this;
    }

    public function getEndsOn(): \DateTimeImmutable
    {
        return $this->endsOn;
    }

    public function setEndsOn(\DateTimeImmutable $endsOn): static
    {
        $this->endsOn = $endsOn->setTime(0, 0);

        return $this;
    }

    public function getPaidCents(): int
    {
        return $this->paidCents;
    }

    public function setPaidCents(int $paidCents): static
    {
        $this->paidCents = $paidCents;

        return $this;
    }
}
