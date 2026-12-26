# Http

[![License](https://img.shields.io/badge/license-MIT-green)](https://github.com/tiny-blocks/http/blob/main/LICENSE)

* [Overview](#overview)
* [Installation](#installation)
* [How to use](#how-to-use)
    + [Server](#server)
        - [Reading a request](#reading-a-request)
        - [Creating a response](#creating-a-response)
        - [Adding headers and cache control](#adding-headers-and-cache-control)
        - [Setting cookies](#setting-cookies)
        - [Adding pagination links](#adding-pagination-links)
        - [Reading the client address behind a proxy](#reading-the-client-address-behind-a-proxy)
    + [Client](#client)
        - [Configuring the client](#configuring-the-client)
        - [Sending a request](#sending-a-request)
        - [Sending a form](#sending-a-form)
        - [Setting request headers](#setting-request-headers)
        - [Reading the response](#reading-the-response)
        - [Limiting and streaming the response body](#limiting-and-streaming-the-response-body)
        - [Handling failures](#handling-failures)
        - [Following redirects](#following-redirects)
        - [Setting headers that change over time](#setting-headers-that-change-over-time)
        - [Testing without a network](#testing-without-a-network)
        - [Writing your own transport](#writing-your-own-transport)
    + [Retries](#retries)
        - [Retrying failed requests](#retrying-failed-requests)
        - [Waiting between attempts](#waiting-between-attempts)
        - [Observing failed attempts](#observing-failed-attempts)
        - [Retrying interrupted responses](#retrying-interrupted-responses)
    + [Status codes and methods](#status-codes-and-methods)
* [FAQ](#faq)
* [License](#license)
* [Contributing](#contributing)

## Overview

Typed HTTP for PHP, on top of the PSR interfaces. On the server side, it reads a PSR-7 request into typed values and
creates PSR-7 responses with status, headers, and cookies. On the client side, it sends requests through any PSR-18
client and adds retries, redirects, and typed failures.

It is not a framework, a router, or a network client. Bring the PSR-7 request from your framework, and a PSR-18 client
such as Guzzle to send requests.

## Installation

```bash
composer require tiny-blocks/http
```

## How to use

The examples use `guzzlehttp/guzzle` as the PSR-18 client, and its PSR-7 messages and PSR-17 factory. Any other
implementation works.

### Server

#### Reading a request

`TinyBlocks\Http\Server\Request` wraps the PSR-7 request of your framework. `decode()` gives the route parameters, the
query, and the body as typed values.

```php
<?php

declare(strict_types=1);

use GuzzleHttp\Psr7\ServerRequest;
use TinyBlocks\Http\Server\Request;

# Stands for the request your framework gives to the handler.
$psrRequest = new ServerRequest('PUT', '/charges/42', ['X-Trace-Id' => 'abc-123'], '{"amount":12.5}')
    ->withQueryParams(['notify' => '1'])
    ->withAttribute('id', '42');

$request = Request::from(request: $psrRequest);
$decoded = $request->decode();

$decoded->uri()->route()->get(key: 'id')->toInteger();               # 42
$decoded->uri()->queryParameters()->get(key: 'notify')->toBoolean(); # true
$decoded->body()->get(key: 'amount')->toFloat();                     # 12.5

$request->method();                                # Method::PUT
$request->header(name: 'x-trace-id')?->toString(); # "abc-123"
$request->headers()->has(name: 'X-Trace-Id');      # true
$request->rawBody();                               # {"amount":12.5}
```

Every value is an `Attribute`. It never throws, and gives an empty value when the key is absent or cannot be converted,
so validate what your application requires:

| Method        | When absent or not convertible |
|---------------|--------------------------------|
| `toString()`  | `""`                           |
| `toInteger()` | `0`                            |
| `toFloat()`   | `0.0`                          |
| `toBoolean()` | `false`                        |
| `toArray()`   | `[]`                           |

- `toBoolean()` follows the PHP conversion, so the text `"false"` is `true`.
- An integer above `PHP_INT_MAX` keeps every digit in `toString()`, and is `0` in `toInteger()`.
- The body is read as JSON, or as a form when the `Content-Type` is `application/x-www-form-urlencoded` or
  `multipart/form-data`. A body that cannot be decoded is empty, not an error.
- `body()->toArray()` and `queryParameters()->toArray()` return everything at once. `route()->only(keys: ['id'])`
  returns several route parameters by name.
- Route parameters are found where common frameworks put them in the PSR-7 attributes. For another attribute, give its
  name in `route(name: 'my_route')`.
- `rawBody()` returns the exact bytes received, to verify a signature. `query()` reads the query without decoding the
  body.
- `method()` raises `MethodIsUnknown` for a method outside the `Method` enum, such as `PROPFIND`.
- `decode()` decodes the body on each call, so keep the result.

#### Creating a response

`Server\Response` creates a PSR-7 response. The body is written as JSON with
`Content-Type: application/json; charset=utf-8`, except a string, which is written as it is.

```php
<?php

declare(strict_types=1);

use TinyBlocks\Http\Code;
use TinyBlocks\Http\Server\Response;

$response = Response::created(body: ['id' => 42]);

$response->getStatusCode();   # 201
(string)$response->getBody(); # {"id":42}

Response::noContent();
Response::from(body: ['error' => 'Slow down.'], code: Code::TOO_MANY_REQUESTS);
```

| Status | Method                 | Status | Method                  |
|--------|------------------------|--------|-------------------------|
| 200    | `ok()`                 | 404    | `notFound()`            |
| 201    | `created()`            | 409    | `conflict()`            |
| 202    | `accepted()`           | 422    | `unprocessableEntity()` |
| 204    | `noContent()`, no body | 500    | `internalServerError()` |
| 400    | `badRequest()`         | 502    | `badGateway()`          |
| 401    | `unauthorized()`       | 503    | `serviceUnavailable()`  |
| 403    | `forbidden()`          | Other  | `from()`                |

The body can be an array, a scalar, an enum, a `Serializable` of
[tiny-blocks/mapper](https://github.com/tiny-blocks/mapper), or null for an empty body. Any other object raises
`BodyTypeIsUnsupported`, and a value JSON cannot represent, such as `NAN`, raises `ResponseBodyIsNotEncodable`.

The result has every PSR-7 method. `withStatus()` raises `StatusCodeIsOutOfRange` outside 100 to 599, and
`withProtocolVersion()` raises `ProtocolVersionIsUnsupported` for anything but HTTP 1.0, 1.1, 2, and 3.

#### Adding headers and cache control

Every method of `Server\Response` takes any number of `Headerable` after the body. For a header without a class of its
own, use the PSR-7 `withHeader()`.

```php
<?php

declare(strict_types=1);

use TinyBlocks\Http\CacheControl;
use TinyBlocks\Http\Charset;
use TinyBlocks\Http\ContentType;
use TinyBlocks\Http\MaxAge;
use TinyBlocks\Http\ResponseCacheDirectives;
use TinyBlocks\Http\Server\Response;

$cacheControl = CacheControl::fromResponseDirectives(
    ResponseCacheDirectives::maxAge(maxAgeInWholeSeconds: MaxAge::ONE_HOUR),
    ResponseCacheDirectives::mustRevalidate()
);

$response = Response::ok('<h1>Hello</h1>', ContentType::textHtml(charset: Charset::UTF_8), $cacheControl)
    ->withHeader('X-Trace-Id', 'abc-123');

$response->getHeaderLine('Content-Type');  # text/html; charset=utf-8
$response->getHeaderLine('Cache-Control'); # max-age=3600, must-revalidate
```

| Class                     | Values                                                                                                                                                                   |
|---------------------------|--------------------------------------------------------------------------------------------------------------------------------------------------------------------------|
| `ContentType`             | `applicationJson()`, `applicationFormUrlencoded()`, `applicationOctetStream()`, `applicationPdf()`, `textHtml()`, `textPlain()`. `mimeType()` gives the `MimeType` case. |
| `Charset`                 | The optional charset of a `ContentType`, such as `UTF_8` and `ISO_8859_1`.                                                                                               |
| `ResponseCacheDirectives` | `maxAge()`, `noCache()`, `noStore()`, `noTransform()`, `mustRevalidate()`, `proxyRevalidate()`, `staleIfError()`.                                                        |
| `MaxAge`                  | `ONE_MINUTE`, `FIVE_MINUTES`, `TEN_MINUTES`, `ONE_HOUR`, `ONE_DAY`, `ONE_WEEK`, `THIRTY_DAYS`, `ONE_YEAR`, or a number of seconds.                                       |

A header name or value that would break the message, such as one with a line break, raises `HeaderNameIsInvalid` or
`HeaderValueIsInvalid`. Headers that belong to the web server, such as `Connection` and `Transfer-Encoding`, raise
`HeaderIsConnectionSpecific`.

#### Setting cookies

`Cookie` is a `Headerable`. Several cookies can go in the same response.

```php
<?php

declare(strict_types=1);

use TinyBlocks\Http\Cookie;
use TinyBlocks\Http\MaxAge;
use TinyBlocks\Http\SameSite;
use TinyBlocks\Http\Server\Response;

$session = Cookie::create(name: 'session', value: 'abc123')
    ->secure()
    ->httpOnly()
    ->withPath(path: '/')
    ->withMaxAge(seconds: MaxAge::ONE_WEEK)
    ->withSameSite(sameSite: SameSite::STRICT);

Response::ok(['ok' => true], $session)->getHeaderLine('Set-Cookie');
# session=abc123; Max-Age=604800; Path=/; Secure; HttpOnly; SameSite=Strict

# To delete a cookie, use the same path and domain it was created with.
Response::noContent(Cookie::expire(name: 'session')->withPath(path: '/'));
```

- A cookie has no protection until you ask for it. Use `secure()` and `httpOnly()` for anything that identifies a user.
- `SameSite::NONE` turns `secure()` on, because browsers refuse the cookie without it.
- `withMaxAge()` and `withExpires()` replace each other. The last call wins.
- `withDomain()`, `withValue()`, and `partitioned()` complete the attributes.
- A name, value, path, or domain with a forbidden character raises an `InvalidArgumentException`. Encode a value that
  can have spaces, commas, semicolons, or quotes.

#### Adding pagination links

`Link` writes the `Link` header of RFC 8288. The relations are `FIRST`, `PREVIOUS`, `NEXT`, `LAST`, and `SELF`.

```php
<?php

declare(strict_types=1);

use TinyBlocks\Http\Link;
use TinyBlocks\Http\LinkRelation;
use TinyBlocks\Http\Server\Response;

$links = Link::to(uri: 'https://api.example.com/items?page=1', relation: LinkRelation::PREVIOUS)
    ->and(uri: 'https://api.example.com/items?page=3', relation: LinkRelation::NEXT);

Response::ok(['data' => []], $links)->getHeaderLine('Link');
# <https://api.example.com/items?page=1>; rel="prev", <https://api.example.com/items?page=3>; rel="next"
```

An empty URI, or one with a line break or an angle bracket, raises `LinkUriIsInvalid`.

#### Reading the client address behind a proxy

`Forwarded` reads the `Forwarded` header of RFC 7239, where each proxy adds an element at the end.

> [!WARNING]
> A client can send this header with any address. Only the elements added by your own proxies can be trusted, so count
> from the end, by the number of proxies you control. Never take this number from the request.

```php
<?php

declare(strict_types=1);

use GuzzleHttp\Psr7\ServerRequest;
use TinyBlocks\Http\Forwarded;

$psrRequest = new ServerRequest('GET', '/', [
    'Forwarded' => 'for=203.0.113.9, for="192.0.2.43:47011";proto=https'
]);

# One proxy of ours adds one element. The first element was written by the client.
$element = Forwarded::fromMessage(message: $psrRequest)->hopFromEnd(position: 1);

$element?->for()?->address(); # "192.0.2.43"
$element?->for()?->port();    # 47011
$element?->proto();           # "https"
```

- The application must be reachable only through those proxies, and each one must always add its element.
- `hopFromEnd()` returns null when there is no element at that position.
- An element has `for()`, `by()`, `host()`, and `proto()`, each one null when absent. `address()` is null for an
  `unknown` or hidden node, which `isUnknown()` and `isObfuscated()` tell apart.
- `elements()` returns all of them, for logs only.
- A header that does not follow the RFC, or above 8192 bytes or 64 elements, raises `ForwardedIsInvalid`.

If your application is the proxy, append an element. `Forwarded` is a `Headerable`, so it goes in the headers of the
outbound request:

```php
<?php

declare(strict_types=1);

use TinyBlocks\Http\Forwarded;
use TinyBlocks\Http\ForwardedElement;
use TinyBlocks\Http\ForwardedNode;
use TinyBlocks\Http\Headers;

$element = ForwardedElement::of(for: ForwardedNode::of(address: '2001:db8::17')->withPort(port: 47011))
    ->withBy(node: ForwardedNode::from(value: '_edge'))
    ->withHost(host: 'api.example.com')
    ->withProto(proto: 'https');

$forwarded = Forwarded::from(value: 'for=203.0.113.9')->and(element: $element);

Headers::from($forwarded)->get(name: 'Forwarded');
# for="203.0.113.9", for="[2001:db8::17]:47011";by="_edge";host="api.example.com";proto="https"
```

To drop what the client sent, start from `Forwarded::of(element: $element)`.

### Client

#### Configuring the client

`Http` sends requests to one base URL through a `Transport`. `NetworkTransport` is the one for real calls, over a
PSR-18 client and a PSR-17 factory.

```php
<?php

declare(strict_types=1);

use GuzzleHttp\Client;
use GuzzleHttp\Psr7\HttpFactory;
use TinyBlocks\Http\BaseUrlSchemes;
use TinyBlocks\Http\Client\Transports\NetworkTransport;
use TinyBlocks\Http\Headers;
use TinyBlocks\Http\Http;

$client = new Client(config: ['timeout' => 30, 'connect_timeout' => 5]);

$http = Http::create()
    ->withBaseUrl(url: 'https://api.example.com/v1')
    ->withTransport(transport: NetworkTransport::with(client: $client, factory: new HttpFactory()))
    ->withBaseUrlSchemes(schemes: BaseUrlSchemes::HTTPS_ONLY)
    ->withDefaultHeaders(headers: Headers::fromArray(entries: ['Authorization' => 'Bearer token']))
    ->build();
```

> [!WARNING]
> Set the timeouts on the PSR-18 client. This library has no timeout of its own, and Guzzle has no total timeout by
> default.

- The base URL and the transport are required. `build()` raises `HttpConfigurationInvalid` without one of them.
- A base URL that is not `http` or `https` raises `BaseUrlIsInvalid`. With `HTTPS_ONLY`, `build()` raises
  `BaseUrlIsNotHttps` for an `http` one. The default is `HTTP_AND_HTTPS`.
- `Http::with(baseUrl: ..., transport: ..., defaultHeaders: ...)` does the same in one call, without the scheme option.

#### Sending a request

`Client\Request` has `get()`, `post()`, `put()`, `patch()`, `delete()`, and `head()`. The URL is relative to the base
URL, and an array body is sent as JSON. This example uses `InMemoryTransport`, which returns prepared responses,
so it runs without a network.

```php
<?php

declare(strict_types=1);

use TinyBlocks\Http\Client\Request;
use TinyBlocks\Http\Client\Response;
use TinyBlocks\Http\Client\Transports\InMemoryTransport;
use TinyBlocks\Http\Code;
use TinyBlocks\Http\Http;

$transport = InMemoryTransport::with(responses: [
    Response::with(code: Code::CREATED, body: ['id' => 'ch_1']),
    Response::with(code: Code::OK, body: ['data' => []])
]);

$http = Http::with(baseUrl: 'https://api.example.com/v1', transport: $transport);

$response = $http->send(request: Request::post(url: '/charges', body: ['amount' => 1000]));

$response->statusCode();                       # 201
$response->body()->get(key: 'id')->toString(); # "ch_1"

$http->send(request: Request::get(url: '/charges', queryParameters: ['status' => 'paid', 'limit' => 50]));

$transport->lastReceivedRequest()?->url(); # https://api.example.com/v1/charges?status=paid&limit=50
```

- `Request::for(url: ..., method: Method::OPTIONS)` covers the other methods. `delete()` takes no body, so use `for()`
  when the server expects one.
- The URL is sent as given. Encode a value you put in the path with `rawurlencode()`.
- A URL with a scheme or a host raises `MalformedPath`, so a request cannot leave the base URL.
- A body JSON cannot represent raises `RequestBodyIsNotEncodable` when it is sent.
- A request is immutable. `withUrl()`, `withHeader()`, `withMergedHeaders()`, `withQueryParameters()`, and
  `withFormBody()` return a copy.

#### Sending a form

`withFormBody()` sends the body as `application/x-www-form-urlencoded` and sets the `Content-Type`.

```php
$request = Request::post(url: '/oauth/token')->withFormBody(fields: ['scope' => 'read write', 'force' => true]);

$request->encodedBody(); # scope=read+write&force=1
```

`true` and `false` are sent as `1` and `0`, and a null field or an empty array is left out. Setting only the
`Content-Type` header by hand does not change the body, which stays JSON.

#### Setting request headers

Give the headers in the request with `Headers`. It takes the classes of the library and your own `Headerable`.

```php
<?php

declare(strict_types=1);

use TinyBlocks\Http\Client\Request;
use TinyBlocks\Http\Headerable;
use TinyBlocks\Http\Headers;
use TinyBlocks\Http\UserAgent;

final readonly class IdempotencyKey implements Headerable
{
    public function __construct(private string $value)
    {
    }

    public function toArray(): array
    {
        return ['Idempotency-Key' => $this->value];
    }
}

$headers = Headers::from(UserAgent::from(product: 'MyApp', version: '1.2.3'), new IdempotencyKey(value: 'order-42'));

$request = Request::post(url: '/charges', body: ['amount' => 1000], headers: $headers)
    ->withHeader(name: 'X-Trace-Id', value: 'abc-123');

$request->headers()->toArray();
# ['User-Agent' => 'MyApp/1.2.3', 'Idempotency-Key' => 'order-42', 'X-Trace-Id' => 'abc-123']
```

A header of the request wins over a default header of the client, and both win over the JSON defaults, which are
`Accept: application/json` and `Content-Type: application/json`. Names are not case-sensitive. The version of
`UserAgent` is optional. An empty product raises `UserAgentProductIsEmpty`, and a slash in the product or a
control character raises `UserAgentValueIsInvalid`.

`Headers` is immutable. `with()` sets one header, `mergedWith()` adds only the missing ones, and
`Headers::fromMessage()` copies them from any PSR-7 message.

#### Reading the response

`send()` returns the response whatever its status. Check it, or call `orFail()` to have an exception when the status is
not 2xx.

```php
$charge = $http->send(request: Request::get(url: '/charges/ch_1'))->orFail()->bodyOrFail();

$charge->get(key: 'id')->toString(); # "ch_1"
```

| Method                     | Returns                                                                              |
|----------------------------|--------------------------------------------------------------------------------------|
| `orFail()`                 | The same response. Raises `HttpResponseUnsuccessful` when the status is not 2xx.     |
| `isSuccess()`, `isError()` | Whether the status is 200 to 299, or 400 to 599.                                     |
| `statusCode()`             | The status as an integer.                                                            |
| `code()`                   | The `Code` case. Raises `StatusCodeIsUnnamed` for one it does not have, as `520`.    |
| `body()`                   | The decoded JSON. Empty when the content is not JSON, such as an HTML error page.    |
| `bodyOrFail()`             | The decoded JSON. Raises `ResponseBodyIsNotJson` when the content is not JSON.       |
| `content()`                | The body as text, for CSV and other formats.                                         |
| `headers()`                | `Headers`, with `get()`, `has()`, `attribute()`, and `toArray()`.                    |
| `stream()`, `close()`      | The body as a PSR-7 stream, and its end.                                             |
| `raw()`                    | The PSR-7 response. `SynthesizedResponseHasNoRaw` for one made by hand, as in tests. |

#### Limiting and streaming the response body

A body is read into memory up to 16 MiB, and a larger one raises `ResponseBodyTooLarge`. Change the limit with
`maxBytes` in `NetworkTransport::with(...)`.

For larger bodies, use `NetworkTransport::streaming(...)` and read the stream in parts. The PSR-18 client must stream
too, which in Guzzle is the `stream` option.

```php
<?php

declare(strict_types=1);

use GuzzleHttp\Client;
use GuzzleHttp\Psr7\HttpFactory;
use TinyBlocks\Http\Client\Request;
use TinyBlocks\Http\Client\Transports\NetworkTransport;
use TinyBlocks\Http\Http;

$client = new Client(config: ['stream' => true, 'timeout' => 600, 'connect_timeout' => 5]);

$http = Http::with(
    baseUrl: 'https://files.example.com',
    transport: NetworkTransport::streaming(client: $client, factory: new HttpFactory())
);

$response = $http->send(request: Request::get(url: '/records.csv'))->orFail();

try {
    while (!$response->stream()->eof()) {
        echo $response->stream()->read(8192);
    }
} finally {
    $response->close();
}
```

`stream()` has no size limit. `content()` and `body()` still read the whole body under the limit and close the stream.
After that `stream()` raises `ResponseStreamIsConsumed`, and reading after `close()` raises `ResponseStreamIsClosed`.

#### Handling failures

Every failure that this library raises in `send()` and `orFail()` is an `HttpException`. Catch the specific ones first.
All the exceptions are in `TinyBlocks\Http\Exceptions`.

```php
<?php

declare(strict_types=1);

use TinyBlocks\Http\Client\Request;
use TinyBlocks\Http\Client\Response;
use TinyBlocks\Http\Client\Transports\InMemoryTransport;
use TinyBlocks\Http\Code;
use TinyBlocks\Http\Exceptions\HttpException;
use TinyBlocks\Http\Exceptions\HttpResponseUnsuccessful;
use TinyBlocks\Http\Exceptions\TransportFailure;
use TinyBlocks\Http\Http;

$declined = Response::with(code: Code::PAYMENT_REQUIRED, body: ['reason' => 'card_declined']);
$http = Http::with(baseUrl: 'https://api.example.com', transport: InMemoryTransport::with(responses: [$declined]));

try {
    $http->send(request: Request::post(url: '/charges', body: ['amount' => 1000]))->orFail();
} catch (HttpResponseUnsuccessful $exception) {
    # The server answered with an error status.
    echo $exception->statusCode(), ' ', $exception->body()->get(key: 'reason')->toString(); # 402 card_declined
} catch (TransportFailure $exception) {
    # No complete answer arrived. A POST may still have been processed by the server.
    echo $exception->method()->value, ' ', $exception->reason();
} catch (HttpException $exception) {
    # Any other failure, such as an invalid path or a refused redirect.
    echo $exception->getMessage();
}
```

| Exception                  | Cause                                                                     |
|----------------------------|---------------------------------------------------------------------------|
| `HttpNetworkFailed`        | A `TransportFailure`. DNS, refused connection, timeout.                   |
| `HttpRequestInvalid`       | A `TransportFailure`. The PSR-18 client refused or could not complete it. |
| `HttpRequestFailed`        | A `TransportFailure`. Any other failure of the PSR-18 client.             |
| `HttpResponseUnsuccessful` | `orFail()` on a status that is not 2xx.                                   |
| `MalformedPath`            | The URL of the request has a scheme, a host, or a control character.      |
| `ResponseBodyTooLarge`     | The body is above the limit.                                              |
| `RedirectLimitExceeded`    | More redirects than the policy allows. Not a `TransportFailure`.          |
| `RedirectTargetRefused`    | A redirect to a target the policy refuses. Not a `TransportFailure`.      |

Messages and `reason()` are safe to log, because URLs are written without user, password, query, and fragment. `url()`,
`getRequest()` and the message of `getPrevious()` can have the complete URL, so keep them out of logs.

#### Following redirects

A redirect is returned as a response and is not followed. `RedirectPolicy` follows it, for the statuses 301, 302, 303,
307, and 308.

```php
<?php

declare(strict_types=1);

use GuzzleHttp\Client;
use GuzzleHttp\Psr7\HttpFactory;
use TinyBlocks\Http\Client\RedirectPolicy;
use TinyBlocks\Http\Client\Transports\NetworkTransport;
use TinyBlocks\Http\Http;

$factory = new HttpFactory();

$client = RedirectPolicy::upTo(maxHops: 5)
    ->httpsOnly()
    ->withCredentialHeaders('X-Api-Key')
    ->applyTo(client: new Client(config: ['timeout' => 30, 'connect_timeout' => 5]), factory: $factory);

$http = Http::with(
    baseUrl: 'https://api.example.com',
    transport: NetworkTransport::with(client: $client, factory: $factory)
);
```

> [!WARNING]
> When a redirect goes to another scheme, host, or port, only `Authorization`, `Proxy-Authorization`, and `Cookie` are
> removed. Name your own secret headers in `withCredentialHeaders(...)`, or they reach the other server.

- Apply the policy to the client closest to the network, and put the other decorators around it. A decorator beneath it
  sets its headers again on every hop.
- A 303 is followed with a `GET` without a body. The other statuses repeat the method and the body, to another server
  too.
- `httpsOnly()` refuses every `http` target. `withoutDowngrade()` refuses only going from `https` to `http`. Without
  them, both are followed.
- One redirect above the limit raises `RedirectLimitExceeded`, and a refused target raises `RedirectTargetRefused`.
- Turn off the redirects of the PSR-18 client itself. Guzzle already leaves them off when it is used through PSR-18.

#### Setting headers that change over time

`Client\HeaderSettingClient` decorates a PSR-18 client and reads each value again on every request. Use it for a token
that is renewed or a correlation identifier. It replaces the header of the request, and an empty value leaves it as it
is.

```php
$client = HeaderSettingClient::with(client: $psr18Client, headerValues: [
    'Authorization' => static fn(): string => sprintf('Bearer %s', $tokens->current())
]);
```

#### Testing without a network

Give `InMemoryTransport` to the code under test, as in [Sending a request](#sending-a-request). It returns the prepared
responses in order, and one request more than them raises `NoMoreResponses`. Assert on the requests it received:

| Method                                           | Use                                             |
|--------------------------------------------------|-------------------------------------------------|
| `Response::with(code: ..., body: ...)`           | Prepares a JSON response.                       |
| `Response::withContent(code: ..., content: ...)` | Prepares a response with any text, such as CSV. |
| `lastReceivedRequest()`                          | The last request, or null.                      |
| `receivedRequests()`                             | Every request, in order.                        |

A received request gives back what was sent with `url()`, `method()`, `headers()`, `body()`, and `encodedBody()`. The
query is already part of `url()`. To compare responses, compare `content()` or `body()`, because two equal `Response`
objects can differ after `body()` is called.

#### Writing your own transport

Implement `Transport` to add behavior around every request, or to send it in another way. Build the result with
`Response::from(...)` when you have a PSR-7 response, or `Response::streamed(...)` to leave its body unread.
To create a PSR-7 request, `$request->headers()->applyTo(message: $psrRequest)` copies the headers, and `encodedBody()`
gives the body to send.

```php
<?php

declare(strict_types=1);

use TinyBlocks\Http\Client\Request;
use TinyBlocks\Http\Client\Response;
use TinyBlocks\Http\Client\Transport;

final readonly class TracingTransport implements Transport
{
    public function __construct(private Transport $inner)
    {
    }

    public function send(Request $request): Response
    {
        $response = $this->inner->send(request: $request);

        echo $request->method()->value, ' ', $response->statusCode();

        return $response;
    }
}
```

### Retries

#### Retrying failed requests

`RetryingClient` decorates a PSR-18 client and sends a request again after a network failure, a 5xx, or a 408.

> [!WARNING]
> Every method is retried by default, `POST` and `PATCH` included. A request that failed may already have been
> processed, so a retried `POST` can create a second charge. Use `withIdempotentRequestsOnly()` unless every request is
> safe to repeat.

```php
<?php

declare(strict_types=1);

use GuzzleHttp\Client;
use GuzzleHttp\Psr7\HttpFactory;
use TinyBlocks\Http\Client\Resilience\FixedDelay;
use TinyBlocks\Http\Client\Resilience\RetryAfter;
use TinyBlocks\Http\Client\Resilience\RetryingClient;
use TinyBlocks\Http\Client\Transports\NetworkTransport;
use TinyBlocks\Http\Http;

$client = RetryingClient::create()
    ->withClient(client: new Client(config: ['timeout' => 10, 'connect_timeout' => 5]))
    ->withBackoff(backoff: FixedDelay::ofMicroseconds(microseconds: 500000))
    ->withRetryAfter(retryAfter: RetryAfter::upTo(seconds: 30))
    ->withMaxAttempts(maxAttempts: 3)
    ->withIdempotentRequestsOnly()
    ->build();

$http = Http::with(
    baseUrl: 'https://api.example.com',
    transport: NetworkTransport::with(client: $client, factory: new HttpFactory())
);
```

`withIdempotentRequestsOnly()` retries `GET`, `HEAD`, `PUT`, `DELETE`, `OPTIONS`, `TRACE`, and any request with an
`Idempotency-Key` header, which the server must support.

| Method                         | Default                                                        |
|--------------------------------|----------------------------------------------------------------|
| `withClient()`                 | None. `build()` raises `ClientNotConfigured` without it.       |
| `withMaxAttempts()`            | 3, counting the first attempt.                                 |
| `withIdempotentRequestsOnly()` | Off. Every method is retried.                                  |
| `withBackoff()`                | `ExponentialBackoff` from 100 ms.                              |
| `withRetryAfter()`             | The `Retry-After` header is ignored, and a 429 is not retried. |
| `withListener()`               | Failed attempts are not reported.                              |
| `withSleeper()`                | `SystemSleeper`, which blocks the process.                     |
| `withClock()`                  | The system `MonotonicClock`, which measures each attempt.      |

When the attempts end, the last response is returned or the last failure is raised. The timeout of the client is for
each attempt, so the total time can reach the attempts times the timeout, plus the waits. A request whose body cannot
be rewound is sent once.

#### Waiting between attempts

`ExponentialBackoff` doubles the wait on each attempt, from 100 ms, with up to 30 percent of random variation
in both directions. `ExponentialBackoff::with(randomizer: ...)` creates one. `FixedDelay` always waits the same.
Implement `Backoff` for another rule.

`RetryAfter` waits what the server asks in the `Retry-After` header of a 429 or a 503, up to a maximum, and makes a 429
be retried. A response without the header waits the backoff.

- A negative maximum in `upTo()` raises `RetryAfterMaximumIsNegative`.
- `RetryAfter::withClock(...)` takes a `WallClock` of [tiny-blocks/time](https://github.com/tiny-blocks/time), to test
  a header that has a date. `Client\Resilience\WallClock` extends that interface.
- In a coroutine runtime, `SystemSleeper::using(pauseSeconds: ..., pauseMicroseconds: ...)` takes the pause functions of
  the runtime, so the wait does not block the process. Implement `Sleeper` to skip the wait in tests.

#### Observing failed attempts

A `RetryListener` receives every failed attempt, the last one included. Successful attempts are not reported.

```php
<?php

declare(strict_types=1);

use GuzzleHttp\Client;
use Psr\Http\Message\RequestInterface;
use TinyBlocks\Http\Client\Resilience\AttemptOutcome;
use TinyBlocks\Http\Client\Resilience\RetryingClient;
use TinyBlocks\Http\Client\Resilience\RetryListener;
use TinyBlocks\Time\Elapsed;

final readonly class PrintingRetryListener implements RetryListener
{
    public function attemptFailed(
        Elapsed $elapsed,
        AttemptOutcome $outcome,
        RequestInterface $request,
        int $attemptNumber
    ): void {
        # Such as: attempt 1 of /charges: 5xx in 12.4 ms
        printf(
            'attempt %d of %s: %s in %s ms',
            $attemptNumber,
            $request->getUri()->getPath(),
            $outcome->value,
            $elapsed->toMilliseconds()
        );
    }
}

$client = RetryingClient::create()
    ->withClient(client: new Client(config: ['timeout' => 10, 'connect_timeout' => 5]))
    ->withListener(listener: new PrintingRetryListener())
    ->withIdempotentRequestsOnly()
    ->build();
```

| `AttemptOutcome`   | Cause                                                   | Retried                       |
|--------------------|---------------------------------------------------------|-------------------------------|
| `TIMEOUT`          | A network failure by timeout, or a 408 or 504 response. | Yes                           |
| `CONNECTION_RESET` | Any other network failure.                              | Yes                           |
| `SERVER_ERROR`     | Any other 5xx response.                                 | Yes                           |
| `CLIENT_ERROR`     | Any other 4xx response.                                 | Only a 429, with `RetryAfter` |

#### Retrying interrupted responses

Guzzle does not report a connection lost in the middle of the response body as a network failure, so it is not retried.
Put `Client\Resilience\InterruptionDetectingClient` around the Guzzle client to retry it. It needs Guzzle 8.3 or later.

```php
$client = RetryingClient::create()
    ->withClient(client: InterruptionDetectingClient::from(client: $guzzle))
    ->build();
```

The server had already answered, so it may have processed the request. Use `withIdempotentRequestsOnly()` here too.
After the last attempt the failure is a `ResponseInterrupted`, which `Http` raises as `HttpNetworkFailed`. A body read
with the `stream` option of Guzzle is not covered.

### Status codes and methods

`Code` is an enum with the HTTP status codes, and `Method` one with the HTTP methods.

```php
<?php

declare(strict_types=1);

use TinyBlocks\Http\Code;
use TinyBlocks\Http\Method;

Code::NOT_FOUND->value;           # 404
Code::NOT_FOUND->message();       # "Not Found"
Code::NOT_FOUND->isClientError(); # true

Code::isSuccessCode(code: 299);   # true, by range, even without a case for it
Code::tryFromNullable(code: 299); # null

Method::PUT->isSafe();            # false
Method::PUT->isIdempotent();      # true
```

`Code` also has `isSuccess()`, `isRedirection()`, `isError()`, `isServerError()`, `isTimeout()`, `isInformational()`,
and the static `isErrorCode()` and `isValidCode()`.

## FAQ

### 01. In which order do the client decorators go?

From the network outward: `RedirectPolicy`, then `HeaderSettingClient`, then `RetryingClient`, which goes into
`NetworkTransport`. Each redirect then leaves without the secrets of another server, and each retry reads the headers
again. `InterruptionDetectingClient` goes directly around the Guzzle client, beneath all of them.

### 02. Can I use the decorators without `Http`?

Yes. `RetryingClient`, `HeaderSettingClient`, `InterruptionDetectingClient`, and the result of `RedirectPolicy` are
PSR-18 clients, so any code that takes a `ClientInterface` accepts them.

## License

**Http** is licensed under [MIT](LICENSE).

## Contributing

Please follow the [contributing guidelines](https://github.com/tiny-blocks/.github/blob/main/CONTRIBUTING.md) to
contribute to the project.
