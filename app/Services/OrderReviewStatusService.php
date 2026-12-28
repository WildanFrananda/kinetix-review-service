<?php

declare(strict_types=1);

namespace App\Services;

use App\Contracts\Repositories\DriverRatingRepositoryInterface;
use App\Contracts\Repositories\ProductReviewRepositoryInterface;
use App\Security\AccessClaims;

class OrderReviewStatusService {
    public function __construct(
        private readonly ProductReviewRepositoryInterface $productReviews,
        private readonly DriverRatingRepositoryInterface $driverRatings
    ) {}

    public function getMyOrderReviews(AccessClaims $caller, string $orderId): array {
        $canonicalOrderId = strtolower($orderId);

        return [
            "order_id" => $canonicalOrderId,
            "product_reviews" => $this->productReviews->getByOrderAndCustomer($canonicalOrderId, $caller->principalId),
            "driver_rating" => $this->driverRatings->findByOrderAndCustomer($canonicalOrderId, $caller->principalId),
        ];
    }
}
