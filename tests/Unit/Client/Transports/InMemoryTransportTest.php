<?php

declare(strict_types=1);

namespace Test\TinyBlocks\Http\Unit\Client\Transports;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use TinyBlocks\Http\Client\Request;
use TinyBlocks\Http\Client\Response;
use TinyBlocks\Http\Client\Transports\InMemoryTransport;
use TinyBlocks\Http\Code;
use TinyBlocks\Http\Exceptions\NoMoreResponses;
use TinyBlocks\Http\Http;

final class InMemoryTransportTest extends TestCase
{
    public function testSendWhenQueueExhaustedThenThrowsNoMoreResponses(): void
    {
        /** @Given a transport seeded with one response */
        $transport = InMemoryTransport::with(responses: [Response::with(code: Code::OK)]);

        /** @And a request to dispatch */
        $request = Request::get(url: '/dragons');

        /** @And the seeded response is already consumed */
        $transport->send(request: $request);

        /** @Then NoMoreResponses is thrown on the next call */
        $this->expectException(NoMoreResponses::class);

        /** @When sending a second request */
        $transport->send(request: $request);
    }

    public function testLastReceivedRequestWhenFormSentThenExposesTheForm(): void
    {
        /** @Given a transport seeded with one response */
        $transport = InMemoryTransport::with(responses: [Response::with(code: Code::OK)]);

        /** @And an Http over it */
        $http = Http::with(baseUrl: 'https://auth.example.com', transport: $transport);

        /** @When a request with a form is sent */
        $http->send(request: Request::post(url: '/oauth/token')->withFormBody(fields: ['scope' => 'read write']));

        /** @Then the recorded request exposes the body as it is sent */
        self::assertSame('scope=read+write', $transport->lastReceivedRequest()?->encodedBody());

        /** @And the Content-Type describing it */
        self::assertSame(
            'application/x-www-form-urlencoded',
            $transport->lastReceivedRequest()->headers()->get(name: 'Content-Type')
        );
    }

    public function testSendWhenMultipleRequestsSentThenRecordsThemInOrder(): void
    {
        /** @Given a transport seeded with two responses */
        $transport = InMemoryTransport::with(responses: [
            Response::with(code: Code::OK),
            Response::with(code: Code::CREATED)
        ]);

        /** @And a first request to dispatch */
        $first = Request::get(url: '/dragons');

        /** @And a second request to dispatch */
        $second = Request::post(url: '/dragons', body: ['name' => 'Smaug']);

        /** @When both requests are dispatched in order */
        $transport->send(request: $first);
        $transport->send(request: $second);

        /** @Then the recorded requests preserve the dispatch order */
        self::assertSame([$first, $second], $transport->receivedRequests());
    }

    public function testLastReceivedRequestWhenNoRequestSentThenReturnsNull(): void
    {
        /** @Given a transport seeded with no responses */
        $transport = InMemoryTransport::with(responses: []);

        /** @When the last received request is read before any send */
        $lastReceived = $transport->lastReceivedRequest();

        /** @Then no request has been recorded yet */
        self::assertNull($lastReceived);
    }

    public function testSendWhenMultipleResponsesQueuedThenServesInFifoOrder(): void
    {
        /** @Given a first queued response carrying OK */
        $first = Response::with(code: Code::OK);

        /** @And a second queued response carrying CREATED */
        $second = Response::with(code: Code::CREATED);

        /** @And a transport seeded with both responses */
        $transport = InMemoryTransport::with(responses: [$first, $second]);

        /** @And a request to dispatch */
        $request = Request::get(url: '/dragons');

        /** @When the queue is drained twice */
        $drained = [
            $transport->send(request: $request),
            $transport->send(request: $request)
        ];

        /** @Then the drained sequence preserves FIFO order */
        self::assertSame(Code::OK, $drained[0]->code());
        self::assertSame(Code::CREATED, $drained[1]->code());
    }

