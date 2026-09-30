<?php

namespace App\Service\Garden;

use App\Dto\Garden\CreateGardenEntryRequest;
use App\Dto\Garden\UpdateGardenEntryRequest;
use App\Entity\GardenEntry;
use App\Entity\Plant;
use App\Entity\PlantVariety;
use App\Entity\User;
use App\Enum\CultureAction;
use App\Enum\CultureMode;
use App\Enum\EntryStatus;
use App\Enum\IntermediateAction;
use App\Repository\GardenEntryRepository;
use App\Repository\PlantRepository;
use App\Repository\PlantVarietyRepository;
use App\Service\Media\ImageProcessor;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * ÉCRIRE DANS UN POTAGER : ajouter une culture, la corriger, la retirer.
 *
 * Ce que le contrôleur garde, et qui ne descend pas ici : les GARDES D'ACCÈS. Le potager
 * plein, la culture hors forfait, la propriété de l'entrée — sur un contrôle d'accès, la
 * ligne doit se voir à l'endroit où la requête arrive (arbitrage du lot 2 du plan de
 * solidité). Ce service suppose le droit déjà accordé.
 *
 * Ce qui descend ici, en revanche, ce sont les règles que les trois écritures partagent et
 * qui divergeraient à rester chacune de son côté : la validation de la variété, la chaîne
 * des dates, le recalcul des estimations, l'oubli de la lecture mémorisée.
 */
