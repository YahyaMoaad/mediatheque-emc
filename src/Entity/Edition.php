<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\MediaType;
use App\Repository\EditionRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * A published manifestation of a work (a given publisher, year, language and media type).
 */
#[ORM\Entity(repositoryClass: EditionRepository::class)]
#[ORM\Index(name: 'idx_edition_title', columns: ['title'])]
#[UniqueEntity(fields: ['isbn13'], message: 'Une édition avec cet ISBN existe déjà.')]
class Edition
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'editions')]
    #[ORM\JoinColumn(nullable: false)]
    #[Assert\NotNull]
    private ?Work $work = null;

    #[ORM\ManyToOne]
    private ?Publisher $publisher = null;

    #[ORM\Column(length: 20, enumType: MediaType::class)]
    #[Assert\NotNull]
    private MediaType $mediaType = MediaType::Book;

    #[ORM\Column(length: 255)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 255)]
    private string $title = '';

    #[ORM\Column(length: 13, unique: true, nullable: true)]
    #[Assert\Isbn(type: Assert\Isbn::ISBN_13)]
    private ?string $isbn13 = null;

    #[ORM\Column(type: Types::SMALLINT, nullable: true)]
    #[Assert\Range(min: 1450, max: 2100)]
    private ?int $publishedYear = null;

    #[ORM\Column(length: 2)]
    #[Assert\NotBlank]
    #[Assert\Language(alpha3: false)]
    private string $language = 'fr';

    #[ORM\Column(nullable: true)]
    #[Assert\Positive]
    private ?int $pages = null;

    #[ORM\Column(nullable: true)]
    #[Assert\Positive]
    private ?int $durationMinutes = null;

    #[ORM\Column(length: 500, nullable: true)]
    #[Assert\Url(requireTld: true)]
    #[Assert\Length(max: 500)]
    private ?string $coverUrl = null;

    #[ORM\Column(length: 50, nullable: true)]
    #[Assert\Length(max: 50)]
    private ?string $openLibraryKey = null;

    /** Created from incomplete Open Library data: a librarian fills in the missing fields, then unticks it. */
    #[ORM\Column(options: ['default' => false])]
    private bool $toComplete = false;

    /** @var Collection<int, Contribution> */
    #[ORM\OneToMany(targetEntity: Contribution::class, mappedBy: 'edition')]
    #[ORM\OrderBy(['position' => 'ASC'])]
    private Collection $contributions;

    /** @var Collection<int, Copy> */
    #[ORM\OneToMany(targetEntity: Copy::class, mappedBy: 'edition')]
    private Collection $copies;

    public function __construct()
    {
        $this->contributions = new ArrayCollection();
        $this->copies = new ArrayCollection();
    }

    public function __toString(): string
    {
        return $this->title;
    }

    public function getId(): ?int
    {
        return $this->id;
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

    public function getPublisher(): ?Publisher
    {
        return $this->publisher;
    }

    public function setPublisher(?Publisher $publisher): static
    {
        $this->publisher = $publisher;

        return $this;
    }

    public function getMediaType(): MediaType
    {
        return $this->mediaType;
    }

    public function setMediaType(MediaType $mediaType): static
    {
        $this->mediaType = $mediaType;

        return $this;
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

    public function getIsbn13(): ?string
    {
        return $this->isbn13;
    }

    /** Stores the ISBN without hyphens or spaces. */
    public function setIsbn13(?string $isbn13): static
    {
        $this->isbn13 = null === $isbn13 ? null : (preg_replace('/[^0-9X]/i', '', $isbn13) ?: null);

        return $this;
    }

    public function getPublishedYear(): ?int
    {
        return $this->publishedYear;
    }

    public function setPublishedYear(?int $publishedYear): static
    {
        $this->publishedYear = $publishedYear;

        return $this;
    }

    public function getLanguage(): string
    {
        return $this->language;
    }

    public function setLanguage(string $language): static
    {
        $this->language = $language;

        return $this;
    }

    public function getPages(): ?int
    {
        return $this->pages;
    }

    public function setPages(?int $pages): static
    {
        $this->pages = $pages;

        return $this;
    }

    public function getDurationMinutes(): ?int
    {
        return $this->durationMinutes;
    }

    public function setDurationMinutes(?int $durationMinutes): static
    {
        $this->durationMinutes = $durationMinutes;

        return $this;
    }

    public function getCoverUrl(): ?string
    {
        return $this->coverUrl;
    }

    public function setCoverUrl(?string $coverUrl): static
    {
        $this->coverUrl = $coverUrl;

        return $this;
    }

    public function getOpenLibraryKey(): ?string
    {
        return $this->openLibraryKey;
    }

    public function setOpenLibraryKey(?string $openLibraryKey): static
    {
        $this->openLibraryKey = $openLibraryKey;

        return $this;
    }

    public function isToComplete(): bool
    {
        return $this->toComplete;
    }

    public function setToComplete(bool $toComplete): static
    {
        $this->toComplete = $toComplete;

        return $this;
    }

    /** @return Collection<int, Contribution> */
    public function getContributions(): Collection
    {
        return $this->contributions;
    }

    /** @return Collection<int, Copy> */
    public function getCopies(): Collection
    {
        return $this->copies;
    }
}
