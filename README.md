# Http

[![License](https://img.shields.io/badge/license-MIT-green)](https://github.com/tiny-blocks/http/blob/main/LICENSE)

* [Overview](#overview)
* [Installation](#installation)
* [How to use](#how-to-use)
    + [Server](#server)
        - [Decoding a request](#decoding-a-request)
        - [Reading the Forwarded header](#reading-the-forwarded-header)
        - [Creating a response](#creating-a-response)
        - [Named max-age values](#named-max-age-values)
        - [Pagination links](#pagination-links)
        - [Setting cookies](#setting-cookies)
        - [Status code](#status-code)
    + [Client](#client)
        - [Building Http with a PSR-18 client and PSR-17 factories](#building-http-with-a-psr-18-client-and-psr-17-factories)
        - [Accepting https only](#accepting-https-only)
        - [Making a request](#making-a-request)
        - [Sending a form](#sending-a-form)
        - [Reading the response](#reading-the-response)
        - [Query parameters](#query-parameters)
        - [Custom headers and content type](#custom-headers-and-content-type)
        - [Default headers](#default-headers)
        - [Setting the User-Agent](#setting-the-user-agent)
        - [Writing the Forwarded header](#writing-the-forwarded-header)
        - [Error handling](#error-handling)
        - [Retrying failed requests](#retrying-failed-requests)
        - [Retrying interrupted responses](#retrying-interrupted-responses)
        - [Backoff policies](#backoff-policies)
        - [Honoring Retry-After](#honoring-retry-after)
        - [Following redirects](#following-redirects)
        - [Setting outbound headers](#setting-outbound-headers)
        - [Configuring timeouts](#configuring-timeouts)
        - [Bounding the response body](#bounding-the-response-body)
        - [Reading raw and large bodies](#reading-raw-and-large-bodies)
        - [Testing with InMemoryTransport](#testing-with-inmemorytransport)
        - [Extending with custom transports](#extending-with-custom-transports)
* [FAQ](#faq)
* [License](#license)
* [Contributing](#contributing)

## Overview

The library covers both sides of an HTTP exchange:

- **Server side** (`TinyBlocks\Http\Server`) - decodes a PSR-7 `ServerRequestInterface` into typed accessors and builds
  outgoing `ResponseInterface` instances with cookies, cache-control, and status codes.
- **Client side** (`TinyBlocks\Http\Client`) - composes outbound requests, sends them through a `Transport` port backed
  by any PSR-18 client, and exposes responses with typed body and header access.
- **Client resilience** (`TinyBlocks\Http\Client\Resilience`) - decorates any PSR-18 client with retries, backoff
  policies, and notification of failed attempts, measuring each attempt with
  [tiny-blocks/time](https://github.com/tiny-blocks/time).

Shared primitives at `TinyBlocks\Http\`: `Method`, `Code`, `Headers`, `Headerable`, `ContentType`, `MimeType`,
`Charset`, `Cookie`, `SameSite`, `CacheControl`, `ResponseCacheDirectives`, `Link`, `LinkRelation`, `UserAgent`,
`Forwarded`, `ForwardedElement`, `ForwardedElements`, `ForwardedNode`, `BaseUrlSchemes`.

## Installation

```bash
composer require tiny-blocks/http
```

## How to use

### Server

#### Decoding a request

Wrap a PSR-7 `ServerRequestInterface` and read typed fields from the body, route parameters, and query string.

```php
<?php

declare(strict_types=1);

use Psr\Http\Message\ServerRequestInterface;
use TinyBlocks\Http\Server\Request;

/** @var ServerRequestInterface $psrRequest */
$decoded = Request::from(request: $psrRequest)->decode();

$id = $decoded->uri()->route()->get(key: 'id')->toInteger();
$sort = $decoded->uri()->queryParameters()->get(key: 'sort')->toString();
$name = $decoded->body()->get(key: 'name')->toString();
$amount = $decoded->body()->get(key: 'amount')->toFloat();
```

The `Content-Type` of the request decides how the body is decoded:

| `Content-Type`                      | Body                                                                                         |
|-------------------------------------|----------------------------------------------------------------------------------------------|
| `application/x-www-form-urlencoded` | The fields the PSR-7 request already parsed, or its raw content decoded when there are none. |
| `multipart/form-data`               | The fields the PSR-7 request already parsed.                                                 |
| Any other, or none                  | JSON. When the raw body is empty, the parsed body of the PSR-7 request.                      |

A JSON object or array is read as JSON even when the client declares it as a form, as `curl -d` does by default. A body
that cannot be decoded gives an empty `Body`. An integer above `PHP_INT_MAX` is kept as text, so `toString()`
returns every digit, and `toInteger()` returns `0` for it rather than another number. `decode()` reads and decodes the
body on every call, so keep the result.

To pull several route parameters in one call, `only(...)` returns a map of typed `Attribute`
instances keyed by name. A key with no matching route parameter resolves to an `Attribute`
wrapping `null` rather than being omitted:

```php
$attributes = $decoded->uri()->route()->only(keys: ['id', 'slug']);

$id = $attributes['id']->toInteger();
$slug = $attributes['slug']->toString();
```

The HTTP method is available as a typed `Method` enum:

```php
<?php

declare(strict_types=1);

use Psr\Http\Message\ServerRequestInterface;
use TinyBlocks\Http\Server\Request;

/** @var ServerRequestInterface $psrRequest */
$method = Request::from(request: $psrRequest)->method();
```

A method the enum does not name, such as `PROPFIND`, raises `MethodIsUnknown`.

`Server\Request` also exposes the headers, the query parameters, and the raw body directly, without decoding the
payload. `rawBody()` returns the exact bytes received (handy for verifying a signature) and rewinds seekable streams, so
a later `decode()` still observes the full body.

```php
<?php

declare(strict_types=1);

use Psr\Http\Message\ServerRequestInterface;
use TinyBlocks\Http\Server\Request;

/** @var ServerRequestInterface $psrRequest */
$request = Request::from(request: $psrRequest);

$contentType = $request->headers()->get(name: 'content-type'); # case-insensitive lookup
$trace = $request->header(name: 'X-Trace-Id');                 # typed Attribute, or null
$sort = $request->query()->get(key: 'sort')->toString();
$rawBody = $request->rawBody();                                 # exact bytes, undecoded
```

#### Reading the Forwarded header

`Forwarded` reads the [RFC 7239](https://www.rfc-editor.org/rfc/rfc7239) header a proxy adds to the request it
forwards. Each proxy appends an element after the ones it received, so the closest proxy comes last.

**The header can be forged.** A client sends any element it likes, and your proxies append theirs after it. The first
element is whatever the client wrote, so `Forwarded` has no `first()` and no `clientIp()`. Name the hop you trust with
`hopFromEnd(...)`, counting from the end. The position is the number of proxies you control that append an element, and
it comes from your infrastructure, never from the request:

```php
<?php

declare(strict_types=1);

use Psr\Http\Message\ServerRequestInterface;
use TinyBlocks\Http\Forwarded;

/** @var ServerRequestInterface $psrRequest */
$forwarded = Forwarded::fromMessage(message: $psrRequest);

# Forwarded: for=203.0.113.9, for="192.0.2.43:47011";proto=https
# One proxy of ours appends an element. The first element came from the client.
$element = $forwarded->hopFromEnd(position: 1);

$element?->for()?->address(); # "192.0.2.43"
$element?->for()?->port();    # 47011
$element?->proto();           # "https"
```

With two proxies of yours in a row, position 2 is what the outermost one appended, and its `for` node is the client
that connected to it. Trust it only when the application cannot be reached around those proxies and each of them always
appends its element. `hopFromEnd(...)` returns null when there is no element at that position.

`elements()` returns every one of them, for logs and diagnostics, as a `ForwardedElements`, a collection from
[tiny-blocks/collection](https://github.com/tiny-blocks/collection). Do not read an address from its first positions,
which the client can forge.

An element exposes `for()`, `by()`, `host()` and `proto()`, each one null when absent. Nodes, the values of `for` and
`by`, are one of:

| Node                       | `address()`      | `port()` | Predicate        |
|----------------------------|------------------|----------|------------------|
| IPv4 `192.0.2.43:80`       | `"192.0.2.43"`   | `80`     |                  |
| IPv6 `[2001:db8::17]:80`   | `"2001:db8::17"` | `80`     |                  |
| Unknown `unknown`          | null             | null     | `isUnknown()`    |
| Obfuscated `_hidden`       | null             | null     | `isObfuscated()` |

`port()` is null when the port is absent or obfuscated (`192.0.2.43:_https`), and `toString()` returns the node as
written.

Reading is strict. A header that does not follow the RFC raises `ForwardedIsInvalid`: a repeated parameter, a quote left
open, a node with a port or an IPv6 address left unquoted, a space around `;`, or a port outside 1 to 65535. The message
names the part that was refused and never carries its value. Parameter names are case-insensitive, unknown parameters
are kept, and empty list entries are skipped. `fromMessage(...)` reads every line of a repeated header on its own, and
`Forwarded::from(value: $value)` reads a single value. A request without the header gives a `Forwarded` without
elements.

Since the client writes part of the header, its size is limited: at most 8192 bytes and 64 elements over all of its
lines. A larger one raises `ForwardedIsInvalid` before any element is read. Appending with `and(...)` is not limited.

#### Creating a response

Each body-carrying helper returns a PSR-7 `ResponseInterface` and defaults to `application/json`. `noContent()` is
the exception: it has no payload to describe, so it declares no media type unless you pass one.

```php
<?php

declare(strict_types=1);

use TinyBlocks\Http\Server\Response;

Response::ok(body: ['message' => 'Resource created successfully.']);
Response::created(body: ['id' => 42]);
Response::noContent();
Response::notFound(body: ['error' => 'Resource not found.']);
```

For custom status codes, use `from(...)`:

```php
<?php

declare(strict_types=1);

use TinyBlocks\Http\Code;
use TinyBlocks\Http\Server\Response;

Response::from(body: ['status' => 'accepted'], code: Code::ACCEPTED);
```

The body is written as JSON, except a string, which is written as given. A value inside an array that implements
`JsonSerializable` is written in its own form. Invalid UTF-8 is replaced by U+FFFD and the rest of the text is kept. A
value JSON cannot represent, such as `INF` or `NAN`, raises `ResponseBodyIsNotEncodable` when the response is created.

Attach additional headers via varargs of `Headerable`. On a response with a body they add to the `application/json`
default rather than replacing it, so a response carrying a `Link` or a `Cache-Control` header still declares its media
type. Passing a `ContentType` is what changes the media type, and it replaces the default instead of appending a second
one. On `noContent()` there is no default to replace, and a `ContentType` you pass is carried as given:

```php
<?php

declare(strict_types=1);

use TinyBlocks\Http\CacheControl;
use TinyBlocks\Http\ContentType;
use TinyBlocks\Http\ResponseCacheDirectives;
use TinyBlocks\Http\Server\Response;

$cacheControl = CacheControl::fromResponseDirectives(
    ResponseCacheDirectives::maxAge(maxAgeInWholeSeconds: 10000)
);

Response::ok(['ok' => true], $cacheControl, ContentType::applicationJson())
    ->withHeader(name: 'X-Trace-Id', value: 'abc-123');
```

Every header that reaches a response, whether through a `Headerable`, `withHeader()` or `withAddedHeader()`, is
checked against RFC 9110. A name that is not a token raises `HeaderNameIsInvalid`, and a value carrying a control
character other than horizontal tab (CR, LF, and NUL included) raises `HeaderValueIsInvalid`. Both extend
`InvalidArgumentException`, as PSR-7 requires, so a header can never smuggle a line break into the response.

The connection-specific headers `Connection`, `Keep-Alive`, `Proxy-Connection`, `Transfer-Encoding` and `Upgrade`, and
`TE` with any value other than `trailers`, raise `HeaderIsConnectionSpecific` on the same paths, with names compared
case-insensitively and the `TE` value trimmed and compared case-insensitively. They describe the connection rather than
the message, HTTP/2 (RFC 9113 section 8.2.2) and HTTP/3 (RFC 9114 section 4.2) treat a message carrying one as
malformed, and the server that writes the response to the wire owns them.

Header names are compared case-insensitively on every path, and the first spelling is kept. `withAddedHeader()` keeps
every value it is given, a repeated one included. `withStatus()` accepts any status from 100 to 599, with an empty
reason phrase for one the `Code` enum does not name, and raises `StatusCodeIsOutOfRange`, an
`InvalidArgumentException`, outside that range.

A response starts on protocol version `1.1`, the PSR-7 convention. `withProtocolVersion()` accepts `1.0`, `1.1`, `2`
and `3`, stores `2.0` and `3.0` as `2` and `3`, and raises `ProtocolVersionIsUnsupported` for anything else, since an
emitter writes the version into the status line. To answer in the protocol the request arrived on, mirror its version:

```php
$response = Response::ok(body: ['ok' => true])->withProtocolVersion($request->getProtocolVersion());
```

`withStatus($code, $reasonPhrase)` honors the supplied reason phrase: when a non-empty string is passed,
`getReasonPhrase()` returns it instead of the enum-derived phrase.

```php
<?php

declare(strict_types=1);

use TinyBlocks\Http\Code;
use TinyBlocks\Http\Server\Response;

$response = Response::ok(body: null)->withStatus(Code::OK->value, 'All Good');
$response->getReasonPhrase(); # "All Good"
```

#### Named max-age values

`MaxAge` names common lifetimes in seconds, from `ONE_MINUTE` to `ONE_YEAR`. `ResponseCacheDirectives::maxAge(...)` and
`Cookie::withMaxAge(...)` take a case or a plain number of seconds, so any other lifetime stays possible:

```php
<?php

declare(strict_types=1);

use TinyBlocks\Http\CacheControl;
use TinyBlocks\Http\Cookie;
use TinyBlocks\Http\MaxAge;
use TinyBlocks\Http\ResponseCacheDirectives;

$cacheControl = CacheControl::fromResponseDirectives(
    ResponseCacheDirectives::maxAge(maxAgeInWholeSeconds: MaxAge::ONE_YEAR)
);

$session = Cookie::create(name: 'session', value: $token)->withMaxAge(seconds: MaxAge::ONE_WEEK);
```

#### Pagination links

`Link` implements `Headerable` and renders an RFC 8288 `Link` response header. Chain `to(...)` and `and(...)` with
`LinkRelation` targets to emit the standard pagination relations (`first`, `prev`, `next`, `last`, `self`), then attach
it to any response.

```php
<?php

declare(strict_types=1);

use TinyBlocks\Http\Link;
use TinyBlocks\Http\LinkRelation;
use TinyBlocks\Http\Server\Response;

$links = Link::to(uri: 'https://api.example.com/items?page=1', relation: LinkRelation::FIRST)
    ->and(uri: 'https://api.example.com/items?page=4', relation: LinkRelation::PREVIOUS)
    ->and(uri: 'https://api.example.com/items?page=6', relation: LinkRelation::NEXT)
    ->and(uri: 'https://api.example.com/items?page=9', relation: LinkRelation::LAST);

Response::ok(['data' => []], $links);
```

The four targets fold into a single comma-separated `Link` response header in the order they were added.

#### Setting cookies

`Cookie` implements `Headerable` and composes naturally with `Response`.

`withSameSite(SameSite::NONE)` automatically enables the `Secure` flag. Browsers reject
`SameSite=None` cookies that lack it. Calling `secure()` separately is not required.

`withMaxAge(...)` and `withExpires(...)` are mutually exclusive (last-write-wins): setting one clears the other. This
follows RFC 6265 §4.1.2.2, which specifies that `Max-Age` takes precedence over `Expires` when both are present.

```php
<?php

declare(strict_types=1);

use TinyBlocks\Http\Cookie;
use TinyBlocks\Http\SameSite;
use TinyBlocks\Http\Server\Response;

$session = Cookie::create(name: 'session', value: $token)
    ->secure()
    ->httpOnly()
    ->withPath(path: '/v1/sessions')
    ->withMaxAge(seconds: 604800)
    ->withSameSite(sameSite: SameSite::STRICT);

Response::ok(['ok' => true], $session);
```

Setting `SameSite=None` without calling `secure()` first is safe. Secure is set automatically:

```php
<?php

declare(strict_types=1);

use TinyBlocks\Http\Cookie;
use TinyBlocks\Http\SameSite;
use TinyBlocks\Http\Server\Response;

# Secure is applied automatically when SameSite=None is set.
$crossSite = Cookie::create(name: 'session', value: $token)
    ->withSameSite(sameSite: SameSite::NONE);

Response::ok(['ok' => true], $crossSite);
```

To expire a cookie, use `Cookie::expire(...)` with the same `Path` and `Domain` used at creation. The expired cookie
carries both `Max-Age=0` and `Expires` set to the Unix epoch: modern browsers honor `Max-Age`. The `Expires` fallback
covers legacy user agents.

```php
<?php

declare(strict_types=1);

use TinyBlocks\Http\Cookie;
use TinyBlocks\Http\SameSite;
use TinyBlocks\Http\Server\Response;

$expired = Cookie::expire(name: 'session')
    ->secure()
    ->httpOnly()
    ->withPath(path: '/v1/sessions')
    ->withSameSite(sameSite: SameSite::STRICT);

Response::noContent($expired);
```

#### Status code

The `Code` enum carries the full RFC HTTP status set with typed helpers:

```php
<?php

declare(strict_types=1);

use TinyBlocks\Http\Code;

Code::OK->value;                              # 200
Code::OK->message();                          # "OK"
Code::OK->isSuccess();                        # true
Code::CONTINUE->isInformational();            # true
Code::MOVED_PERMANENTLY->isRedirection();     # true
Code::BAD_REQUEST->isClientError();           # true
Code::INTERNAL_SERVER_ERROR->isError();       # true
Code::INTERNAL_SERVER_ERROR->isServerError(); # true
Code::GATEWAY_TIMEOUT->isTimeout();           # true

Code::isValidCode(code: 200);   # true
Code::isErrorCode(code: 500);   # true
Code::isSuccessCode(code: 200); # true

Code::tryFromNullable(code: 200);  # Code::OK
Code::tryFromNullable(code: 250);  # null (status code not represented)
Code::tryFromNullable(code: null); # null
```

`Code::isSuccessCode()` and `Code::isErrorCode()` check the numeric range, now 200 to 299 and 400 to 599, so a status
the enum does not name, such as 299 or 520, is classified as well.

### Client

#### Building Http with a PSR-18 client and PSR-17 factories

Assemble the facade with any PSR-18 client and PSR-17 factories.

```php
<?php

declare(strict_types=1);

use GuzzleHttp\Client;
use GuzzleHttp\Psr7\HttpFactory;
use TinyBlocks\Http\Client\Transports\NetworkTransport;
use TinyBlocks\Http\Http;

$factory = new HttpFactory();
$client = new Client(config: ['timeout' => 30, 'connect_timeout' => 5]);

$http = Http::create()
    ->withBaseUrl(url: 'https://api.example.com')
    ->withTransport(transport: NetworkTransport::with(client: $client, factory: $factory))
    ->build();
```

For a single-call construction without the fluent builder:

```php
<?php

declare(strict_types=1);

use GuzzleHttp\Client;
use GuzzleHttp\Psr7\HttpFactory;
use TinyBlocks\Http\Client\Transports\NetworkTransport;
use TinyBlocks\Http\Http;

$client = new Client(config: ['timeout' => 30, 'connect_timeout' => 5]);
$factory = new HttpFactory();

$http = Http::with(
    baseUrl: 'https://api.example.com',
    transport: NetworkTransport::with(
        client: $client,
        factory: $factory
    )
);
```

#### Accepting https only

A client accepts an `http` or `https` base URL. `withBaseUrlSchemes(...)` restricts it to `https`, whatever the case of
the scheme and the order of the calls. `build()` raises `BaseUrlIsNotHttps`, so a wrong configuration fails before any
request is sent. A local environment picks the other case, and the chain stays the same:

```php
<?php

declare(strict_types=1);

use TinyBlocks\Http\BaseUrlSchemes;
use TinyBlocks\Http\Client\Transports\NetworkTransport;
use TinyBlocks\Http\Http;

$schemes = getenv('APP_ENV') === 'local' ? BaseUrlSchemes::HTTP_AND_HTTPS : BaseUrlSchemes::HTTPS_ONLY;

$http = Http::create()
    ->withBaseUrl(url: 'https://api.example.com')
    ->withTransport(transport: NetworkTransport::with(client: $client, factory: $factory))
    ->withBaseUrlSchemes(schemes: $schemes)
    ->build();
```

| Case             | Base URL accepted                                                                   |
|------------------|-------------------------------------------------------------------------------------|
| `HTTPS_ONLY`     | `https://`.                                                                         |
| `HTTP_AND_HTTPS` | `http://`, `https://` and the empty base URL. The one in effect when none is given. |

- Only the builder has this setting. `Http::with(...)` accepts every base URL of `HTTP_AND_HTTPS`.
- `HTTPS_ONLY` refuses an empty base URL, because nothing in it says the requests leave over `https`.
- A request cannot go around the base URL. One whose URL carries a scheme, `https` included, or a host raises
  `MalformedPath`, whatever the accepted schemes.
- Redirects are followed by the PSR-18 client, beyond the reach of this setting. Turn them off there or restrict them
  with `RedirectPolicy::httpsOnly()`, see [Following redirects](#following-redirects).

#### Making a request

Six shortcut factories cover the most common HTTP methods. Supply only the arguments the request needs. The `body`,
`queryParameters`, and `headers` all default to absent or empty.

```php
<?php

declare(strict_types=1);

use TinyBlocks\Http\Client\Request;
use TinyBlocks\Http\ContentType;
use TinyBlocks\Http\Headers;

$response = $http->send(request: Request::get(url: '/v1/charges/abc123'));

$response = $http->send(
    request: Request::post(
        url: '/v1/charges',
        body: ['amount' => 1000, 'currency' => 'usd'],
        headers: Headers::from(ContentType::applicationJson())
    )
);

$response = $http->send(request: Request::delete(url: '/v1/charges/abc123'));
```

For HTTP methods not covered by the six shortcuts (`OPTIONS`, `TRACE`, `CONNECT`, or any custom method), use
`Request::for(...)`, which accepts an explicit `Method` argument:

```php
<?php

declare(strict_types=1);

use TinyBlocks\Http\Client\Request;
use TinyBlocks\Http\Method;

$response = $http->send(
    request: Request::for(url: '/v1/charges', method: Method::OPTIONS)
);
```

`Method` also exposes RFC 9110 safety and idempotency predicates:

```php
<?php

declare(strict_types=1);

use TinyBlocks\Http\Method;

Method::GET->isSafe();        # true  (RFC 9110 §9.2.1)
Method::POST->isSafe();       # false
Method::PUT->isIdempotent();  # true  (RFC 9110 §9.2.2)
Method::POST->isIdempotent(); # false
```

#### Sending a form

An array body is sent as JSON. `withFormBody(...)` replaces it with a form, sent as
`application/x-www-form-urlencoded`. It works with every method, `PUT` and `PATCH` included:

```php
<?php

declare(strict_types=1);

use TinyBlocks\Http\Client\Request;

$request = Request::post(url: '/oauth/token')
    ->withFormBody(fields: ['grant_type' => 'client_credentials', 'scope' => 'read write']);

$request->encodedBody(); # "grant_type=client_credentials&scope=read+write"

$response = $http->send(request: $request);
```

The `Content-Type` header is set to `application/x-www-form-urlencoded` unless the request already carries one, and it
wins over the default headers and the JSON defaults. `Accept` stays `application/json`. Only `withFormBody(...)` changes
the encoding: a request with an array body and a form `Content-Type` set by hand is still sent as JSON.

| Field value          | Sent as                                                               |
|----------------------|-----------------------------------------------------------------------|
| `true`, `false`      | `1`, `0`. Give the string `'true'` to a server that expects the word. |
| null                 | Nothing. The field is omitted, inside nested arrays too.              |
| An empty array       | Nothing. The field is omitted.                                        |
| An empty string      | `name=`                                                               |
| `['a', 'b']`         | `tags[0]=a&tags[1]=b`, with the brackets percent-encoded.             |
| `['city' => 'Lyon']` | `address[city]=Lyon`, with the brackets percent-encoded.              |
| A space              | `+`                                                                   |

`body()` returns the fields as they were given, and `encodedBody()` returns the body exactly as it is sent, JSON or
form, for a test or a custom transport.

#### Reading the response

```php
<?php

declare(strict_types=1);

if ($response->isSuccess()) {
    $id = $response->body()->get(key: 'id')->toString();
    $amount = $response->body()->get(key: 'amount')->toInteger();
}

$response->raw();        # Psr\Http\Message\ResponseInterface
$response->code();       # Code enum
$response->statusCode(); # int, also for a status the Code enum does not name
$response->headers();    # TinyBlocks\Http\Headers value object
$response->content();    # raw body as a string, never decoded
$response->stream();     # Psr\Http\Message\StreamInterface over the body
$response->close();      # closes the body stream, which ends the connection it reads from
```

Any status is accepted, including one the `Code` enum does not name, such as a `520` from a proxy. `statusCode()`
always returns the integer, and `isSuccess()` and `isError()` classify it by range (200 to 299, and 400 to 599). Only
`code()` needs a named case, and it raises `StatusCodeIsUnnamed` for a status without one:

```php
<?php

declare(strict_types=1);

use TinyBlocks\Http\Code;

$code = Code::tryFrom($response->statusCode()); # Code, or null for an unnamed status
```

`body()` is lenient: a body that is not a JSON object or array, such as an HTML error page or a truncated document,
gives an empty `Body`. `bodyOrFail()` raises `ResponseBodyIsNotJson` for it instead, and gives an empty `Body` only
when there is no content, as in a `204`:

```php
$charge = $response->orFail()->bodyOrFail(); # throws ResponseBodyIsNotJson when the content is not JSON
```

An integer above `PHP_INT_MAX` is kept as text, so read it with `toString()`. `toInteger()` returns `0` for it.

`Headers` exposes case-insensitive lookup:

```php
$contentType = $response->headers()->get(name: 'content-type'); # "application/json"
$hasTrace = $response->headers()->has(name: 'X-Trace-Id');      # true
$trace = $response->headers()->attribute(name: 'X-Trace-Id');   # Attribute, or null
```

`orFail()` returns the response unchanged on a 2xx status and throws `HttpResponseUnsuccessful`
otherwise. The exception carries the status (`statusCode()` as an integer, `code()` as a `Code`) and the decoded
`Body`, so a non-2xx status can be branched on and its payload inspected in one place, then mapped to a domain error:

```php
$body = $response->orFail()->body(); # throws HttpResponseUnsuccessful when the status is not 2xx
```

#### Query parameters

Pass query parameters via `queryParameters:`. The library encodes them in RFC 3986 form.

```php
<?php

declare(strict_types=1);

use TinyBlocks\Http\Client\Request;

$response = $http->send(
    request: Request::get(
        url: '/v1/charges',
        queryParameters: ['status' => 'succeeded', 'limit' => 50]
    )
);
```

They are added to the query the URL already carries, before its fragment: `/v1/charges?status=succeeded#list` with
`['limit' => 50]` is sent as `/v1/charges?status=succeeded&limit=50#list`. A name in both is sent twice.

To replace query parameters on an existing request, use `withQueryParameters(...)`:

```php
$updated = $request->withQueryParameters(queryParameters: ['limit' => 100]);
```

#### Custom headers and content type

Compose any combination of `Headerable` via `Headers::from(...)`:

```php
<?php

declare(strict_types=1);

use TinyBlocks\Http\Client\Request;
use TinyBlocks\Http\ContentType;
use TinyBlocks\Http\Headerable;
use TinyBlocks\Http\Headers;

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

$response = $http->send(
    request: Request::post(
        url: '/v1/charges',
        body: ['amount' => 1000],
        headers: Headers::from(
            ContentType::applicationJson(),
            new IdempotencyKey(value: $key)
        )
    )
);
```

Custom headers always win over the library's JSON defaults.

To add or replace a single header on an existing request, use `withHeader(...)`. The lookup is case-insensitive:
replacing `Content-Type` via `content-type` still finds and replaces the entry.

```php
<?php

declare(strict_types=1);

use TinyBlocks\Http\Client\Request;

$updated = Request::get(url: '/v1/charges')
    ->withHeader(name: 'X-Trace-Id', value: 'abc-123');
```

`ContentType` renders its raw header value via `toString()`, useful when composing the header by hand:

```php
ContentType::applicationJson(charset: Charset::UTF_8)->toString(); # "application/json; charset=utf-8"
ContentType::applicationJson(charset: Charset::UTF_8)->mimeType(); # MimeType::APPLICATION_JSON
```

#### Default headers

Carry headers applied to every request (for example a static authorization header) by passing
`defaultHeaders` to the builder or to `Http::with(...)`. Precedence per request is: a header set on the request wins
over a default, and a default wins over the JSON defaults (`Accept`/`Content-Type: application/json`).

```php
<?php

declare(strict_types=1);

use TinyBlocks\Http\Client\Transports\NetworkTransport;
use TinyBlocks\Http\Headers;
use TinyBlocks\Http\Http;

$defaultHeaders = Headers::fromArray(entries: ['Authorization' => 'Bearer token']);

$http = Http::create()
    ->withBaseUrl(url: 'https://api.example.com')
    ->withTransport(transport: NetworkTransport::with(client: $client, factory: $factory))
    ->withDefaultHeaders(headers: $defaultHeaders)
    ->build();
```

The same headers can be supplied through the single-call factory:

```php
<?php

declare(strict_types=1);

use TinyBlocks\Http\Client\Transports\NetworkTransport;
use TinyBlocks\Http\Headers;
use TinyBlocks\Http\Http;

$http = Http::with(
    baseUrl: 'https://api.example.com',
    transport: NetworkTransport::with(client: $client, factory: $factory),
    defaultHeaders: Headers::fromArray(entries: ['Authorization' => 'Bearer token'])
);
```

#### Setting the User-Agent

The `UserAgent` value object implements `Headerable` and renders the standard
`User-Agent` header. An absent or empty version is normalized to "no version". The rendered header carries only the
product token in that case.

```php
<?php

declare(strict_types=1);

use TinyBlocks\Http\Client\Request;
use TinyBlocks\Http\Headers;
use TinyBlocks\Http\UserAgent;

$userAgent = UserAgent::from(product: 'MyApp', version: '1.2.3');

$response = $http->send(
    request: Request::get(
        url: '/v1/charges',
        headers: Headers::from($userAgent)
    )
);
```

When the version is unknown:

```php
<?php

declare(strict_types=1);

use TinyBlocks\Http\UserAgent;

$userAgent = UserAgent::from(product: 'MyApp');
# renders as: User-Agent: MyApp
```

`UserAgent` composes naturally with any other `Headerable`:

```php
<?php

declare(strict_types=1);

use TinyBlocks\Http\Client\Request;
use TinyBlocks\Http\ContentType;
use TinyBlocks\Http\Headers;
use TinyBlocks\Http\UserAgent;

$response = $http->send(
    request: Request::post(
        url: '/v1/charges',
        body: ['amount' => 1000],
        headers: Headers::from(
            UserAgent::from(product: 'MyApp', version: '1.2.3'),
            ContentType::applicationJson()
        )
    )
);
```

#### Writing the Forwarded header

`Forwarded` implements `Headerable`. A proxy appends an element for the request it received to the ones already there:

```php
<?php

declare(strict_types=1);

use Psr\Http\Message\ServerRequestInterface;
use TinyBlocks\Http\Client\Request;
use TinyBlocks\Http\Forwarded;
use TinyBlocks\Http\ForwardedElement;
use TinyBlocks\Http\ForwardedNode;
use TinyBlocks\Http\Headers;

/** @var ServerRequestInterface $psrRequest */
$element = ForwardedElement::of(for: ForwardedNode::of(address: '2001:db8::17')->withPort(port: 47011))
    ->withBy(node: ForwardedNode::from(value: '_edge'))
    ->withHost(host: 'api.example.com')
    ->withProto(proto: 'https');

$forwarded = Forwarded::fromMessage(message: $psrRequest)->and(element: $element);

$response = $http->send(request: Request::get(url: '/v1/charges', headers: Headers::from($forwarded)));
# appends: for="[2001:db8::17]:47011";by="_edge";host="api.example.com";proto="https"
```

`ForwardedNode::of(...)` takes an IP address without brackets, `withPort(...)` adds a port, and
`ForwardedNode::from(...)` takes a node as the header writes it. Every value is written quoted, a form RFC 7239 allows
for all of them. To drop what the client sent instead of appending to it, start from
`Forwarded::of(element: $element)`.

#### Error handling

Every failure raises an `HttpException`. `TransportFailure` (which extends `HttpException`) carries `url()`,
`method()`, and `reason()`, and is implemented by the exceptions a transport maps from PSR-18 client failures:
`HttpNetworkFailed`, `HttpRequestInvalid` and `HttpRequestFailed`. The redirect failures, `RedirectLimitExceeded` and
`RedirectTargetRefused`, do not implement it. They are PSR-18 request exceptions that carry the request through
`getRequest()`, so a lone `catch (TransportFailure $exception)` misses them. A few other exceptions carry accessors of
their own, such as `maxBytes()` on `ResponseBodyTooLarge`, and `body()`, `code()` and `statusCode()` on
`HttpResponseUnsuccessful`. The rest carry only the marker contract. Inspect their concrete class for the invariant
they violated. Catch the specific class when you need to react to a particular failure mode. Order of catch branches
matters because PHP matches the first applicable branch.

Messages are safe to log. A URL in a message, or in `reason()`, is written without its user info, query and fragment,
and a refused header, cookie or `User-Agent` value is never written. `url()` and `getRequest()` return the complete
URL, and so may the message of the original failure of the PSR-18 client, which `getPrevious()` returns as it is.

```php
<?php

declare(strict_types=1);

use TinyBlocks\Http\Exceptions\HttpException;
use TinyBlocks\Http\Exceptions\HttpRequestInvalid;
use TinyBlocks\Http\Exceptions\RedirectLimitExceeded;
use TinyBlocks\Http\Exceptions\RedirectTargetRefused;
use TinyBlocks\Http\Exceptions\TransportFailure;

try {
    $http->send(request: $request);
} catch (HttpRequestInvalid $exception) {
    # PSR-18 RequestExceptionInterface: request malformed before transport.
    echo $exception->url();
    echo $exception->method()->name;
    echo $exception->reason();
} catch (RedirectLimitExceeded | RedirectTargetRefused $exception) {
    # A redirect followed under a RedirectPolicy went past the hop limit or to a refused target.
    # PSR-18 request exceptions: getRequest() returns the request as it was sent, whatever its method.
    echo $exception->getRequest()->getUri();
    echo $exception->getRequest()->getMethod();
    echo $exception->getMessage();
} catch (TransportFailure $exception) {
    # Other transport failures (network errors, generic PSR-18 client failures).
    echo $exception->url();
    echo $exception->method()->name;
    echo $exception->reason();
} catch (HttpException $exception) {
    # Library-level failures (configuration, malformed path, exhausted in-memory transport).
    echo $exception::class;
}
```

| Exception                     | Cause                                                                                 |
|-------------------------------|---------------------------------------------------------------------------------------|
| `HttpRequestFailed`           | Generic PSR-18 `ClientExceptionInterface`.                                            |
| `HttpNetworkFailed`           | PSR-18 `NetworkExceptionInterface` - DNS, timeout, connection refused.                |
| `HttpRequestInvalid`          | PSR-18 `RequestExceptionInterface` - request malformed before transport.              |
| `MalformedPath`               | Path attempts to escape the base URL (scheme, protocol-relative, control characters). |
| `BaseUrlIsInvalid`            | A base URL that is not empty, `http://` or `https://`.                                |
| `BaseUrlIsNotHttps`           | Only https is accepted and the base URL is `http://` or empty.                        |
| `NoMoreResponses`             | `InMemoryTransport` exhausted (programmer error).                                     |
| `HttpConfigurationInvalid`    | Builder called without required dependencies.                                         |
| `ClientNotConfigured`         | `RetryingClientBuilder::build()` called without a PSR-18 client.                      |
| `SynthesizedResponseHasNoRaw` | `raw()` on a response made by `Response::with(...)` or `Response::withContent(...)`.  |
| `HttpResponseUnsuccessful`    | `Response::orFail()` called on a non-2xx response.                                    |
| `ResponseInterrupted`         | Response cut after the headers. `Http::send(...)` raises it as `HttpNetworkFailed`.   |
| `ResponseBodyTooLarge`        | A response body read whole exceeds the byte ceiling.                                  |
| `StatusCodeIsUnnamed`         | `code()` called for a status the `Code` enum does not name. Use `statusCode()`.       |
| `RedirectLimitExceeded`       | A response still redirects after the hops a `RedirectPolicy` allows.                  |
| `RedirectTargetRefused`       | A redirect points at a target that is not an absolute URL over an allowed scheme.     |
| `ForwardedIsInvalid`          | A `Forwarded` header that does not follow RFC 7239 or is above the size limits.       |
| `RetryAfterMaximumIsNegative` | `RetryAfter::upTo(...)` called with a negative maximum.                               |
| `ResponseStreamIsConsumed`    | `stream()` called on a streamed response after `content()` or `body()` read it whole. |
| `ResponseStreamIsClosed`      | A streamed body not read whole, read after `close()` or a failed first read.          |
| `ResponseBodyIsNotEncodable`  | A server body, or a synthesized one read as raw, that JSON cannot encode (INF, NAN).  |
| `MethodIsUnknown`             | `method()` called on a server request whose method the `Method` enum does not name.   |
| `StatusCodeIsOutOfRange`      | `withStatus(...)` called with a status outside 100 to 599.                            |
| `ResponseBodyIsNotJson`       | `bodyOrFail()` called on a response whose content is not a JSON object or array.      |
| `RequestBodyIsNotEncodable`   | A request body JSON cannot encode (INF, NAN). A `JsonException` too.                  |

#### Retrying failed requests

`RetryingClient` is a PSR-18 decorator that retries transient failures. A network failure, a server error (HTTP 5xx) or a
408 Request Timeout is retried until the attempt ceiling is reached, sleeping the configured [backoff](#backoff-policies)
delay between attempts. Any other client error (HTTP 4xx) is returned as is, without a retry, except a 429 when a
[`RetryAfter`](#honoring-retry-after) policy is set. Any other failure raised by the
decorated client propagates immediately. When the attempts are exhausted, the last response is returned or the last
exception is rethrown. The `maxAttempts` ceiling counts the first attempt, so `maxAttempts: 2` means one retry. No
reference to a response discarded for a retry is kept, so it is released before the wait for the next attempt, and its
stream closes once nothing else references it. A body that a later or returned response shares stays open, because
that response still references its stream.

> [!WARNING]
> Every method is retried by default, `POST` and `PATCH` included. A request that failed may still have been processed
> by the server, for example when only the response was lost, so a retried `POST` can create a second charge or order.
> Use `withIdempotentRequestsOnly()` unless every request sent through the client is safe to repeat.

`withIdempotentRequestsOnly()` retries `GET`, `HEAD`, `PUT`, `DELETE`, `OPTIONS` and `TRACE`, and any request carrying
an `Idempotency-Key` header, which the server must honor. Any other request is sent once:

```php
<?php

declare(strict_types=1);

use GuzzleHttp\Client;
use TinyBlocks\Http\Client\Resilience\RetryingClient;

$client = RetryingClient::create()
    ->withClient(client: new Client(config: ['timeout' => 10, 'connect_timeout' => 5]))
    ->withIdempotentRequestsOnly()
    ->build();
```

The body is rewound before each new attempt. A request whose body cannot be rewound, such as one read from a
non-seekable stream, is sent once, because the next attempt would go out with an empty body.

Every failed attempt, the final one included, is reported to an optional `RetryListener` with the elapsed interval of
the attempt (an `Elapsed` from [tiny-blocks/time](https://github.com/tiny-blocks/time)), its `AttemptOutcome`
classification, the request, and the attempt number. Successful attempts are never reported.

| `AttemptOutcome`                   | Trigger                                                                           | Retried |
|------------------------------------|-----------------------------------------------------------------------------------|---------|
| `AttemptOutcome::TIMEOUT`          | Network failure whose message mentions a timeout, or an HTTP 408 or 504 response. | Yes     |
| `AttemptOutcome::CONNECTION_RESET` | Any other network failure.                                                        | Yes     |
| `AttemptOutcome::SERVER_ERROR`     | Any other HTTP 5xx response, non-RFC codes included.                              | Yes     |
| `AttemptOutcome::CLIENT_ERROR`     | Any other HTTP 4xx response.                                                      | No      |

Assemble the decorator with the fluent builder returned by `RetryingClient::create()`. Only the PSR-18 client is
required, and `build()` raises `ClientNotConfigured` without one. Every other collaborator falls back to an opinionated
default: an `ExponentialBackoff` with random jitter, an attempt ceiling of three, the system monotonic clock and
sleeper, and a listener that ignores failures.

```php
<?php

declare(strict_types=1);

use GuzzleHttp\Client;
use Psr\Http\Message\RequestInterface;
use Psr\Log\LoggerInterface;
use TinyBlocks\Http\Client\Resilience\AttemptOutcome;
use TinyBlocks\Http\Client\Resilience\FixedDelay;
use TinyBlocks\Http\Client\Resilience\RetryListener;
use TinyBlocks\Http\Client\Resilience\RetryingClient;
use TinyBlocks\Time\Elapsed;

final readonly class LoggingRetryListener implements RetryListener
{
    public function __construct(private LoggerInterface $logger)
    {
    }

    public function attemptFailed(
        Elapsed $elapsed,
        AttemptOutcome $outcome,
        RequestInterface $request,
        int $attemptNumber
    ): void {
        $this->logger->warning('http_attempt_failed', [
            'target'         => $request->getUri()->getPath(),
            'outcome'        => $outcome->value,
            'elapsed_ms'     => $elapsed->toMilliseconds(),
            'attempt_number' => $attemptNumber
        ]);
    }
}

# One retry after a fixed 500 ms delay.
$client = RetryingClient::create()
    ->withClient(client: new Client(config: ['timeout' => 10, 'connect_timeout' => 5]))
    ->withBackoff(backoff: FixedDelay::ofMicroseconds(microseconds: 500000))
    ->withListener(listener: new LoggingRetryListener(logger: $logger))
    ->withMaxAttempts(maxAttempts: 2)
    ->build();

$response = $client->sendRequest($request);
```

The listener is optional. When omitted, failed attempts are silently ignored. Because `RetryingClient` is itself a
PSR-18 client, it plugs into anything that accepts one, including the library's own transport:

```php
<?php

declare(strict_types=1);

use GuzzleHttp\Psr7\HttpFactory;
use TinyBlocks\Http\Client\Transports\NetworkTransport;
use TinyBlocks\Http\Http;

$http = Http::with(
    baseUrl: 'https://api.example.com',
    transport: NetworkTransport::with(client: $client, factory: new HttpFactory())
);
```

#### Retrying interrupted responses

A connection can drop or time out after the response headers arrived, while the body is still on its way. Guzzle 8 raises
a request failure in that case, not a network one, so `RetryingClient` alone gives up. Decorate the Guzzle client with
`InterruptionDetectingClient`, which raises the network failure `ResponseInterrupted` instead, and the attempt is
retried:

```php
<?php

declare(strict_types=1);

use GuzzleHttp\Client;
use TinyBlocks\Http\Client\Resilience\InterruptionDetectingClient;
use TinyBlocks\Http\Client\Resilience\RetryingClient;

$client = RetryingClient::create()
    ->withClient(client: InterruptionDetectingClient::from(client: new Client(config: ['timeout' => 10])))
    ->build();
```

An interrupted response with a status that is not retried, such as a 404 or a 429, keeps the original failure. A body
Guzzle streams (its `stream` option) is read after the request returns, so an interruption there is not detected.

The headers had arrived, so the server may have processed the request. Use it only when repeating the request is safe,
which for a `POST` usually means an idempotency key.

#### Backoff policies

`Backoff` computes the delay, in microseconds, slept before the next attempt. Two implementations ship with the library.
Implement the interface for any other curve.

`FixedDelay` waits the same delay before every retry:

```php
FixedDelay::ofMicroseconds(microseconds: 500000); # always 500 ms
```

`ExponentialBackoff` doubles a base delay of 100 ms on every attempt and spreads it with a uniformly random jitter of up
to 30 percent of that value in either direction, keeping concurrent clients from retrying in lockstep against a
recovering dependency:

```php
<?php

declare(strict_types=1);

use Random\Randomizer;
use TinyBlocks\Http\Client\Resilience\ExponentialBackoff;

$backoff = ExponentialBackoff::with(randomizer: new Randomizer());

$backoff->delayFor(attempt: 1); # 100 ms, give or take up to 30 percent
$backoff->delayFor(attempt: 2); # 200 ms, give or take up to 30 percent
$backoff->delayFor(attempt: 3); # 400 ms, give or take up to 30 percent
```

#### Honoring Retry-After

By default, the `Retry-After` header is ignored and every retry waits the backoff delay. Give the builder a `RetryAfter`
policy to honor it. A `429 Too Many Requests` then becomes retryable too, and a `429` or a `503 Service Unavailable`
waits the delay its header announces instead of the backoff delay:

| `Retry-After` value                                | Wait                                                                               |
|----------------------------------------------------|------------------------------------------------------------------------------------|
| Seconds (`120`)                                    | The seconds announced, never more than the maximum.                                |
| IMF-fixdate (`Wed, 09 Dec 2026 12:00:10 GMT`)      | The time until that moment, never more than the maximum.                           |
| RFC 850 date (`Wednesday, 09-Dec-26 12:00:10 GMT`) | The same. A two-digit year more than 50 years ahead is read in the century before. |
| asctime date (`Wed Dec  9 12:00:10 2026`)          | The same.                                                                          |
| A date already past                                | No wait.                                                                           |
| Absent or unreadable, or any other status          | The backoff delay.                                                                 |

```php
<?php

declare(strict_types=1);

use GuzzleHttp\Client;
use TinyBlocks\Http\Client\Resilience\RetryAfter;
use TinyBlocks\Http\Client\Resilience\RetryingClient;

# Waits what the server announces, never more than 30 seconds.
$client = RetryingClient::create()
    ->withClient(client: new Client(config: ['timeout' => 10, 'connect_timeout' => 5]))
    ->withRetryAfter(retryAfter: RetryAfter::upTo(seconds: 30))
    ->build();
```

An HTTP date is compared with the current time of a `WallClock` of
[tiny-blocks/time](https://github.com/tiny-blocks/time), the system clock by default. Give the policy another one to
make the wait deterministic in tests. `TinyBlocks\Http\Client\Resilience\WallClock` extends that contract, so an
implementation of either is accepted:

```php
<?php

declare(strict_types=1);

use TinyBlocks\Http\Client\Resilience\RetryAfter;
use TinyBlocks\Time\Instant;
use TinyBlocks\Time\WallClock;

final readonly class FixedWallClock implements WallClock
{
    public function __construct(private Instant $instant)
    {
    }

    public function now(): Instant
    {
        return $this->instant;
    }
}

$retryAfter = RetryAfter::upTo(seconds: 30)
    ->withClock(clock: new FixedWallClock(instant: Instant::fromString(value: '2026-12-09T12:00:00+00:00')));
```

The sleeper is replaceable as well, through `withSleeper(...)`. The default `SystemSleeper` pauses through `sleep()`
and `usleep()`, and `SystemSleeper::using(...)` builds one over other pause functions, such as those of a coroutine or
async runtime that must not block its event loop, while keeping the chunking that lets the longest delay be waited in
full:

```php
<?php

declare(strict_types=1);

use Swoole\Coroutine;
use TinyBlocks\Http\Client\Resilience\RetryingClient;
use TinyBlocks\Http\Client\Resilience\SystemSleeper;

$sleeper = SystemSleeper::using(
    pauseSeconds: static fn(int $seconds): bool => Coroutine::sleep($seconds),
    pauseMicroseconds: static fn(int $microseconds): bool => Coroutine::sleep($microseconds / 1000000)
);

$client = RetryingClient::create()
    ->withClient(client: $client)
    ->withSleeper(sleeper: $sleeper)
    ->build();
```

A negative maximum raises `RetryAfterMaximumIsNegative`, and a maximum too large to count in microseconds is lowered to
the largest one that can be counted.

#### Following redirects

By default, a redirect is returned as the response, exactly as the PSR-18 client produced it. A `RedirectPolicy`
follows `301`, `302`, `303`, `307` and `308` responses up to a number of hops. It decorates the PSR-18 client that
talks to the network, so apply it to that client first and wrap it with every other decorator:

```php
<?php

declare(strict_types=1);

use GuzzleHttp\Client;
use GuzzleHttp\Psr7\HttpFactory;
use TinyBlocks\Http\Client\HeaderSettingClient;
use TinyBlocks\Http\Client\RedirectPolicy;
use TinyBlocks\Http\Client\Transports\NetworkTransport;
use TinyBlocks\Http\Http;

$factory = new HttpFactory();

# The policy sits closest to the network, so every hop leaves through it.
$redirecting = RedirectPolicy::upTo(maxHops: 5)
    ->httpsOnly()
    ->applyTo(client: new Client(config: ['allow_redirects' => false]), factory: $factory);

$client = HeaderSettingClient::with(client: $redirecting, headerValues: [
    'Authorization' => static fn(): string => sprintf('Bearer %s', $tokens->current())
]);

$http = Http::create()
    ->withBaseUrl(url: 'https://api.example.com')
    ->withTransport(transport: NetworkTransport::with(client: $client, factory: $factory))
    ->build();
```

The factory is any PSR-17 factory that creates both URIs and streams. Under the policy:

- a relative `Location` is resolved against the URL that was redirected, following RFC 3986, and an absolute one,
  on another host included, is the next target once normalized the same way: dot segments removed and the fragment
  dropped. A target the PSR-17 factory cannot build a URI from, such as one with a port out of range, raises
  `RedirectTargetRefused`.
- no reference to a redirect response is kept, so it is released before the next hop is sent, and when the limit
  or a refused target is raised. Its stream closes once nothing else references it, so a body that the final
  response shares stays open.
- a `303` is followed with a `GET` without a body and without the headers that describe one (`Content-Type`,
  `Content-Length` and the like). A `HEAD` stays a `HEAD`. Every other redirect keeps the method, the body and its
  headers.
- a `301`, `302`, `307` or `308` answering a request whose body cannot be rewound, such as one read from a
  non-seekable stream, is not followed and is returned as the response, because the body cannot be sent again.
- `Authorization`, `Proxy-Authorization` and `Cookie` are dropped when the target leaves the origin of the request.
  The origin is the scheme, the host and the port, with `443` for `https` and `80` for `http` when none is written.
  Because the hops happen beneath every decorator the policy is wrapped with, this holds for a header any of them set,
  such as the token `HeaderSettingClient` sets above. A decorator applied beneath the policy sets its headers on every
  hop, so keep header-setting decorators above it.
- every other header, and the body of a `301`, `302`, `307` or `308`, reaches the new origin. Name the headers that
  carry a credential of your own through `withCredentialHeaders(...)`, and they are dropped with the ones above.
- a redirect from `https` to `http` is followed, unless `withoutDowngrade()` refuses it. `httpsOnly()` refuses every
  `http` target.
- a redirect without a `Location` is returned as the response.
- one redirect more than `maxHops` raises `RedirectLimitExceeded`. A target that is not an absolute `http` or `https`
  URL, or that `httpsOnly()` or `withoutDowngrade()` refuses, raises `RedirectTargetRefused`. Both are PSR-18 request
  exceptions, whose `getRequest()` returns the request as it was sent, whatever its method, and `NetworkTransport`
  lets them through as they are.

An API key sent in a header of its own stays within the origin once it is named:

```php
<?php

declare(strict_types=1);

use TinyBlocks\Http\Client\RedirectPolicy;

$policy = RedirectPolicy::upTo(maxHops: 5)
    ->withoutDowngrade()
    ->withCredentialHeaders('X-Api-Key', 'X-Signature');
```

Turn the automatic redirects of the PSR-18 client off (Guzzle: `'allow_redirects' => false`), so that every redirect
reaches the policy.

#### Setting outbound headers

`HeaderSettingClient` is a PSR-18 decorator that sets headers on every outbound request, resolving each value at send
time. Values that change between requests (a correlation identifier, a rotating token) are always current. A resolved
value replaces any header of the same name already on the request, and a value resolving to an empty string leaves the
request untouched for that name.

```php
<?php

declare(strict_types=1);

use GuzzleHttp\Client;
use TinyBlocks\Http\Client\HeaderSettingClient;

$client = HeaderSettingClient::with(client: new Client(), headerValues: [
    'Correlation-Id' => static fn(): string => $correlationId->toString()
]);
```

It composes with the other client decorators. Wrapping it with `RetryingClient` re-resolves the headers on every
attempt.

#### Configuring timeouts

PSR-18 does not standardize timeouts. Configure them on the underlying client before injection.

**Guzzle:**

```php
<?php

declare(strict_types=1);

use GuzzleHttp\Client;

$client = new Client(config: ['timeout' => 30, 'connect_timeout' => 5]);
```

**Symfony HttpClient:**

```php
<?php

declare(strict_types=1);

use Symfony\Component\HttpClient\HttpClient;
use Symfony\Component\HttpClient\Psr18Client;

$client = new Psr18Client(client: HttpClient::create(defaultOptions: ['timeout' => 30]));
```

#### Bounding the response body

A buffered response body, and a streamed one read through `content()` or `body()`, is read into a PHP string before
it is decoded. A ceiling bounds how much is read, so an oversized payload from a hostile or misbehaving upstream cannot
exhaust the process memory. The ceiling defaults to 16 MiB and crossing it raises `ResponseBodyTooLarge` without
decoding the payload. Reading a streamed body through `stream()` is never bounded.

A buffered response keeps the raw content as a string, and the first call to `body()` keeps the decoded `Body` next
to it, so a body read both ways is held twice in memory. That trade lets `content()`, `stream()` and `body()` be
called in any order without reading the network again. The kept `Body` also makes `assertEquals` between two
`Response` objects unreliable, since one whose `body()` was called no longer equals one whose `body()` was not, so
compare `content()` or `body()` instead.

When the ceiling is crossed, a `Response` closes the body it owns, so its connection is released. `Body::fromResponse()`
reads a PSR-7 response the caller owns, so it leaves that body open and closing it is the caller's call.

Pass `maxBytes` to raise or lower it:

```php
<?php

declare(strict_types=1);

use GuzzleHttp\Client;
use GuzzleHttp\Psr7\HttpFactory;
use TinyBlocks\Http\Client\Transports\NetworkTransport;
use TinyBlocks\Http\Http;

$client = new Client(config: ['timeout' => 30, 'connect_timeout' => 5]);
$factory = new HttpFactory();

$http = Http::create()
    ->withBaseUrl(url: 'https://api.example.com')
    ->withTransport(
        transport: NetworkTransport::with(
            client: $client,
            factory: $factory,
            maxBytes: 1024 * 1024
        )
    )
    ->build();
```

The ceiling is configured on the transport because that is where the body is read. A custom
`Transport` owns the decision for the responses it produces.

#### Reading raw and large bodies

`content()` returns the body as received, so a CSV, a plain text or any other body that is not JSON reads as is.
`body()` decodes it as JSON only for the callers that ask for it:

```php
$csv = $response->content(); # "id;name\n1;Hydra\n"
```

A body too large to hold in memory is streamed. `NetworkTransport::streaming(...)` builds every response through
`Response::streamed(...)`, which reads nothing until the body is asked for. Read `stream()` piece by piece and call
`$response->close()` when done. To read it line by line with `fgets`, detach its resource. Detaching hands the
resource over, so `close()` no longer reaches it and the resource is closed with `fclose`:

```php
<?php

declare(strict_types=1);

use GuzzleHttp\Client;
use GuzzleHttp\Psr7\HttpFactory;
use TinyBlocks\Http\Client\Request;
use TinyBlocks\Http\Client\Transports\NetworkTransport;
use TinyBlocks\Http\Http;

# Guzzle hands the body over unread only with its stream option on.
$client = new Client(config: ['stream' => true, 'timeout' => 600, 'allow_redirects' => false]);

$files = Http::create()
    ->withBaseUrl(url: 'https://files.example.com')
    ->withTransport(transport: NetworkTransport::streaming(client: $client, factory: new HttpFactory()))
    ->build();

$response = $files->send(request: Request::get(url: '/records.csv'))->orFail();

$file = $response->stream()->detach();

try {
    while (($line = fgets($file)) !== false) {
        # One line at a time, whatever the size of the file.
    }
} finally {
    fclose($file);
}
```

`content()` and `body()` read the whole body under the byte ceiling (the `maxBytes` of the transport, 16 MiB by
default), from the start when the stream is seekable and from where reading stopped otherwise, then close the stream.
The content is kept, so later calls to `content()` and `body()` return it again, and `stream()` then raises
`ResponseStreamIsConsumed`. After `close()`, or after a first read that failed, such as one over the ceiling, a body
not read whole raises `ResponseStreamIsClosed`. The ceiling never applies to reading `stream()`.

#### Testing with InMemoryTransport

Pre-program responses with `Response::with(...)` and feed them to `InMemoryTransport`:

```php
<?php

declare(strict_types=1);

use TinyBlocks\Http\Client\Response;
use TinyBlocks\Http\Client\Transports\InMemoryTransport;
use TinyBlocks\Http\Code;
use TinyBlocks\Http\Http;

$transport = InMemoryTransport::with(
    responses: [
        Response::with(code: Code::CREATED, body: ['id' => 'ch_abc123']),
        Response::with(code: Code::OK, body: ['status' => 'paid'])
    ]
);

$http = Http::create()
    ->withBaseUrl(url: 'https://api.example.com')
    ->withTransport(transport: $transport)
    ->build();
```

Calls consume responses in FIFO order. Exhaustion raises `NoMoreResponses`.

A body that is not JSON is synthesized with `Response::withContent(...)`, and reads back through `content()` and
`stream()`:

```php
$response = Response::withContent(code: Code::OK, content: "id;name\n1;Hydra\n");
```

The transport records every request it receives, so a test can assert on the outbound request a consumer built without a
hand-written transport double:

```php
<?php

declare(strict_types=1);

use TinyBlocks\Http\Client\Request;
use TinyBlocks\Http\Client\Response;
use TinyBlocks\Http\Client\Transports\InMemoryTransport;
use TinyBlocks\Http\Code;

$transport = InMemoryTransport::with(responses: [Response::with(code: Code::OK)]);

$transport->send(request: Request::post(url: 'https://api.example.com/charges', body: ['amount' => 1000]));

# The most recently received request, or null when none was received.
$lastReceived = $transport->lastReceivedRequest();

# Every received request, in the order they were sent.
$received = $transport->receivedRequests();
```

#### Extending with custom transports

Implement `Transport` to add retry, logging, circuit breaker, or any other cross-cutting concern. The decorator wraps
any inner `Transport`. For retries at the PSR-18 client level, the library ships `RetryingClient`. See
[Retrying failed requests](#retrying-failed-requests). The example below repeats every method, `POST` included, so check
`$request->method()->isIdempotent()` first when a request applied twice does harm.

```php
<?php

declare(strict_types=1);

use TinyBlocks\Http\Client\Request;
use TinyBlocks\Http\Client\Response;
use TinyBlocks\Http\Client\Transport;
use TinyBlocks\Http\Exceptions\HttpNetworkFailed;

final readonly class RetryingTransport implements Transport
{
    public function __construct(
        private Transport $inner,
        private int $maxAttempts
    ) {
    }

    public function send(Request $request): Response
    {
        $attempt = 0;

        while (true) {
            try {
                return $this->inner->send(request: $request);
            } catch (HttpNetworkFailed $exception) {
                $attempt++;

                if ($attempt >= $this->maxAttempts) {
                    throw $exception;
                }
            }
        }
    }
}
```

Compose it into the facade:

```php
<?php

declare(strict_types=1);

use TinyBlocks\Http\Client\Transports\NetworkTransport;
use TinyBlocks\Http\Http;

$http = Http::create()
    ->withBaseUrl(url: 'https://api.example.com')
    ->withTransport(
        transport: new RetryingTransport(
            inner: NetworkTransport::with(client: $client, factory: $factory),
            maxAttempts: 3
        )
    )
    ->build();
```

## FAQ

### 01. Why is there a `Headerable` interface and a `Headers` value object?

`Headerable` is the contract implemented by classes that emit one or more header lines such as `ContentType`, `Cookie`,
`CacheControl`, and any custom header type. `Headers` is the value object that carries the consolidated header set of an
HTTP request or response, with case-insensitive lookup and merging.

### 02. Why are timeouts not part of the public API?

PSR-18 does not standardize timeouts. Exposing them in the facade would require a transport-specific contract that leaks
the underlying client. Configure timeouts on the PSR-18 client before injecting it.

### 03. Why does `Response::raw()` throw on a synthesized response?

A response created via `Response::with(...)` has no PSR-7 backing - it exists only for in-process scenarios (tests,
`InMemoryTransport`). Calling `raw()` in that mode is a programmer error and raises `SynthesizedResponseHasNoRaw`.

### 04. Why is path validation enforced at the resolver?

To protect the configured base URL from being hijacked by paths that contain a scheme, are protocol-relative, or carry
control characters. Such inputs raise `MalformedPath` before the transport is invoked.

### 05. What happens to status codes outside the `Code` enum?

A response accepts any status. `statusCode()` returns it as an integer, `isSuccess()` and `isError()` classify it by
range, `orFail()` raises `HttpResponseUnsuccessful` for it, and `RetryingClient` retries any `5xx`. Only `code()`
needs a case of the enum and raises `StatusCodeIsUnnamed` for a status such as `520`. A server response takes any
status from 100 to 599 through `withStatus()`.

## License

Http is licensed under [MIT](LICENSE).

## Contributing

Please follow the [contributing guidelines](https://github.com/tiny-blocks/.github/blob/main/CONTRIBUTING.md) to
contribute to the project.
