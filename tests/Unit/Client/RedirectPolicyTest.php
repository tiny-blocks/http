<?php

declare(strict_types=1);

namespace Test\TinyBlocks\Http\Unit\Client;

use GuzzleHttp\Psr7\HttpFactory;
use Nyholm\Psr7\Factory\Psr17Factory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Http\Client\RequestExceptionInterface;
use Psr\Http\Message\ResponseInterface;
use Test\TinyBlocks\Http\Unit\BodyReadingClient;
use Test\TinyBlocks\Http\Unit\ReleaseProbingClient;
use Test\TinyBlocks\Http\Unit\RepeatedLinesStream;
use Test\TinyBlocks\Http\Unit\ScriptedClient;
use TinyBlocks\Http\Client\HeaderSettingClient;
use TinyBlocks\Http\Client\RedirectPolicy;
use TinyBlocks\Http\Client\Request;
use TinyBlocks\Http\Client\Transports\NetworkTransport;
use TinyBlocks\Http\Exceptions\HeaderNameIsInvalid;
use TinyBlocks\Http\Exceptions\RedirectLimitExceeded;
use TinyBlocks\Http\Exceptions\RedirectTargetRefused;
use TinyBlocks\Http\Http;
use WeakReference;

final class RedirectPolicyTest extends TestCase
{
    private Psr17Factory $factory;
    private ScriptedClient $network;

    protected function setUp(): void
    {
        $this->factory = new Psr17Factory();
        $this->network = new ScriptedClient();
    }

    #[DataProvider('followedStatuses')]
    public function testSendRequestWhenRedirectStatusGivenThenFollowsIt(int $status): void
    {
        /** @Given a network answering the redirect status and then a success */
        $this->network->answers(
            $this->factory->createResponse($status)->withHeader('Location', '/v2/items'),
            $this->factory->createResponse()
        );

        /** @And a client following redirects */
        $client = RedirectPolicy::upTo(maxHops: 5)->applyTo(client: $this->network, factory: $this->factory);

        /** @When a request is sent */
        $response = $client->sendRequest($this->factory->createRequest('GET', 'https://api.example.com/v1/items'));

        /** @Then the final response is returned */
        self::assertSame(200, $response->getStatusCode());

        /** @And the redirect target was requested */
        self::assertSame('https://api.example.com/v2/items', (string)$this->network->requestAt(1)->getUri());
    }

    public function testSendRequestWhenLocationIsRepeatedThenFollowsItOnce(): void
    {
        /** @Given a network answering a redirect with the same location twice, and then a success */
        $this->network->answers(
            $this->factory->createResponse(302)->withHeader('Location', ['/v2/items', '/v2/items']),
            $this->factory->createResponse()
        );

        /** @And a client following redirects */
        $client = RedirectPolicy::upTo(maxHops: 5)->applyTo(client: $this->network, factory: $this->factory);

        /** @When a request is sent */
        $client->sendRequest($this->factory->createRequest('GET', 'https://api.example.com/v1/items'));

        /** @Then the location was requested */
        self::assertSame('https://api.example.com/v2/items', (string)$this->network->requestAt(1)->getUri());
    }

    public function testSendRequestWhenTargetRefusedThenReleasesTheRedirect(): void
    {
        /** @Given a redirect to a plain http target */
        $redirect = $this->factory->createResponse(302)->withHeader('Location', 'http://files.example.com/records.csv');

        /** @And a weak reference to it */
        $reference = WeakReference::create($redirect);

        /** @And a network answering the redirect */
        $this->network->answers($redirect);

        /** @And the test keeps no reference to the redirect */
        unset($redirect);

        /** @And a client following https targets only */
        $client = RedirectPolicy::upTo(maxHops: 5)
            ->httpsOnly()
            ->applyTo(client: $this->network, factory: $this->factory);

        try {
            /** @When a request is sent */
            $client->sendRequest($this->factory->createRequest('GET', 'https://api.example.com/v1/records'));
            self::fail('RedirectTargetRefused was expected.');
        } catch (RedirectTargetRefused $exception) {
            /** @Then the refusal names the target */
            self::assertStringContainsString('"http://files.example.com/records.csv"', $exception->getMessage());
        }

        /** @And the redirect was released */
        self::assertNull($reference->get());
    }

    public function testSendRequestWhenHttpAndHttpsTargetsGivenThenFollowsBoth(): void
    {
        /** @Given a network redirecting to an HTTP target, then to an HTTPS target, then succeeding */
        $this->network->answers(
            $this->factory->createResponse(302)->withHeader('Location', 'http://a.test/'),
            $this->factory->createResponse(302)->withHeader('Location', 'https://b.test/'),
            $this->factory->createResponse()
        );

        /** @And a client following redirects over both schemes */
        $client = RedirectPolicy::upTo(maxHops: 5)->applyTo(client: $this->network, factory: $this->factory);

        /** @When a request is sent */
        $response = $client->sendRequest($this->factory->createRequest('GET', 'https://api.example.com/v1/records'));

        /** @Then both targets were followed to the final response */
        self::assertSame(200, $response->getStatusCode());
    }

    public function testSendRequestWhenLocationIsMissingThenRedirectIsReturned(): void
    {
        /** @Given a network answering a redirect without a Location */
        $this->network->answers($this->factory->createResponse(302), $this->factory->createResponse());

        /** @And a client following redirects */
        $client = RedirectPolicy::upTo(maxHops: 5)->applyTo(client: $this->network, factory: $this->factory);

        /** @When a request is sent */
        $response = $client->sendRequest($this->factory->createRequest('GET', 'https://api.example.com/v1/items'));

        /** @Then the redirect is returned as the response */
        self::assertSame(302, $response->getStatusCode());

        /** @And no other request was sent */
        self::assertCount(1, $this->network->requests());
    }

