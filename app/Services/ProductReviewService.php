<?php

declare(strict_types=1);

namespace App\Services;

use App\Contracts\Clients\InsightEmotionClientInterface;
use App\Contracts\Clients\OrderClientInterface;
use App\Contracts\Repositories\ProductReviewRepositoryInterface;
use App\Models\ProductReview;
use App\Security\AccessClaims;
use InvalidArgumentException;
use Throwable;

class ProductReviewService {
    public function __construct(
        private readonly ProductReviewRepositoryInterface $repository,
        private readonly OrderClientInterface $orderClient,
        private readonly ?InsightEmotionClientInterface $insightEmotionClient = null
    ) {}

    public function createReview(AccessClaims $caller, array $data): ProductReview {
        $orderId = strtolower($data["order_id"]);
        $order = $this->orderClient->getOrderDetails($orderId);
        if ($order === null) {
            throw new InvalidArgumentException("Order not found.");
        }

        if ($order->customerPrincipalId !== $caller->principalId) {
            throw new InvalidArgumentException("Order does not belong to this customer.");
        }

        if ($order->merchantPrincipalId === $caller->principalId) {
            throw new InvalidArgumentException("A merchant cannot review its own product.");
        }

        if (! $order->delivered) {
            throw new InvalidArgumentException("Reviews are only allowed for DELIVERED or COMPLETED orders.");
        }

        if (! $order->contains($data["product_id"])) {
            throw new InvalidArgumentException("Product was not purchased in this order.");
        }

        $review = $this->repository->create([
            "order_id" => $orderId,
            "customer_principal_id" => $caller->principalId,
            "product_id" => $data["product_id"],
            "merchant_principal_id" => $order->merchantPrincipalId !== "" ? $order->merchantPrincipalId : null,
            "rating" => $data["rating"],
            "comment" => $data["comment"] ?? null,
        ]);

        if ($this->insightEmotionClient !== null && is_string($review->comment) && trim($review->comment) !== "") {
            try {
                $this->insightEmotionClient->observeReviewEmotion($review->comment);
            } catch (Throwable) {
            }
        }

        return $review;
    }

    public function getProductReviewSummary(string $productId, int $page): array {
        $reviews = $this->repository->getPaginatedByProductId($productId, $page);
        $avgRating = $this->repository->getAverageRatingByProductId($productId);
        $totalCount = $this->repository->getTotalCountByProductId($productId);

        return [
            "product_id" => $productId,
            "average_rating" => $avgRating,
            "total_reviews" => $totalCount,
            "data" => $reviews->items(),
            "current_page" => $reviews->currentPage(),
            "last_page" => $reviews->lastPage(),
        ];
    }

    public function getMerchantReviewSummary(string $merchantPrincipalId, int $page): array {
        $reviews = $this->repository->getPaginatedByMerchantId($merchantPrincipalId, $page);
        $avgRating = $this->repository->getAverageRatingByMerchantId($merchantPrincipalId);
        $totalCount = $this->repository->getTotalCountByMerchantId($merchantPrincipalId);

        return [
            "merchant_principal_id" => $merchantPrincipalId,
            "average_rating" => $avgRating,
            "total_reviews" => $totalCount,
            "data" => $reviews->items(),
            "current_page" => $reviews->currentPage(),
            "last_page" => $reviews->lastPage(),
        ];
    }
}
