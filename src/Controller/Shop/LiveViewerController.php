<?php

declare(strict_types=1);

namespace Abderrahim\SyliusSocialProofPlugin\Controller\Shop;

use Abderrahim\SyliusSocialProofPlugin\Service\LiveViewerCounter;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\RateLimiter\RateLimiterFactory;

final class LiveViewerController
{
    public function __construct(
        private readonly LiveViewerCounter $liveViewerCounter,
        private readonly RateLimiterFactory $socialProofApiLimiter,
    ) {
    }

    public function __invoke(int $productId, Request $request): JsonResponse
    {
        $limiter = $this->socialProofApiLimiter->create('live_viewers_' . $request->getClientIp());
        if (!$limiter->consume()->isAccepted()) {
            return new JsonResponse(['error' => 'Too many requests'], 429);
        }

        // No cookie or session: a visitor is told apart by a short-lived hash of address and browser
        $visitorId = hash('sha256', $request->getClientIp() . '|' . $request->headers->get('User-Agent', ''));

        return new JsonResponse([
            'count' => $this->liveViewerCounter->getCount($productId, $visitorId),
        ]);
    }
}