    public function testSendRequestWhenLimitExceededThenReleasesTheLastRedirect(): void
    {
        /** @Given a redirect */
        $redirect = $this->factory->createResponse(302)->withHeader('Location', '/v2/records');

        /** @And a weak reference to it */
        $reference = WeakReference::create($redirect);

        /** @And a network answering the redirect */
        $this->network->answers($redirect);

        /** @And the test keeps no reference to the redirect */
        unset($redirect);

        /** @And a client following no hop */
        $client = RedirectPolicy::upTo(maxHops: 0)->applyTo(client: $this->network, factory: $this->factory);

        try {
            /** @When a request is sent */
            $client->sendRequest($this->factory->createRequest('GET', 'https://api.example.com/v1/records'));
            self::fail('RedirectLimitExceeded was expected.');
        } catch (RedirectLimitExceeded $exception) {
            /** @Then the limit is reported with the request redirected */
            self::assertSame('https://api.example.com/v1/records', (string)$exception->getRequest()->getUri());
        }

        /** @And the redirect was released */
        self::assertNull($reference->get());
    }

    public function testSendRequestWhenSeeOtherAnswersAHeadThenFollowsWithAHead(): void
    {
        /** @Given a network answering a see-other and then a success */
        $this->network->answers(
            $this->factory->createResponse(303)->withHeader('Location', '/v1/orders/7'),
            $this->factory->createResponse()
        );

        /** @And a client following redirects */
        $client = RedirectPolicy::upTo(maxHops: 5)->applyTo(client: $this->network, factory: $this->factory);

        /** @When a HEAD is sent */
        $client->sendRequest($this->factory->createRequest('HEAD', 'https://api.example.com/v1/orders'));

        /** @Then the target was requested with a HEAD */
        self::assertSame('HEAD', $this->network->requestAt(1)->getMethod());
    }

    public function testSendRequestWhenTargetCannotBeBuiltThenReleasesTheRedirect(): void
    {
        /** @Given a redirect to a port out of range */
        $redirect = $this->factory->createResponse(302)->withHeader('Location', 'https://api.example.com:99999/x');

        /** @And a weak reference to it */
        $reference = WeakReference::create($redirect);

        /** @And a network answering the redirect */
        $this->network->answers($redirect);

        /** @And the test keeps no reference to the redirect */
        unset($redirect);

        /** @And a client following redirects */
        $client = RedirectPolicy::upTo(maxHops: 5)->applyTo(client: $this->network, factory: $this->factory);

        try {
            /** @When a request is sent */
            $client->sendRequest($this->factory->createRequest('GET', 'https://api.example.com/v1/records'));
            self::fail('RedirectTargetRefused was expected.');
        } catch (RedirectTargetRefused $exception) {
            /** @Then the refusal names the target */
            self::assertStringContainsString('"https://api.example.com:99999/x"', $exception->getMessage());
        }

        /** @And the redirect was released */
        self::assertNull($reference->get());
    }

    public function testSendRequestWhenTargetRefusedThenThrowsAPsrRequestException(): void
    {
        /** @Given a network redirecting to another scheme */
        $this->network->answers($this->factory->createResponse(302)->withHeader('Location', 'ftp://files.example.com'));

        /** @And a client following redirects */
        $client = RedirectPolicy::upTo(maxHops: 5)->applyTo(client: $this->network, factory: $this->factory);

        /** @Then a PSR-18 request exception is thrown */
        $this->expectException(RequestExceptionInterface::class);

        /** @When a request is sent */
        $client->sendRequest($this->factory->createRequest('GET', 'https://api.example.com/v1/records'));
    }

    public function testSendRequestWhenCredentialHeadersShareAKeyThenDropsAllOfThem(): void
    {
        /** @Given a network redirecting to another origin and then succeeding */
        $this->network->answers(
            $this->factory->createResponse(307)->withHeader('Location', 'https://other.example.com/v1/records'),
            $this->factory->createResponse()
        );

        /** @And a client whose policy names credential headers twice, with a key in common */
        $client = RedirectPolicy::upTo(maxHops: 5)
            ->withCredentialHeaders(...['credential' => 'X-Api-Key', 'proof' => 'X-Proof'])
            ->withCredentialHeaders(...['credential' => 'X-Signature'])
            ->applyTo(client: $this->network, factory: $this->factory);

        /** @When a request carrying all of them is sent */
        $client->sendRequest(
            $this->factory->createRequest('GET', 'https://api.example.com/v1/records')
                ->withHeader('X-Proof', 'proof')
                ->withHeader('X-Api-Key', 'key')
                ->withHeader('X-Signature', 'signature')
        );

        /** @Then the other origin received none of them */
        self::assertSame([], $this->network->requestAt(1)->withoutHeader('Host')->getHeaders());
    }

    public function testSendRequestWhenHopsReachTheLimitThenReturnsTheFinalResponse(): void
    {
        /** @Given a network redirecting twice and then succeeding */
        $this->network->answers(
            $this->factory->createResponse(302)->withHeader('Location', '/b'),
            $this->factory->createResponse(302)->withHeader('Location', '/c'),
            $this->factory->createResponse()
        );

        /** @And a client following up to two hops */
        $client = RedirectPolicy::upTo(maxHops: 2)->applyTo(client: $this->network, factory: $this->factory);

        /** @When a request is sent */
        $response = $client->sendRequest($this->factory->createRequest('GET', 'https://api.example.com/a'));

        /** @Then the final response is returned */
        self::assertSame(200, $response->getStatusCode());
    }

