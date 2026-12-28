<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Middleware\AuthenticateIdentityToken;
use App\Services\OrderReviewStatusService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class OrderReviewController extends Controller {
    public function __construct(
        private readonly OrderReviewStatusService $service
    ) {}

    public function mine(Request $request, string $orderId): JsonResponse {
        $caller = AuthenticateIdentityToken::caller($request);

        Validator::make(
            ["order_id" => $orderId],
            ["order_id" => ["required", "string", "uuid"]]
        )->validate();

        return response()->json($this->service->getMyOrderReviews($caller, $orderId));
    }
}
