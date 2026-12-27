<?php

namespace App\Tests\Controller;

use App\Routing\EntityId;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Routing\RouterInterface;

/**
 * LE CONTRAT DE ROUTES de « Mon potager », épinglé.
 *
 * `GardenController` (1 066 lignes, 17 routes) a été découpé en cinq façades le 2026-08-28.
 * Le découpage est interne, mais les routes, elles, sont un CONTRAT : le mobile de la v2
 * vise la même API, et le front web les appelle par leur nom. Rien dans la suite ne
 * l'affirmait — les tests fonctionnels tapent des chemins en dur, ce qui vérifie qu'une
 * route existe, jamais qu'aucune n'a bougé ni disparu.
 *
 * Le test porte la liste EXHAUSTIVE : un ajout la fait échouer autant qu'un retrait. C'est
 * voulu — ajouter une route au potager est une décision d'API, elle se prend en connaissance
 * de cause et se relit ici. Les lots 3 à 5 du plan de solidité continueront de déplacer ce
 * code : ce fichier est ce qui les empêche d'emporter une route au passage.
 */
final class GardenRouteContractTest extends KernelTestCase
{
    /** Nom de route → [chemin, méthodes]. Liste fermée : elle vaut pour le contrat entier. */
    private const CONTRACT = [
        'api_garden_list' => ['/api/potager', ['GET']],
        'api_garden_create' => ['/api/potager', ['POST']],
        'api_garden_update' => ['/api/potager/{id}', ['PATCH']],
        // ÉCARTER le rappel de récolte — ajoutée le 2026-09-05, en connaissance de cause.
        // Sous-ressource plutôt qu'un champ de plus au PATCH : elle ne passe pas par
        // `denyIfLocked` (comme la suppression), ce qu'un champ du PATCH ne permettrait pas.
        'api_garden_harvest_reminder_dismiss' => ['/api/potager/{id}/rappel-recolte', ['DELETE']],
        'api_garden_delete' => ['/api/potager/{id}', ['DELETE']],
        'api_garden_advices' => ['/api/potager/conseils', ['GET']],
        'api_garden_harvestable' => ['/api/potager/a-recolter', ['GET']],
        'api_garden_at_risk' => ['/api/potager/a-risque', ['GET']],
        'api_garden_watering' => ['/api/potager/arrosage', ['GET']],
        'api_garden_day_state' => ['/api/potager/etat-du-jour', ['GET']],
        'api_garden_weather' => ['/api/potager/meteo', ['GET']],
        'api_garden_events' => ['/api/potager/{id}/evenements', ['GET']],
        'api_garden_event_add' => ['/api/potager/{id}/evenements', ['POST']],
        'api_garden_event_delete' => ['/api/potager/{id}/evenements/{eventId}', ['DELETE']],
        'api_garden_question' => ['/api/potager/{id}/question', ['POST']],
        'api_garden_questions' => ['/api/potager/{id}/questions', ['GET']],
        'api_garden_photo_add' => ['/api/potager/{id}/photos', ['POST']],
        'api_garden_photo_delete' => ['/api/potager/{id}/photos/{photoId}', ['DELETE']],
    ];

    public function testEveryGardenRouteKeepsItsNamePathAndMethod(): void
    {
        $routes = $this->gardenRoutes();

        foreach (self::CONTRACT as $name => [$path, $methods]) {
            self::assertArrayHasKey($name, $routes, sprintf('La route « %s » a disparu du contrat d\'API.', $name));
            self::assertSame($path, $routes[$name]->getPath(), sprintf('Le chemin de « %s » a changé.', $name));
            self::assertSame($methods, $routes[$name]->getMethods(), sprintf('Les méthodes de « %s » ont changé.', $name));
        }
    }

    /** Aucune route en plus : la liste ci-dessus est le contrat COMPLET. */
    public function testNoGardenRouteWasAddedWithoutUpdatingTheContract(): void
    {
        self::assertSame(
            array_keys(self::CONTRACT),
            array_keys($this->gardenRoutes()),
            'Une route /api/potager a été ajoutée ou retirée : mettez CONTRACT à jour en connaissance de cause.',
        );
    }

    /**
     * L'identifiant d'entrée reste borné aux chiffres — c'est ce qui empêche `/api/potager/conseils`
     * d'être avalé par `/api/potager/{id}` selon l'ordre de chargement des cinq contrôleurs.
     */
    public function testTheEntryIdStaysNumericSoStaticPathsAreNotSwallowed(): void
    {
        foreach ($this->gardenRoutes() as $name => $route) {
            if (str_contains($route->getPath(), '{id}')) {
                self::assertSame(EntityId::PATTERN, $route->getRequirement('id'), sprintf('« %s » a perdu la contrainte numérique sur {id}.', $name));
            }
        }
    }

    /** @return array<string, \Symfony\Component\Routing\Route> triées par nom, comme CONTRACT */
    private function gardenRoutes(): array
    {
        self::bootKernel();
        /** @var RouterInterface $router */
        $router = self::getContainer()->get('router');

        $found = [];
        foreach ($router->getRouteCollection() as $name => $route) {
            if (str_starts_with($name, 'api_garden_')) {
                $found[$name] = $route;
            }
        }

        // Même ordre que CONTRACT : la comparaison porte sur l'ENSEMBLE, pas sur l'ordre
        // de déclaration, qui dépend de l'ordre de lecture des fichiers de contrôleurs.
        uksort($found, static fn (string $a, string $b): int => array_search($a, array_keys(self::CONTRACT), true) <=> array_search($b, array_keys(self::CONTRACT), true));

        return $found;
    }
}
