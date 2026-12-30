<?php

declare(strict_types=1);

namespace Test\TinyBlocks\Http\Unit\Client\Resilience;

use GuzzleHttp\Psr7\BufferStream;
use GuzzleHttp\Psr7\NoSeekStream;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Utils;
use Nyholm\Psr7\Factory\Psr17Factory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\StreamInterface;
use Random\Randomizer;
use RuntimeException;
use Test\TinyBlocks\Http\Unit\BodyReadingClient;
use Test\TinyBlocks\Http\Unit\FixedBytesEngine;
use Test\TinyBlocks\Http\Unit\PsrClientException;
use Test\TinyBlocks\Http\Unit\PsrNetworkException;
use Test\TinyBlocks\Http\Unit\RecordingListener;
use Test\TinyBlocks\Http\Unit\RecordingSleeper;
use Test\TinyBlocks\Http\Unit\ReleaseProbingSleeper;
use Test\TinyBlocks\Http\Unit\ScriptedClient;
use Test\TinyBlocks\Http\Unit\SteppingClock;
use TinyBlocks\Http\Client\Resilience\AttemptOutcome;
use TinyBlocks\Http\Client\Resilience\Backoff;
use TinyBlocks\Http\Client\Resilience\ExponentialBackoff;
use TinyBlocks\Http\Client\Resilience\FixedDelay;
use TinyBlocks\Http\Client\Resilience\RetryAfter;
use TinyBlocks\Http\Client\Resilience\RetryingClient;
use TinyBlocks\Http\Client\Resilience\RetryListener;
use TinyBlocks\Http\Client\Resilience\Sleeper;
use TinyBlocks\Http\Client\Resilience\SystemSleeper;
use TinyBlocks\Http\Exceptions\ClientNotConfigured;
use TinyBlocks\Time\Elapsed;
use WeakReference;

final class RetryingClientTest extends TestCase
{
    private const string URL = 'https://api.example.com/health';
    private const string ZERO_BYTES = "\x00\x00\x00\x00\x00\x00\x00\x00";

    private RetryingClient $client;
    private ScriptedClient $network;
    private RecordingSleeper $sleeper;
    private RecordingListener $listener;

    protected function setUp(): void
    {
        $this->network = new ScriptedClient();
        $this->sleeper = new RecordingSleeper();
        $this->listener = new RecordingListener();
        $this->client = RetryingClient::create()
            ->withClock(clock: new SteppingClock(startingAt: 1000000, stepInNanoseconds: 5000000))
            ->withClient(client: $this->network)
            ->withBackoff(backoff: FixedDelay::ofMicroseconds(microseconds: 250000))
            ->withSleeper(sleeper: $this->sleeper)
            ->withListener(listener: $this->listener)
            ->withMaxAttempts(maxAttempts: 3)
            ->build();
    }

    public function testBuildWhenNoClientIsConfiguredThenClientNotConfigured(): void
    {
        /** @Then an exception indicating the missing client should be raised */
        $this->expectException(ClientNotConfigured::class);
        $this->expectExceptionMessage('A client must be provided to build the RetryingClient.');

        /** @When building without a PSR-18 client configured */
        RetryingClient::create()->build();
    }

    #[DataProvider('retryScenarios')]
    public function testSendRequestWhenStatusesGivenThenHonorsTheRetryPolicy(
        array $statuses,
        array $expectedSleeps,
        array $expectedOutcomes,
        int $expectedStatusCode
    ): void {
        /** @Given a network answering the scripted statuses */
        $this->network->answers(...array_map(
            static fn(int $status): ResponseInterface => new Psr17Factory()->createResponse($status),
            $statuses
        ));

        /** @When a request is sent */
        $response = $this->client->sendRequest(new Psr17Factory()->createRequest('GET', self::URL));

        /** @Then the response carries the expected status */
        self::assertSame($expectedStatusCode, $response->getStatusCode());

        /** @And the slept delays match the retry policy */
        self::assertSame($expectedSleeps, $this->sleeper->sleeps());

        /** @And the reported outcomes match the failed attempts */
        self::assertSame($expectedOutcomes, array_column($this->listener->failures(), 'outcome'));
    }

