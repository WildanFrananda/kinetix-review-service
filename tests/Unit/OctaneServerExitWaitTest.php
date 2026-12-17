<?php

declare(strict_types=1);

use App\Console\OctaneServerExitWait;

it("installs itself only for the command that serves", function () {
    expect(OctaneServerExitWait::shouldInstall([
        "artisan",
        "octane:start",
        "--server=frankenphp",
        "--workers=4",
        "--max-requests=2000",
    ]))->toBeTrue();
});

it("leaves every other artisan command to exit the way it always did", function (array $argv) {
    expect(OctaneServerExitWait::shouldInstall($argv))->toBeFalse();
})->with([
    "migrate" => [["artisan", "migrate", "--force"]],
    "a queue worker" => [["artisan", "queue:work"]],
    "no arguments at all" => [[]],
    "a near miss" => [["artisan", "octane:status"]],
]);
