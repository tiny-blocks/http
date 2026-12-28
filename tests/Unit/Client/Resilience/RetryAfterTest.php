<?php

declare(strict_types=1);

namespace Test\TinyBlocks\Http\Unit\Client\Resilience;

use Nyholm\Psr7\Factory\Psr17Factory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Test\TinyBlocks\Http\Unit\FixedWallClock;
use Test\TinyBlocks\Http\Unit\RecordingListener;
use Test\TinyBlocks\Http\Unit\RecordingSleeper;
use Test\TinyBlocks\Http\Unit\ScriptedClient;
use Test\TinyBlocks\Http\Unit\SteppingClock;
use TinyBlocks\Http\Client\Resilience\AttemptOutcome;
use TinyBlocks\Http\Client\Resilience\FixedDelay;
use TinyBlocks\Http\Client\Resilience\RetryAfter;
use TinyBlocks\Http\Client\Resilience\RetryingClient;
use TinyBlocks\Http\Exceptions\RetryAfterMaximumIsNegative;
use TinyBlocks\Time\Instant;
use TinyBlocks\Time\WallClock;

final class RetryAfterTest extends TestCase
{
    private const string NOW = '2026-12-09T12:00:00+00:00';
    private const string URL = 'https://api.example.com/records.csv';

    private Psr17Factory $factory;
    private RetryingClient $client;
    private ScriptedClient $network;
    private RecordingSleeper $sleeper;
    private RecordingListener $listener;

    protected function setUp(): void
    {
        $this->factory = new Psr17Factory();
        $this->network = new ScriptedClient();
        $this->sleeper = new RecordingSleeper();
        $this->listener = new RecordingListener();
        $this->client = RetryingClient::create()
            ->withClient(client: $this->network)
            ->withBackoff(backoff: FixedDelay::ofMicroseconds(microseconds: 250000))
            ->withSleeper(sleeper: $this->sleeper)
            ->withListener(listener: $this->listener)
            ->withRetryAfter(
                retryAfter: RetryAfter::upTo(seconds: 30)
                    ->withClock(clock: new FixedWallClock(instant: Instant::fromString(value: self::NOW)))
            )
            ->withMaxAttempts(maxAttempts: 2)
            ->build();
    }

    public function testDelayForWhenTheDateIsInThePastThenIsZero(): void
    {
        /** @Given a policy that reads the time from a fixed clock */
        $retryAfter = RetryAfter::upTo(seconds: 30)
            ->withClock(clock: new FixedWallClock(instant: Instant::fromString(value: self::NOW)));

        /** @And a response whose date is a minute before that time */
        $response = $this->factory->createResponse(503)->withHeader('Retry-After', 'Wed, 09 Dec 2026 11:59:00 GMT');

        /** @When the delay is asked */
        $delay = $retryAfter->delayFor(response: $response);

        /** @Then there is nothing to wait */
        self::assertSame(0, $delay);
    }

    public function testSendRequestWhenTooManyRequestsThenRetriesAndSucceeds(): void
    {
        /** @Given a network throttling the first attempt and then succeeding */
        $this->network->answers(
            $this->factory->createResponse(429)->withHeader('Retry-After', '2'),
            $this->factory->createResponse()
        );

        /** @When a request is sent */
        $response = $this->client->sendRequest($this->factory->createRequest('GET', self::URL));

        /** @Then the retry succeeded */
        self::assertSame(200, $response->getStatusCode());

        /** @And the throttled attempt was reported as a client error */
        self::assertSame([AttemptOutcome::CLIENT_ERROR], array_column($this->listener->failures(), 'outcome'));
    }

    public function testSendRequestWhenAFarDateIsAnnouncedThenWaitsTheMaximum(): void
    {
        /** @Given a client honoring Retry-After up to three seconds on a fixed clock */
        $client = RetryingClient::create()
            ->withClient(client: $this->network)
            ->withSleeper(sleeper: $this->sleeper)
            ->withRetryAfter(
                retryAfter: RetryAfter::upTo(seconds: 3)
                    ->withClock(clock: new FixedWallClock(instant: Instant::fromString(value: self::NOW)))
            )
            ->withMaxAttempts(maxAttempts: 2)
            ->build();

        /** @And a network unavailable once until a date far ahead */
        $this->network->answers(
            $this->factory->createResponse(503)->withHeader('Retry-After', 'Fri, 01 Jan 2100 00:00:00 GMT'),
            $this->factory->createResponse()
        );

        /** @When a request is sent */
        $client->sendRequest($this->factory->createRequest('GET', self::URL));

        /** @Then the maximum wait was slept */
        self::assertSame([3000000], $this->sleeper->sleeps());
    }

