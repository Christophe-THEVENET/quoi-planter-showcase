<?php

namespace App\Service\Garden;

use App\Dto\Garden\UpdateGardenEntryRequest;
use App\Entity\GardenEntry;
use App\Enum\CultureAction;
use App\Enum\EntryStatus;
use App\Enum\IntermediateAction;
use App\Service\HarvestCalculator;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * CE QU'ON ÉCRIT sur un suivi quand il avance ou qu'on le corrige — le pendant de
 * `CultureCycle`, qui dit lui où en est un suivi et ce qui l'attend.
 *
 * Quatre règles, et aucune n'est de l'HTTP : franchir une étape (et la dater), corriger
 * une date de fait, refuser une chaîne incohérente, recalculer les estimations. Elles
 * vivaient dans `GardenController`, appelées par la création et par la correction — soit
 * ~150 lignes de domaine dans une classe qui en faisait déjà dix-huit routes.
 *
 * Elles lèvent des `HttpException` 422 plutôt que des exceptions maison : le refus EST
 * la réponse (message affiché tel quel par le front), et la traduire deux fois n'ajoute
 * rien. Même parti que `RecommendationBuilder`, qui lève ses 404 de la même façon.
 */
final class CultureProgress
{
    public function __construct(
        private readonly HarvestCalculator $harvest,
        private readonly CultureCycle $cycle,
    ) {
    }

    /**
     * Avancement du stepper : on écrit le statut ET on DATE l'étape franchie du jour même.
     *
     * ⚠️ On ne date QUE si l'on AVANCE. Le même stepper sert à deux gestes opposés — franchir
     * une étape, et annuler celle qu'on vient de déclarer en recliquant la précédente. Dater
     * sans distinguer les deux transformait l'annulation d'une récolte en « repiquage
     * d'aujourd'hui » : la culture repartait avec une étape qu'elle n'avait jamais franchie,
     * et une récolte recalculée dessus. ANNULER doit rendre la chaîne prévue depuis le départ.
     *
     * Seule l'étape réellement cliquée est datée : passer d'un coup de « semé » à « récolté »
     * n'invente pas un repiquage. Revenir en arrière efface les dates des étapes quittées —
     * elles n'ont pas eu lieu. Le re-clic redate d'aujourd'hui, d'où l'intérêt de pouvoir
     * corriger ensuite (on récolte le samedi et on ouvre l'appli le dimanche).
     */
    public function applyStatus(GardenEntry $entry, EntryStatus $status, ?IntermediateAction $chosen = null): void
    {
        $previousRank = self::cycleRank($entry->getStatus());
        $rank = self::cycleRank($status);
        $entry->setStatus($status);
        $today = new \DateTimeImmutable('today');

        if ($rank < 1) {
            $entry->setTransplantedAt(null);
            // L'étape n'a plus eu lieu : le geste déclaré s'efface avec sa date, sans quoi
            // un « Éclairci » survivrait à son annulation et continuerait de bloquer le
            // recalage de la récolte.
            $entry->setIntermediateAction(null);
        }
        if ($rank < 2) {
            $entry->setHarvestedAt(null);
        }
        if ($rank <= $previousRank) {
            return; // annulation ou re-clic : rien à dater, tout est déjà derrière
        }
        if (EntryStatus::Transplanted === $status && null === $entry->getTransplantedAt()) {
            $entry->setTransplantedAt($today);
            // Le geste vient du jardinier quand on a dû lui demander ; sinon il n'y en avait
            // qu'un de possible, et c'est nous qui le déduisons.
            $entry->setIntermediateAction($chosen ?? $this->cycle->defaultMidAction($entry));
        }
        if (EntryStatus::Harvested === $status && null === $entry->getHarvestedAt()) {
            $entry->setHarvestedAt($today);
        }
    }

    /**
     * Correction des trois dates de FAIT (départ, étape intermédiaire, récolte).
     *
     * Deux refus, tous deux en 422 : dater une étape non déclarée (la date n'aurait aucun
     * sens tant que le stepper n'y est pas), et une chaîne incohérente — dans le futur, ou
     * une récolte antérieure au semis. Le potager raconte ce qui s'est passé : une date à
     * venir y serait une prévision déguisée en fait.
     */
    public function applyDateCorrections(GardenEntry $entry, UpdateGardenEntryRequest $payload): void
    {
        if (null !== $payload->plantingDate) {
            // `setPlantingDate` réaligne l'année au passage — elle porte le regroupement du
            // journal, une culture corrigée doit changer de bloc et non rester dans l'ancien.
            $entry->setPlantingDate(new \DateTimeImmutable($payload->plantingDate));
        }
        if (null !== $payload->transplantedAt) {
            if (null === $entry->getTransplantedAt()) {
                throw new HttpException(Response::HTTP_UNPROCESSABLE_ENTITY, "Cette étape n'a pas encore été déclarée.");
            }
            $entry->setTransplantedAt(new \DateTimeImmutable($payload->transplantedAt));
        }
        if (null !== $payload->harvestedAt) {
            if (null === $entry->getHarvestedAt()) {
                throw new HttpException(Response::HTTP_UNPROCESSABLE_ENTITY, "Cette étape n'a pas encore été déclarée.");
            }
            $entry->setHarvestedAt(new \DateTimeImmutable($payload->harvestedAt));
        }

        $this->assertDateChain($entry);
    }