    public function testSendRequestWhenTargetLeavesTheOriginThenDropsTheCredentials(): void
    {
        /** @Given a network redirecting to another host and then succeeding */
        $this->network->answers(
            $this->factory->createResponse(302)->withHeader('Location', 'https://files.example.com/records.csv'),
            $this->factory->createResponse()
        );

        /** @And a client following redirects */
        $client = RedirectPolicy::upTo(maxHops: 5)->applyTo(client: $this->network, factory: $this->factory);

        /** @When a request carrying credentials and a trace header is sent */
        $client->sendRequest(
            $this->factory->createRequest('GET', 'https://api.example.com/v1/records')
                ->withHeader('Authorization', 'Bearer token')
                ->withHeader('COOKIE', 'session=abc')
                ->withHeader('Proxy-Authorization', 'Basic cHJveHk=')
                ->withHeader('X-Trace', 'abc-123')
        );

        /** @Then the target was requested without the credentials */
        self::assertSame(
            ['Host' => ['files.example.com'], 'X-Trace' => ['abc-123']],
            $this->network->requestAt(1)->getHeaders()
        );
    }

    public function testSendRequestWhenStatusIsNotARedirectThenLocationIsNotFollowed(): void
    {
        /** @Given a network answering a creation carrying a Location */
        $this->network->answers(
            $this->factory->createResponse(201)->withHeader('Location', '/v1/items/7'),
            $this->factory->createResponse()
        );

        /** @And a client following redirects */
        $client = RedirectPolicy::upTo(maxHops: 5)->applyTo(client: $this->network, factory: $this->factory);

        /** @When a request is sent */
        $response = $client->sendRequest($this->factory->createRequest('POST', 'https://api.example.com/v1/items'));

        /** @Then the creation is returned as the response */
        self::assertSame(201, $response->getStatusCode());
    }

    public function testSendRequestWhenLocationsDifferThenThrowsRedirectTargetRefused(): void
    {
        /** @Given a network answering a redirect with two locations */
        $this->network->answers(
            $this->factory->createResponse(302)->withHeader('Location', ['/v2/items', 'https://evil.example.com/v2'])
        );

        /** @And a client following redirects */
        $client = RedirectPolicy::upTo(maxHops: 5)->applyTo(client: $this->network, factory: $this->factory);

        /** @Then an exception telling that the target is unknown is raised */
        $this->expectException(RedirectTargetRefused::class);
        $this->expectExceptionMessage('Redirect has more than one Location, so its target is unknown.');

        /** @When a request is sent */
        $client->sendRequest($this->factory->createRequest('GET', 'https://api.example.com/v1/items'));
    }

    public function testWithCredentialHeadersWhenANameIsInvalidThenHeaderNameIsInvalid(): void
    {
        /** @Given a policy following redirects */
        $policy = RedirectPolicy::upTo(maxHops: 5);

        /** @Then an exception telling the name is refused is raised */
        $this->expectException(HeaderNameIsInvalid::class);

        /** @When a header that cannot exist is named */
        $policy->withCredentialHeaders('X-Api-Key', 'X Signature');
    }

    #[DataProvider('contentHeaders')]
    public function testSendRequestWhenSeeOtherAnswersAPostThenDropsTheHeadersOfTheBody(string $name): void
    {
        /** @Given a network answering a see-other and then a success */
        $this->network->answers(
            $this->factory->createResponse(303)->withHeader('Location', '/v1/orders/7'),
            $this->factory->createResponse()
        );

        /** @And a client following redirects */
        $client = RedirectPolicy::upTo(maxHops: 5)->applyTo(client: $this->network, factory: $this->factory);

        /** @When a POST with a header that is only about its body is sent */
        $client->sendRequest(
            $this->factory->createRequest('POST', 'https://api.example.com/v1/orders')
                ->withBody($this->factory->createStream('{"amount":1000}'))
                ->withHeader('If-Match', '"v1"')
                ->withHeader($name, 'value')
        );

        /** @Then the GET does not carry it, and keeps the header that is not about the body */
        self::assertSame(
            ['Host' => ['api.example.com'], 'If-Match' => ['"v1"']],
            $this->network->requestAt(1)->getHeaders()
        );
    }

    #[DataProvider('refusedDowngrades')]
    public function testSendRequestWhenDowngradeIsRefusedThenThrowsRedirectTargetRefused(
        string $url,
        RedirectPolicy $policy,
        array $locations
    ): void {
        /** @Given a network redirecting to each location and then succeeding */
        $this->network->answers(...[
            ...array_map(
                fn(string $location): ResponseInterface => $this->factory->createResponse(302)
                    ->withHeader('Location', $location),
                $locations
            ),
            $this->factory->createResponse()
        ]);

        /** @And a client under that policy */
        $client = $policy->applyTo(client: $this->network, factory: $this->factory);

        /** @Then the http target is refused */
        $this->expectException(RedirectTargetRefused::class);
        $this->expectExceptionMessage('Redirect target "http://');

        /** @When a request is sent */
        $client->sendRequest($this->factory->createRequest('GET', $url));
    }

    public function testSendRequestWhenHopsExceedTheLimitThenThrowsRedirectLimitExceeded(): void
    {
        /** @Given a network redirecting twice */
        $this->network->answers(
            $this->factory->createResponse(302)->withHeader('Location', '/b'),
            $this->factory->createResponse(302)->withHeader('Location', '/c')
        );

        /** @And a client following a single hop */
        $client = RedirectPolicy::upTo(maxHops: 1)->applyTo(client: $this->network, factory: $this->factory);

        /** @Then an exception naming the limit and the last redirected URL is thrown */
        $this->expectException(RedirectLimitExceeded::class);
        $this->expectExceptionMessage('Redirect limit of 1 hops exceeded at "https://api.example.com/b".');

        /** @When a request is sent */
        $client->sendRequest($this->factory->createRequest('GET', 'https://api.example.com/a'));
    }

