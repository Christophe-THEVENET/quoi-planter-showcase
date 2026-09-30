<?php

namespace App\Service\Garden;

use App\Dto\Garden\GardenEntryResponse;
use App\Entity\GardenEntry;
use App\Entity\GardenEntryPhoto;
use App\Entity\User;
use App\Repository\GardenEntryPhotoRepository;
use App\Repository\GardenEntryRepository;

/**
 * LE JOURNAL D'UN MEMBRE, prêt à rendre — les suivis groupés par année puis par mois.
 *
 * Le groupement vivait en JavaScript (`groupByYear` / `groupByMonth`), parce que c'est le
 * navigateur qui fabriquait le journal. Il remonte ici avec le rendu, et il n'y a rien à
 * regretter : c'est un tri, et un tri se fait mieux là où sont les données.
 *
 * Ce service assemble aussi les deux DROITS que chaque carte doit connaître — la culture
 * est-elle DANS le forfait, et le compte peut-il encore ajouter une photo — pour que la
 * page et l'API en donnent exactement la même lecture. Ils étaient calculés dans le
 * contrôleur d'API seulement ; le gabarit de la page en a besoin aussi, et le seul moyen
 * sûr de ne pas les voir diverger est de ne les écrire qu'une fois.
 */
final class GardenJournal
{
    public function __construct(
        private readonly GardenEntryRepository $entries,
        private readonly GardenEntryPhotoRepository $photos,
        private readonly GardenAllowance $allowance,
        private readonly CultureCycle $cycle,
    ) {
    }

    /**
     * Les suivis d'un membre, en DTO de sortie — la même forme que celle de l'API, parce
     * que c'est la même carte des deux côtés.
     *
     * @return list<GardenEntryResponse>
     */
    public function entriesOf(User $user, ?int $year = null): array
    {
        // Cultures hors forfait gratuit (ex-premium qui a résilié, ou culture au-delà
        // du plafond d'un gratuit) : exposées avec `readOnly: true` → la carte est grisée. Rien n'est masqué
        // ni supprimé, et repasser premium les rouvre toutes sans autre opération.
        $locked = $this->allowance->lockedEntryIds($user);

        // Plafond de volume du compte (C3) : compté UNE fois pour toute la liste. Sous le
        // plafond, chaque carte garde son droit d'ajouter ; au-dessus, le bouton « + »
        // disparaît partout — mieux vaut ne pas le montrer que le voir refuser au clic.
        $underQuota = $this->photos->countByOwner($user) < GardenEntryPhoto::MAX_PER_MEMBER;

        return array_map(
            function (GardenEntry $entry) use ($locked, $underQuota): GardenEntryResponse {
                $isLocked = \in_array((int) $entry->getId(), $locked, true);

                return GardenEntryResponse::fromEntity($entry, $this->cycle, $isLocked, !$isLocked && $underQuota);
            },
            $this->entries->findByOwner($user, $year),
        );
    }

    /** Une seule culture, avec les mêmes droits que si elle était lue dans la liste. */
    public function entryOf(User $user, GardenEntry $entry): GardenEntryResponse
    {
        $isLocked = \in_array((int) $entry->getId(), $this->allowance->lockedEntryIds($user), true);
        $underQuota = $this->photos->countByOwner($user) < GardenEntryPhoto::MAX_PER_MEMBER;

        return GardenEntryResponse::fromEntity($entry, $this->cycle, $isLocked, !$isLocked && $underQuota);
    }

    /**
     * Les mêmes suivis, groupés pour la frise : années de la plus RÉCENTE à la plus
     * ancienne, mois de la plus ANCIENNE à la plus récente dans l'année.
     *
     * Les deux sens sont voulus : on cherche l'année en cours en haut de page, et à
     * l'intérieur on lit le carnet de semis dans l'ordre où on l'a écrit. Les mois sans
     * plantation ne sont pas listés — la frise reste dense.
     *
     * @param list<GardenEntryResponse> $entries
     *
     * @return list<array{year: int, months: list<array{month: int, entries: list<GardenEntryResponse>}>}>
     */
    public function groupByYear(array $entries): array
    {
        $years = [];
        foreach ($entries as $entry) {
            $years[$entry->year][] = $entry;
        }
        krsort($years);

        return array_values(array_map(
            fn (int $year): array => ['year' => $year, 'months' => $this->groupByMonth($years[$year])],
            array_keys($years),
        ));
    }

    /**
     * @param list<GardenEntryResponse> $entries
     *
     * @return list<array{month: int, entries: list<GardenEntryResponse>}>
     */
    private function groupByMonth(array $entries): array
    {
        usort($entries, static fn (GardenEntryResponse $a, GardenEntryResponse $b): int => strcmp($a->plantingDate, $b->plantingDate));

        $months = [];
        foreach ($entries as $entry) {
            $months[(int) substr($entry->plantingDate, 5, 2)][] = $entry;
        }
        ksort($months);

        return array_values(array_map(
            static fn (int $month): array => ['month' => $month, 'entries' => $months[$month]],
            array_keys($months),
        ));
    }
}