    /** Départ ≤ étape intermédiaire ≤ récolte, et rien dans le futur. */
    public function assertDateChain(GardenEntry $entry): void
    {
        $today = new \DateTimeImmutable('today');
        $planting = $entry->getPlantingDate();
        $transplanted = $entry->getTransplantedAt();
        $harvested = $entry->getHarvestedAt();

        foreach ([$planting, $transplanted, $harvested] as $date) {
            if (null !== $date && $date > $today) {
                throw new HttpException(Response::HTTP_UNPROCESSABLE_ENTITY, "Une date à venir n'est pas un fait : elle ne peut pas être enregistrée.");
            }
        }

        if (null !== $transplanted && null !== $planting && $transplanted < $planting) {
            throw new HttpException(Response::HTTP_UNPROCESSABLE_ENTITY, "L'étape ne peut pas précéder le départ de la culture.");
        }
        $lastBefore = $transplanted ?? $planting;
        if (null !== $harvested && null !== $lastBefore && $harvested < $lastBefore) {
            throw new HttpException(Response::HTTP_UNPROCESSABLE_ENTITY, 'La récolte ne peut pas précéder les étapes qui la précèdent.');
        }
    }

    /**
     * Recalcule les deux dates ESTIMÉES depuis le dernier fait connu.
     *
     * Un repiquage réellement daté prime sur le départ : la suite du cycle se compte à
     * partir de lui, ce qui vaut mieux qu'une récolte figée le jour de l'ajout. ⚠️ Seulement
     * quand la plante se repique VRAIMENT (délai de pépinière connu) : sur un semis en place,
     * la même date est celle de l'ÉCLAIRCISSAGE — la compter comme un départ de cycle
     * repousserait la récolte de trois semaines pour un geste qui ne la décale pas.
     *
     * `expectedTransplantDate` reste dérivée du DÉPART en toutes circonstances : c'est son
     * absence qui signale à `CultureCycle::thinningDate` un semis en place. L'annuler
     * une fois le repiquage fait ferait apparaître un éclaircissage sur une plante qui se repique.
     */
    public function refreshDerivedDates(GardenEntry $entry): void
    {
        $plant = $entry->getPlant();
        $planting = $entry->getPlantingDate();
        if (null === $plant || null === $planting) {
            return;
        }

        $cycle = $plant->getCycleDurationDays();
        $delay = $plant->getTransplantDelayDays();
        $transplanted = $entry->getTransplantedAt();

        // ÉCLAIRCIR NE RECALE RIEN. La plante n'a pas bougé : son cycle court depuis le semis.
        // Recaler dessus lui retrancherait une pépinière qui n'a pas eu lieu — sur une laitue
        // (cycle 60 j, délai 30 j) éclaircie 21 jours après le semis, la récolte remontait du
        // 5 septembre au 27 août. Repiquer et forcer, eux, déplacent bien le départ.
        $shifts = $entry->getIntermediateAction()?->shiftsHarvest() ?? true;
        $repotted = null !== $transplanted && null !== $delay && $shifts;
        $startDate = $repotted ? $transplanted : $planting;
        // Repiquage déclaré : le compte à rebours repart du plant mis en place, donc d'une
        // action qui n'est plus un semis — seul test que fait HarvestCalculator.
        $startAction = $repotted ? CultureAction::Planting : $entry->getStartAction();

        // La saison connue de la plante borne la date dérivée : sans elle, un ail planté
        // en octobre s'annonçait « à récolter en mars » (cf. HarvestCalculator).
        $harvestDate = null !== $cycle ? $this->harvest->harvestDate(
            $startDate,
            $cycle,
            $startAction,
            $delay,
            $plant->getHarvestStartMonth(),
            $plant->getHarvestEndMonth(),
            // Le cycle est celui de l'ESPÈCE : sans la précocité de la variété suivie,
            // deux carottes de types différents annonçaient la même date de récolte.
            $entry->getVariety()?->getEarlinessOffsetDays(),
        ) : null;

        // ⚠️ UN RAPPEL DE RÉCOLTE ÉCARTÉ VAUT POUR LA DATE QU'IL ANNONÇAIT. Une récolte
        // estimée qui BOUGE — un repiquage déclaré la recale, une date de départ corrigée
        // aussi — annonce un nouveau rendez-vous : la pilule doit revenir, sans quoi une
        // culture rendue silencieuse le resterait pour une échéance que le membre n'a
        // jamais vue passer. Comparé AVANT l'écriture, et à valeur égale : cette méthode
        // repasse ici à chaque écriture du suivi, y compris les innombrables qui ne
        // déplacent pas la récolte (une note, une variété) — réveiller le rappel à chacune
        // le rendrait ineffaçable.
        if ($harvestDate?->format('Y-m-d') !== $entry->getExpectedHarvestDate()?->format('Y-m-d')) {
            $entry->setHarvestReminderDismissedAt(null);
        }

        $entry->setExpectedHarvestDate($harvestDate);
        $entry->setExpectedTransplantDate(
            $this->harvest->transplantDate($planting, $delay, $entry->getStartAction()),
        );
    }

    /** Rang de l'étape dans le cycle : 0 départ, 1 étape intermédiaire, 2 récolte. */
    private static function cycleRank(EntryStatus $status): int
    {
        return match ($status) {
            EntryStatus::Sown => 0,
            EntryStatus::Transplanted, EntryStatus::Growing => 1,
            EntryStatus::Harvested => 2,
        };
    }
}
