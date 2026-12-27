<?php

declare(strict_types=1);

namespace Abderrahim\SyliusSocialProofPlugin\Service;

use Abderrahim\SyliusSocialProofPlugin\Enum\WidgetType;
use Abderrahim\SyliusSocialProofPlugin\Repository\SocialProofWidgetRepositoryInterface;
use Psr\Cache\CacheItemPoolInterface;

/**
 * Counts the visitors who have a product page open, from the polls their browsers send.
 */
final class LiveViewerCounter
{
    private const MAX_TRACKED_VIEWERS = 500;

    public function __construct(
        private readonly SocialProofWidgetRepositoryInterface $widgetRepository,
        private readonly CacheItemPoolInterface $cache,
    ) {
    }

    /**
     * @param string|null $visitorId when given, the visitor is recorded as currently viewing the product
     *
     * @return int the number of current viewers, or 0 when the widget is disabled or below its minimum
     */
    public function getCount(int $productId, ?string $visitorId = null): int
    {
        $widget = $this->widgetRepository->findEnabledByType(WidgetType::LiveViewers);

        if ($widget === null) {
            return 0;
        }

        // A viewer counts until they have missed two polls
        $interval = max(5, (int) $widget->getSetting('refresh_interval', 30));
        $window = $interval * 2 + 5;
        $now = time();

        $item = $this->cache->getItem('social_proof.live_viewers.' . $productId);
        /** @var array<string, int> $viewers */
        $viewers = $item->isHit() && \is_array($item->get()) ? $item->get() : [];
        $viewers = array_filter($viewers, static fn (int $lastSeen): bool => $lastSeen >= $now - $window);

        if ($visitorId !== null && (isset($viewers[$visitorId]) || \count($viewers) < self::MAX_TRACKED_VIEWERS)) {
            $viewers[$visitorId] = $now;
            $item->set($viewers);
            $item->expiresAfter($window);
            $this->cache->save($item);
        }

        $count = \count($viewers);

        return $count >= (int) $widget->getSetting('min_count', 2) ? $count : 0;
    }
}
