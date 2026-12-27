<?php

namespace App\Tests\Service\Garden;

use App\Entity\GardenEntry;
use App\Entity\User;
use App\Enum\CultureMode;
use App\Enum\EntryStatus;
use App\Factory\PlantFactory;
use App\Factory\SubscriptionFactory;
use App\Factory\UserFactory;
use App\Repository\GardenEntryRepository;
use App\Service\Garden\GardenAllowance;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;

/**
 * Forfait du potager gratuit : quelles cultures un membre peut-il encore piloter ?
 *
 * Le scénario qui compte : un membre premium avec beaucoup de cultures RÉSILIE. Rien ne
 * doit être supprimé, l'excédent passe en lecture seule, et un retour au premium rouvre
 * tout sans autre opération.
 */
final class GardenAllowanceTest extends KernelTestCase
{
    use Factories;

    private const LIMIT = 5;

    private function allowance(): GardenAllowance
    {
        $repo = self::getContainer()->get(GardenEntryRepository::class);
        self::assertInstanceOf(GardenEntryRepository::class, $repo);

        return new GardenAllowance($repo, self::LIMIT);
    }

    public function testPremiumMemberHasNothingLocked(): void
    {
        self::bootKernel();
        $user = $this->user(premium: true);
        $this->entries($user, 9);

        self::assertSame([], $this->allowance()->lockedEntryIds($user));
        self::assertTrue($this->allowance()->canAddEntry($user));
    }

    /**
     * Le cas central : 9 cultures en cours, plus de premium → les 5 plus RÉCEMMENT
     * plantées restent pilotables, les 4 plus anciennes passent en lecture seule.
     */
    public function testFreeMemberKeepsTheFiveMostRecentInProgressCrops(): void
    {
        self::bootKernel();
        $user = $this->user();
        $ids = $this->entries($user, 9); // du plus ancien au plus récent

        $locked = $this->allowance()->lockedEntryIds($user);

        self::assertCount(4, $locked);
        // Les 4 plus ANCIENNES sont verrouillées, les 5 dernières non.
        self::assertSame(array_slice($ids, 0, 4), array_values(array_intersect($ids, $locked)));
        self::assertSame([], array_values(array_intersect(array_slice($ids, 4), $locked)));
    }

    /**
     * Reprendre l'abonnement rouvre TOUT, sans migration ni restauration : c'est le
     * bénéfice direct de ne jamais rien supprimer.
     */
    public function testResubscribingUnlocksEverything(): void
    {
        self::bootKernel();
        $user = $this->user();
        $this->entries($user, 9);
        self::assertCount(4, $this->allowance()->lockedEntryIds($user));

        SubscriptionFactory::new(['user' => $user])->premium()->create();

        self::assertSame([], $this->allowance()->lockedEntryIds($user));
    }

    /**
     * L'historique ne consomme pas le forfait : sinon trois ans de récoltes finiraient
     * par interdire tout nouveau semis alors que le potager est vide.
     */
    public function testHarvestedCropsNeitherCountNorGetLocked(): void
    {
        self::bootKernel();
        $user = $this->user();
        $this->entries($user, 12, harvested: true);
        $this->entries($user, 2);

        $allowance = $this->allowance();

        self::assertSame([], $allowance->lockedEntryIds($user), 'Une récoltée n\'est jamais verrouillée.');
        self::assertTrue($allowance->canAddEntry($user), 'L\'historique ne doit pas bloquer un semis.');
    }

    public function testFreeMemberAtTheLimitCannotAddAnother(): void
    {
        self::bootKernel();
        $user = $this->user();
        $this->entries($user, self::LIMIT);

        self::assertFalse($this->allowance()->canAddEntry($user));
    }

    private function user(bool $premium = false): User
    {
        $proxy = UserFactory::createOne();
        if ($premium) {
            SubscriptionFactory::new(['user' => $proxy])->premium()->create();
        }

        return $proxy->_real();
    }

    /**
     * Crée N suivis, du plus ANCIEN au plus récent (un tous les trois jours en arrière).
     *
     * @return list<int> ids dans l'ordre de création (donc du plus ancien au plus récent)
     */
    private function entries(User $user, int $count, bool $harvested = false): array
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);
        self::assertInstanceOf(EntityManagerInterface::class, $em);

        $plant = PlantFactory::createOne()->_real();
        $ids = [];
        for ($i = $count; $i >= 1; --$i) {
            $date = new \DateTimeImmutable(sprintf('-%d days', $i * 3));
            // `setPlantingDate` dérive l'année elle-même (pas de setYear).
            $entry = (new GardenEntry())
                ->setUser($user)
                ->setPlant($plant)
                ->setPlantingDate($date)
                ->setMode(CultureMode::OpenGround);
            if ($harvested) {
                $entry->setStatus(EntryStatus::Harvested);
            }
            $em->persist($entry);
            $em->flush();
            $ids[] = (int) $entry->getId();
        }

        return $ids;
    }
}
