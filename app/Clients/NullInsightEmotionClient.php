<?php

declare(strict_types=1);

namespace App\Clients;

use App\Contracts\Clients\InsightEmotionClientInterface;

final class NullInsightEmotionClient implements InsightEmotionClientInterface {
    public function observeReviewEmotion(string $reviewText): ?ReviewEmotionScore {
        return null;
    }
}