final readonly class GardenEntryWriter
{
    public function __construct(
        private PlantRepository $plants,
        private PlantVarietyRepository $varieties,
        private GardenEntryRepository $entries,
        private CultureProgress $progress,
        private EntityManagerInterface $em,
        // Processeur dédié au dossier `/uploads/garden` : les photos de membres ne se
        // mélangent pas aux illustrations du catalogue (cf. services.yaml).
        #[Autowire(service: 'app.image_processor.garden')]
        private ImageProcessor $gardenImages,
    ) {
    }

    public function create(User $user, CreateGardenEntryRequest $payload): GardenEntry
    {
        $plant = $this->plants->findOneBy(['slug' => $payload->plantSlug]);
        if (null === $plant) {
            throw new NotFoundHttpException(sprintf('Plante inconnue : %s.', $payload->plantSlug));
        }
        // Une culture archivée n'entre plus dans aucun potager. Celles déjà suivies continuent
        // de vivre normalement — c'est tout l'intérêt de l'archivage face à la suppression.
        if ($plant->isArchived()) {
            throw new NotFoundHttpException(sprintf('Culture retirée du catalogue : %s.', $payload->plantSlug));
        }

        $entry = new GardenEntry();
        $entry->setUser($user);
        $entry->setPlant($plant);
        // Variété optionnelle : doit exister ET appartenir à cette plante (sinon 404,
        // comme une plante inconnue — rien divulgué sur les variétés des autres espèces).
        $entry->setVariety(null !== $payload->varietySlug ? $this->varietyOf($payload->varietySlug, $plant) : null);
        $entry->setPlantingDate(new \DateTimeImmutable($payload->plantingDate));
        $entry->setMode(CultureMode::from($payload->mode));
        $entry->setStartAction(null !== $payload->action ? CultureAction::from($payload->action) : null);
        $entry->setStatus(null !== $payload->status ? EntryStatus::from($payload->status) : EntryStatus::Sown);
        $entry->setNotes($payload->notes);

        // MÊME règle de cohérence qu'à la correction : le potager raconte ce qui s'est
        // passé, une date à venir y serait une prévision déguisée en fait. Elle n'était
        // vérifiée qu'au PATCH — un POST forgé posait donc un départ en 2099, et sa card
        // dans une section d'année qui n'existe pas encore. À la création, la chaîne se
        // réduit au seul départ (les deux autres dates sont nulles).
        $this->progress->assertDateChain($entry);

        // Dates dérivées (jamais saisies). Les deux dépendent de l'action de départ : un
        // plant déjà mis en terre a sa pépinière DERRIÈRE lui — pas de repiquage à venir, et
        // surtout pas de durée de pépinière à rajouter avant la récolte. MÊME méthode qu'à
        // la correction : deux calculs du même cycle finiraient par diverger.
        $this->progress->refreshDerivedDates($entry);

        $this->em->persist($entry);
        $this->em->flush();
        // Le potager vient de changer de composition : la lecture mémorisée n'est plus la
        // bonne (cf. GardenEntryRepository::forgetOwner).
        $this->entries->forgetOwner();

        return $entry;
    }

    public function update(GardenEntry $entry, UpdateGardenEntryRequest $payload): GardenEntry
    {
        if (null !== $payload->status) {
            $this->progress->applyStatus(
                $entry,
                EntryStatus::from($payload->status),
                null !== $payload->intermediateAction ? IntermediateAction::from($payload->intermediateAction) : null,
            );
        }
        // Corrections de dates APRÈS le statut : corriger la date d'une étape suppose de
        // savoir si elle est franchie, et la même requête peut faire les deux.
        $this->progress->applyDateCorrections($entry, $payload);
        if (null !== $payload->notes) {
            $entry->setNotes($payload->notes);
        }
        // Retrait de la variété (clic badge → champ vidé) : liée ou libre, le suivi
        // redevient « sans variété » (le mini champ réapparaît côté front).
        if (true === $payload->removeVariety) {
            $entry->setVariety(null);
            $entry->setCustomVariety(null);
        }
        // Variété saisie À LA MAIN (hors fiches) : simple libellé, exclusif de la
        // variété liée (les deux ne coexistent jamais). Le front envoie l'un OU l'autre.
        if (null !== $payload->customVariety) {
            $entry->setCustomVariety(trim($payload->customVariety));
            $entry->setVariety(null);
        }
        // Variété précisée après coup : mêmes garanties qu'à la création — elle doit
        // exister ET appartenir à la plante du suivi (sinon 404, rien divulgué).
        if (null !== $payload->varietySlug) {
            $entry->setVariety($this->varietyOf($payload->varietySlug, $entry->getPlant()));
            $entry->setCustomVariety(null);
        }

        // Les estimations se recalculent à chaque écriture : un départ corrigé les décale
        // toutes, un repiquage réel rapproche ou repousse la récolte. Elles ne sont jamais
        // saisies — c'est la frontière déterministe / saisie du produit.
        $this->progress->refreshDerivedDates($entry);
        $this->em->flush();

        return $entry;
    }

    /**
     * ÉCARTE le rappel de récolte d'une culture. Le suivi ne bouge pas : ni statut, ni date,
     * ni jalon — seule la pilule de « Que récolter maintenant ? » se retire.
     *
     * Pas de `refreshDerivedDates` ici, et c'est délibéré : rien de ce qui alimente le cycle
     * n'a changé. L'appeler serait au mieux inutile — au pire, si sa règle de réveil venait
     * à s'assouplir, ce geste effacerait le rappel qu'il vient de poser.
     */
    public function dismissHarvestReminder(GardenEntry $entry, \DateTimeImmutable $on): void
    {
        $entry->setHarvestReminderDismissedAt($on);
        $this->em->flush();
    }

    public function delete(GardenEntry $entry): void
    {
        // Les fichiers AVANT la ligne : la cascade SQL emporte les lignes, jamais le disque.
        // Une fois l'entrée supprimée, plus rien ne dit où étaient ces images — elles
        // resteraient sur le volume sans que quiconque puisse les retrouver.
        foreach ($entry->getPhotos() as $photo) {
            $this->gardenImages->delete($photo->getUrl());
        }

        $this->em->remove($entry);
        $this->em->flush();
        $this->entries->forgetOwner();
    }

    /**
     * Variété d'une plante donnée, ou 404. Le rattachement à la plante FAIT PARTIE de la
     * garde : sans lui, le slug d'une variété d'une autre espèce serait accepté. La
     * création et la correction posaient la même condition, chacune de son côté.
     */
    private function varietyOf(string $slug, ?Plant $plant): PlantVariety
    {
        $variety = $this->varieties->findOneBy(['slug' => $slug, 'plant' => $plant]);
        if (null === $variety) {
            throw new NotFoundHttpException(sprintf('Variété inconnue pour cette plante : %s.', $slug));
        }

        return $variety;
    }
}