    public function testSendRequestWhenMaximumIsZeroThenRetriesWithoutWaiting(): void
    {
        /** @Given a client honoring Retry-After up to zero seconds */
        $client = RetryingClient::create()
            ->withClient(client: $this->network)
            ->withSleeper(sleeper: $this->sleeper)
            ->withRetryAfter(retryAfter: RetryAfter::upTo(seconds: 0))
            ->withMaxAttempts(maxAttempts: 2)
            ->build();

        /** @And a network throttling once for five seconds and then succeeding */
        $this->network->answers(
            $this->factory->createResponse(429)->withHeader('Retry-After', '5'),
            $this->factory->createResponse()
        );

        /** @When a request is sent */
        $client->sendRequest($this->factory->createRequest('GET', self::URL));

        /** @Then no wait was slept */
        self::assertSame([0], $this->sleeper->sleeps());
    }

    #[DataProvider('announcedDelays')]
    public function testSendRequestWhenRetryAfterAnnouncedThenWaitsAccordingly(
        int $status,
        string $retryAfter,
        int $expectedSleep
    ): void {
        /** @Given a network failing once with the announced delay and then succeeding */
        $this->network->answers(
            $this->factory->createResponse($status)->withHeader('Retry-After', $retryAfter),
            $this->factory->createResponse()
        );

        /** @When a request is sent */
        $this->client->sendRequest($this->factory->createRequest('GET', self::URL));

        /** @Then the expected delay was slept */
        self::assertSame([$expectedSleep], $this->sleeper->sleeps());
    }

    public function testSendRequestWhenNoClockIsGivenThenComparesWithTheSystemClock(): void
    {
        /** @Given a client honoring Retry-After on the system clock */
        $client = RetryingClient::create()
            ->withClient(client: $this->network)
            ->withSleeper(sleeper: $this->sleeper)
            ->withRetryAfter(retryAfter: RetryAfter::upTo(seconds: 3))
            ->build();

        /** @And a network announcing a date already past and then succeeding */
        $this->network->answers(
            $this->factory->createResponse(503)->withHeader('Retry-After', 'Thu, 01 Jan 2026 00:00:00 GMT'),
            $this->factory->createResponse()
        );

        /** @When a request is sent */
        $client->sendRequest($this->factory->createRequest('GET', self::URL));

        /** @Then the retry did not wait */
        self::assertSame([0], $this->sleeper->sleeps());
    }

    public function testSendRequestWhenNoRetryAfterPolicyGivenThenTheHeaderIsIgnored(): void
    {
        /** @Given a client without a Retry-After policy */
        $client = RetryingClient::create()
            ->withClient(client: $this->network)
            ->withBackoff(backoff: FixedDelay::ofMicroseconds(microseconds: 250000))
            ->withSleeper(sleeper: $this->sleeper)
            ->build();

        /** @And a network unavailable once with an announced delay */
        $this->network->answers(
            $this->factory->createResponse(503)->withHeader('Retry-After', '7'),
            $this->factory->createResponse()
        );

        /** @When a request is sent */
        $client->sendRequest($this->factory->createRequest('GET', self::URL));

        /** @Then the backoff delay was slept */
        self::assertSame([250000], $this->sleeper->sleeps());
    }

    public function testSendRequestWhenAClockOfTheTimeLibraryIsGivenThenComparesWithIt(): void
    {
        /** @Given a clock that only implements the contract of the time library */
        $clock = new class implements WallClock {
            public function now(): Instant
            {
                return Instant::fromString(value: '2026-12-09T12:00:00+00:00');
            }
        };

        /** @And a network announcing a date ten seconds after it and then succeeding */
        $this->network->answers(
            new Psr17Factory()->createResponse(503)->withHeader('Retry-After', 'Wed, 09 Dec 2026 12:00:10 GMT'),
            new Psr17Factory()->createResponse()
        );

        /** @And a client that reads the header with that clock */
        $client = RetryingClient::create()
            ->withClient(client: $this->network)
            ->withSleeper(sleeper: $this->sleeper)
            ->withRetryAfter(retryAfter: RetryAfter::upTo(seconds: 60)->withClock(clock: $clock))
            ->build();

        /** @When a request is sent */
        $client->sendRequest(new Psr17Factory()->createRequest('GET', 'https://api.example.com/health'));

        /** @Then the wait goes until that date */
        self::assertSame([10000000], $this->sleeper->sleeps());
    }