    #[DataProvider('unrewindableBodies')]
    public function testSendRequestWhenTheBodyCannotBeRewoundThenItIsSentOnce(StreamInterface $body): void
    {
        /** @Given a network that reads each request body, answering a server error and then a success */
        $network = new BodyReadingClient();
        $network->answers(new Psr17Factory()->createResponse(503), new Psr17Factory()->createResponse());

        /** @And a client with the default attempts */
        $client = RetryingClient::create()->withClient(client: $network)->withSleeper(sleeper: $this->sleeper)->build();

        /** @When a request whose body cannot be rewound is sent */
        $response = $client->sendRequest(new Request('PUT', self::URL, [], $body));

        /** @Then the server error is returned */
        self::assertSame(503, $response->getStatusCode());

        /** @And the body was sent a single time */
        self::assertSame(['{"amount":1000}'], $network->bodies());
    }

    public function testSendRequestWhenConnectionFailsOnceThenRetriesAndSucceeds(): void
    {
        /** @Given a connection failure on the first attempt */
        $failure = new PsrNetworkException('connection reset by peer');

        /** @And a network that fails once and then succeeds */
        $this->network->answers($failure, new Psr17Factory()->createResponse());

        /** @When a request is sent */
        $response = $this->client->sendRequest(new Psr17Factory()->createRequest('GET', self::URL));

        /** @Then the retry succeeds with the fixed delay slept once */
        self::assertSame(200, $response->getStatusCode());
        self::assertSame([250000], $this->sleeper->sleeps());

        /** @And the failed attempt was reported as a connection reset */
        self::assertSame([AttemptOutcome::CONNECTION_RESET], array_column($this->listener->failures(), 'outcome'));
    }

    public function testSendRequestWhenConstructedDirectlyThenHonorsTheRetryPolicy(): void
    {
        /** @Given a client assembled through the public constructor */
        $client = new RetryingClient(
            clock: new SteppingClock(startingAt: 1000000, stepInNanoseconds: 5000000),
            client: $this->network,
            backoff: FixedDelay::ofMicroseconds(microseconds: 250000),
            sleeper: $this->sleeper,
            listener: $this->listener,
            maxAttempts: 2
        );

        /** @And a network answering a server error and then a success */
        $this->network->answers(new Psr17Factory()->createResponse(500), new Psr17Factory()->createResponse(200));

        /** @When a request is sent */
        $response = $client->sendRequest(new Psr17Factory()->createRequest('GET', self::URL));

        /** @Then the retry succeeds with the fixed delay slept once */
        self::assertSame(200, $response->getStatusCode());
        self::assertSame([250000], $this->sleeper->sleeps());

        /** @And the failed attempt was reported as a server error */
        self::assertSame([AttemptOutcome::SERVER_ERROR], array_column($this->listener->failures(), 'outcome'));
    }

    public function testSendRequestWhenTheDelayIsNegativeThenRetriesWithoutWaiting(): void
    {
        /** @Given a client whose backoff gives a negative delay */
        $client = RetryingClient::create()
            ->withClient(client: $this->network)
            ->withBackoff(backoff: FixedDelay::ofMicroseconds(microseconds: -5))
            ->withSleeper(sleeper: $this->sleeper)
            ->build();

        /** @And a network answering a server error and then a success */
        $this->network->answers(new Psr17Factory()->createResponse(503), new Psr17Factory()->createResponse());

        /** @When a request is sent */
        $response = $client->sendRequest(new Psr17Factory()->createRequest('GET', self::URL));

        /** @Then the retry succeeded */
        self::assertSame(200, $response->getStatusCode());

        /** @And the sleeper was asked to wait nothing */
        self::assertSame([0], $this->sleeper->sleeps());
    }

    public function testSendRequestWhenNetworkKeepsFailingThenRethrowsTheLastFailure(): void
    {
        /** @Given a first connection failure */
        $first = new PsrNetworkException('connection reset by peer');

        /** @And a second connection failure */
        $second = new PsrNetworkException('connection timed out');

        /** @And a last connection failure */
        $last = new PsrNetworkException('connection timed out');

        /** @And a network that keeps failing */
        $this->network->answers($first, $second, $last);

        try {
            /** @When a request is sent */
            $this->client->sendRequest(new Psr17Factory()->createRequest('GET', self::URL));
            self::fail('The last connection failure was expected.');
        } catch (PsrNetworkException $failure) {
            /** @Then the rethrown failure is the last one */
            self::assertSame($last, $failure);
        }

        /** @And the fixed delay was slept between the attempts */
        self::assertSame([250000, 250000], $this->sleeper->sleeps());

        /** @And every failed attempt was reported with its attempt number */
        self::assertSame([1, 2, 3], array_column($this->listener->failures(), 'attemptNumber'));

        /** @And the reported outcomes follow the failure classification */
        self::assertSame(
            [AttemptOutcome::CONNECTION_RESET, AttemptOutcome::TIMEOUT, AttemptOutcome::TIMEOUT],
            array_column($this->listener->failures(), 'outcome')
        );
    }