    public function testSendWhenQueueEmptyThenThrowsNoMoreResponsesImmediately(): void
    {
        /** @Given a transport seeded with zero responses */
        $transport = InMemoryTransport::with(responses: []);

        /** @And a request to dispatch */
        $request = Request::get(url: '/dragons');

        /** @Then NoMoreResponses is thrown immediately */
        $this->expectException(NoMoreResponses::class);

        /** @When sending a request against the empty queue */
        $transport->send(request: $request);
    }

    public function testSendWhenQueueExhaustedThenRecordsRequestBeforeThrowing(): void
    {
        /** @Given a transport seeded with no responses */
        $transport = InMemoryTransport::with(responses: []);

        /** @And a request to dispatch */
        $request = Request::get(url: '/dragons');

        try {
            /** @When sending the request against the exhausted queue */
            $transport->send(request: $request);
        } catch (NoMoreResponses) {
            /** @Then the request was recorded despite the exhausted queue */
            self::assertSame([$request], $transport->receivedRequests());
        }
    }

    #[DataProvider('responsesUnderOtherKeys')]
    public function testSendWhenResponsesHaveOtherKeysThenServesInTheOrderGiven(array $responses): void
    {
        /** @Given a transport with two responses whose keys are not zero and one */
        $transport = InMemoryTransport::with(responses: $responses);

        /** @And a request to dispatch */
        $request = Request::get(url: '/dragons');

        /** @When the queue is drained twice */
        $statuses = [
            $transport->send(request: $request)->statusCode(),
            $transport->send(request: $request)->statusCode()
        ];

        /** @Then the responses came in the order they were given */
        self::assertSame([200, 201], $statuses);
    }

    public function testLastReceivedRequestWhenRequestsSentThenReturnsMostRecent(): void
    {
        /** @Given a transport seeded with two responses */
        $transport = InMemoryTransport::with(responses: [
            Response::with(code: Code::OK),
            Response::with(code: Code::CREATED)
        ]);

        /** @And an initial request to dispatch */
        $initial = Request::get(url: '/dragons');

        /** @And a most recent request to dispatch */
        $latest = Request::delete(url: '/dragons/1');

        /** @When both requests are dispatched in order */
        $transport->send(request: $initial);
        $transport->send(request: $latest);

        /** @Then the last received request is the most recently dispatched one */
        self::assertSame($latest, $transport->lastReceivedRequest());
    }

    public function testSendWhenSingleResponseQueuedThenReturnsTheQueuedResponse(): void
    {
        /** @Given a transport seeded with a single CREATED response */
        $transport = InMemoryTransport::with(responses: [Response::with(code: Code::CREATED)]);

        /** @And a request to dispatch */
        $request = Request::get(url: '/dragons');

        /** @When the request is sent */
        $response = $transport->send(request: $request);

        /** @Then the returned response carries the queued CREATED code */
        self::assertSame(Code::CREATED, $response->code());
    }

    public function testSendWhenQueueEmptyThenExceptionMessageReferencesExhaustedIndex(): void
    {
        /** @Given a transport seeded with zero responses */
        $transport = InMemoryTransport::with(responses: []);

        /** @And a request to dispatch */
        $request = Request::get(url: '/dragons');

        /** @Then the raised exception message references the exhausted index */
        $this->expectException(NoMoreResponses::class);
        $this->expectExceptionMessage('InMemoryTransport has no response queued at index 0');

        /** @When sending a request against the empty queue */
        $transport->send(request: $request);
    }

    public static function responsesUnderOtherKeys(): array
    {
        $first = Response::with(code: Code::OK);
        $second = Response::with(code: Code::CREATED);

        return [
            'names'             => [['listed' => $first, 'created' => $second]],
            'a gap'             => [[1 => $first, 3 => $second]],
            'indexes reordered' => [[1 => $first, 0 => $second]]
        ];
    }
}
