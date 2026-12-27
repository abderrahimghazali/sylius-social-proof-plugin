<?php

declare(strict_types=1);

namespace Abderrahim\SyliusSocialProofPlugin\Service;

use Abderrahim\SyliusSocialProofPlugin\Enum\WidgetType;
use Abderrahim\SyliusSocialProofPlugin\Repository\SocialProofWidgetRepositoryInterface;
use Doctrine\ORM\EntityManagerInterface;
use Sylius\Component\Channel\Context\ChannelContextInterface;
use Sylius\Component\Core\Model\OrderInterface;
use Sylius\Component\Core\OrderPaymentStates;
use Sylius\Component\Locale\Context\LocaleContextInterface;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;

final class RecentPurchaseProvider
{
    public function __construct(
        private readonly SocialProofWidgetRepositoryInterface $widgetRepository,
        private readonly EntityManagerInterface $entityManager,
        private readonly CacheInterface $cache,
        private readonly ChannelContextInterface $channelContext,
        private readonly LocaleContextInterface $localeContext,
    ) {
    }

    /**
     * Paid orders of the current channel only, with product names in the current locale.
     *
     * @return list<array{first_name: string, city: string, product_name: string, product_slug: string, locale: string, purchased_at: string}>
     */
    public function getRecentPurchases(?int $productId = null, int $limit = 5): array
    {
        $widget = $this->widgetRepository->findEnabledByType(WidgetType::RecentPurchases);
        $channelId = $this->channelContext->getChannel()->getId();

        if ($widget === null || $channelId === null) {
            return [];
        }

        $localeCode = $this->localeContext->getLocaleCode();
        $lookbackHours = max(1, (int) $widget->getSetting('lookback_hours', 24));
        $showCity = (bool) $widget->getSetting('show_city', true);
        $cacheKey = sprintf(
            'social_proof.recent_purchases.%d.%s.%s.%d.%d',
            $channelId,
            preg_replace('/[^A-Za-z0-9_]/', '', $localeCode),
            $productId ?? 'global',
            $lookbackHours,
            (int) $showCity,
        );

        return $this->cache->get($cacheKey, function (ItemInterface $item) use ($productId, $limit, $lookbackHours, $showCity, $channelId, $localeCode): array {
            $item->expiresAfter(300); // 5 minutes

            return $this->queryRecentPurchases($productId, $limit, $lookbackHours, $showCity, $channelId, $localeCode);
        });
    }

    /**
     * @return list<array{first_name: string, city: string, product_name: string, product_slug: string, locale: string, purchased_at: string}>
     */
    private function queryRecentPurchases(?int $productId, int $limit, int $lookbackHours, bool $showCity, int $channelId, string $localeCode): array
    {
        $conn = $this->entityManager->getConnection();

        $em = $this->entityManager;
        $qi = $conn->quoteIdentifier(...);
        $orderTable = $qi($em->getClassMetadata(\Sylius\Component\Core\Model\Order::class)->getTableName());
        $orderItemTable = $qi($em->getClassMetadata(\Sylius\Component\Core\Model\OrderItem::class)->getTableName());
        $variantTable = $qi($em->getClassMetadata(\Sylius\Component\Core\Model\ProductVariant::class)->getTableName());
        $productTable = $qi($em->getClassMetadata(\Sylius\Component\Core\Model\Product::class)->getTableName());
        $addressTable = $qi($em->getClassMetadata(\Sylius\Component\Core\Model\Address::class)->getTableName());
        $productTransTable = $qi($em->getClassMetadata(\Sylius\Component\Core\Model\ProductTranslation::class)->getTableName());

        $productFilter = '';
        $params = [
            'since' => (new \DateTime(sprintf('-%d hours', $lookbackHours)))->format('Y-m-d H:i:s'),
            'limit' => $limit,
            'channelId' => $channelId,
            'locale' => $localeCode,
            'cancelled' => OrderInterface::STATE_CANCELLED,
            'paid' => OrderPaymentStates::STATE_PAID,
            'enabled' => true,
        ];
        $types = [
            'limit' => \Doctrine\DBAL\ParameterType::INTEGER,
            'channelId' => \Doctrine\DBAL\ParameterType::INTEGER,
            'enabled' => \Doctrine\DBAL\ParameterType::BOOLEAN,
        ];

        if ($productId !== null) {
            $productFilter = 'AND pv.product_id = :productId';
            $params['productId'] = $productId;
            $types['productId'] = \Doctrine\DBAL\ParameterType::INTEGER;
        }

        $sql = <<<SQL
            SELECT
                a.first_name,
                a.city,
                pt.name AS product_name,
                pt.slug AS product_slug,
                o.checkout_completed_at AS purchased_at
            FROM {$orderItemTable} oi
            INNER JOIN {$orderTable} o ON o.id = oi.order_id
            INNER JOIN {$variantTable} pv ON pv.id = oi.variant_id
            INNER JOIN {$productTable} p ON p.id = pv.product_id
            INNER JOIN {$productTransTable} pt ON pt.translatable_id = p.id AND pt.locale = :locale
            LEFT JOIN {$addressTable} a ON a.id = o.billing_address_id
            WHERE o.state != :cancelled
              AND o.payment_state = :paid
              AND o.channel_id = :channelId
              AND o.checkout_completed_at >= :since
              AND p.enabled = :enabled
              {$productFilter}
            ORDER BY o.checkout_completed_at DESC
            LIMIT :limit
        SQL;

        $results = $conn->executeQuery($sql, $params, $types)->fetchAllAssociative();

        return array_map(function (array $row) use ($showCity, $localeCode): array {
            // Anonymize: show only first name initial + "." (e.g., "Jean" -> "J.")
            $firstName = $row['first_name'] ?? '';
            $displayName = $firstName !== '' ? mb_substr($firstName, 0, 1) . '.' : 'Someone';

            return [
                'first_name' => $displayName,
                'city' => $showCity ? ($row['city'] ?? '') : '',
                'product_name' => $row['product_name'] ?? '',
                'product_slug' => $row['product_slug'] ?? '',
                'locale' => $localeCode,
                // ISO 8601 with offset, so browsers in any timezone compute the same age
                'purchased_at' => (new \DateTimeImmutable((string) $row['purchased_at']))->format(\DATE_ATOM),
            ];
        }, $results);
    }
}