    public function testUpToWhenMaximumIsNegativeThenThrowsRetryAfterMaximumIsNegative(): void
    {
        /** @Then an exception naming the negative maximum is thrown */
        $this->expectException(RetryAfterMaximumIsNegative::class);
        $this->expectExceptionMessage('Retry-After maximum of -1 seconds is negative.');

        /** @When a policy is created with a negative maximum */
        RetryAfter::upTo(seconds: -1);
    }

    public function testSendRequestWhenAJanuaryDateIsAnnouncedAtYearEndThenWaitsUntilIt(): void
    {
        /** @Given a client honoring Retry-After on a clock ten seconds before the year ends */
        $client = RetryingClient::create()
            ->withClient(client: $this->network)
            ->withSleeper(sleeper: $this->sleeper)
            ->withRetryAfter(
                retryAfter: RetryAfter::upTo(seconds: 30)
                    ->withClock(
                        clock: new FixedWallClock(instant: Instant::fromString(value: '2026-12-31T23:59:50+00:00'))
                    )
            )
            ->withMaxAttempts(maxAttempts: 2)
            ->build();

        /** @And a network unavailable once until five seconds into January */
        $this->network->answers(
            $this->factory->createResponse(503)->withHeader('Retry-After', 'Fri, 01 Jan 2027 00:00:05 GMT'),
            $this->factory->createResponse()
        );

        /** @When a request is sent */
        $client->sendRequest($this->factory->createRequest('GET', self::URL));

        /** @Then the fifteen seconds until that date were slept */
        self::assertSame([15000000], $this->sleeper->sleeps());
    }

    public function testSendRequestWhenThrottledUntilTheCeilingThenReturnsTheLastResponse(): void
    {
        /** @Given a network throttling every attempt */
        $this->network->answers(
            $this->factory->createResponse(429)->withHeader('Retry-After', '1'),
            $this->factory->createResponse(429)->withHeader('Retry-After', '1')
        );

        /** @When a request is sent */
        $response = $this->client->sendRequest($this->factory->createRequest('GET', self::URL));

        /** @Then the last throttled response is returned */
        self::assertSame(429, $response->getStatusCode());

        /** @And a single wait separated the two attempts */
        self::assertSame([1000000], $this->sleeper->sleeps());
    }

    public function testSendRequestWhenConstructedDirectlyWithRetryAfterThenHonorsTheHeader(): void
    {
        /** @Given a client assembled through the public constructor with a Retry-After policy */
        $client = new RetryingClient(
            clock: new SteppingClock(startingAt: 0, stepInNanoseconds: 1000),
            client: $this->network,
            backoff: FixedDelay::ofMicroseconds(microseconds: 250000),
            sleeper: $this->sleeper,
            listener: $this->listener,
            maxAttempts: 2,
            retryAfter: RetryAfter::upTo(seconds: 30)
        );

        /** @And a network throttling the first attempt with an announced delay */
        $this->network->answers(
            $this->factory->createResponse(429)->withHeader('Retry-After', '4'),
            $this->factory->createResponse()
        );

        /** @When a request is sent */
        $client->sendRequest($this->factory->createRequest('GET', self::URL));

        /** @Then the announced delay was slept */
        self::assertSame([4000000], $this->sleeper->sleeps());
    }

