<?php

declare(strict_types=1);

namespace App\Clients;

use App\Concurrency\ProcessWideLock;
use App\Contracts\Clients\InsightEmotionClientInterface;
use App\Observability\MetricsRegistry;
use App\Observability\RequestId;
use App\Resilience\CircuitBreaker;
use App\Security\ServiceIdentity;
use Grpc\ChannelCredentials;
use Illuminate\Support\Facades\Log;
use Insight\V1\ClassifyReviewEmotionRequest;
use Insight\V1\ClassifyReviewEmotionResponse;
use Insight\V1\InsightServiceClient;
use Insight\V1\ScoringOutcome;
use Throwable;

final class GrpcInsightEmotionClient implements InsightEmotionClientInterface {
    private const TIMEOUT_MICROSECONDS = 1_500_000;

    private const STATUS_OK = 0;

    private const STATUS_UNKNOWN = 2;

    private const CHANNEL_ARGUMENTS = [
        "force_new" => true,
    ];

    private const SETUP_LOCK = "framework/grpc-setup.lock";

    private readonly InsightServiceClient $stub;

    private readonly CircuitBreaker $breaker;

    public function __construct(
        private readonly MetricsRegistry $metrics,
        string $hostname,
        ?ChannelCredentials $credentials = null
    ) {
        $this->stub = (new ProcessWideLock(storage_path(self::SETUP_LOCK)))->hold(
            static function () use ($hostname, $credentials): InsightServiceClient {
                return new InsightServiceClient(
                    $hostname,
                    [
                        ...self::CHANNEL_ARGUMENTS,
                        "credentials" => $credentials ?? ServiceIdentity::channelCredentials(),
                    ]
                );
            }
        );

        $this->breaker = new CircuitBreaker("insight-service");
    }

    public function observeReviewEmotion(string $reviewText): ?ReviewEmotionScore {
        $trimmed = trim($reviewText);
        if ($trimmed === "") {
            return null;
        }

        if (! $this->breaker->allows()) {
            $this->metrics->recordGrpcClientShortCircuit(MetricsRegistry::INSIGHT_PEER);
            $this->metrics->recordReviewEmotionShadow("short_circuit", "none", "none");

            return null;
        }

        try {
            $request = new ClassifyReviewEmotionRequest;
            $request->setReviewText($trimmed);

            /** @var array{0: ?ClassifyReviewEmotionResponse, 1: \stdClass} $call */
            $call = $this->stub->ClassifyReviewEmotion(
                $request,
                RequestId::metadata(),
                ["timeout" => self::TIMEOUT_MICROSECONDS]
            )->wait();
            [$response, $status] = $call;

            $code = (int) ($status->code ?? self::STATUS_UNKNOWN);
            $details = (string) ($status->details ?? "");

            $this->metrics->recordGrpcClientCall(
                MetricsRegistry::INSIGHT_PEER,
                MetricsRegistry::INSIGHT_EMOTION_METHOD,
                $code
            );
        } catch (Throwable $ex) {
            $this->metrics->recordGrpcClientCall(
                MetricsRegistry::INSIGHT_PEER,
                MetricsRegistry::INSIGHT_EMOTION_METHOD,
                self::STATUS_UNKNOWN
            );
            $this->metrics->recordReviewEmotionShadow("error", "none", "none");
            $this->breaker->recordFailure();

            Log::warning(
                "insight-service ClassifyReviewEmotion shadow call threw",
                [
                    "breaker" => $this->breaker->name(),
                    "exception" => $ex::class,
                    "message" => $ex->getMessage(),
                    "request_id" => RequestId::current() ?? "-",
                ]
            );

            return null;
        }

        if ($code !== self::STATUS_OK || $response === null) {
            $this->breaker->recordFailure();
            $this->metrics->recordReviewEmotionShadow("error", "none", "none");

            Log::warning(
                "insight-service ClassifyReviewEmotion shadow call failed",
                [
                    "breaker" => $this->breaker->name(),
                    "grpc_code" => $code,
                    "grpc_details" => $details,
                    "request_id" => RequestId::current() ?? "-",
                ]
            );

            return null;
        }

        $this->breaker->recordSuccess();

        $parsed = self::scoreOf($response);
        if ($parsed === null) {
            $this->metrics->recordReviewEmotionShadow("unscored", "none", "none");

            return null;
        }

        $this->metrics->recordReviewEmotionShadow("scored", $parsed->topEmotion, $parsed->sentiment);

        Log::info(
            "insight-service ClassifyReviewEmotion shadow score",
            [
                "top_emotion" => $parsed->topEmotion,
                "sentiment" => $parsed->sentiment,
                "confidence" => $parsed->confidence,
                "model_id" => $parsed->modelId,
                "model_version" => $parsed->modelVersion,
                "request_id" => RequestId::current() ?? "-",
            ]
        );

        return $parsed;
    }

    private static function scoreOf(ClassifyReviewEmotionResponse $response): ?ReviewEmotionScore {
        if ($response->getOutcome() !== ScoringOutcome::SCORING_OUTCOME_SCORED) {
            return null;
        }

        $topEmotion = strtolower(trim($response->getTopEmotion()));
        if ($topEmotion === "") {
            return null;
        }

        $sentiment = strtolower(trim($response->getSentiment()));
        if ($sentiment === "") {
            $sentiment = "unknown";
        }

        $scores = [];
        foreach ($response->getScores() as $entry) {
            $emotion = strtolower(trim($entry->getEmotion()));
            if ($emotion !== "") {
                $scores[$emotion] = (float) $entry->getProbability();
            }
        }

        return new ReviewEmotionScore(
            $topEmotion,
            $sentiment,
            (float) $response->getConfidence(),
            $response->getModelId(),
            $response->getModelVersion(),
            $scores
        );
    }
}
