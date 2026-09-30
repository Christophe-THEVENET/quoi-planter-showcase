<?php

namespace App\Tests\Controller;

use App\Entity\GardenEntry;
use App\Entity\User;
use App\Enum\CultureAction;
use App\Enum\CultureMode;
use App\Enum\EntryStatus;
use App\Factory\PlantFactory;
use App\Factory\UserFactory;
use App\Repository\GardenEntryRepository;
use App\Tests\OfferLimitsTrait;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;

/**
 * ÉCARTER UN RAPPEL DE RÉCOLTE — la pilule de « Que récolter maintenant ? » s'en va, le
 * suivi ne bouge pas.
 *
 * ⚠️ C'EST TOUT L'OBJET DE CES TESTS, et la seule chose qu'ils gardent vraiment : écarter
 * n'est pas récolter (demande client du 2026-09-05). On échelonne une récolte — une carte
 * porte souvent plusieurs pieds de salade, coupés au fil des semaines. Confondre les deux
 * gestes clôturerait le cycle au premier pied : plus de conseil du jour, plus d'arrosage,
 * et la carte annoncerait « Place libre » sur une culture qui pousse encore.
 */
final class GardenHarvestReminderTest extends WebTestCase
{
    use Factories;
    use OfferLimitsTrait;

    /** La pilule porte sa croix, et cette croix dit ce qu'elle fait. */
    public function testTheChipCarriesItsDismissButton(): void
    {
        $client = static::createClient();
        $user = $this->member($client, 'rappel-croix@example.com');
        $this->entry($user, 'Laitue', '-50 days', harvestIn: '-4 days');

        $crawler = $client->request('GET', '/mon-potager');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.qp-pot-chip', 'Laitue');
        $button = $crawler->filter('.qp-pot-chip .qp-pot-chip-dismiss');
        self::assertCount(1, $button);
        // Le libellé accessible ne doit PAS promettre une récolte : c'est un rappel qu'on tait.
        self::assertSame('Ne plus me rappeler la récolte : Laitue', $button->attr('aria-label'));
    }

    /**
     * LE CŒUR DU SUJET : la pilule disparaît, la culture reste EN COURS — même statut, même
     * carte, mêmes jalons.
     */
    public function testDismissingSilencesTheChipAndLeavesTheCultureAlone(): void
    {
        $client = static::createClient();
        $user = $this->member($client, 'rappel-ecarte@example.com');
        $entry = $this->entry($user, 'Laitue', '-50 days', harvestIn: '-4 days');
        $id = $entry->getId();

        $client->request('DELETE', sprintf('/api/potager/%d/rappel-recolte', $id));
        self::assertResponseStatusCodeSame(204);

        $client->request('GET', '/mon-potager');

        self::assertSelectorNotExists('.qp-pot-chip');
        // Section refermée : son titre ne reste pas seul au-dessus d'une liste vide.
        self::assertSelectorExists('.qp-pot-harvest[hidden]');
        // …et la culture, elle, n'a pas bougé d'un pouce.
        self::assertSelectorTextContains('.qp-pot-card-name', 'Laitue');
        self::assertSame(EntryStatus::Sown, $this->reload($id)->getStatus());
        self::assertNotNull($this->reload($id)->getExpectedHarvestDate());
    }

    /**
     * ⚠️ UN RAPPEL ÉCARTÉ VAUT POUR LA DATE QU'IL ANNONÇAIT. Corriger la date de départ
     * recale la récolte estimée, donc annonce un NOUVEAU rendez-vous : la pilule revient.
     * Sans cette règle, une culture rendue silencieuse le resterait pour une échéance que le
     * membre n'a jamais vue passer.
     */
    public function testMovingTheHarvestDateBringsTheReminderBack(): void
    {
        $client = static::createClient();
        $user = $this->member($client, 'rappel-revient@example.com');
        // Cycle connu : c'est lui qui fait bouger la récolte estimée quand le départ change.
        $entry = $this->entry($user, 'Radis', '-50 days', harvestIn: '-4 days', cycleDurationDays: 45);
        $id = $entry->getId();

        $client->request('DELETE', sprintf('/api/potager/%d/rappel-recolte', $id));
        self::assertNotNull($this->dismissedAt($id));

        $client->jsonRequest('PATCH', sprintf('/api/potager/%d', $id), [
            'plantingDate' => (new \DateTimeImmutable('-44 days'))->format('Y-m-d'),
        ]);
        self::assertResponseIsSuccessful();

        self::assertNull($this->dismissedAt($id), 'la récolte a changé de date : le rappel doit revenir');
        $client->request('GET', '/mon-potager');
        self::assertSelectorTextContains('.qp-pot-chip', 'Radis');
    }