    #[DataProvider('unsafeMethods')]
    public function testSendRequestWhenTheMethodIsNotIdempotentThenRetriesItByDefault(string $method): void
    {
        /** @Given a network answering a server error and then a creation */
        $this->network->answers(new Psr17Factory()->createResponse(500), new Psr17Factory()->createResponse(201));

        /** @When a request with that method is sent */
        $response = $this->client->sendRequest(new Request($method, self::URL, [], '{"amount":1000}'));

        /** @Then the retry succeeds */
        self::assertSame(201, $response->getStatusCode());
    }

    public function testSendRequestWhenExponentialBackoffGivenThenSleepsDoublingDelays(): void
    {
        /** @Given an exponential backoff with the jitter at its lower bound */
        $backoff = ExponentialBackoff::with(
            randomizer: new Randomizer(engine: new FixedBytesEngine(bytes: self::ZERO_BYTES))
        );

        /** @And a client retrying with that backoff */
        $client = RetryingClient::create()
            ->withClient(client: $this->network)
            ->withBackoff(backoff: $backoff)
            ->withSleeper(sleeper: $this->sleeper)
            ->withMaxAttempts(maxAttempts: 3)
            ->build();

        /** @And a network answering two server errors and then a success */
        $this->network->answers(
            new Psr17Factory()->createResponse(500),
            new Psr17Factory()->createResponse(500),
            new Psr17Factory()->createResponse(200)
        );

        /** @When a request is sent */
        $response = $client->sendRequest(new Psr17Factory()->createRequest('GET', self::URL));

        /** @Then the delays doubled between the attempts */
        self::assertSame(200, $response->getStatusCode());
        self::assertSame([70000, 140000], $this->sleeper->sleeps());
    }

    public function testSendRequestWhenSingleRetryPolicyGivenThenSleepsHalfASecondOnce(): void
    {
        /** @Given a client allowing a single retry after half a second */
        $client = RetryingClient::create()
            ->withClient(client: $this->network)
            ->withBackoff(backoff: FixedDelay::ofMicroseconds(microseconds: 500000))
            ->withSleeper(sleeper: $this->sleeper)
            ->withMaxAttempts(maxAttempts: 2)
            ->build();

        /** @And a network answering a server error and then a success */
        $this->network->answers(new Psr17Factory()->createResponse(503), new Psr17Factory()->createResponse(200));

        /** @When a request is sent */
        $response = $client->sendRequest(new Psr17Factory()->createRequest('GET', self::URL));

        /** @Then the retry succeeded after a single sleep of half a second */
        self::assertSame(200, $response->getStatusCode());
        self::assertSame([500000], $this->sleeper->sleeps());
    }

    public function testSendRequestWhenSystemSleeperGivenThenPausesTheBackoffThroughIt(): void
    {
        /** @Given a record of the microseconds paused */
        $pauses = [];

        /** @And a client pausing through a system sleeper that records instead of sleeping */
        $client = RetryingClient::create()
            ->withClient(client: $this->network)
            ->withBackoff(backoff: FixedDelay::ofMicroseconds(microseconds: 200000))
            ->withSleeper(sleeper: SystemSleeper::using(
                pauseSeconds: static function (int $pause): void {
                },
                pauseMicroseconds: static function (int $pause) use (&$pauses): void {
                    $pauses[] = $pause;
                }
            ))
            ->withMaxAttempts(maxAttempts: 2)
            ->build();

        /** @And a network answering a server error and then a success */
        $this->network->answers(new Psr17Factory()->createResponse(503), new Psr17Factory()->createResponse());

        /** @When a request is sent */
        $response = $client->sendRequest(new Psr17Factory()->createRequest('GET', self::URL));

        /** @Then the retry succeeded */
        self::assertSame(200, $response->getStatusCode());

        /** @And the backoff delay was paused through the system sleeper */
        self::assertSame([200000], $pauses);
    }

