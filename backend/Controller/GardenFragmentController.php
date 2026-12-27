<?php

namespace App\Controller;

use App\Dto\Garden\GardenChatExchange;
use App\Dto\Garden\GardenEventResponse;
use App\Entity\GardenChatMessage;
use App\Entity\GardenEntry;
use App\Entity\User;
use App\Repository\GardenChatMessageRepository;
use App\Repository\GardenEventRepository;
use App\Routing\EntityId;
use App\Service\Garden\GardenEntryAccess;
use App\Service\Garden\GardenJournal;
use App\Service\Security\CurrentWebUser;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;

/**
 * LES MORCEAUX DE « MON POTAGER », re-rendus par le serveur après une écriture.
 *
 * ⚠️ POURQUOI CES ROUTES NE SONT PAS DANS L'API. `/api/potager…` rend du JSON et le rendra
 * toujours : c'est un contrat, et le mobile de la v2 tape la même. Un
 * fragment de HTML n'y a pas sa place. Ces routes-ci appartiennent au WEB — elles servent
 * exactement les gabarits que la page a déjà rendus, à la demande du contrôleur Stimulus qui
 * remplace un bout de DOM.
 *
 * Le contrôleur `garden` fabriquait ces morceaux lui-même, en collant des chaînes. Le HTML
 * revient donc du même endroit qu'au premier rendu, avec le même échappement — c'est tout
 * l'objet du lot : une carte de culture ne s'écrit plus qu'à un seul endroit.
 *
 * Accès : réservé au membre connecté, comme la page. Chaque fragment est SCOPÉ AU
 * PROPRIÉTAIRE — une culture d'un autre membre est traitée comme inexistante (404), pour
 * ne rien divulguer.
 */
#[Route('/mon-potager/fragment')]
final class GardenFragmentController extends AbstractController
{
    public function __construct(
        private readonly CurrentWebUser $currentUser,
        private readonly GardenEntryAccess $access,
        private readonly GardenJournal $journal,
    ) {
    }

    /**
     * LE JOURNAL ENTIER — après une écriture qui change la liste ou l'ordre : un resemis, une
     * variété précisée, une date de départ corrigée (qui peut faire changer la culture de
     * mois, donc de section).
     */
    #[Route('/journal', name: 'garden_fragment_journal', methods: ['GET'])]
    public function journal(): Response
    {
        $user = $this->requireUser();
        $now = new \DateTimeImmutable();
        $cultures = $this->journal->entriesOf($user);

        return $this->render('garden/_journal.html.twig', [
            'years' => $this->journal->groupByYear($cultures),
            'today' => $now->format('Y-m-d'),
            'free_limit' => $this->getParameter('app.garden.free_limit'),
            'current_year' => (int) $now->format('Y'),
            'current_month' => (int) $now->format('n'),
            'previous_month' => (int) $now->format('n') - 1,
        ]);
    }

    /**
     * UNE CARTE — après une écriture qui change le CYCLE : une étape franchie, une date de
     * fait corrigée. Le contrôleur Stimulus n'en greffe que les morceaux concernés (badges,
     * date de départ, résumé de jalon, frise, stepper) : la carte est ouverte à l'écran, une
     * note peut être en cours de saisie et la réponse du chat affichée.
     */
    #[Route('/culture/{id}', name: 'garden_fragment_card', methods: ['GET'], requirements: ['id' => EntityId::PATTERN])]
    public function card(int $id): Response
    {
        $now = new \DateTimeImmutable();

        return $this->render('garden/_card.html.twig', [
            'entry' => $this->journal->entryOf($this->requireUser(), $this->ownedEntry($id)),
            'today' => $now->format('Y-m-d'),
            'free_limit' => $this->getParameter('app.garden.free_limit'),
        ]);
    }

    /** LE JOURNAL DES GESTES d'une culture — chargé au dépliage, re-rendu après un ajout. */
    #[Route('/gestes/{id}', name: 'garden_fragment_events', methods: ['GET'], requirements: ['id' => EntityId::PATTERN])]
    public function events(int $id, GardenEventRepository $events): Response
    {
        $entry = $this->ownedEntry($id);

        return $this->render('garden/_event_list.html.twig', [
            'events' => array_map(GardenEventResponse::fromEntity(...), $events->findByEntry($entry)),
            'read_only' => $this->journal->entryOf($this->requireUser(), $entry)->readOnly,
        ]);
    }

    /** L'HISTORIQUE DU CHAT d'une culture — même principe : chargé au dépliage. */
    #[Route('/echanges/{id}', name: 'garden_fragment_exchanges', methods: ['GET'], requirements: ['id' => EntityId::PATTERN])]
    public function exchanges(int $id, GardenChatMessageRepository $messages): Response
    {
        $entry = $this->ownedEntry($id);

        // Les mêmes échanges que l'archive de l'API : un seul DTO pour les deux.
        return $this->render('garden/_exchange_list.html.twig', [
            'exchanges' => array_map(
                static fn (GardenChatMessage $m): GardenChatExchange => GardenChatExchange::fromMessage($m),
                $messages->findByEntry($entry),
            ),
        ]);
    }

    /** LA RANGÉE DE PHOTOS d'une culture — après un ajout ou un retrait. */
    #[Route('/photos/{id}', name: 'garden_fragment_photos', methods: ['GET'], requirements: ['id' => EntityId::PATTERN])]
    public function photos(int $id): Response
    {
        $entry = $this->ownedEntry($id);

        return $this->render('garden/_card_photos.html.twig', [
            'entry' => $this->journal->entryOf($this->requireUser(), $entry),
        ]);
    }

    private function requireUser(): User
    {
        return $this->currentUser->getUser() ?? throw new NotFoundHttpException('Potager introuvable.');
    }

    /**
     * Scoping propriétaire : une entrée d'un autre membre est traitée comme inexistante.
     *
     * La garde est celle du LOT 2 (`GardenEntryAccess`), et c'est le point : elle existait
     * ici en TROISIÈME exemplaire, à côté des deux de `GardenController`. Un fragment de
     * HTML rendu par le serveur divulguerait le potager d'autrui aussi sûrement qu'un JSON.
     */
    private function ownedEntry(int $id): GardenEntry
    {
        return $this->access->owned($id, $this->requireUser());
    }
}
