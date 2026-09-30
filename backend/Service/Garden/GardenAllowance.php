<?php

namespace App\Service\Garden;

use App\Entity\GardenEntry;
use App\Entity\User;
use App\Repository\GardenEntryRepository;

/**
 * Quelles cultures un membre a-t-il encore le droit de PILOTER ?
 *
 * Le plafond du potager gratuit n'était vérifié qu'à la création : un membre qui résiliait
 * son premium gardait indéfiniment toutes ses cultures pleinement actives, seules les
 * nouvelles étant refusées. Résilier ne coûtait donc rien.
 *
 * Règles retenues (validées) :
 *
 * - **On ne supprime JAMAIS.** Une résiliation fait perdre l'ACCÈS, pas les données. C'est
 *   ce qui rend le retour au premium gratuit : il n'y a rien à restaurer, tout est là.
 * - Le plafond porte sur les cultures **EN COURS**, pas sur l'historique. Sinon trois ans
 *   de récoltes passées consommeraient tout le quota et un membre gratuit ne pourrait plus
 *   rien suivre alors qu'il n'a rien de vivant au potager.
 * - Les cultures conservées sont les **plus récemment plantées** : ce sont celles qui ont
 *   le plus de chances d'être vivantes, et c'est déjà l'ordre du journal (donc une règle
 *   STABLE — les cartes actives ne changent pas d'un affichage à l'autre).
 * - Une culture **récoltée n'est jamais verrouillée** : c'est de l'histoire, et les notes
 *   qu'elle porte appartiennent au membre.
 *
 * Le verrou est purement une question de DROIT : le front grise, mais c'est le serveur qui
 * refuse (cf. GardenEntryAccess::denyIfLocked). Griser sans refuser serait cosmétique — il suffirait de
 * rejouer la requête à la main.
 */
final class GardenAllowance
{
    public function __construct(
        private readonly GardenEntryRepository $entries,
        private readonly int $freeLimit,
    ) {
    }

    /**
     * Le plafond du forfait gratuit, pour l'AFFICHER (message de carte verrouillée,
     * page Premium, gabarit de « Mon potager »).
     *
     * Cette méthode existe pour qu'il n'y ait qu'UN endroit où lire ce chiffre. Il vivait
     * en constante de contrôleur, et trois autres classes l'y prenaient — dont ce service,
     * par le conteneur : une règle de domaine qui dépendait de la couche HTTP.
     */
    public function freeLimit(): int
    {
        return $this->freeLimit;
    }

    /**
     * Identifiants des cultures HORS forfait, donc en lecture seule.
     * Toujours vide pour un membre premium (y compris en essai).
     *
     * @return list<int>
     */
    public function lockedEntryIds(User $user): array
    {
        if ($user->isPremium()) {
            return [];
        }

        // Requête SCALAIRE : seuls les identifiants des cultures EN COURS comptent ici,
        // dans l'ordre du journal (les plus récemment plantées d'abord). On garde les
        // `freeLimit` premières, le reste passe en lecture seule.
        return \array_slice($this->entries->findInProgressIdsByOwner($user), $this->freeLimit);
    }

    /** Cette culture est-elle hors forfait (donc non pilotable) ? */
    public function isLocked(GardenEntry $entry): bool
    {
        $user = $entry->getUser();

        return null !== $user && \in_array((int) $entry->getId(), $this->lockedEntryIds($user), true);
    }

    /**
     * Le membre peut-il ajouter une culture ? Le plafond compte les cultures EN COURS :
     * un historique de récoltes ne doit pas empêcher de semer.
     */
    public function canAddEntry(User $user): bool
    {
        if ($user->isPremium()) {
            return true;
        }

        return $this->entries->countInProgressByOwner($user) < $this->freeLimit;
    }
}