    #[DataProvider('credentialHeaderOrigins')]
    public function testSendRequestWhenCredentialHeadersNamedThenKeepsThemWithinTheOrigin(
        string $location,
        array $expectedHeaders
    ): void {
        /** @Given a network redirecting to the location and then succeeding */
        $this->network->answers(
            $this->factory->createResponse(307)->withHeader('Location', $location),
            $this->factory->createResponse()
        );

        /** @And a client whose policy names two more credential headers, one at a time */
        $client = RedirectPolicy::upTo(maxHops: 5)
            ->withCredentialHeaders('x-api-key')
            ->withCredentialHeaders('X-Signature')
            ->applyTo(client: $this->network, factory: $this->factory);

        /** @When a request carrying them, a standard credential and an ordinary header is sent */
        $client->sendRequest(
            $this->factory->createRequest('GET', 'https://api.example.com/v1/records')
                ->withHeader('X-Trace', 'abc-123')
                ->withHeader('X-Api-Key', 'key')
                ->withHeader('X-Signature', 'signature')
                ->withHeader('Authorization', 'Bearer token')
        );

        /** @Then the target received the credentials only within the origin */
        self::assertSame(
            $expectedHeaders,
            array_keys($this->network->requestAt(1)->withoutHeader('Host')->getHeaders())
        );
    }

    public function testSendRequestWhenHttpsOnlyAndUppercaseHttpsTargetGivenThenFollowsIt(): void
    {
        /** @Given a network redirecting to an HTTPS target written in uppercase and then succeeding */
        $this->network->answers(
            $this->factory->createResponse(302)->withHeader('Location', 'HTTPS://Files.Example.COM/records.csv'),
            $this->factory->createResponse()
        );

        /** @And a client following https targets only */
        $client = RedirectPolicy::upTo(maxHops: 5)
            ->httpsOnly()
            ->applyTo(client: $this->network, factory: $this->factory);

        /** @When a request is sent */
        $client->sendRequest($this->factory->createRequest('GET', 'https://api.example.com/v1/records'));

        /** @Then the https target was requested */
        self::assertSame('https://files.example.com/records.csv', (string)$this->network->requestAt(1)->getUri());
    }

    public function testSendRequestWhenLimitExceededThenTheMessageCarriesNoSecretOfTheUrl(): void
    {
        /** @Given a network redirecting to a URL that carries secrets, and then again */
        $this->network->answers(
            $this->factory->createResponse(302)
                ->withHeader('Location', 'https://user:SECRET@files.example.com/records?signature=SECRET'),
            $this->factory->createResponse(302)->withHeader('Location', '/')
        );

        /** @And a client following a single redirect */
        $client = RedirectPolicy::upTo(maxHops: 1)->applyTo(client: $this->network, factory: $this->factory);

        /** @Then the exception names the URL without them */
        $this->expectException(RedirectLimitExceeded::class);
        $this->expectExceptionMessage('Redirect limit of 1 hops exceeded at "https://files.example.com/records".');

        /** @When a request is sent */
        $client->sendRequest($this->factory->createRequest('GET', 'https://api.example.com/v1/records'));
    }

    #[DataProvider('references')]
    public function testSendRequestWhenLocationGivenThenResolvesItAgainstTheRedirectedUrl(
        string $base,
        string $reference,
        string $expectedUrl
    ): void {
        /** @Given a network redirecting to an absolute base, then to the reference, then succeeding */
        $this->network->answers(
            $this->factory->createResponse(302)->withHeader('Location', $base),
            $this->factory->createResponse(302)->withHeader('Location', $reference),
            $this->factory->createResponse()
        );

        /** @And a client following two hops */
        $client = RedirectPolicy::upTo(maxHops: 2)->applyTo(client: $this->network, factory: $this->factory);

        /** @When a request is sent */
        $client->sendRequest($this->factory->createRequest('GET', 'https://api.example.com/start'));

        /** @Then the reference was resolved against the base */
        self::assertSame($expectedUrl, (string)$this->network->requestAt(2)->getUri());
    }

    public function testSendRequestWhenSeeOtherAnswersAPostThenFollowsWithAGetWithoutBody(): void
    {
        /** @Given a network answering a see-other and then a success */
        $this->network->answers(
            $this->factory->createResponse(303)->withHeader('Location', '/v1/orders/7'),
            $this->factory->createResponse()
        );

        /** @And a client following redirects */
        $client = RedirectPolicy::upTo(maxHops: 5)->applyTo(client: $this->network, factory: $this->factory);

        /** @When a POST with a body and the headers describing it is sent */
        $client->sendRequest(
            $this->factory->createRequest('POST', 'https://api.example.com/v1/orders')
                ->withBody($this->factory->createStream('{"amount":1000}'))
                ->withHeader('Content-Type', 'application/json')
                ->withHeader('Content-Length', '15')
                ->withHeader('Content-Encoding', 'identity')
                ->withHeader('Content-Language', 'en')
                ->withHeader('Content-Location', '/v1/orders/draft')
                ->withHeader('Transfer-Encoding', 'chunked')
                ->withHeader('X-Trace', 'abc-123')
        );

        /** @Then the target was requested with a GET */
        self::assertSame('GET', $this->network->requestAt(1)->getMethod());

        /** @And without a body */
        self::assertSame('', (string)$this->network->requestAt(1)->getBody());

        /** @And without the headers describing a body */
        self::assertSame(
            ['Host' => ['api.example.com'], 'X-Trace' => ['abc-123']],
            $this->network->requestAt(1)->getHeaders()
        );
    }

    #[DataProvider('unrewindableRedirects')]
    public function testSendRequestWhenBodyCannotBeRewoundThenReturnsTheRedirectUnfollowed(
        int $status,
        string $method
    ): void {
        /** @Given a network answering the redirect */
        $this->network->answers($this->factory->createResponse($status)->withHeader('Location', '/v2/orders'));

        /** @And a client following redirects */
        $client = RedirectPolicy::upTo(maxHops: 5)->applyTo(client: $this->network, factory: $this->factory);

        /** @When a request whose body cannot be rewound is sent */
        $response = $client->sendRequest(
            $this->factory->createRequest($method, 'https://api.example.com/v1/orders')
                ->withBody(new RepeatedLinesStream(line: '{"amount":1000}', count: 1))
        );

        /** @Then the redirect is returned as the response */
        self::assertSame($status, $response->getStatusCode());

        /** @And only the first request was sent */
        self::assertCount(1, $this->network->requests());
    }

