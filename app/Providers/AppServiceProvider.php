<?php

declare(strict_types=1);

namespace App\Providers;

use App\Clients\GrpcInsightEmotionClient;
use App\Clients\GrpcOrderClient;
use App\Clients\NullInsightEmotionClient;
use App\Console\OctaneServerExitWait;
use App\Contracts\Clients\InsightEmotionClientInterface;
use App\Contracts\Clients\OrderClientInterface;
use App\Contracts\Observability\MetricStoreInterface;
use App\Contracts\Repositories\DriverRatingRepositoryInterface;
use App\Contracts\Repositories\ProductReviewRepositoryInterface;
use App\Contracts\Repositories\ReviewEvidenceRepositoryInterface;
use App\Observability\FileMetricStore;
use App\Observability\MetricsRegistry;
use App\Repositories\EloquentDriverRatingRepository;
use App\Repositories\EloquentProductReviewRepository;
use App\Repositories\EloquentReviewEvidenceRepository;
use App\Security\TokenVerifier;
use GuzzleHttp\Client;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\ServiceProvider;
use RuntimeException;

class AppServiceProvider extends ServiceProvider {
    public function register(): void {
        $this->app->bind(ProductReviewRepositoryInterface::class, EloquentProductReviewRepository::class);
        $this->app->bind(DriverRatingRepositoryInterface::class, EloquentDriverRatingRepository::class);
        $this->app->bind(ReviewEvidenceRepositoryInterface::class, EloquentReviewEvidenceRepository::class);

        $this->app->singleton(OrderClientInterface::class, static function (Application $app): OrderClientInterface {
            return new GrpcOrderClient(
                $app->make(MetricsRegistry::class),
                self::configured("services.order_service.grpc_url", "ORDER_SERVICE_GRPC_URL")
            );
        });

        $this->app->singleton(
            InsightEmotionClientInterface::class,
            static function (Application $app): InsightEmotionClientInterface {
                $url = config("services.insight_service.grpc_url");
                if (! is_string($url) || trim($url) === "") {
                    return new NullInsightEmotionClient;
                }

                return new GrpcInsightEmotionClient(
                    $app->make(MetricsRegistry::class),
                    trim($url)
                );
            }
        );

        $this->app->singleton(MetricStoreInterface::class, static function (): MetricStoreInterface {
            return new FileMetricStore((string) config("metrics.store_file"));
        });

        $this->app->singleton(MetricsRegistry::class, static function (Application $app): MetricsRegistry {
            return new MetricsRegistry(
                (string) config("app.version"),
                $app->make(MetricStoreInterface::class)
            );
        });

        $this->app->singleton(TokenVerifier::class, static function (): TokenVerifier {
            return new TokenVerifier(
                self::required("JWT_ISSUER"),
                self::required("JWT_AUDIENCE"),
                self::required("IDENTITY_JWKS_URL"),
                new Client(["connect_timeout" => 2.0, "timeout" => 3.0])
            );
        });
    }

    private static function required(string $name): string {
        $value = env($name);
        if (! is_string($value) || $value === "") {
            throw new RuntimeException("{$name} is required and has no default.");
        }

        return $value;
    }

    private static function configured(string $key, string $name): string {
        $value = config($key);
        if (! is_string($value) || $value === "") {
            throw new RuntimeException("{$name} is required and has no default.");
        }

        return $value;
    }

    public function boot(): void {
        if ($this->app->runningInConsole() && OctaneServerExitWait::shouldInstall($_SERVER["argv"] ?? [])) {
            OctaneServerExitWait::install();
        }
    }
}
