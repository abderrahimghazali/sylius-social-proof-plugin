<?php

declare(strict_types=1);

namespace Tests\Abderrahim\SyliusSocialProofPlugin\Unit\Service;

use Abderrahim\SyliusSocialProofPlugin\Entity\SocialProofWidget;
use Abderrahim\SyliusSocialProofPlugin\Enum\WidgetType;
use Abderrahim\SyliusSocialProofPlugin\Repository\SocialProofWidgetRepositoryInterface;
use Abderrahim\SyliusSocialProofPlugin\Service\LiveViewerCounter;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;

final class LiveViewerCounterTest extends TestCase
{
    private SocialProofWidgetRepositoryInterface&MockObject $widgetRepository;
    private LiveViewerCounter $counter;

    protected function setUp(): void
    {
        $this->widgetRepository = $this->createMock(SocialProofWidgetRepositoryInterface::class);
        $this->counter = new LiveViewerCounter($this->widgetRepository, new ArrayAdapter());
    }

    public function testReturnsZeroWhenWidgetDisabled(): void
    {
        $this->widgetRepository
            ->method('findEnabledByType')
            ->with(WidgetType::LiveViewers)
            ->willReturn(null);

        self::assertSame(0, $this->counter->getCount(1, 'visitor-a'));
    }

    public function testCountsDistinctVisitorsPerProduct(): void
    {
        $this->enableWidget(['min_count' => 1]);

        self::assertSame(1, $this->counter->getCount(42, 'visitor-a'));
        self::assertSame(1, $this->counter->getCount(42, 'visitor-a'));
        self::assertSame(2, $this->counter->getCount(42, 'visitor-b'));
        self::assertSame(1, $this->counter->getCount(7, 'visitor-a'));
    }

    public function testReadingTheCountDoesNotAddAViewer(): void
    {
        $this->enableWidget(['min_count' => 1]);

        $this->counter->getCount(42, 'visitor-a');

        self::assertSame(1, $this->counter->getCount(42));
        self::assertSame(1, $this->counter->getCount(42));
    }

    public function testStaysHiddenBelowTheMinimum(): void
    {
        $this->enableWidget(['min_count' => 3]);

        self::assertSame(0, $this->counter->getCount(42, 'visitor-a'));
        self::assertSame(0, $this->counter->getCount(42, 'visitor-b'));
        self::assertSame(3, $this->counter->getCount(42, 'visitor-c'));
    }

    /** @param array<string, mixed> $settings */
    private function enableWidget(array $settings): void
    {
        $widget = new SocialProofWidget();
        $widget->setType(WidgetType::LiveViewers);
        $widget->setSettings($settings);

        $this->widgetRepository->method('findEnabledByType')->willReturn($widget);
    }
}