    public function testSendRequestWhenMaximumIsTheLargestIntegerThenTheWaitDoesNotOverflow(): void
    {
        /** @Given a client honoring Retry-After up to the largest integer of seconds */
        $client = RetryingClient::create()
            ->withClient(client: $this->network)
            ->withSleeper(sleeper: $this->sleeper)
            ->withRetryAfter(retryAfter: RetryAfter::upTo(seconds: PHP_INT_MAX))
            ->withMaxAttempts(maxAttempts: 2)
            ->build();

        /** @And a network unavailable once for more seconds than an integer holds */
        $this->network->answers(
            $this->factory->createResponse(503)->withHeader('Retry-After', '99999999999999999999999'),
            $this->factory->createResponse()
        );

        /** @When a request is sent */
        $client->sendRequest($this->factory->createRequest('GET', self::URL));

        /** @Then the longest wait countable in microseconds was slept */
        self::assertSame([9223372036854000000], $this->sleeper->sleeps());
    }

    public function testSendRequestWhenNoRetryAfterPolicyGivenThenTooManyRequestsIsReturned(): void
    {
        /** @Given a client without a Retry-After policy */
        $client = RetryingClient::create()
            ->withClient(client: $this->network)
            ->withSleeper(sleeper: $this->sleeper)
            ->build();

        /** @And a network throttling the first attempt */
        $this->network->answers(
            $this->factory->createResponse(429)->withHeader('Retry-After', '2'),
            $this->factory->createResponse()
        );

        /** @When a request is sent */
        $response = $client->sendRequest($this->factory->createRequest('GET', self::URL));

        /** @Then the throttled response is returned without a retry */
        self::assertSame(429, $response->getStatusCode());
    }

    public static function announcedDelays(): array
    {
        return [
            'Seconds on a 503'                        => [
                'status'        => 503,
                'retryAfter'    => '7',
                'expectedSleep' => 7000000
            ],
            'Seconds on a 429'                        => [
                'status'        => 429,
                'retryAfter'    => '5',
                'expectedSleep' => 5000000
            ],
            'Zero seconds'                            => [
                'status'        => 503,
                'retryAfter'    => '0',
                'expectedSleep' => 0
            ],
            'Seconds above the maximum'               => [
                'status'        => 503,
                'retryAfter'    => '120',
                'expectedSleep' => 30000000
            ],
            'Seconds on a status that announces none' => [
                'status'        => 500,
                'retryAfter'    => '7',
                'expectedSleep' => 250000
            ],
            'IMF-fixdate ahead'                       => [
                'status'        => 503,
                'retryAfter'    => 'Wed, 09 Dec 2026 12:00:10 GMT',
                'expectedSleep' => 10000000
            ],
            'IMF-fixdate already past'                => [
                'status'        => 503,
                'retryAfter'    => 'Tue, 08 Dec 2026 12:00:00 GMT',
                'expectedSleep' => 0
            ],
            'RFC 850 date ahead'                      => [
                'status'        => 429,
                'retryAfter'    => 'Wednesday, 09-Dec-26 12:00:20 GMT',
                'expectedSleep' => 20000000
            ],
            'RFC 850 year fifty years ahead'          => [
                'status'        => 503,
                'retryAfter'    => 'Wednesday, 09-Dec-76 12:00:00 GMT',
                'expectedSleep' => 30000000
            ],
            'RFC 850 year read in the past century'   => [
                'status'        => 503,
                'retryAfter'    => 'Thursday, 09-Dec-77 12:00:00 GMT',
                'expectedSleep' => 0
            ],
            'asctime date with a padded day'          => [
                'status'        => 503,
                'retryAfter'    => 'Wed Dec  9 12:00:03 2026',
                'expectedSleep' => 3000000
            ],
            'Date that does not exist'                => [
                'status'        => 503,
                'retryAfter'    => 'Mon, 31 Feb 2026 12:00:00 GMT',
                'expectedSleep' => 250000
            ],
            'Date in an unknown month'                => [
                'status'        => 503,
                'retryAfter'    => 'Wed, 09 Sec 2026 12:00:10 GMT',
                'expectedSleep' => 250000
            ],
            'Date in an unknown zone'                 => [
                'status'        => 503,
                'retryAfter'    => 'Wed, 09 Dec 2026 12:00:10 UTC',
                'expectedSleep' => 250000
            ],
            'Unreadable value'                        => [
                'status'        => 503,
                'retryAfter'    => 'soon',
                'expectedSleep' => 250000
            ],
            'Negative seconds'                        => [
                'status'        => 503,
                'retryAfter'    => '-5',
                'expectedSleep' => 250000
            ]
        ];
    }
}