    public function testSendRequestWhenAttemptFailsThenListenerReceivesTheFailureDetails(): void
    {
        /** @Given a request bound to the network */
        $request = new Psr17Factory()->createRequest('GET', self::URL);

        /** @And a network answering a server error and then a success */
        $this->network->answers(new Psr17Factory()->createResponse(503), new Psr17Factory()->createResponse(200));

        /** @When the request is sent */
        $this->client->sendRequest($request);

        /** @Then the listener received the outcome, the request, the attempt number, and the elapsed interval */
        self::assertSame(
            [
                [
                    'outcome'               => AttemptOutcome::SERVER_ERROR,
                    'request'               => $request,
                    'attemptNumber'         => 1,
                    'elapsedInMilliseconds' => 5.0
                ]
            ],
            $this->listener->failures()
        );
    }

    public function testSendRequestWhenOnlyTheClientIsGivenThenDefaultsMakeThreeAttempts(): void
    {
        /** @Given a network answering three server errors */
        $this->network->answers(
            new Psr17Factory()->createResponse(500),
            new Psr17Factory()->createResponse(502),
            new Psr17Factory()->createResponse(503)
        );

        /** @And a client keeping the default backoff and attempt ceiling */
        $client = RetryingClient::create()
            ->withClient(client: $this->network)
            ->withSleeper(sleeper: $this->sleeper)
            ->build();

        /** @When a request is sent */
        $response = $client->sendRequest(new Psr17Factory()->createRequest('GET', self::URL));

        /** @Then the default ceiling exhausts after three attempts, and the last response is returned */
        self::assertSame(503, $response->getStatusCode());
        self::assertCount(3, $this->network->requests());

        /** @And two default exponential delays were slept */
        self::assertCount(2, $this->sleeper->sleeps());

        /** @And the first stays within its jitter bounds */
        self::assertThat(
            $this->sleeper->sleeps()[0],
            self::logicalAnd(self::greaterThanOrEqual(70000), self::lessThanOrEqual(130000))
        );

        /** @And the second stays within its jitter bounds */
        self::assertThat(
            $this->sleeper->sleeps()[1],
            self::logicalAnd(self::greaterThanOrEqual(140000), self::lessThanOrEqual(260000))
        );
    }

    public function testSendRequestWhenTheEmptyBodyCannotBeRewoundThenTheRequestIsRetried(): void
    {
        /** @Given a network answering a server error and then a success */
        $this->network->answers(new Psr17Factory()->createResponse(503), new Psr17Factory()->createResponse());

        /** @And an empty body that cannot be rewound */
        $body = new NoSeekStream(Utils::streamFor(''));

        /** @When a request carrying it is sent */
        $response = $this->client->sendRequest(new Request('GET', self::URL, [], $body));

        /** @Then the retry succeeds */
        self::assertSame(200, $response->getStatusCode());
    }

    public function testSendRequestWhenARequestWithABodyIsRetriedThenItsWholeBodyIsSentAgain(): void
    {
        /** @Given a network that reads each request body from its current position */
        $network = new BodyReadingClient();

        /** @And it answers a server error and then a success */
        $network->answers(new Psr17Factory()->createResponse(503), new Psr17Factory()->createResponse());

        /** @And a client with the default attempts */
        $client = RetryingClient::create()->withClient(client: $network)->withSleeper(sleeper: $this->sleeper)->build();

        /** @When a request with a body is sent */
        $client->sendRequest(new Request('PUT', self::URL, [], '{"amount":1000}'));

        /** @Then both attempts sent the whole body */
        self::assertSame(['{"amount":1000}', '{"amount":1000}'], $network->bodies());
    }

    #[DataProvider('repeatableRequests')]
    public function testSendRequestWhenOnlyIdempotentRequestsAreRetriedThenOthersAreSentOnce(
        string $method,
        array $headers,
        int $expectedAttempts
    ): void {
        /** @Given a network that keeps answering a server error */
        $this->network->answers(...array_fill(0, 3, new Psr17Factory()->createResponse(503)));

        /** @And a client that retries only the requests that are safe to repeat */
        $client = RetryingClient::create()
            ->withClient(client: $this->network)
            ->withSleeper(sleeper: $this->sleeper)
            ->withIdempotentRequestsOnly()
            ->build();

        /** @When a request is sent */
        $response = $client->sendRequest(new Request($method, self::URL, $headers));

        /** @Then the last response is returned */
        self::assertSame(503, $response->getStatusCode());

        /** @And the request was repeated only when it is safe to */
        self::assertCount($expectedAttempts, $this->network->requests());
    }

