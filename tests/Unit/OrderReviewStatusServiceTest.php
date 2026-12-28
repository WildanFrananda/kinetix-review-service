<?php

declare(strict_types=1);

use App\Contracts\Repositories\DriverRatingRepositoryInterface;
use App\Contracts\Repositories\ProductReviewRepositoryInterface;
use App\Models\DriverRating;
use App\Models\ProductReview;
use App\Security\AccessClaims;
use App\Services\OrderReviewStatusService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

it("normalizes order id and returns caller's reviews and driver rating", function () {
    $review = new ProductReview(["product_id" => "SKU-1", "rating" => 5, "comment" => "Great"]);
    $driverRating = new DriverRating(["driver_principal_id" => "drv-1", "rating" => 4, "comment" => "Fast"]);

    $productRepo = new class($review) implements ProductReviewRepositoryInterface {
        /** @var ?array{0: string, 1: string} */
        public ?array $recorded = null;

        public function __construct(private readonly ProductReview $review) {}

        public function create(array $data): ProductReview {
            throw new BadMethodCallException;
        }

        public function getPaginatedByProductId(string $productId, int $page, int $perPage = 15): LengthAwarePaginator {
            throw new BadMethodCallException;
        }

        public function getAverageRatingByProductId(string $productId): float {
            return 0.0;
        }

        public function getTotalCountByProductId(string $productId): int {
            return 0;
        }

        public function getPaginatedByMerchantId(string $merchantPrincipalId, int $page, int $perPage = 15): LengthAwarePaginator {
            throw new BadMethodCallException;
        }

        public function getAverageRatingByMerchantId(string $merchantPrincipalId): float {
            return 0.0;
        }

        public function getTotalCountByMerchantId(string $merchantPrincipalId): int {
            return 0;
        }

        public function getByOrderAndCustomer(string $orderId, string $customerPrincipalId): array {
            $this->recorded = [$orderId, $customerPrincipalId];

            return [$this->review];
        }
    };

    $driverRepo = new class($driverRating) implements DriverRatingRepositoryInterface {
        /** @var ?array{0: string, 1: string} */
        public ?array $recorded = null;

        public function __construct(private readonly DriverRating $rating) {}

        public function create(array $data): DriverRating {
            throw new BadMethodCallException;
        }

        public function getPaginatedByDriverId(string $driverPrincipalId, int $page, int $perPage = 15): LengthAwarePaginator {
            throw new BadMethodCallException;
        }

        public function getAverageRatingByDriverId(string $driverPrincipalId): float {
            return 0.0;
        }

        public function getTotalCountByDriverId(string $driverPrincipalId): int {
            return 0;
        }

        public function findByOrderAndCustomer(string $orderId, string $customerPrincipalId): ?DriverRating {
            $this->recorded = [$orderId, $customerPrincipalId];

            return $this->rating;
        }
    };

    $service = new OrderReviewStatusService($productRepo, $driverRepo);
    $caller = AccessClaims::fromPayload([
        "sub" => "11111111-2222-3333-4444-555555555555",
        "email" => "buyer@kinetix.test",
        "role" => "customer",
    ]);

    $result = $service->getMyOrderReviews($caller, "5F2B8C1E-4A7D-4E93-B6C0-1D8E2F3A4B01");

    expect($result["order_id"])->toBe("5f2b8c1e-4a7d-4e93-b6c0-1d8e2f3a4b01");
    expect($result["product_reviews"])->toBe([$review]);
    expect($result["driver_rating"])->toBe($driverRating);
    expect($productRepo->recorded)->toBe(["5f2b8c1e-4a7d-4e93-b6c0-1d8e2f3a4b01", "11111111-2222-3333-4444-555555555555"]);
    expect($driverRepo->recorded)->toBe(["5f2b8c1e-4a7d-4e93-b6c0-1d8e2f3a4b01", "11111111-2222-3333-4444-555555555555"]);
});
