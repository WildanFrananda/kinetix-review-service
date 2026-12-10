<?php

declare(strict_types=1);

use App\Clients\GrpcInsightEmotionClient;
use App\Clients\NullInsightEmotionClient;
use App\Clients\ReviewEmotionScore;
use App\Contracts\Clients\InsightEmotionClientInterface;
use App\Observability\InMemoryMetricStore;
use App\Observability\MetricsRegistry;
use Grpc\ChannelCredentials;
use Illuminate\Support\Facades\Log;
use Insight\V1\ClassifyReviewEmotionResponse;
use Insight\V1\EmotionScore;
use Insight\V1\ScoringOutcome;
use Insight\V1\UnscoredReason;

$scoreOf = function (ClassifyReviewEmotionResponse $response): ?ReviewEmotionScore {
    $method = new ReflectionMethod(GrpcInsightEmotionClient::class, "scoreOf");

    return $method->invoke(null, $response);
};

it("binds NullInsightEmotionClient when INSIGHT_SERVICE_GRPC_URL is unset", function () {
    config()->set("services.insight_service.grpc_url", null);
    app()->forgetInstance(InsightEmotionClientInterface::class);

    $resolved = app(InsightEmotionClientInterface::class);

    expect($resolved)->toBeInstanceOf(NullInsightEmotionClient::class);
    expect($resolved->observeReviewEmotion("Barang bagus banget"))->toBeNull();
});

it("decodes a SCORED ClassifyReviewEmotionResponse into a ReviewEmotionScore", function () use ($scoreOf) {
    $happy = new EmotionScore;
    $happy->setEmotion("happy");
    $happy->setProbability(0.82);

    $love = new EmotionScore;
    $love->setEmotion("love");
    $love->setProbability(0.18);

    $response = new ClassifyReviewEmotionResponse;
    $response->setOutcome(ScoringOutcome::SCORING_OUTCOME_SCORED);
    $response->setUnscoredReason(UnscoredReason::UNSCORED_REASON_UNSPECIFIED);
    $response->setModelId("indonesian-review-emotion-glmnet");
    $response->setModelVersion("1.0.0");
    $response->setTopEmotion("happy");
    $response->setSentiment("positive");
    $response->setConfidence(0.82);
    $response->setScores([$happy, $love]);

    $parsed = $scoreOf($response);

    expect($parsed)->toBeInstanceOf(ReviewEmotionScore::class);
    expect($parsed->topEmotion)->toBe("happy");
    expect($parsed->sentiment)->toBe("positive");
    expect($parsed->confidence)->toBe(0.82);
    expect($parsed->modelId)->toBe("indonesian-review-emotion-glmnet");
    expect($parsed->modelVersion)->toBe("1.0.0");
    expect($parsed->scores)->toBe(["happy" => 0.82, "love" => 0.18]);
});

it("returns null for an UNSCORED ClassifyReviewEmotionResponse", function () use ($scoreOf) {
    $response = new ClassifyReviewEmotionResponse;
    $response->setOutcome(ScoringOutcome::SCORING_OUTCOME_UNSCORED);
    $response->setUnscoredReason(UnscoredReason::UNSCORED_REASON_MODEL_UNAVAILABLE);

    expect($scoreOf($response))->toBeNull();
});

it("records low-cardinality shadow emotion counters in MetricsRegistry", function () {
    $registry = new MetricsRegistry("1.2.3", new InMemoryMetricStore);
    $registry->recordReviewEmotionShadow("scored", "anger", "negative");
    $registry->recordReviewEmotionShadow("untrusted_label", "invalid_emotion", "weird");

    $body = $registry->render();

    expect($body)->toContain('kinetix_review_emotion_shadow_scores_total{outcome="scored",top_emotion="anger",sentiment="negative"} 1');
    expect($body)->toContain('kinetix_review_emotion_shadow_scores_total{outcome="error",top_emotion="none",sentiment="unknown"} 1');
    expect($body)->not->toContain("untrusted_label");
    expect($body)->not->toContain("invalid_emotion");
});

it("never throws when insight-service is unreachable on the wire", function () {
    Log::shouldReceive("warning")
        ->once()
        ->withArgs(function (string $message, array $context): bool {
            return $message === "insight-service ClassifyReviewEmotion shadow call failed"
                && $context["grpc_code"] === \Grpc\STATUS_UNAVAILABLE;
        });

    $client = new GrpcInsightEmotionClient(
        app(MetricsRegistry::class),
        "127.0.0.1:1",
        ChannelCredentials::createSsl()
    );

    expect($client->observeReviewEmotion("Barang bagus banget"))->toBeNull();
})->skip(fn (): bool => ! extension_loaded("grpc"), "ext-grpc is not loaded on this machine");
