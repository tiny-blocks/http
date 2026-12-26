<?php

declare(strict_types=1);

namespace Test\TinyBlocks\Http\Unit\Client\Resilience;

use GuzzleHttp\Exception\ResponseTimeoutException;
use GuzzleHttp\Exception\ResponseTransferException;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Test\TinyBlocks\Http\Unit\PsrRequestException;
use Test\TinyBlocks\Http\Unit\RecordingListener;
use Test\TinyBlocks\Http\Unit\RecordingSleeper;
use Test\TinyBlocks\Http\Unit\ScriptedClient;
use TinyBlocks\Http\Client\Resilience\AttemptOutcome;
use TinyBlocks\Http\Client\Resilience\FixedDelay;
use TinyBlocks\Http\Client\Resilience\InterruptionDetectingClient;
use TinyBlocks\Http\Client\Resilience\RetryingClient;
use TinyBlocks\Http\Exceptions\ResponseInterrupted;

final class InterruptionDetectingClientTest extends TestCase
{
    private Request $request;

    private ScriptedClient $network;

    private RecordingListener $listener;

    private InterruptionDetectingClient $client;

    protected function setUp(): void
    {
        $this->request = new Request('GET', 'https://api.example.com/orders');
        $this->network = new ScriptedClient();
        $this->listener = new RecordingListener();
        $this->client = InterruptionDetectingClient::from(client: $this->network);
    }

    public function testSendRequestWhenResponseIsCompleteThenReturnsIt(): void
    {
        /** @Given a complete response */
        $response = new Response(status: 503);

        /** @And a network answering it */
        $this->network->answers($response);

        /** @When a request is sent */
        $received = $this->client->sendRequest($this->request);

        /** @Then the same response is returned, whatever its status */
        self::assertSame($response, $received);
    }

    public function testSendRequestWhenTheFailureIsAnotherThenPropagatesIt(): void
    {
        /** @Given a failure raised before any response arrived */
        $failure = new PsrRequestException('malformed request');

        /** @And a network raising it */
        $this->network->answers($failure);

        /** @Then the original failure is raised */
        $this->expectExceptionObject($failure);

        /** @When a request is sent */
        $this->client->sendRequest($this->request);
    }

    public function testSendRequestWhenInterruptedUnderARetryingClientThenRetries(): void
    {
        /** @Given a transfer that timed out after the headers arrived */
        $failure = new ResponseTimeoutException('Operation timed out', $this->request, new Response());

        /** @And a network that fails once and then succeeds */
        $this->network->answers($failure, new Response(status: 204));

        /** @And a retrying client over the detecting one */
        $retrying = RetryingClient::create()
            ->withClient(client: $this->client)
            ->withBackoff(backoff: FixedDelay::ofMicroseconds(microseconds: 1))
            ->withSleeper(sleeper: new RecordingSleeper())
            ->withListener(listener: $this->listener)
            ->build();

        /** @When a request is sent */
        $response = $retrying->sendRequest($this->request);

        /** @Then the second attempt answers */
        self::assertSame(204, $response->getStatusCode());

        /** @And the first one was reported as a timeout */
        self::assertSame([AttemptOutcome::TIMEOUT], array_column($this->listener->failures(), 'outcome'));
    }

    #[DataProvider('retryableStatusesDataProvider')]
    public function testSendRequestWhenResponseIsInterruptedThenResponseInterrupted(int $statusCode): void
    {
        /** @Given a transfer that broke after the headers arrived */
        $failure = new ResponseTransferException('connection reset', $this->request, new Response(status: $statusCode));

        /** @And a network raising it */
        $this->network->answers($failure);

        try {
            /** @When a request is sent */
            $this->client->sendRequest($this->request);
            self::fail('ResponseInterrupted was expected.');
        } catch (ResponseInterrupted $interruption) {
            /** @Then the interruption keeps the message, the request and the original failure */
            self::assertSame('connection reset', $interruption->getMessage());
            self::assertSame($this->request, $interruption->getRequest());
            self::assertSame($failure, $interruption->getPrevious());
        }
    }

    #[DataProvider('clientErrorStatusesDataProvider')]
    public function testSendRequestWhenAClientErrorIsInterruptedThenPropagatesTheFailure(int $statusCode): void
    {
        /** @Given a client error whose body broke midway */
        $failure = new ResponseTransferException('connection reset', $this->request, new Response(status: $statusCode));

        /** @And a network raising it */
        $this->network->answers($failure);

        /** @Then the original failure is raised, so it is not retried */
        $this->expectExceptionObject($failure);

        /** @When a request is sent */
        $this->client->sendRequest($this->request);
    }

    public function testSendRequestWhenTheInterruptionNamesTheUrlThenItsSecretsAreLeftOut(): void
    {
        /** @Given a response interrupted with a message naming the whole URL */
        $this->network->answers(new ResponseTransferException(
            'cURL error 18 for https://user:SECRET@api.example.com/orders?token=SECRET',
            $this->request,
            new Response()
        ));

        /** @Then the exception names it without the user info and the query */
        $this->expectException(ResponseInterrupted::class);
        $this->expectExceptionMessageMatches('~^cURL error 18 for https://api\.example\.com/orders$~D');

        /** @When a request is sent */
        $this->client->sendRequest($this->request);
    }

    public static function retryableStatusesDataProvider(): array
    {
        return [
            'Success'         => ['statusCode' => 200],
            'Redirect'        => ['statusCode' => 302],
            'Bad gateway'     => ['statusCode' => 502],
            'Request timeout' => ['statusCode' => 408]
        ];
    }

    public static function clientErrorStatusesDataProvider(): array
    {
        return [
            'Not found'         => ['statusCode' => 404],
            'Too many requests' => ['statusCode' => 429]
        ];
    }
}