    public function testSendRequestWhenTemporaryRedirectAnswersAPostThenKeepsMethodAndBody(): void
    {
        /** @Given a network answering a temporary redirect and then a creation */
        $this->network->answers(
            $this->factory->createResponse(307)->withHeader('Location', '/v2/orders'),
            $this->factory->createResponse(201)
        );

        /** @And a client following redirects */
        $client = RedirectPolicy::upTo(maxHops: 5)->applyTo(client: $this->network, factory: $this->factory);

        /** @When a POST with a body is sent */
        $client->sendRequest(
            $this->factory->createRequest('POST', 'https://api.example.com/v1/orders')
                ->withBody($this->factory->createStream('{"amount":1000}'))
                ->withHeader('Content-Type', 'application/json')
        );

        /** @Then the target was requested with the same method */
        self::assertSame('POST', $this->network->requestAt(1)->getMethod());

        /** @And with the same body */
        self::assertSame('{"amount":1000}', (string)$this->network->requestAt(1)->getBody());

        /** @And with the header describing it */
        self::assertSame('application/json', $this->network->requestAt(1)->getHeaderLine('Content-Type'));
    }

    #[DataProvider('unnamedMethods')]
    public function testSendRequestWhenLimitExceededThenTheExceptionCarriesTheRequestAsSent(string $method): void
    {
        /** @Given a network redirecting once */
        $this->network->answers($this->factory->createResponse(302)->withHeader('Location', '/v2/records'));

        /** @And a client following no hop */
        $client = RedirectPolicy::upTo(maxHops: 0)->applyTo(client: $this->network, factory: $this->factory);

        /** @And a request with a method the Method enum does not name */
        $request = $this->factory->createRequest($method, 'https://api.example.com/v1/records');

        try {
            /** @When the request is sent */
            $client->sendRequest($request);
            self::fail('RedirectLimitExceeded was expected.');
        } catch (RedirectLimitExceeded $exception) {
            /** @Then the exception carries the request as it was sent */
            self::assertSame($request, $exception->getRequest());
        }
    }

    #[DataProvider('unnamedMethods')]
    public function testSendRequestWhenTargetRefusedThenTheExceptionCarriesTheRequestAsSent(string $method): void
    {
        /** @Given a network redirecting to another scheme */
        $this->network->answers($this->factory->createResponse(302)->withHeader('Location', 'ftp://files.example.com'));

        /** @And a client following redirects */
        $client = RedirectPolicy::upTo(maxHops: 5)->applyTo(client: $this->network, factory: $this->factory);

        /** @And a request with a method the Method enum does not name */
        $request = $this->factory->createRequest($method, 'https://api.example.com/v1/records');

        try {
            /** @When the request is sent */
            $client->sendRequest($request);
            self::fail('RedirectTargetRefused was expected.');
        } catch (RedirectTargetRefused $exception) {
            /** @Then the exception carries the request as it was sent */
            self::assertSame($request, $exception->getRequest());
        }
    }

    public function testSendRequestWhenTargetRefusedThenTheMessageCarriesNoSecretOfTheTarget(): void
    {
        /** @Given a network redirecting to a target that is refused and carries secrets */
        $this->network->answers(
            $this->factory->createResponse(302)
                ->withHeader('Location', 'ftp://user:SECRET@files.example.com/records?signature=SECRET')
        );

        /** @And a client following redirects */
        $client = RedirectPolicy::upTo(maxHops: 5)->applyTo(client: $this->network, factory: $this->factory);

        /** @Then the exception names the target without them */
        $this->expectException(RedirectTargetRefused::class);
        $this->expectExceptionMessage('Redirect target "ftp://files.example.com/records" is not a valid');

        /** @When a request is sent */
        $client->sendRequest($this->factory->createRequest('GET', 'https://api.example.com/v1/records'));
    }

    public function testSendWhenLimitExceededThroughTheFacadeThenThrowsRedirectLimitExceeded(): void
    {
        /** @Given a network redirecting once */
        $this->network->answers($this->factory->createResponse(302)->withHeader('Location', '/v2/records'));

        /** @And an Http facade sending through a client following no hop */
        $http = Http::with(
            baseUrl: 'https://api.example.com',
            transport: NetworkTransport::with(
                client: RedirectPolicy::upTo(maxHops: 0)->applyTo(client: $this->network, factory: $this->factory),
                factory: $this->factory
            )
        );

        /** @Then the limit is reported as is */
        $this->expectException(RedirectLimitExceeded::class);

        /** @When a request is sent */
        $http->send(request: Request::get(url: '/v1/records'));
    }

    public function testSendWhenTargetRefusedThroughTheFacadeThenThrowsRedirectTargetRefused(): void
    {
        /** @Given a network redirecting to a target that is not http */
        $this->network->answers(
            $this->factory->createResponse(302)->withHeader('Location', 'ftp://files.example.com/records.csv')
        );

        /** @And an Http facade sending through a client following redirects */
        $http = Http::with(
            baseUrl: 'https://api.example.com',
            transport: NetworkTransport::with(
                client: RedirectPolicy::upTo(maxHops: 5)->applyTo(client: $this->network, factory: $this->factory),
                factory: $this->factory
            )
        );

        /** @Then the refusal is reported as is */
        $this->expectException(RedirectTargetRefused::class);

        /** @When a request is sent */
        $http->send(request: Request::get(url: '/v1/records'));
    }