    /**
     * L'écriture qui NE DÉPLACE PAS la récolte ne réveille rien. `refreshDerivedDates`
     * repasse sur chaque mise à jour du suivi, y compris une simple note : réveiller le
     * rappel à chacune le rendrait ineffaçable.
     */
    public function testAnUnrelatedEditKeepsTheReminderSilent(): void
    {
        $client = static::createClient();
        $user = $this->member($client, 'rappel-note@example.com');
        $entry = $this->entry($user, 'Laitue', '-50 days', harvestIn: '-4 days', cycleDurationDays: 46);
        $id = $entry->getId();

        $client->request('DELETE', sprintf('/api/potager/%d/rappel-recolte', $id));
        $client->jsonRequest('PATCH', sprintf('/api/potager/%d', $id), ['notes' => 'Semis en ligne, rang nord.']);
        self::assertResponseIsSuccessful();

        self::assertNotNull($this->dismissedAt($id), 'une note ne déplace aucune récolte');
        $client->request('GET', '/mon-potager');
        self::assertSelectorNotExists('.qp-pot-chip');
    }

    /**
     * Culture HORS FORFAIT : elle refuse ses mutations (402) mais accepte de se taire — même
     * raison que la suppression. Un membre dont le potager a débordé doit toujours pouvoir
     * remettre de l'ordre dans ce que son écran lui réclame.
     */
    public function testALockedCultureCanStillSilenceItsReminder(): void
    {
        $client = static::createClient();
        $user = $this->member($client, 'rappel-hors-forfait@example.com');

        // Une de plus que le forfait : la plus ANCIENNE tombe hors forfait (l'ordre du
        // journal décide, cf. GardenAllowance).
        $locked = $this->entry($user, 'Laitue', '-50 days', harvestIn: '-4 days');
        for ($i = 0; $i < self::freeGardenLimit(); ++$i) {
            $this->entry($user, 'Radis '.$i, '-10 days');
        }
        $id = $locked->getId();

        // La preuve que cette culture est bien verrouillée : une mutation ordinaire est refusée.
        $client->jsonRequest('PATCH', sprintf('/api/potager/%d', $id), ['notes' => 'Rien à faire.']);
        self::assertResponseStatusCodeSame(402);

        $client->request('DELETE', sprintf('/api/potager/%d/rappel-recolte', $id));
        self::assertResponseStatusCodeSame(204);
        self::assertNotNull($this->dismissedAt($id));
    }

    /** Le potager d'autrui est traité comme inexistant — on ne fait pas taire ses rappels. */
    public function testAnotherMembersReminderIsNotFound(): void
    {
        $client = static::createClient();
        $intruder = UserFactory::createOne(['email' => 'voisin@example.com'])->_real();
        $entry = $this->entry($intruder, 'Laitue', '-50 days', harvestIn: '-4 days');

        $this->member($client, 'rappel-intrus@example.com');
        $client->request('DELETE', sprintf('/api/potager/%d/rappel-recolte', $entry->getId()));

        self::assertResponseStatusCodeSame(404);
        self::assertNull($this->dismissedAt($entry->getId()));
    }

    private function member(KernelBrowser $client, string $email): User
    {
        $user = UserFactory::createOne(['email' => $email])->_real();
        $client->request('POST', '/api/login', server: ['CONTENT_TYPE' => 'application/json'], content: (string) json_encode([
            'email' => $email,
            'password' => UserFactory::TEST_PASSWORD,
        ]));
        self::assertResponseIsSuccessful();

        return $user;
    }

    private function entry(
        User $user,
        string $name,
        string $plantedAgo,
        ?string $harvestIn = null,
        ?int $cycleDurationDays = null,
    ): GardenEntry {
        $plant = PlantFactory::createOne([
            'name' => $name,
            'slug' => strtolower(str_replace(' ', '-', $name)).'-'.bin2hex(random_bytes(3)),
            'transplantDelayDays' => null,
            ...(null !== $cycleDurationDays ? ['cycleDurationDays' => $cycleDurationDays] : []),
        ])->_real();

        $entry = new GardenEntry();
        $entry->setUser($user);
        $entry->setPlant($plant);
        $entry->setPlantingDate(new \DateTimeImmutable($plantedAgo));
        $entry->setMode(CultureMode::OpenGround);
        $entry->setStartAction(CultureAction::Planting);
        if (null !== $harvestIn) {
            $entry->setExpectedHarvestDate(new \DateTimeImmutable($harvestIn));
        }

        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->persist($entry);
        $em->flush();
        // La lecture du potager est mémoïsée (C2) : sans cet oubli, la page relirait l'état
        // d'avant l'écriture qu'on vient de faire pour le test.
        self::getContainer()->get(GardenEntryRepository::class)->forgetOwner();

        return $entry;
    }

    /** L'entrée relue depuis la base, hors de tout état déjà chargé par la requête. */
    private function reload(?int $id): GardenEntry
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->clear();

        return $em->getRepository(GardenEntry::class)->find((int) $id);
    }

    private function dismissedAt(?int $id): ?\DateTimeImmutable
    {
        return $this->reload($id)->getHarvestReminderDismissedAt();
    }
}
