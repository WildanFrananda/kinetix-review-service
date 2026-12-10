<?php

declare(strict_types=1);

namespace App\Clients;

final readonly class ReviewEmotionScore {
    /**
     * @param  array<string, float>  $scores
     */
    public function __construct(
        public string $topEmotion,
        public string $sentiment,
        public float $confidence,
        public string $modelId,
        public string $modelVersion,
        public array $scores = []
    ) {}
}