    public function testSendRequestWhenTemporaryRedirectAnswersThenResendsTheBodyFromItsStart(): void
    {
        /** @Given a network that reads each request body from its current position */
        $network = new BodyReadingClient();

        /** @And it answers a temporary redirect and then a creation */
        $network->answers(
            $this->factory->createResponse(307)->withHeader('Location', '/v2/orders'),
            $this->factory->createResponse(201)
        );

        /** @And a client following redirects */
        $client = RedirectPolicy::upTo(maxHops: 5)->applyTo(client: $network, factory: $this->factory);

        /** @When a POST with a body is sent */
        $client->sendRequest(
            $this->factory->createRequest('POST', 'https://api.example.com/v1/orders')
                ->withBody($this->factory->createStream('{"amount":1000}'))
        );

        /** @Then both hops sent the whole body */
        self::assertSame(['{"amount":1000}', '{"amount":1000}'], $network->bodies());
    }

    #[DataProvider('origins')]
    public function testSendRequestWhenTargetGivenThenCarriesTheCredentialsOnlyWithinTheOrigin(
        string $url,
        string $location,
        string $expectedAuthorization
    ): void {
        /** @Given a network redirecting to the location and then succeeding */
        $this->network->answers(
            $this->factory->createResponse(302)->withHeader('Location', $location),
            $this->factory->createResponse()
        );

        /** @And a client following redirects */
        $client = RedirectPolicy::upTo(maxHops: 5)->applyTo(client: $this->network, factory: $this->factory);

        /** @When a request carrying credentials is sent */
        $client->sendRequest($this->factory->createRequest('GET', $url)->withHeader('Authorization', 'Bearer token'));

        /** @Then the target was requested with the credentials only within the origin */
        self::assertSame($expectedAuthorization, $this->network->requestAt(1)->getHeaderLine('Authorization'));
    }

    public function testSendRequestWhenDowngradeIsRefusedAndRequestIsHttpThenFollowsBothSchemes(): void
    {
        /** @Given a network redirecting to an HTTP target, then to an HTTPS target, then succeeding */
        $this->network->answers(
            $this->factory->createResponse(302)->withHeader('Location', 'http://a.test/'),
            $this->factory->createResponse(302)->withHeader('Location', 'https://b.test/'),
            $this->factory->createResponse()
        );

        /** @And a client that never goes from https to http */
        $client = RedirectPolicy::upTo(maxHops: 5)
            ->withoutDowngrade()
            ->applyTo(client: $this->network, factory: $this->factory);

        /** @When a request over http is sent */
        $response = $client->sendRequest($this->factory->createRequest('GET', 'http://api.example.com/v1/records'));

        /** @Then both targets were followed to the final response */
        self::assertSame(200, $response->getStatusCode());
    }

    public function testSendRequestWhenRedirectIsFollowedThenReleasesTheRedirectBeforeTheNextHop(): void
    {
        /** @Given a redirect carrying a body */
        $redirect = $this->factory->createResponse(302)
            ->withBody($this->factory->createStream('moved'))
            ->withHeader('Location', '/v2/records');

        /** @And a weak reference to it */
        $reference = WeakReference::create($redirect);

        /** @And a network answering the redirect and then a success */
        $this->network->answers($redirect, $this->factory->createResponse());

        /** @And the test keeps no reference to the redirect */
        unset($redirect);

        /** @And a network probing on every send whether the redirect is still referenced */
        $network = new ReleaseProbingClient(
            client: $this->network,
            isReleased: static fn(): bool => is_null($reference->get())
        );

        /** @And a client following redirects over that network */
        $client = RedirectPolicy::upTo(maxHops: 5)->applyTo(client: $network, factory: $this->factory);

        /** @When a request is sent */
        $client->sendRequest($this->factory->createRequest('GET', 'https://api.example.com/v1/records'));

        /** @Then the redirect was still queued for the first send and released before the second */
        self::assertSame([false, true], $network->releases());
    }

    public function testSendRequestWhenHttpsOnlyAndHttpTargetGivenThenThrowsRedirectTargetRefused(): void
    {
        /** @Given a network redirecting to a plain http target */
        $this->network->answers(
            $this->factory->createResponse(301)->withHeader('Location', 'http://files.example.com/records.csv')
        );

        /** @And a client following https targets only */
        $client = RedirectPolicy::upTo(maxHops: 5)
            ->httpsOnly()
            ->applyTo(client: $this->network, factory: $this->factory);

        /** @Then an exception naming the insecure target is thrown */
        $this->expectException(RedirectTargetRefused::class);
        $this->expectExceptionMessage('Redirect target "http://files.example.com/records.csv"');

        /** @When a request is sent */
        $client->sendRequest($this->factory->createRequest('GET', 'https://api.example.com/v1/records'));
    }

    public function testSendRequestWhenSeeOtherAnswersABodyThatCannotBeRewoundThenFollowsWithAGet(): void
    {
        /** @Given a network answering a see other and then a success */
        $this->network->answers(
            $this->factory->createResponse(303)->withHeader('Location', '/v2/orders/1'),
            $this->factory->createResponse()
        );

        /** @And a client following redirects */
        $client = RedirectPolicy::upTo(maxHops: 5)->applyTo(client: $this->network, factory: $this->factory);

        /** @When a POST whose body cannot be rewound is sent */
        $client->sendRequest(
            $this->factory->createRequest('POST', 'https://api.example.com/v1/orders')
                ->withBody(new RepeatedLinesStream(line: '{"amount":1000}', count: 1))
        );

        /** @Then the target was requested with a GET */
        self::assertSame('GET', $this->network->requestAt(1)->getMethod());
    }

