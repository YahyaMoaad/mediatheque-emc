<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\WorkRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * An intellectual work ("L'Étranger"), shared by all its editions and translations.
 */
#[ORM\Entity(repositoryClass: WorkRepository::class)]
#[ORM\Index(name: 'idx_work_title', columns: ['title'])]
class Work
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 255)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 255)]
    private string $title = '';

    #[ORM\Column(length: 255, nullable: true)]
    #[Assert\Length(max: 255)]
    private ?string $originalTitle = null;

    #[ORM\Column(length: 2, nullable: true)]
    #[Assert\Language(alpha3: false)]
    private ?string $originalLanguage = null;

    #[ORM\Column(type: Types::SMALLINT, nullable: true)]
    #[Assert\Range(min: -3000, max: 2100)]
    private ?int $firstPublishedYear = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $summary = null;

    /** @var Collection<int, Edition> */
    #[ORM\OneToMany(targetEntity: Edition::class, mappedBy: 'work')]
    private Collection $editions;

    /** @var Collection<int, Contribution> */
    #[ORM\OneToMany(targetEntity: Contribution::class, mappedBy: 'work')]
    #[ORM\OrderBy(['position' => 'ASC'])]
    private Collection $contributions;

    public function __construct()
    {
        $this->editions = new ArrayCollection();
        $this->contributions = new ArrayCollection();
    }

    public function __toString(): string
    {
        return $this->title;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getTitle(): string
    {
        return $this->title;
    }

    public function setTitle(string $title): static
    {
        $this->title = $title;

        return $this;
    }

    public function getOriginalTitle(): ?string
    {
        return $this->originalTitle;
    }

    public function setOriginalTitle(?string $originalTitle): static
    {
        $this->originalTitle = $originalTitle;

        return $this;
    }

    public function getOriginalLanguage(): ?string
    {
        return $this->originalLanguage;
    }

    public function setOriginalLanguage(?string $originalLanguage): static
    {
        $this->originalLanguage = $originalLanguage;

        return $this;
    }

    public function getFirstPublishedYear(): ?int
    {
        return $this->firstPublishedYear;
    }

    public function setFirstPublishedYear(?int $firstPublishedYear): static
    {
        $this->firstPublishedYear = $firstPublishedYear;

        return $this;
    }

    public function getSummary(): ?string
    {
        return $this->summary;
    }

    public function setSummary(?string $summary): static
    {
        $this->summary = $summary;

        return $this;
    }

    /** @return Collection<int, Edition> */
    public function getEditions(): Collection
    {
        return $this->editions;
    }

    /** @return Collection<int, Contribution> */
    public function getContributions(): Collection
    {
        return $this->contributions;
    }
}