    public function testSendRequestWhenTheBodyCannotBeRewoundThenTheNetworkFailureIsRethrown(): void
    {
        /** @Given a connection failure */
        $failure = new PsrNetworkException('connection reset by peer');

        /** @And a network that fails with it and would then succeed */
        $this->network->answers($failure, new Psr17Factory()->createResponse());

        /** @Then that failure is rethrown */
        $this->expectExceptionObject($failure);

        /** @When a request whose body cannot be rewound is sent */
        $this->client->sendRequest(
            new Request('PUT', self::URL, [], new NoSeekStream(Utils::streamFor('{"amount":1000}')))
        );
    }

    public function testSendRequestWhenEveryAttemptAnswersTheSameResponseThenItsBodyStaysOpen(): void
    {
        /** @Given an unavailable response carrying a body */
        $response = new Psr17Factory()->createResponse(503)->withBody(new Psr17Factory()->createStream('unavailable'));

        /** @And a network */
        $network = self::createStub(ClientInterface::class);

        /** @And it answers every attempt with that same response */
        $network->method('sendRequest')->willReturn($response);

        /** @And a client retrying once */
        $client = RetryingClient::create()
            ->withClient(client: $network)
            ->withSleeper(sleeper: $this->sleeper)
            ->withMaxAttempts(maxAttempts: 2)
            ->build();

        /** @When a request is sent */
        $returned = $client->sendRequest(new Psr17Factory()->createRequest('GET', self::URL));

        /** @Then the response returned still reads its body */
        self::assertSame('unavailable', (string)$returned->getBody());
    }

    public function testSendRequestWhenFailureIsNotNetworkRelatedThenPropagatesWithoutRetrying(): void
    {
        /** @Given a network answering a client failure and then a success */
        $this->network->answers(new PsrClientException('generic failure'), new Psr17Factory()->createResponse(200));

        /** @Then the client failure propagates before any retry could succeed */
        $this->expectException(PsrClientException::class);

        /** @When a request is sent */
        $this->client->sendRequest(new Psr17Factory()->createRequest('GET', self::URL));
    }

    public function testSendRequestWhenTheListenerFailsOnANetworkFailureThenItsFailurePropagates(): void
    {
        /** @Given a network failing on the connection */
        $this->network->answers(new PsrNetworkException('connection reset by peer'));

        /** @And a listener */
        $listener = self::createStub(RetryListener::class);

        /** @And it fails on every attempt reported */
        $listener->method('attemptFailed')->willThrowException(new RuntimeException('listener failed'));

        /** @And a client reporting to that listener */
        $client = RetryingClient::create()
            ->withClient(client: $this->network)
            ->withSleeper(sleeper: $this->sleeper)
            ->withListener(listener: $listener)
            ->build();

        /** @Then the listener failure propagates */
        $this->expectException(RuntimeException::class);

        /** @When a request is sent */
        $client->sendRequest(new Psr17Factory()->createRequest('GET', self::URL));
    }

    public function testSendRequestWhenARetriedResponseSharesTheReturnedBodyThenThatBodyStaysOpen(): void
    {
        /** @Given an unavailable response carrying a body */
        $unavailable = new Psr17Factory()->createResponse(503)->withBody(new Psr17Factory()->createStream('ready'));

        /** @And a network answering it and then a success sharing its body */
        $this->network->answers($unavailable, $unavailable->withStatus(200));

        /** @When a request is sent */
        $response = $this->client->sendRequest(new Psr17Factory()->createRequest('GET', self::URL));

        /** @Then the response returned still reads the shared body */
        self::assertSame('ready', (string)$response->getBody());
    }

