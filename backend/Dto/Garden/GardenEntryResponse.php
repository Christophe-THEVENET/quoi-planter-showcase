<?php

namespace App\Dto\Garden;

use App\Entity\GardenEntry;
use App\Entity\Plant;
use App\Enum\CultureAction;
use App\Enum\IntermediateStage;
use App\Service\Garden\CultureCycle;
use App\Service\Media\ImageProcessor;

/**
 * Sortie des endpoints potager. Dates exposées en AAAA-MM-JJ (jamais d'entité brute).
 *
 * ⚠️ CE DTO NE DÉCIDE PLUS RIEN. Il portait cinq méthodes `static` publiques qui étaient la
 * règle du cycle de culture — nom du geste intermédiaire, date de repiquage effective, date
 * d'éclaircissage, ambiguïté à lever — et que trois autres classes appelaient DESSUS pour
 * obtenir des réponses de domaine. Un objet de transport n'est pas le bon endroit pour ça,
 * et la preuve en est que les copies divergeaient : cf. `Service\Garden\CultureCycle`, qui
 * les porte désormais toutes. `fromEntity()` le reçoit en paramètre — un DTO n'a pas de
 * conteneur, mais celui qui le construit en a un.
 */
final readonly class GardenEntryResponse
{
    public function __construct(
        public int $id,
        public string $plantSlug,
        public string $plantName,
        /** Nom de la variété — fiche liée ou saisie à la main —, null si non renseignée. */
        public ?string $varietyName,
        /**
         * Slug de la variété SI elle a une fiche (la card pointe alors vers elle).
         * Null pour une variété saisie à la main : pas de page à ouvrir.
         */
        public ?string $varietySlug,
        /**
         * Vignette de la card. NULL quand la culture n'a aucune photo publiée : la card
         * rend alors le sol de la charte, et rien d'autre. Un placeholder unique tenait
         * ce rôle jusqu'au 2026-08-27 — une photo de radis servie pour toute culture sans
         * cliché, y compris un rosier.
         */
        public ?string $imageUrl,
        public string $plantingDate,
        public int $year,
        public string $mode,
        public string $startVerb,
        public string $status,
        public ?string $expectedTransplantDate,
        /**
         * Libellé du jalon intermédiaire : « Repiquage » partout, « Forçage » pour
         * l'endive. Le front l'affiche tel quel plutôt que de coder « Repiquage » en dur.
         * Une fois l'étape déclarée, il prend le nom du geste RÉELLEMENT fait.
         */
        public string $transplantLabel,
        /**
         * L'étape à venir est AMBIGUË : la culture a été semée en pleine terre sur une
         * plante qui se repique — donc semée en pépinière (→ repiquer) ou en place
         * (→ éclaircir), et nous ne pouvons pas le savoir. Le front demande alors, plutôt
         * que d'affirmer. Faux dès que le doute n'existe pas : semis sous abri (le plant
         * DOIT sortir), plante sans délai de pépinière, forçage de l'endive.
         */
        public bool $midStageChoice,
        /** Geste déclaré à l'étape intermédiaire (`transplanting` / `thinning` / `forcing`), null tant qu'elle n'a pas eu lieu. */
        public ?string $intermediateAction,
        public ?string $expectedThinningDate,
        public ?string $expectedHarvestDate,
        /**
         * La date de récolte est un DÉBUT, pas un rendez-vous : le front écrit « à partir du
         * 12 juin ». Vrai pour les cultures sans moment de maturité — aromatiques et feuilles
         * à couper, qu'on prélève à mesure qu'elles poussent (cf. `Plant::continuousHarvest`).
         */
        public bool $continuousHarvest,
        /** Vivaces : saison de récolte annuelle (« d'août à octobre, dès la 3ᵉ année ») — remplace la date dérivée. */
        public ?string $harvestPeriod,
        /**
         * FAITS : le jour où l'étape a été franchie, horodaté au clic sur le stepper puis
         * corrigeable. Null tant que l'étape n'est pas déclarée — la carte affiche alors le
         * jalon PRÉVU (`expected*`). Ce sont deux natures différentes, jamais confondues à
         * l'écran : « Repiqué le 20 juil. » n'est pas « Repiquage — 15 juil. ».
         */
        public ?string $transplantedAt,
        public ?string $harvestedAt,
        public ?string $notes,
        /**
         * Variétés de la plante ({ slug, name }) — permet de PRÉCISER la variété après
         * coup depuis la card (T3 Lot 10). Vide si la plante n'en a pas.
         *
         * @var list<array{slug: string, name: string}>
         */
        public array $plantVarieties = [],
        /** Nombre d'échanges de chat archivés : le front n'affiche « Historique » que si > 0. */
        public int $chatCount = 0,
        /**
         * Nombre de gestes consignés au journal (arrosé / traité / récolté). Un COMPTE et
         * non la liste : la card n'affiche le journal qu'une fois dépliée, et elle va le
         * chercher à ce moment-là. Transporter cinq cents lignes par carte pour un bloc
         * que personne n'a encore ouvert serait payer la fonctionnalité au chargement.
         */
        public int $eventCount = 0,
        /**
         * Culture HORS forfait gratuit (ex-premium qui a résilié) : lisible mais non
         * pilotable. Le front la grise ; le serveur refuse ses mutations (402). Repasser
         * premium la rouvre — rien n'a été supprimé. Cf. Service\Garden\GardenAllowance.
         *
         * Nommée `readOnly` et NON `locked` : ce dernier est déjà employé, avec un tout
         * autre sens, dans les réponses « conseils » et « à risque » (contenu réservé au
         * premium). Deux verrous différents ne doivent pas porter le même nom.
         */
        public bool $readOnly = false,
        /**
         * Photos personnelles du membre sur cette culture (3 au plus).
         *
         * @var list<GardenPhotoResponse>
         */
        public array $photos = [],
        /**
         * Le membre peut-il en AJOUTER une ici ? Faux quand le plafond est atteint, ou
         * quand un compte gratuit vise une autre culture que la sienne (même règle que le
         * chat IA). Le front s'en sert pour montrer le bouton « + » ou le teaser premium ;
         * le serveur re-vérifie de toute façon (402 / 409).
         */
        public bool $canAddPhoto = false,
    ) {
    }

    public static function fromEntity(GardenEntry $entry, CultureCycle $cycle, bool $readOnly = false, bool $photosAllowed = false): self
    {
        $plant = $entry->getPlant();
        $startAction = $entry->getStartAction();
        $plantingDate = $entry->getPlantingDate();
        // Date de repiquage EFFECTIVE : nulle sur une espèce qui, semée en pleine terre,
        // s'éclaircit au lieu de se repiquer. Tout le reste en découle (nom du jalon, date,
        // déclenchement de l'éclaircissage) — cf. CultureCycle::effectiveTransplantDate.
        $transplantDate = $cycle->effectiveTransplantDate($entry);
        $harvestDate = $entry->getExpectedHarvestDate();

        // Le repiquage à venir n'a de sens que pour une culture SEMÉE : une culture déjà mise
        // en terre à l'ajout n'a pas de repiquage futur. On gate à la LECTURE (et pas
        // seulement à la création) pour corriger aussi les entrées existantes en base.
        $sown = null === $startAction || CultureAction::Sowing === $startAction;

        return new self(
            id: (int) $entry->getId(),
            plantSlug: (string) $plant?->getSlug(),
            plantName: (string) $plant?->getName(),
            varietyName: $entry->getVariety()?->getName() ?? $entry->getCustomVariety(),
            varietySlug: $entry->getVariety()?->getSlug(),
            // Photo principale publiée (Lot 9 T4) si elle existe, sinon placeholder partagé.
            // En VIGNETTE quand nous l'hébergeons : c'est la même image que le bandeau de la
            // fiche, au format d'une card — servir le 1600 px ici annulerait le bénéfice du
            // traitement au téléversement.
            //
            // La VARIÉTÉ suivie passe devant l'espèce quand elle a sa propre photo : suivre
            // une « Noire de Crimée » et voir la tomate rouge générique du catalogue, c'est
            // la carte qui contredit son propre titre. `getHeroPhoto()` retombe déjà sur
            // l'espèce (121 variétés à photographier ne se font pas en un jour), et une
            // variété saisie à la main n'a pas de fiche, donc pas de photo : le repli est la
            // règle, pas l'exception.
            imageUrl: self::cardImage($entry->getVariety()?->getHeroPhoto()?->getUrl() ?? $plant?->getPrimaryPhotoUrl()),
            plantingDate: (string) $plantingDate?->format('Y-m-d'),
            year: (int) $entry->getYear(),
            mode: (string) $entry->getMode()?->value,
            // « Semé / Planté » selon l'action choisie depuis la reco (défaut : Semé),
            // ou l'organe réellement mis en terre (« Bulbes plantés »).
            startVerb: self::startVerb($startAction, $plant),
            status: $entry->getStatus()->value,
            expectedTransplantDate: $sown ? $transplantDate?->format('Y-m-d') : null,
            // Déclarée : le jalon porte le nom du geste FAIT. À venir : celui que l'espèce
            // annonce quand elle le sait (une courgette s'éclaircit), sinon celui de son
            // étape intermédiaire, et à défaut le front en fait une question.
            transplantLabel: $entry->getIntermediateAction()?->label()
                ?? $cycle->knownMidAction($entry)?->label()
                ?? ($plant?->getIntermediateStage() ?? IntermediateStage::Transplanting)->label(),
            midStageChoice: $cycle->midStageIsAmbiguous($entry),
            intermediateAction: $entry->getIntermediateAction()?->value,
            expectedThinningDate: $cycle->thinningDate($entry)?->format('Y-m-d'),
            expectedHarvestDate: $harvestDate?->format('Y-m-d'),
            continuousHarvest: $plant?->isContinuousHarvest() ?? false,
            harvestPeriod: self::harvestPeriod($plant),
            transplantedAt: $entry->getTransplantedAt()?->format('Y-m-d'),
            harvestedAt: $entry->getHarvestedAt()?->format('Y-m-d'),
            notes: $entry->getNotes(),
            plantVarieties: array_values(array_map(
                static fn ($v): array => ['slug' => (string) $v->getSlug(), 'name' => (string) $v->getName()],
                $plant?->getVarieties()->toArray() ?? [],
            )),
            chatCount: $entry->getChatMessageCount(),
            eventCount: $entry->getEventCount(),
            readOnly: $readOnly,
            photos: array_values(array_map(
                static fn ($p): GardenPhotoResponse => GardenPhotoResponse::fromEntity($p),
                $entry->getPhotos()->toArray(),
            )),
            // Une culture en lecture seule ne se pilote plus : on n'y ajoute rien non plus.
            canAddPhoto: $photosAllowed && !$readOnly && !$entry->hasReachedPhotoLimit(),
        );
    }

    /**
     * Jalon de départ de la card : « Semé / Planté », ou l'organe réellement mis en terre
     * quand la plante le précise — « Bulbes plantés le 12 octobre » plutôt qu'un « Planté le
     * 12 octobre » qui laisse croire à un plant acheté en godet.
     */
    private static function startVerb(?CultureAction $startAction, ?Plant $plant): string
    {
        if (CultureAction::Planting === $startAction && null !== $unit = $plant?->getPlantingUnit()) {
            return $unit->pastParticiple();
        }

        return $startAction?->pastParticiple() ?? 'Semé';
    }

    /**
     * Image de card : vignette de la photo de fiche si nous l'hébergeons, sinon l'image
     * telle quelle. Null sans photo — le repli est une AFFAIRE DE RENDU (le sol de la
     * charte, cf. `.qp-pot-card-bg`), pas une URL que le contrat d'API aurait à inventer.
     */
    private static function cardImage(?string $photoUrl): ?string
    {
        if (null === $photoUrl) {
            return null;
        }

        return ImageProcessor::thumbnailPath($photoUrl) ?? $photoUrl;
    }

    /**
     * Saison de récolte des vivaces (arbres fruitiers) : « d'août à octobre, chaque
     * année » + délai des premiers fruits s'il est connu. Null pour les annuelles
     * (leur récolte est une date dérivée du cycle, expectedHarvestDate).
     */
    private static function harvestPeriod(?Plant $plant): ?string
    {
        $season = $plant?->getHarvestSeasonLabel();
        if (null === $season || !$plant->isPerennial()) {
            return null;
        }

        $years = $plant->getFirstHarvestYears();

        return null !== $years && $years > 1
            ? sprintf('%s, dès la %dᵉ année', $season, $years)
            : sprintf('%s, chaque année', $season);
    }
}
