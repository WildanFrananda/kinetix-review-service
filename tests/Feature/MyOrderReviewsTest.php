<?php

declare(strict_types=1);

use App\Clients\OrderDetails;
use App\Contracts\Clients\OrderClientInterface;
use App\Security\TokenVerifier;
use Illuminate\Support\Facades\DB;
use Tests\FakeOrderClient;
use Tests\IdentityTokens;

beforeEach(function () {
    $this->fakeOrderClient = new FakeOrderClient;
    $this->app->instance(OrderClientInterface::class, $this->fakeOrderClient);
    $this->app->instance(TokenVerifier::class, IdentityTokens::verifier());
});

it("refuses unauthenticated access to my order reviews", function () {
    $response = $this->getJson("/api/v1/reviews/orders/5f2b8c1e-4a7d-4e93-b6c0-1d8e2f3a4b01/mine");

    $response->assertStatus(401)->assertJson(["error" => "UNAUTHORIZED"]);
});

it("refuses a non-UUID order id with 422", function () {
    $response = $this->withHeaders(IdentityTokens::bearer())
        ->getJson("/api/v1/reviews/orders/not-a-uuid/mine");

    $response->assertStatus(422)
        ->assertJson(["error" => "VALIDATION_FAILED"])
        ->assertJsonStructure(["errors" => ["order_id"]]);
});

it("returns empty product reviews and null driver rating when caller has submitted none", function () {
    $orderId = "5f2b8c1e-4a7d-4e93-b6c0-1d8e2f3a4b01";

    $response = $this->withHeaders(IdentityTokens::bearer())
        ->getJson("/api/v1/reviews/orders/{$orderId}/mine");

    $response->assertStatus(200)->assertExactJson([
        "order_id" => $orderId,
        "product_reviews" => [],
        "driver_rating" => null,
    ]);
});

it("returns only the caller's product reviews and driver rating for the order", function () {
    $orderId = "5f2b8c1e-4a7d-4e93-b6c0-1d8e2f3a4b01";
    $buyerPrincipal = "11111111-2222-3333-4444-555555555555";
    $otherPrincipal = "22222222-0000-0000-0000-000000000000";

    $this->fakeOrderClient->addOrder(
        new OrderDetails(
            $orderId,
            $buyerPrincipal,
            "3c9a77b1-58de-4a01-8f2e-6d4b19c0a8f3",
            "b7e2c05f-9a34-4c88-b1d6-0e7a3f52d914",
            true,
            ["SKU-A", "SKU-B"]
        )
    );

    $this->withHeaders(IdentityTokens::bearer())->postJson(
        "/api/v1/reviews/products",
        [
            "order_id" => $orderId,
            "product_id" => "SKU-A",
            "rating" => 5,
            "comment" => "Great quality",
        ]
    )->assertStatus(201);

    $this->withHeaders(IdentityTokens::bearer())->postJson(
        "/api/v1/reviews/drivers",
        [
            "order_id" => $orderId,
            "rating" => 4,
            "comment" => "Fast delivery",
        ]
    )->assertStatus(201);

    DB::table("product_reviews")->insert([
        "id" => "6a1f0c2e-8b3d-4e5f-9a7b-1c2d3e4f5a6b",
        "order_id" => $orderId,
        "customer_principal_id" => $otherPrincipal,
        "product_id" => "SKU-B",
        "merchant_principal_id" => "3c9a77b1-58de-4a01-8f2e-6d4b19c0a8f3",
        "rating" => 1,
        "comment" => "Other buyer review",
        "created_at" => now(),
        "updated_at" => now(),
    ]);

    $upper = strtoupper($orderId);
    $response = $this->withHeaders(IdentityTokens::bearer())
        ->getJson("/api/v1/reviews/orders/{$upper}/mine");

    $response->assertStatus(200)
        ->assertJson([
            "order_id" => $orderId,
        ])
        ->assertJsonCount(1, "product_reviews")
        ->assertJsonPath("product_reviews.0.product_id", "SKU-A")
        ->assertJsonPath("product_reviews.0.rating", 5)
        ->assertJsonPath("product_reviews.0.comment", "Great quality")
        ->assertJsonMissingPath("product_reviews.0.customer_principal_id")
        ->assertJsonMissingPath("product_reviews.0.order_id")
        ->assertJsonPath("driver_rating.rating", 4)
        ->assertJsonPath("driver_rating.comment", "Fast delivery")
        ->assertJsonMissingPath("driver_rating.customer_principal_id")
        ->assertJsonMissingPath("driver_rating.order_id");
});
