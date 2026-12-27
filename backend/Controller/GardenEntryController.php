<?php

namespace App\Controller;

use App\Dto\Garden\CreateGardenEntryRequest;
use App\Dto\Garden\UpdateGardenEntryRequest;
use App\Entity\User;
use App\Routing\EntityId;
use App\Service\Garden\GardenEntryAccess;
use App\Service\Garden\GardenEntryWriter;
use App\Service\Garden\GardenJournal;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Serializer\SerializerInterface;

/**
 * « Mon potager » — LES CULTURES elles-mêmes : lister, ajouter, corriger, retirer.
 *
 * Une des cinq façades issues du découpage de `GardenController` (1 066 lignes, 17 routes,
 * 15 dépendances). ⚠️ AUCUNE ROUTE N'A CHANGÉ : ni chemin, ni nom, ni méthode — elles sont
 * au contrat d'API et le mobile de la v2 vise la même. Le découpage est interne.
 *
 * Ce qui se lit AUTOUR d'une culture est ailleurs : l'état du jour (`GardenDayController`),
 * le journal des gestes, le chat, les photos. Les règles d'écriture du suivi — franchir une
 * étape, corriger une date, recalculer les estimations — sont dans `CultureProgress`.
 */
#[Route('/api/potager')]
final class GardenEntryController
{
    public function __construct(
        private readonly GardenEntryAccess $access,
        private readonly GardenEntryWriter $writer,
        private readonly GardenJournal $journal,
        private readonly SerializerInterface $serializer,
    ) {
    }

    #[Route('', name: 'api_garden_list', methods: ['GET'])]
    public function list(#[CurrentUser] User $user, Request $request): JsonResponse
    {
        // Bornée : une année plus grande que la colonne ferait échouer la requête au lieu de ne rien trouver.
        $year = $request->query->has('annee') ? max(0, min(9999, $request->query->getInt('annee'))) : null;

        // Les droits de chaque carte — DANS le forfait ou non, plafond de photos atteint ou
        // non — sont assemblés par `GardenJournal`, que la PAGE emploie aussi pour rendre les
        // mêmes cartes en Twig. Deux lectures des mêmes droits finiraient par diverger.
        return $this->json($this->journal->entriesOf($user, $year), Response::HTTP_OK);
    }

    #[Route('', name: 'api_garden_create', methods: ['POST'])]
    public function create(
        #[CurrentUser] User $user,
        #[MapRequestPayload] CreateGardenEntryRequest $payload,
        // Injecté à l'ACTION : il ne sert qu'ici.
        RateLimiterFactoryInterface $gardenCreateLimiter,
    ): JsonResponse {
        // La CADENCE avant le STOCK : le plafond de cultures borne combien on en a, pas à
        // quelle vitesse on en crée.
        if (!$gardenCreateLimiter->create('user-'.$user->getId())->consume()->isAccepted()) {
            throw new TooManyRequestsHttpException(message: 'Trop d\'ajouts d\'un coup. Réessayez dans un instant.');
        }

        $this->access->denyIfGardenFull($user);

        $entry = $this->writer->create($user, $payload);

        // La carte telle que la liste la rendra, droits compris : le client l'ajoute sans tout relire.
        return $this->json($this->journal->entryOf($user, $entry), Response::HTTP_CREATED);
    }

    #[Route('/{id}', name: 'api_garden_update', methods: ['PATCH'], requirements: ['id' => EntityId::PATTERN])]
    public function update(int $id, #[CurrentUser] User $user, #[MapRequestPayload] UpdateGardenEntryRequest $payload): JsonResponse
    {
        $entry = $this->access->owned($id, $user);
        // Culture hors forfait : LECTURE SEULE. Le front la grise, mais c'est ici que ça
        // se joue — griser sans refuser serait cosmétique (il suffirait de rejouer la
        // requête). La SUPPRESSION reste permise (cf. delete) : le membre doit toujours
        // pouvoir nettoyer son potager, et c'est ainsi qu'il libère une place.
        $this->access->denyIfLocked($entry);

        $this->writer->update($entry, $payload);

        return $this->json($this->journal->entryOf($user, $entry), Response::HTTP_OK);
    }

    /**
     * ÉCARTER LE RAPPEL DE RÉCOLTE d'une culture — la pilule de « Que récolter maintenant ? »
     * s'en va, le suivi reste en cours.
     *
     * ⚠️ CE N'EST PAS « J'AI RÉCOLTÉ » (qui est `PATCH /{id}` avec `status: harvested`). On
     * échelonne une récolte : une carte porte souvent plusieurs pieds de salade, coupés au
     * fil des semaines. Clore le cycle au premier pied éteindrait le conseil du jour et
     * l'arrosage d'une culture qui pousse encore. Les jalons se mettent à jour à la fin.
     *
     * Pas de `denyIfLocked`, pour la même raison que `delete` : faire taire un rappel n'est
     * pas piloter la culture, et un membre dont le potager a débordé du forfait doit
     * toujours pouvoir remettre de l'ordre dans ce que son écran lui réclame.
     */
    #[Route('/{id}/rappel-recolte', name: 'api_garden_harvest_reminder_dismiss', methods: ['DELETE'], requirements: ['id' => EntityId::PATTERN])]
    public function dismissHarvestReminder(int $id, #[CurrentUser] User $user): JsonResponse
    {
        $this->writer->dismissHarvestReminder($this->access->owned($id, $user), new \DateTimeImmutable());

        return new JsonResponse(null, Response::HTTP_NO_CONTENT);
    }

    #[Route('/{id}', name: 'api_garden_delete', methods: ['DELETE'], requirements: ['id' => EntityId::PATTERN])]
    public function delete(int $id, #[CurrentUser] User $user): JsonResponse
    {
        $this->writer->delete($this->access->owned($id, $user));

        return new JsonResponse(null, Response::HTTP_NO_CONTENT);
    }

    private function json(mixed $data, int $status): JsonResponse
    {
        return new JsonResponse($this->serializer->serialize($data, 'json'), $status, [], true);
    }
}
