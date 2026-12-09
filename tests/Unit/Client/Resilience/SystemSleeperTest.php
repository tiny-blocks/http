<?php

declare(strict_types=1);

namespace Test\TinyBlocks\Http\Unit\Client\Resilience;

use Nyholm\Psr7\Factory\Psr17Factory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Test\TinyBlocks\Http\Unit\ScriptedClient;
use TinyBlocks\Http\Client\Resilience\FixedDelay;
use TinyBlocks\Http\Client\Resilience\RetryAfter;
use TinyBlocks\Http\Client\Resilience\RetryingClient;
use TinyBlocks\Http\Client\Resilience\SystemSleeper;

final class SystemSleeperTest extends TestCase
{
    public function testSendRequestWhenNoSleeperGivenThenTheRetrySucceeds(): void
    {
        /** @Given a network */
        $network = new ScriptedClient();

        /** @And it is unavailable once */
        $network->answers(new Psr17Factory()->createResponse(503), new Psr17Factory()->createResponse());

        /** @And a client keeping the default sleeper, with a delay of zero */
        $client = RetryingClient::create()
            ->withClient(client: $network)
            ->withBackoff(backoff: FixedDelay::ofMicroseconds(microseconds: 0))
            ->withMaxAttempts(maxAttempts: 2)
            ->build();

        /** @When a request is sent */
        $response = $client->sendRequest(new Psr17Factory()->createRequest('GET', 'https://api.example.com/records'));

        /** @Then the retry succeeded */
        self::assertSame(200, $response->getStatusCode());
    }

    #[DataProvider('delays')]
    public function testSleepWhenDelayGivenThenPausesWholeSecondsAndTheRemainder(
        int $microseconds,
        array $expectedPauses
    ): void {
        /** @Given a record of the pauses */
        $pauses = [];

        /** @And a system sleeper pausing into that record */
        $sleeper = SystemSleeper::using(
            pauseSeconds: static function (int $seconds) use (&$pauses): void {
                $pauses[] = ['seconds' => $seconds];
            },
            pauseMicroseconds: static function (int $microseconds) use (&$pauses): void {
                $pauses[] = ['microseconds' => $microseconds];
            }
        );

        /** @When sleeping the delay */
        $sleeper->sleep(microseconds: $microseconds);

        /** @Then the delay was paused as whole seconds and a sub-second remainder */
        self::assertSame($expectedPauses, $pauses);
    }

    public function testSendRequestWhenTheLongestRetryAfterIsAnnouncedThenWaitsItInFull(): void
    {
        /** @Given a record of the seconds paused */
        $seconds = [];

        /** @And a network */
        $network = new ScriptedClient();

        /** @And a client honoring Retry-After up to the largest integer, pausing through a system sleeper */
        $client = RetryingClient::create()
            ->withClient(client: $network)
            ->withSleeper(sleeper: SystemSleeper::using(
                pauseSeconds: static function (int $pause) use (&$seconds): void {
                    $seconds[] = $pause;
                },
                pauseMicroseconds: static function (int $pause): void {
                }
            ))
            ->withRetryAfter(retryAfter: RetryAfter::upTo(seconds: PHP_INT_MAX))
            ->withMaxAttempts(maxAttempts: 2)
            ->build();

        /** @And a network unavailable once for more seconds than an integer holds */
        $network->answers(
            new Psr17Factory()->createResponse(503)->withHeader('Retry-After', '99999999999999999999999'),
            new Psr17Factory()->createResponse()
        );

        /** @When a request is sent */
        $client->sendRequest(new Psr17Factory()->createRequest('GET', 'https://api.example.com/records.csv'));

        /** @Then every second of the longest wait was paused, in chunks sleep() accepts */
        self::assertSame([...array_fill(0, 4294, 2147483647), 2077256636], $seconds);
    }

    public function testSleepWhenCreatedAndADelayUnderASecondGivenThenPausesAtLeastThatLong(): void
    {
        /** @Given a system sleeper pausing through sleep() and usleep() */
        $sleeper = SystemSleeper::create();

        /** @And the moment before sleeping */
        $start = hrtime(true);

        /** @When sleeping one hundred milliseconds */
        $sleeper->sleep(microseconds: 100000);

        /** @Then at least ninety milliseconds went by */
        self::assertGreaterThanOrEqual(90000000, (hrtime(true) - $start));
    }

    public function testSleepWhenCreatedAndADelayJustOverASecondGivenThenPausesAtLeastASecond(): void
    {
        /** @Given a system sleeper pausing through sleep() and usleep() */
        $sleeper = SystemSleeper::create();

        /** @And the moment before sleeping */
        $start = hrtime(true);

        /** @When sleeping one second and one hundred microseconds */
        $sleeper->sleep(microseconds: 1000100);

        /** @Then at least a second went by */
        self::assertGreaterThanOrEqual(1000000000, (hrtime(true) - $start));
    }

    public static function delays(): array
    {
        return [
            'Below a second'                       => [
                'microseconds'   => 250000,
                'expectedPauses' => [['microseconds' => 250000]]
            ],
            'Above what a microsecond count holds' => [
                'microseconds'   => 4294967301,
                'expectedPauses' => [['seconds' => 4294], ['microseconds' => 967301]]
            ]
        ];
    }
}
