<?php

namespace App\Entity;

use App\Enum\CultureAction;
use App\Enum\CultureMode;
use App\Enum\EntryStatus;
use App\Enum\IntermediateAction;
use App\Repository\GardenEntryRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

/**
 * « Mon potager » : ce que le membre a coché, daté et groupé par année. Les dates
 * de repiquage et de récolte sont dérivées (plante + date de plantation), stockées
 * pour requêter « à récolter » et « à risque ».
 */
#[ORM\Entity(repositoryClass: GardenEntryRepository::class)]
class GardenEntry
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private ?User $user = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private ?Plant $plant = null;

    /** Variété choisie (optionnelle, Lot 9 T2) ; survit à la suppression de la variété (SET NULL). */
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?PlantVariety $variety = null;

    /**
     * Variété saisie À LA MAIN quand elle n'existe pas dans les fiches (retouche Lot 10) :
     * simple libellé d'affichage, exclusif de `variety` (les deux ne coexistent jamais).
     */
    #[ORM\Column(length: 80, nullable: true)]
    private ?string $customVariety = null;

    #[ORM\Column(type: 'date_immutable')]
    private ?\DateTimeImmutable $plantingDate = null;

    /** Année de plantation (groupement / mémoire inter-années). */
    #[ORM\Column]
    private ?int $year = null;

    #[ORM\Column(length: 20, enumType: CultureMode::class)]
    private ?CultureMode $mode = null;

    /** Action d'origine au moment de l'ajout (semis / plantation / repiquage) → libellé « Semé/Planté ». */
    #[ORM\Column(length: 20, nullable: true, enumType: CultureAction::class)]
    private ?CultureAction $startAction = null;

    #[ORM\Column(length: 20, enumType: EntryStatus::class)]
    private EntryStatus $status = EntryStatus::Sown;

    /** Dérivée : plantingDate + transplantDelayDays (null si la plante ne se repique pas). */
    #[ORM\Column(type: 'date_immutable', nullable: true)]
    private ?\DateTimeImmutable $expectedTransplantDate = null;

    /** Dérivée : plantingDate + cycleDurationDays. */
    #[ORM\Column(type: 'date_immutable', nullable: true)]
    private ?\DateTimeImmutable $expectedHarvestDate = null;

    /**
     * Le jour où le membre a ÉCARTÉ le rappel « Que récolter maintenant ? ». Null tant qu'il
     * ne l'a pas fait (cf. GardenEntryRepository::findHarvestable).
     *
     * ⚠️ ÉCARTER N'EST PAS RÉCOLTER : le statut ne bouge pas. On échelonne une récolte, et
     * clore le cycle au premier pied de salade éteindrait conseil et arrosage d'une culture
     * qui pousse encore. Le rappel se tait, les jalons se mettent à jour à la fin.
     */
    #[ORM\Column(type: 'date_immutable', nullable: true)]
    private ?\DateTimeImmutable $harvestReminderDismissedAt = null;

    /**
     * FAITS, par opposition aux deux dates ci-dessus qui sont des estimations : le jour où
     * l'étape a réellement été franchie. Horodatées au clic sur le stepper (valeur par
     * défaut = aujourd'hui), corrigeables — on récolte le samedi et on ouvre l'appli le
     * dimanche. Revenir en arrière dans le stepper les efface : l'étape n'a pas eu lieu.
     *
     * `transplantedAt` couvre l'étape intermédiaire quel que soit son nom (repiquage,
     * éclaircissage d'un semis en place, forçage de l'endive) : c'est un seul statut.
     * Une fois connue, elle sert de base au recalcul de la récolte estimée — un cycle
     * compté depuis le repiquage réel vaut mieux qu'un cycle figé le jour de l'ajout.
     */
    #[ORM\Column(type: 'date_immutable', nullable: true)]
    private ?\DateTimeImmutable $transplantedAt = null;

    /**
     * QUEL geste a été fait à cette étape — le jardinier seul le sait (cf. IntermediateAction).
     * Null tant que l'étape n'est pas déclarée. C'est lui, et non la plante, qui décide si la
     * récolte estimée se recale sur `transplantedAt`.
     */
    #[ORM\Column(length: 20, nullable: true, enumType: IntermediateAction::class)]
    private ?IntermediateAction $intermediateAction = null;

    /** Fait : le jour de la récolte déclarée. N'alimente aucune estimation (le cycle est clos). */
    #[ORM\Column(type: 'date_immutable', nullable: true)]
    private ?\DateTimeImmutable $harvestedAt = null;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $notes = null;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    /**
     * Historique du chat IA de cette culture (archive consultable, PAS mémoire
     * conversationnelle — cf. GardenChatMessage). `fetch: EXTRA_LAZY` : `count()` est un
     * `SELECT COUNT`, pas une hydratation de toute la collection. Cascade remove + FK
     * `onDelete: CASCADE` : les échanges disparaissent avec la culture (RGPD).
     *
     * @var Collection<int, GardenChatMessage>
     */
    #[ORM\OneToMany(mappedBy: 'gardenEntry', targetEntity: GardenChatMessage::class, cascade: ['remove'], fetch: 'EXTRA_LAZY')]
    private Collection $chatMessages;

    /**
     * Photos prises par le membre sur CETTE culture (3 au plus). Ordre d'ajout.
     *
     * `orphanRemoval` + FK `onDelete: CASCADE` : les lignes disparaissent avec la culture.
     * Les FICHIERS, eux, sont effacés par le contrôleur — l'ORM ne connaît pas le disque.
     *
     * @var Collection<int, GardenEntryPhoto>
     */
    #[ORM\OneToMany(mappedBy: 'entry', targetEntity: GardenEntryPhoto::class, cascade: ['persist', 'remove'], orphanRemoval: true)]
    #[ORM\OrderBy(['id' => 'ASC'])]
    private Collection $photos;

    /**
     * Journal des gestes datés de cette culture (arrosé / traité / récolté). `EXTRA_LAZY`
     * pour la même raison que le chat : la liste du potager n'expose qu'un COMPTE, et il
     * doit rester un `SELECT COUNT` — hydrater cinq cents lignes par card pour afficher un
     * nombre à côté du mot « Journal » serait la façon la plus sûre de rendre la page lente.
     * Le journal lui-même se charge à la demande (cf. GardenJournalController::events).
     *
     * @var Collection<int, GardenEvent>
     */
    #[ORM\OneToMany(mappedBy: 'entry', targetEntity: GardenEvent::class, cascade: ['persist', 'remove'], orphanRemoval: true, fetch: 'EXTRA_LAZY')]
    private Collection $events;

    public function __construct()
    {
        $this->createdAt = new \DateTimeImmutable();
        $this->chatMessages = new ArrayCollection();
        $this->photos = new ArrayCollection();
        $this->events = new ArrayCollection();
    }

    /** @return Collection<int, GardenEvent> */
    public function getEvents(): Collection
    {
        return $this->events;
    }

    public function addEvent(GardenEvent $event): static
    {
        if (!$this->events->contains($event)) {
            $this->events->add($event);
            $event->setEntry($this);
        }

        return $this;
    }

    public function removeEvent(GardenEvent $event): static
    {
        $this->events->removeElement($event);

        return $this;
    }

    /** Nombre de gestes consignés (via EXTRA_LAZY → SELECT COUNT). */
    public function getEventCount(): int
    {
        return $this->events->count();
    }

    /** @return Collection<int, GardenChatMessage> */
    public function getChatMessages(): Collection
    {
        return $this->chatMessages;
    }

    /** @return Collection<int, GardenEntryPhoto> */
    public function getPhotos(): Collection
    {
        return $this->photos;
    }

    public function addPhoto(GardenEntryPhoto $photo): static
    {
        if (!$this->photos->contains($photo)) {
            $this->photos->add($photo);
            $photo->setEntry($this);
        }

        return $this;
    }

    public function removePhoto(GardenEntryPhoto $photo): static
    {
        $this->photos->removeElement($photo);

        return $this;
    }

    /** Le plafond est atteint : l'ajout doit être refusé (garde serveur, pas seulement UI). */
    public function hasReachedPhotoLimit(): bool
    {
        return $this->photos->count() >= GardenEntryPhoto::MAX_PER_ENTRY;
    }

    /** Nombre d'échanges archivés (via EXTRA_LAZY → SELECT COUNT). */
    public function getChatMessageCount(): int
    {
        return $this->chatMessages->count();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getUser(): ?User
    {
        return $this->user;
    }

    public function getVariety(): ?PlantVariety
    {
        return $this->variety;
    }

    public function setVariety(?PlantVariety $variety): static
    {
        $this->variety = $variety;

        return $this;
    }

    public function getCustomVariety(): ?string
    {
        return $this->customVariety;
    }

    public function setCustomVariety(?string $customVariety): static
    {
        $this->customVariety = $customVariety;

        return $this;
    }

    public function setUser(User $user): static
    {
        $this->user = $user;

        return $this;
    }

    public function getPlant(): ?Plant
    {
        return $this->plant;
    }

    public function setPlant(Plant $plant): static
    {
        $this->plant = $plant;

        return $this;
    }

    public function getPlantingDate(): ?\DateTimeImmutable
    {
        return $this->plantingDate;
    }

    public function setPlantingDate(\DateTimeImmutable $plantingDate): static
    {
        $this->plantingDate = $plantingDate;
        $this->year = (int) $plantingDate->format('Y');

        return $this;
    }

    public function getYear(): ?int
    {
        return $this->year;
    }

    public function getMode(): ?CultureMode
    {
        return $this->mode;
    }

    public function setMode(CultureMode $mode): static
    {
        $this->mode = $mode;

        return $this;
    }

    public function getStartAction(): ?CultureAction
    {
        return $this->startAction;
    }

    public function setStartAction(?CultureAction $startAction): static
    {
        $this->startAction = $startAction;

        return $this;
    }

    public function getStatus(): EntryStatus
    {
        return $this->status;
    }

    public function setStatus(EntryStatus $status): static
    {
        $this->status = $status;

        return $this;
    }

    public function getExpectedTransplantDate(): ?\DateTimeImmutable
    {
        return $this->expectedTransplantDate;
    }

    public function setExpectedTransplantDate(?\DateTimeImmutable $date): static
    {
        $this->expectedTransplantDate = $date;

        return $this;
    }

    public function getExpectedHarvestDate(): ?\DateTimeImmutable
    {
        return $this->expectedHarvestDate;
    }

    public function setExpectedHarvestDate(?\DateTimeImmutable $date): static
    {
        $this->expectedHarvestDate = $date;

        return $this;
    }

    public function getHarvestReminderDismissedAt(): ?\DateTimeImmutable
    {
        return $this->harvestReminderDismissedAt;
    }

    /** `null` REMET le rappel — cf. CultureProgress::refreshDerivedDates, qui seul en décide. */
    public function setHarvestReminderDismissedAt(?\DateTimeImmutable $on): static
    {
        $this->harvestReminderDismissedAt = $on;

        return $this;
    }

    public function getTransplantedAt(): ?\DateTimeImmutable
    {
        return $this->transplantedAt;
    }

    public function setTransplantedAt(?\DateTimeImmutable $date): static
    {
        $this->transplantedAt = $date;

        return $this;
    }

    public function getIntermediateAction(): ?IntermediateAction
    {
        return $this->intermediateAction;
    }

    public function setIntermediateAction(?IntermediateAction $action): static
    {
        $this->intermediateAction = $action;

        return $this;
    }

    public function getHarvestedAt(): ?\DateTimeImmutable
    {
        return $this->harvestedAt;
    }

    public function setHarvestedAt(?\DateTimeImmutable $date): static
    {
        $this->harvestedAt = $date;

        return $this;
    }

    public function getNotes(): ?string
    {
        return $this->notes;
    }

    public function setNotes(?string $notes): static
    {
        $this->notes = $notes;

        return $this;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }
}
