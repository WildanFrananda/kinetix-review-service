<?php

declare(strict_types=1);

namespace Insight\V1;

class InsightServiceClient extends \Grpc\BaseStub {
    /**
     * @param string $hostname
     * @param array<string, mixed> $opts
     * @param \Grpc\Channel|null $channel
     */
    public function __construct($hostname, $opts, $channel = null) {
        parent::__construct($hostname, $opts, $channel);
    }

    /**
     * @param array<string, mixed> $metadata
     * @param array<string, mixed> $options
     */
    public function ClassifyReviewEmotion(
        ClassifyReviewEmotionRequest $argument,
        $metadata = [],
        $options = []
    ): \Grpc\UnaryCall {
        return $this->_simpleRequest(
            "/insight.v1.InsightService/ClassifyReviewEmotion",
            $argument,
            [ClassifyReviewEmotionResponse::class, "decode"],
            $metadata,
            $options
        );
    }
}