    public function testSendRequestWhenTheBackoffNamesItsParameterDifferentlyThenItsDelayIsWaited(): void
    {
        /** @Given a backoff whose parameter has a name of its own */
        $backoff = new class implements Backoff {
            public function delayFor(int $failedAttempt): int
            {
                return ($failedAttempt * 1000);
            }
        };

        /** @And a network that fails once and then answers */
        $this->network->answers(new Psr17Factory()->createResponse(503), new Psr17Factory()->createResponse());

        /** @And a client with that backoff */
        $client = RetryingClient::create()
            ->withClient(client: $this->network)
            ->withBackoff(backoff: $backoff)
            ->withSleeper(sleeper: $this->sleeper)
            ->build();

        /** @When a request is sent */
        $client->sendRequest(new Psr17Factory()->createRequest('GET', self::URL));

        /** @Then the delay of the first attempt is waited */
        self::assertSame([1000], $this->sleeper->sleeps());
    }

    public function testSendRequestWhenTheSleeperNamesItsParameterDifferentlyThenReceivesTheDelay(): void
    {
        /** @Given a sleeper whose parameter has a name of its own */
        $sleeper = new class implements Sleeper {
            public int $slept = 0;

            public function sleep(int $pause): void
            {
                $this->slept += $pause;
            }
        };

        /** @And a network that fails once and then answers */
        $this->network->answers(new Psr17Factory()->createResponse(503), new Psr17Factory()->createResponse());

        /** @And a client with that sleeper */
        $client = RetryingClient::create()
            ->withClient(client: $this->network)
            ->withBackoff(backoff: FixedDelay::ofMicroseconds(microseconds: 1500))
            ->withSleeper(sleeper: $sleeper)
            ->build();

        /** @When a request is sent */
        $client->sendRequest(new Psr17Factory()->createRequest('GET', self::URL));

        /** @Then the delay is slept */
        self::assertSame(1500, $sleeper->slept);
    }

    public function testSendRequestWhenALaterAttemptSharesTheFirstDiscardedBodyThenThatBodyStaysOpen(): void
    {
        /** @Given an unavailable response carrying a body */
        $unavailable = new Psr17Factory()->createResponse(503)->withBody(new Psr17Factory()->createStream('ready'));

        /** @And a bad gateway carrying another body */
        $badGateway = new Psr17Factory()->createResponse(502)->withBody(new Psr17Factory()->createStream('down'));

        /** @And a network answering both and then a success sharing the first body */
        $this->network->answers($unavailable, $badGateway, $unavailable->withStatus(200));

        /** @When a request is sent */
        $response = $this->client->sendRequest(new Psr17Factory()->createRequest('GET', self::URL));

        /** @Then the response returned still reads the shared body */
        self::assertSame('ready', (string)$response->getBody());
    }

    public function testSendRequestWhenAttemptIsRetriedThenReleasesTheDiscardedResponseBeforeWaiting(): void
    {
        /** @Given a server error carrying a body */
        $failure = new Psr17Factory()->createResponse(500)->withBody(new Psr17Factory()->createStream('unavailable'));

        /** @And a weak reference to it */
        $reference = WeakReference::create($failure);

        /** @And a sleeper probing through it whether the server error is still referenced */
        $sleeper = new ReleaseProbingSleeper(isReleased: static fn(): bool => is_null($reference->get()));

        /** @And a network answering the server error and then a success */
        $this->network->answers($failure, new Psr17Factory()->createResponse());

        /** @And the test keeps no reference to the server error */
        unset($failure);

        /** @And a client waiting through that sleeper */
        $client = RetryingClient::create()
            ->withClient(client: $this->network)
            ->withBackoff(backoff: FixedDelay::ofMicroseconds(microseconds: 250000))
            ->withSleeper(sleeper: $sleeper)
            ->build();

        /** @When a request is sent */
        $client->sendRequest(new Psr17Factory()->createRequest('GET', self::URL));

        /** @Then the server error was released before the backoff wait */
        self::assertSame([['microseconds' => 250000, 'released' => true]], $sleeper->sleeps());
    }

    public function testSendRequestWhenTheListenerNamesItsParametersDifferentlyThenReceivesTheFailure(): void
    {
        /** @Given a listener whose parameters have names of their own */
        $listener = new class implements RetryListener {
            public array $failure = [];

            public function attemptFailed(
                Elapsed $span,
                AttemptOutcome $reason,
                RequestInterface $message,
                int $failureNumber
            ): void {
                $this->failure = [$span->toMilliseconds(), $reason, (string)$message->getUri(), $failureNumber];
            }
        };

        /** @And a network that fails once and then answers */
        $this->network->answers(new Psr17Factory()->createResponse(503), new Psr17Factory()->createResponse());

        /** @And a client with that listener */
        $client = RetryingClient::create()
            ->withClock(clock: new SteppingClock(startingAt: 1000000, stepInNanoseconds: 5000000))
            ->withClient(client: $this->network)
            ->withSleeper(sleeper: $this->sleeper)
            ->withListener(listener: $listener)
            ->build();

        /** @When a request is sent */
        $client->sendRequest(new Psr17Factory()->createRequest('GET', self::URL));

        /** @Then the failure is reported to it */
        self::assertSame([5.0, AttemptOutcome::SERVER_ERROR, self::URL, 1], $listener->failure);
    }

