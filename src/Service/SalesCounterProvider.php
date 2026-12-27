<?php

declare(strict_types=1);

namespace Abderrahim\SyliusSocialProofPlugin\Service;

use Abderrahim\SyliusSocialProofPlugin\Enum\WidgetType;
use Abderrahim\SyliusSocialProofPlugin\Repository\SocialProofWidgetRepositoryInterface;
use Doctrine\ORM\EntityManagerInterface;
use Sylius\Component\Channel\Context\ChannelContextInterface;
use Sylius\Component\Core\Model\OrderInterface;
use Sylius\Component\Core\OrderPaymentStates;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;

final class SalesCounterProvider
{
    public function __construct(
        private readonly SocialProofWidgetRepositoryInterface $widgetRepository,
        private readonly EntityManagerInterface $entityManager,
        private readonly CacheInterface $cache,
        private readonly ChannelContextInterface $channelContext,
    ) {
    }

    public function getSoldCount(int $productId): ?int
    {
        $widget = $this->widgetRepository->findEnabledByType(WidgetType::SalesCounter);

        $channelId = $this->channelContext->getChannel()->getId();

        if ($widget === null || $channelId === null) {
            return null;
        }

        $lookbackHours = max(1, (int) $widget->getSetting('lookback_hours', 24));
        $minThreshold = (int) $widget->getSetting('min_threshold', 5);

        $cacheKey = sprintf('social_proof.sales_counter.%d.%d.%d', $channelId, $productId, $lookbackHours);

        $count = $this->cache->get($cacheKey, function (ItemInterface $item) use ($productId, $lookbackHours, $channelId): int {
            $item->expiresAfter(600); // 10 minutes

            return $this->querySoldCount($productId, $lookbackHours, $channelId);
        });

        return $count >= $minThreshold ? $count : null;
    }

    /**
     * Units sold in paid orders of the given channel.
     */
    private function querySoldCount(int $productId, int $lookbackHours, int $channelId): int
    {
        $conn = $this->entityManager->getConnection();

        $em = $this->entityManager;
        $qi = $conn->quoteIdentifier(...);
        $orderTable = $qi($em->getClassMetadata(\Sylius\Component\Core\Model\Order::class)->getTableName());
        $orderItemTable = $qi($em->getClassMetadata(\Sylius\Component\Core\Model\OrderItem::class)->getTableName());
        $variantTable = $qi($em->getClassMetadata(\Sylius\Component\Core\Model\ProductVariant::class)->getTableName());

        $sql = <<<SQL
            SELECT COALESCE(SUM(oi.quantity), 0) AS total_sold
            FROM {$orderItemTable} oi
            INNER JOIN {$orderTable} o ON o.id = oi.order_id
            INNER JOIN {$variantTable} pv ON pv.id = oi.variant_id
            WHERE pv.product_id = :productId
              AND o.state != :cancelled
              AND o.payment_state = :paid
              AND o.channel_id = :channelId
              AND o.checkout_completed_at >= :since
        SQL;

        $result = $conn->executeQuery($sql, [
            'productId' => $productId,
            'channelId' => $channelId,
            'cancelled' => OrderInterface::STATE_CANCELLED,
            'paid' => OrderPaymentStates::STATE_PAID,
            'since' => (new \DateTime(sprintf('-%d hours', $lookbackHours)))->format('Y-m-d H:i:s'),
        ], [
            'productId' => \Doctrine\DBAL\ParameterType::INTEGER,
            'channelId' => \Doctrine\DBAL\ParameterType::INTEGER,
        ])->fetchOne();

        return (int) $result;
    }
}
