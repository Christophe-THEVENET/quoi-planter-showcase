<?php

namespace App\Tests\Service\Garden;

use App\Dto\Garden\UpdateGardenEntryRequest;
use App\Entity\GardenEntry;
use App\Entity\Plant;
use App\Enum\CultureAction;
use App\Enum\CultureMode;
use App\Enum\EntryStatus;
use App\Enum\IntermediateAction;
use App\Service\Garden\CultureCycle;
use App\Service\Garden\CultureProgress;
use App\Service\HarvestCalculator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Ce qu'on écrit sur un suivi quand il avance ou qu'on le corrige. Ni base ni HTTP : ces règles
 * sont du calcul, elles se vérifient en quelques millisecondes.
 */
final class CultureProgressTest extends TestCase
{
    private CultureProgress $progress;

    protected function setUp(): void
    {
        $this->progress = new CultureProgress(new HarvestCalculator(), new CultureCycle());
    }

    public function testAStepIsDatedTheDayItIsDeclared(): void
    {
        $entry = $this->lettuce('-30 days');

        $this->progress->applyStatus($entry, EntryStatus::Transplanted, IntermediateAction::Transplanting);

        self::assertEquals(new \DateTimeImmutable('today'), $entry->getTransplantedAt());
        self::assertSame(IntermediateAction::Transplanting, $entry->getIntermediateAction());
        self::assertNull($entry->getHarvestedAt());
    }

    /** Annuler une étape n'est pas la franchir : rien ne doit rester d'un clic malheureux. */
    public function testGoingBackErasesTheStepsLeftBehind(): void
    {
        $entry = $this->lettuce('-30 days');
        $this->progress->applyStatus($entry, EntryStatus::Transplanted, IntermediateAction::Transplanting);
        $this->progress->applyStatus($entry, EntryStatus::Harvested);

        $this->progress->applyStatus($entry, EntryStatus::Sown);

        self::assertNull($entry->getTransplantedAt());
        self::assertNull($entry->getIntermediateAction());
        self::assertNull($entry->getHarvestedAt());
    }

    public function testHarvestingStraightAfterSowingInventsNoStep(): void
    {
        $entry = $this->lettuce('-60 days');

        $this->progress->applyStatus($entry, EntryStatus::Harvested);

        self::assertNull($entry->getTransplantedAt());
        self::assertEquals(new \DateTimeImmutable('today'), $entry->getHarvestedAt());
    }

    /** Repiquer déplace le départ du cycle, éclaircir non : la plante n'a pas bougé. */
    #[DataProvider('midStages')]
    public function testOnlyAStepThatMovesThePlantMovesItsHarvest(IntermediateAction $action, bool $moves): void
    {
        $entry = $this->lettuce('-30 days');
        $this->progress->refreshDerivedDates($entry);
        $planned = $entry->getExpectedHarvestDate();
        self::assertNotNull($planned);

        $this->progress->applyStatus($entry, EntryStatus::Transplanted, $action);
        $entry->setTransplantedAt(new \DateTimeImmutable('-2 days midnight'));
        $this->progress->refreshDerivedDates($entry);

        self::assertSame($moves, $planned != $entry->getExpectedHarvestDate());
    }

    /** @return iterable<string, array{IntermediateAction, bool}> */
    public static function midStages(): iterable
    {
        yield 'repiquage' => [IntermediateAction::Transplanting, true];
        yield 'éclaircissage' => [IntermediateAction::Thinning, false];
    }

    /** Un rappel écarté vaut pour la date qu'il annonçait, pas pour la suivante. */
    public function testADismissedReminderComesBackOnlyWhenTheHarvestMoves(): void
    {
        $entry = $this->lettuce('-30 days');
        $this->progress->refreshDerivedDates($entry);
        $entry->setHarvestReminderDismissedAt(new \DateTimeImmutable());

        $this->progress->refreshDerivedDates($entry);
        self::assertNotNull($entry->getHarvestReminderDismissedAt(), 'Rien n\'a bougé : le rappel reste écarté.');

        $this->progress->applyDateCorrections($entry, new UpdateGardenEntryRequest(plantingDate: self::day('-20 days')));
        $this->progress->refreshDerivedDates($entry);
        self::assertNull($entry->getHarvestReminderDismissedAt());
    }

    #[DataProvider('impossibleDates')]
    public function testAnImpossibleDateIsRefused(UpdateGardenEntryRequest $correction): void
    {
        $entry = $this->lettuce('-30 days');
        $this->progress->applyStatus($entry, EntryStatus::Harvested);

        try {
            $this->progress->applyDateCorrections($entry, $correction);
            self::fail('La correction aurait dû être refusée.');
        } catch (HttpException $exception) {
            self::assertSame(422, $exception->getStatusCode());
        }
    }

    /** @return iterable<string, array{UpdateGardenEntryRequest}> */
    public static function impossibleDates(): iterable
    {
        yield 'un semis à venir' => [new UpdateGardenEntryRequest(plantingDate: self::day('+1 day'))];
        yield 'une récolte avant le semis' => [new UpdateGardenEntryRequest(harvestedAt: self::day('-31 days'))];
        yield 'une étape jamais déclarée' => [new UpdateGardenEntryRequest(transplantedAt: self::day('-10 days'))];
    }

    /** Une laitue semée en pleine terre : 60 jours de cycle, dont 30 de pépinière si on la repique. */
    private function lettuce(string $sownAt): GardenEntry
    {
        $plant = (new Plant())->setName('Laitue')->setCycleDurationDays(60)->setTransplantDelayDays(30);

        return (new GardenEntry())
            ->setPlant($plant)
            ->setMode(CultureMode::OpenGround)
            ->setStartAction(CultureAction::Sowing)
            ->setStatus(EntryStatus::Sown)
            ->setPlantingDate(new \DateTimeImmutable($sownAt . ' midnight'));
    }

    private static function day(string $offset): string
    {
        return (new \DateTimeImmutable($offset))->format('Y-m-d');
    }
}
