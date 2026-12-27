<?php

declare(strict_types=1);

namespace Abderrahim\SyliusSocialProofPlugin\Controller\Shop;

use Abderrahim\SyliusSocialProofPlugin\Service\RecentPurchaseProvider;
use Sylius\Component\Channel\Context\ChannelContextInterface;
use Sylius\Component\Core\Model\ChannelInterface;
use Sylius\Component\Core\Model\ProductInterface;
use Sylius\Component\Core\Repository\ProductRepositoryInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Attribute\Cache;
use Symfony\Component\RateLimiter\RateLimiterFactory;

final class RecentPurchaseController
{
    /** @param ProductRepositoryInterface<ProductInterface> $productRepository */
    public function __construct(
        private readonly RecentPurchaseProvider $recentPurchaseProvider,
        private readonly RateLimiterFactory $socialProofApiLimiter,
        private readonly ProductRepositoryInterface $productRepository,
        private readonly ChannelContextInterface $channelContext,
    ) {
    }

    #[Cache(maxage: 30, public: true)]
    public function __invoke(Request $request): JsonResponse
    {
        $limiter = $this->socialProofApiLimiter->create('recent_purchases_' . $request->getClientIp());
        if (!$limiter->consume()->isAccepted()) {
            return new JsonResponse(['error' => 'Too many requests'], 429);
        }

        $productId = $request->query->getInt('productId', 0);

        // Only products visible in this shop can be asked about
        if ($productId > 0 && !$this->isVisibleProduct($productId)) {
            return new JsonResponse([]);
        }

        $purchases = $this->recentPurchaseProvider->getRecentPurchases(
            $productId > 0 ? $productId : null,
        );

        return new JsonResponse($purchases);
    }

    private function isVisibleProduct(int $productId): bool
    {
        $product = $this->productRepository->find($productId);
        $channel = $this->channelContext->getChannel();

        return $product instanceof ProductInterface
            && $product->isEnabled()
            && $channel instanceof ChannelInterface
            && $product->hasChannel($channel);
    }
}
