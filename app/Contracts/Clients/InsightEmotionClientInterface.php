<?php

declare(strict_types=1);

namespace App\Contracts\Clients;

use App\Clients\ReviewEmotionScore;

interface InsightEmotionClientInterface {
    public function observeReviewEmotion(string $reviewText): ?ReviewEmotionScore;
}