    public function testSendWhenHeaderSettingClientSetsCredentialsThenNoCrossOriginHopCarriesThem(): void
    {
        /** @Given a network redirecting to another host and then succeeding */
        $this->network->answers(
            $this->factory->createResponse(302)->withHeader('Location', 'https://files.example.com/records.csv'),
            $this->factory->createResponse()
        );

        /** @And a header-setting client over a client following redirects on the network */
        $client = HeaderSettingClient::with(
            client: RedirectPolicy::upTo(maxHops: 5)->applyTo(client: $this->network, factory: $this->factory),
            headerValues: ['Authorization' => static fn(): string => 'Bearer token']
        );

        /** @And an Http facade sending through that client */
        $http = Http::with(
            baseUrl: 'https://api.example.com',
            transport: NetworkTransport::with(client: $client, factory: $this->factory)
        );

        /** @When a request is sent */
        $http->send(request: Request::get(url: '/v1/records'));

        /** @Then the first request carried the token */
        self::assertSame('Bearer token', $this->network->requestAt(0)->getHeaderLine('Authorization'));

        /** @And the cross-origin hop did not */
        self::assertFalse($this->network->requestAt(1)->hasHeader('Authorization'));
    }

    #[DataProvider('refusedTargets')]
    public function testSendRequestWhenTargetIsNotAnAbsoluteHttpUrlThenThrowsRedirectTargetRefused(
        string $location,
        string $expectedTarget
    ): void {
        /** @Given a network redirecting to the location */
        $this->network->answers($this->factory->createResponse(302)->withHeader('Location', $location));

        /** @And a client following redirects, building each target with a strict URI factory */
        $client = RedirectPolicy::upTo(maxHops: 5)->applyTo(client: $this->network, factory: new HttpFactory());

        /** @Then an exception naming the resolved target is thrown */
        $template = 'Redirect target "%s" is not a valid absolute URL over an allowed scheme.';
        $this->expectException(RedirectTargetRefused::class);
        $this->expectExceptionMessage(sprintf($template, $expectedTarget));

        /** @When a request is sent */
        $client->sendRequest($this->factory->createRequest('GET', 'https://api.example.com/v1/items'));
    }

    public function testSendRequestWhenTheFinalResponseSharesTheRedirectBodyThenThatBodyStaysReadable(): void
    {
        /** @Given a redirect carrying a body */
        $redirect = $this->factory->createResponse(302)
            ->withBody($this->factory->createStream('moved'))
            ->withHeader('Location', '/v2/records');

        /** @And a network answering the redirect and then a success sharing its body */
        $this->network->answers($redirect, $redirect->withStatus(200)->withoutHeader('Location'));

        /** @And a client following redirects */
        $client = RedirectPolicy::upTo(maxHops: 5)->applyTo(client: $this->network, factory: $this->factory);

        /** @When a request is sent */
        $response = $client->sendRequest($this->factory->createRequest('GET', 'https://api.example.com/v1/records'));

        /** @Then the final response still reads the shared body */
        self::assertSame('moved', (string)$response->getBody());
    }

    public static function origins(): array
    {
        return [
            'Same origin in another case with the default port' => [
                'url'                   => 'https://api.example.com/v1/records',
                'location'              => 'HTTPS://Api.Example.Com:443/v2/records',
                'expectedAuthorization' => 'Bearer token'
            ],
            'Http origin with its default port'                 => [
                'url'                   => 'http://api.example.com/v1/records',
                'location'              => 'http://api.example.com:80/v2/records',
                'expectedAuthorization' => 'Bearer token'
            ],
            'Another port'                                      => [
                'url'                   => 'https://api.example.com/v1/records',
                'location'              => 'https://api.example.com:8443/v2/records',
                'expectedAuthorization' => ''
            ],
            'Https default port on http'                        => [
                'url'                   => 'http://api.example.com/v1/records',
                'location'              => 'http://api.example.com:443/v2/records',
                'expectedAuthorization' => ''
            ],
            'Another scheme'                                    => [
                'url'                   => 'http://api.example.com/v1/records',
                'location'              => 'https://api.example.com/v2/records',
                'expectedAuthorization' => ''
            ]
        ];
    }