    public function testSendRequestWhenRetryAfterIsHonoredThenReleasesTheDiscardedResponseBeforeWaiting(): void
    {
        /** @Given an unavailable response announcing a retry after two seconds */
        $unavailable = new Psr17Factory()->createResponse(503)->withHeader('Retry-After', '2');

        /** @And a weak reference to it */
        $reference = WeakReference::create($unavailable);

        /** @And a sleeper probing through it whether the unavailable response is still referenced */
        $sleeper = new ReleaseProbingSleeper(isReleased: static fn(): bool => is_null($reference->get()));

        /** @And a network answering the unavailable response and then a success */
        $this->network->answers($unavailable, new Psr17Factory()->createResponse());

        /** @And the test keeps no reference to the unavailable response */
        unset($unavailable);

        /** @And a client honoring Retry-After and waiting through that sleeper */
        $client = RetryingClient::create()
            ->withClient(client: $this->network)
            ->withSleeper(sleeper: $sleeper)
            ->withRetryAfter(retryAfter: RetryAfter::upTo(seconds: 10))
            ->build();

        /** @When a request is sent */
        $client->sendRequest(new Psr17Factory()->createRequest('GET', self::URL));

        /** @Then the unavailable response was released before the announced wait */
        self::assertSame([['microseconds' => 2000000, 'released' => true]], $sleeper->sleeps());
    }

    public static function unsafeMethods(): array
    {
        return [
            'POST method'  => ['POST'],
            'PATCH method' => ['PATCH']
        ];
    }

    public static function retryScenarios(): array
    {
        return [
            'Success returns without retrying'                      => [
                'statuses'           => [200],
                'expectedSleeps'     => [],
                'expectedOutcomes'   => [],
                'expectedStatusCode' => 200
            ],
            'Client error returns without retrying'                 => [
                'statuses'           => [404],
                'expectedSleeps'     => [],
                'expectedOutcomes'   => [AttemptOutcome::CLIENT_ERROR],
                'expectedStatusCode' => 404
            ],
            'Server error retries until a success'                  => [
                'statuses'           => [500, 200],
                'expectedSleeps'     => [250000],
                'expectedOutcomes'   => [AttemptOutcome::SERVER_ERROR],
                'expectedStatusCode' => 200
            ],
            'Server errors return the last response at the ceiling' => [
                'statuses'           => [500, 502, 503],
                'expectedSleeps'     => [250000, 250000],
                'expectedOutcomes'   => [
                    AttemptOutcome::SERVER_ERROR,
                    AttemptOutcome::SERVER_ERROR,
                    AttemptOutcome::SERVER_ERROR
                ],
                'expectedStatusCode' => 503
            ]
        ];
    }

    public static function repeatableRequests(): array
    {
        return [
            'GET method'                         => ['GET', [], 3],
            'PUT method'                         => ['PUT', [], 3],
            'POST method'                        => ['POST', [], 1],
            'PATCH method'                       => ['PATCH', [], 1],
            'QUERY method'                       => ['QUERY', [], 3],
            'DELETE method'                      => ['DELETE', [], 3],
            'method without a case'              => ['PURGE', [], 1],
            'POST with an idempotency key'       => ['POST', ['Idempotency-Key' => 'order-4211'], 3],
            'PATCH with a lowercase header name' => ['PATCH', ['idempotency-key' => 'order-4211'], 3],
            'POST with an empty idempotency key' => ['POST', ['Idempotency-Key' => ''], 1]
        ];
    }

    public static function unrewindableBodies(): array
    {
        $buffered = new BufferStream();
        $buffered->write('{"amount":1000}');

        return [
            'body of a known size'            => [new NoSeekStream(Utils::streamFor('{"amount":1000}'))],
            'body whose size falls when read' => [$buffered]
        ];
    }
}