    public static function references(): array
    {
        $base = 'http://a/b/c/d;p?q';

        return [
            'Relative path'                    => [$base, 'g', 'http://a/b/c/g'],
            'Current directory path'           => [$base, './g', 'http://a/b/c/g'],
            'Path with trailing slash'         => [$base, 'g/', 'http://a/b/c/g/'],
            'Absolute path'                    => [$base, '/g', 'http://a/g'],
            'Network path'                     => [$base, '//g', 'http://g'],
            'Query only'                       => [$base, '?y', 'http://a/b/c/d;p?y'],
            'Path and query'                   => [$base, 'g?y', 'http://a/b/c/g?y'],
            'Fragment only'                    => [$base, '#s', 'http://a/b/c/d;p?q'],
            'Path and fragment'                => [$base, 'g#s', 'http://a/b/c/g'],
            'Path, query and fragment'         => [$base, 'g?y#s', 'http://a/b/c/g?y'],
            'Parameter only'                   => [$base, ';x', 'http://a/b/c/;x'],
            'Path and parameter'               => [$base, 'g;x', 'http://a/b/c/g;x'],
            'Path, parameter, query, fragment' => [$base, 'g;x?y#s', 'http://a/b/c/g;x?y'],
            'Current directory'                => [$base, '.', 'http://a/b/c/'],
            'Current directory with slash'     => [$base, './', 'http://a/b/c/'],
            'Parent directory'                 => [$base, '..', 'http://a/b/'],
            'Parent directory with slash'      => [$base, '../', 'http://a/b/'],
            'Path in parent directory'         => [$base, '../g', 'http://a/b/g'],
            'Grandparent directory'            => [$base, '../..', 'http://a/'],
            'Grandparent directory with slash' => [$base, '../../', 'http://a/'],
            'Path in grandparent directory'    => [$base, '../../g', 'http://a/g'],
            'Parent beyond the root'           => [$base, '../../../g', 'http://a/g'],
            'Parents far beyond the root'      => [$base, '../../../../g', 'http://a/g'],
            'Absolute path with a dot'         => [$base, '/./g', 'http://a/g'],
            'Absolute path with a parent'      => [$base, '/../g', 'http://a/g'],
            'Segment ending in a dot'          => [$base, 'g.', 'http://a/b/c/g.'],
            'Segment starting with a dot'      => [$base, '.g', 'http://a/b/c/.g'],
            'Segment ending in two dots'       => [$base, 'g..', 'http://a/b/c/g..'],
            'Segment starting with two dots'   => [$base, '..g', 'http://a/b/c/..g'],
            'Dot then parent'                  => [$base, './../g', 'http://a/b/g'],
            'Trailing dot segment'             => [$base, './g/.', 'http://a/b/c/g/'],
            'Inner dot segment'                => [$base, 'g/./h', 'http://a/b/c/g/h'],
            'Inner parent segment'             => [$base, 'g/../h', 'http://a/b/c/h'],
            'Dot segment after a parameter'    => [$base, 'g;x=1/./y', 'http://a/b/c/g;x=1/y'],
            'Parent segment after a parameter' => [$base, 'g;x=1/../y', 'http://a/b/c/y'],
            'Dot segment inside the query'     => [$base, 'g?y/./x', 'http://a/b/c/g?y/./x'],
            'Parent segment inside the query'  => [$base, 'g?y/../x', 'http://a/b/c/g?y/../x'],
            'Empty segment then parent'        => [$base, '/a//../b', 'http://a/a/b'],
            'Absolute URL'                     => [$base, 'https://other.example/x?y', 'https://other.example/x?y'],
            'Path against an empty base path'  => ['http://a', 'g', 'http://a/g'],
            'Query against an empty base path' => ['http://a', '?y', 'http://a?y'],
            'Root against an empty base path'  => ['http://a', '/..', 'http://a/'],
            'Path against a root base path'    => ['http://a/', 'g', 'http://a/g']
        ];
    }

    public static function contentHeaders(): array
    {
        return [
            'Digest'         => ['Digest'],
            'Expect'         => ['Expect'],
            'Trailer'        => ['Trailer'],
            'Repr-Digest'    => ['Repr-Digest'],
            'Content-Range'  => ['Content-Range'],
            'Last-Modified'  => ['Last-Modified'],
            'Content-Digest' => ['Content-Digest']
        ];
    }

    public static function refusedTargets(): array
    {
        return [
            'Another scheme'                  => ['location' => 'g:h', 'expectedTarget' => 'g:h'],
            'File transfer scheme'            => [
                'location'       => 'ftp://files.example.com/records.csv',
                'expectedTarget' => 'ftp://files.example.com/records.csv'
            ],
            'Http scheme without a host'      => ['location' => 'http:g', 'expectedTarget' => 'http:g'],
            'Relative path without a host'    => ['location' => 'http:a/../g', 'expectedTarget' => 'http:g'],
            'Https scheme with an empty host' => [
                'location'       => 'https:///records',
                'expectedTarget' => 'https:///records'
            ],
            'Port out of range'               => [
                'location'       => 'https://api.example.com:99999/x',
                'expectedTarget' => 'https://api.example.com:99999/x'
            ],
            'Unclosed IPv6 host'              => ['location' => 'https://[::1/x', 'expectedTarget' => 'https://[::1/x']
        ];
    }

    public static function unnamedMethods(): array
    {
        return [
            'Custom method'    => ['method' => 'PROPFIND'],
            'Lowercase method' => ['method' => 'get']
        ];
    }

    public static function followedStatuses(): array
    {
        return [
            'Moved permanently'  => ['status' => 301],
            'Found'              => ['status' => 302],
            'See other'          => ['status' => 303],
            'Temporary redirect' => ['status' => 307],
            'Permanent redirect' => ['status' => 308]
        ];
    }

    public static function refusedDowngrades(): array
    {
        return [
            'https to http'                       => [
                'url'       => 'https://api.example.com/v1/records',
                'policy'    => RedirectPolicy::upTo(maxHops: 5)->withoutDowngrade(),
                'locations' => ['http://api.example.com/v1/records']
            ],
            'http to https to http'               => [
                'url'       => 'http://api.example.com/v1/records',
                'policy'    => RedirectPolicy::upTo(maxHops: 5)->withoutDowngrade(),
                'locations' => ['https://api.example.com/v1/records', 'http://api.example.com/v1/records']
            ],
            'http to http under https only'       => [
                'url'       => 'http://api.example.com/v1/records',
                'policy'    => RedirectPolicy::upTo(maxHops: 5)->httpsOnly()->withoutDowngrade(),
                'locations' => ['http://api.example.com/v2/records']
            ],
            'http to http under https only after' => [
                'url'       => 'http://api.example.com/v1/records',
                'policy'    => RedirectPolicy::upTo(maxHops: 5)->withoutDowngrade()->httpsOnly(),
                'locations' => ['http://api.example.com/v2/records']
            ]
        ];
    }

    public static function unrewindableRedirects(): array
    {
        return [
            'Moved permanently answering a POST'  => ['status' => 301, 'method' => 'POST'],
            'Found answering a POST'              => ['status' => 302, 'method' => 'POST'],
            'See other answering a HEAD'          => ['status' => 303, 'method' => 'HEAD'],
            'Temporary redirect answering a POST' => ['status' => 307, 'method' => 'POST'],
            'Permanent redirect answering a PUT'  => ['status' => 308, 'method' => 'PUT']
        ];
    }

    public static function credentialHeaderOrigins(): array
    {
        return [
            'same origin'    => ['/v2/records', ['X-Trace', 'X-Api-Key', 'X-Signature', 'Authorization']],
            'another origin' => ['https://files.example.com/records', ['X-Trace']]
        ];
    }
}
