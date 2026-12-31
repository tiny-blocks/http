# Http

[![License](https://img.shields.io/badge/license-MIT-green)](https://github.com/tiny-blocks/http/blob/main/LICENSE)

* [Overview](#overview)
* [Installation](#installation)
* [How to use](#how-to-use)
    + [Server requests](#server-requests)
        - [decode](#decode)
        - [bodyOrFail](#bodyorfail)
        - [jsonBody](#jsonbody)
        - [Attribute](#attribute)
        - [route](#route)
        - [query](#query)
        - [header and headers](#header-and-headers)
        - [cookie](#cookie)
        - [method](#method)
        - [rawBody](#rawbody)
        - [Forwarded](#forwarded)
        - [ForwardedElement and ForwardedNode](#forwardedelement-and-forwardednode)
    + [Server responses](#server-responses)
        - [Creating a response](#creating-a-response)
        - [Response body](#response-body)
        - [withStatus](#withstatus)
        - [withProtocolVersion](#withprotocolversion)
        - [withHeader and withAddedHeader](#withheader-and-withaddedheader)
        - [ContentType](#contenttype)
        - [CacheControl](#cachecontrol)
        - [MaxAge](#maxage)
        - [Cookie](#cookie-1)
        - [Deleting a cookie](#deleting-a-cookie)
        - [Link](#link)
    + [Client](#client)
        - [Http](#http)
        - [NetworkTransport](#networktransport)
        - [withBaseUrlSchemes](#withbaseurlschemes)
        - [withDefaultHeaders](#withdefaultheaders)
        - [HeaderSettingClient](#headersettingclient)
        - [InMemoryTransport](#inmemorytransport)
        - [Transport](#transport)
    + [Client requests](#client-requests)
        - [Creating a request](#creating-a-request)
        - [withPathParameters](#withpathparameters)
        - [queryParameters](#queryparameters)
        - [withFormBody](#withformbody)
        - [withObjectBody](#withobjectbody)
        - [Inspecting a request](#inspecting-a-request)
        - [Headers](#headers)
        - [Headerable](#headerable)
        - [UserAgent](#useragent)
        - [Writing Forwarded](#writing-forwarded)
    + [Client responses](#client-responses)
        - [orFail](#orfail)
        - [statusCode and code](#statuscode-and-code)
        - [body and bodyOrFail](#body-and-bodyorfail)
        - [content](#content)
        - [Response body limit](#response-body-limit)
        - [stream and close](#stream-and-close)
        - [raw](#raw)
        - [Handling failures](#handling-failures)
    + [Redirects](#redirects)
        - [RedirectPolicy](#redirectpolicy)
        - [httpsOnly and withoutDowngrade](#httpsonly-and-withoutdowngrade)
        - [withCredentialHeaders](#withcredentialheaders)
    + [Retries](#retries)
        - [RetryingClient](#retryingclient)
        - [withMaxAttempts](#withmaxattempts)
        - [withNonIdempotentRequests](#withnonidempotentrequests)
        - [withBackoff](#withbackoff)
        - [withRetryAfter](#withretryafter)
        - [withListener](#withlistener)
        - [withSleeper](#withsleeper)
        - [withClock](#withclock)
        - [InterruptionDetectingClient](#interruptiondetectingclient)
    + [Status codes and methods](#status-codes-and-methods)
        - [Code](#code)
        - [Checking an integer](#checking-an-integer)
        - [Method](#method-1)
* [FAQ](#faq)
* [License](#license)
* [Contributing](#contributing)

## Overview

Typed HTTP for PHP, on top of the PSR interfaces. On the server side, it reads a PSR-7 request into typed values and
creates PSR-7 responses with status, headers, and cookies. On the client side, it sends requests through any PSR-18
client and adds retries, redirects, and typed failures.

It is not a framework, a router, or a network client. Bring the PSR-7 request from your framework, and a PSR-18 client
such as Guzzle to send requests.

Documentation: [tiny-blocks.github.io/http](https://tiny-blocks.github.io/http/)

## Installation

```bash
composer require tiny-blocks/http
```

## How to use

This example does both sides: it reads the request that a handler received, sends another one to an API, and creates the
response. The API is a transport with a prepared answer, so nothing goes to the network.

```php
<?php

declare(strict_types=1);

use GuzzleHttp\Psr7\ServerRequest;
use TinyBlocks\Http\Client;
use TinyBlocks\Http\Code;
use TinyBlocks\Http\Http;
use TinyBlocks\Http\Server;

# Stands for the request that your framework gives to the handler.
$psrRequest = new ServerRequest('POST', '/orders/42/charges', ['X-Trace-Id' => 'abc-123'], '{"amount":12.5}')
    ->withQueryParams(['notify' => '1'])
    ->withAttribute('id', '42');

$transport = Client\Transports\InMemoryTransport::with(responses: [
    Client\Response::with(code: Code::CREATED, body: ['id' => 'ch_1'])
]);

$http = Http::with(baseUrl: 'https://api.example.com/v1', transport: $transport);

$request = Server\Request::from(request: $psrRequest);
$decoded = $request->decode();

$charge = $http->send(request: Client\Request::post(url: '/charges', body: [
    'order'  => $decoded->uri()->route()->get(key: 'id')->toInteger(),
    'amount' => $decoded->body()->get(key: 'amount')->toFloat()
]))->orFail();

$response = Server\Response::created(body: ['charge' => $charge->body()->get(key: 'id')->toString()]);

$response->getStatusCode();   # 201
(string)$response->getBody(); # {"charge":"ch_1"}
```

The short examples below use the same variables. In them, `Server\...` and `Client\...` start from the namespaces
imported above, and the other classes are in `TinyBlocks\Http`.

The examples use the PSR-7 messages, the PSR-17 factory, and the PSR-18 client of `guzzlehttp/guzzle`. Any other
implementation works.

### Server requests

`Server\Request` reads the PSR-7 request of your framework as typed values.

#### decode

Gives the route parameters, the query, and the body of the request as typed values, through `uri()` and `body()`. It
reads the body on every call, so keep the result.

```php
$decoded->body()->get(key: 'amount')->toFloat();                     # 12.5
$decoded->body()->toArray();                                         # ['amount' => 12.5]
$decoded->uri()->queryParameters()->get(key: 'notify')->toBoolean(); # true
```

`uri()->toString()` returns the complete URI. The `Content-Type` decides how the body is read:

| `Content-Type`                      | Body                                                                               |
|-------------------------------------|------------------------------------------------------------------------------------|
| `application/x-www-form-urlencoded` | The fields that the framework parsed, or the text of the body when there are none. |
| `multipart/form-data`               | The fields that the framework parsed.                                              |
| Any other, or none                  | JSON, up to 64 levels deep. When the body is empty, what the framework parsed.     |

A JSON object or list is read as JSON even when it is declared as a form, which `curl -d` does by default. **The
declared type is not checked, so an endpoint that authenticates by cookie needs `SameSite`, a token, or its own check of
`Content-Type` against a request that another site makes.** A body that cannot be read is empty, and not an error.

#### bodyOrFail

Gives the body like `decode`, but refuses one that cannot be read, such as a truncated JSON. `body` is the same without
the refusal.

```php
$request->bodyOrFail()->get(key: 'amount')->toFloat(); # 12.5
```

Raises `TinyBlocks\Http\Exceptions\RequestBodyIsNotJson` when the body is neither empty, nor a form, nor a JSON object
or list.

#### jsonBody

Gives the body read as JSON only, for an endpoint that accepts no form. `body`, `decode`, and `bodyOrFail` give the
fields of a form, and this method never does, not even the ones that the framework parsed.

```php
$request->jsonBody()->get(key: 'amount')->toFloat(); # 12.5
```

| Body received                                      | `jsonBody()`                       |
|----------------------------------------------------|------------------------------------|
| A JSON object or list, whatever its `Content-Type` | Its fields, or its elements.       |
| A form, URL-encoded or multipart                   | Empty.                             |
| Malformed JSON, or a JSON text, number, or null    | Empty.                             |
| Nothing, and the `Content-Type` names a form       | Empty.                             |
| Nothing, with any other `Content-Type`, or none    | What the framework parsed, if any. |

It raises no exception. **Give it the request with the `Content-Type` that was received.** Without that header, the
fields that the framework parsed from a form are read as if they were JSON.

#### Attribute

Every value that is read from a request, a header, or a response body comes as an `Attribute`. It never raises an
exception.

| Method        | When the value is absent, or is a list or object |
|---------------|--------------------------------------------------|
| `toString()`  | `""`                                             |
| `toInteger()` | `0`                                              |
| `toFloat()`   | `0.0`                                            |
| `toBoolean()` | `false`                                          |
| `toArray()`   | `[]`, also for a value that is not an array.     |

Each one has a twin that returns null in place of that value, and also for a value of another kind, such as
`toIntegerOrNull()` for the text `"12abc"`.

```php
$decoded->body()->get(key: 'amount')->toInteger(); # 12
Attribute::from(value: 'false')->toBoolean();      # true
Body::fromArray(data: ['price' => ['value' => 5]])->get(key: 'price')->get(key: 'value')->toInteger(); # 5
```

The conversions are the ones of PHP, so the text `"false"` is true and `"12abc"` is 12. Validate what your application
requires. An integer above `PHP_INT_MAX` keeps every digit in `toString()`, and is `0` in `toInteger()`.

`toInteger()` drops the decimals, so `12.9` is 12. The `1998.9999999999998` that JavaScript computes for `19.99 * 100` is
1999 in a JSON body, with the default `precision` of PHP, and 1998 in a query or a form. `toIntegerOrNull()` gives null.

#### route

Gives the route parameters. `get` reads one, and `only` reads several at once, by name. A name that does not exist gives
an empty `Attribute`. `uri` of the request does not read the body.

```php
$request->uri()->route()->get(key: 'id')->toInteger();                  # 42
$request->uri()->route()->only(keys: ['id', 'slug'])['id']->toString(); # 42
```

They are read from the PSR-7 attributes where common routers put them, such as `__route__` in Slim and `_route_params`
in Symfony, and then from an attribute with the name of the parameter. For a router that uses another attribute, give
its name:

```php
$routed = Server\Request::from(request: $psrRequest->withAttribute('my_route', ['id' => '7']));
$routed->uri()->route(name: 'my_route')->get(key: 'id')->toInteger(); # 7
```

#### query

Reads the query without decoding the body. It is the same as `uri()->queryParameters()`.

```php
$request->query()->get(key: 'notify')->toString(); # 1
$request->query()->toArray();                      # ['notify' => '1']
```

#### header and headers

`header` returns one header as an `Attribute`, or null when it is absent. `headers` returns all of them as
[Headers](#headers). Names are not case-sensitive.

```php
$request->header(name: 'x-trace-id')?->toString(); # abc-123
$request->headers()->has(name: 'X-Trace-Id');      # true
```

#### cookie

Returns one cookie as an `Attribute`, or null when it is absent. Names are case-sensitive, and PHP replaces their dots
and spaces with underscores.

```php
$visit = Server\Request::from(request: $psrRequest->withCookieParams(['session' => 'abc123']));
$visit->cookie(name: 'session')?->toString(); # abc123
```

#### method

Returns the HTTP method as a case of [Method](#method-1).

```php
$request->method(); # Method::POST
```

Raises `MethodIsUnknown` for a method outside the enum, such as `PROPFIND`.

#### rawBody

Returns the exact bytes of the body, to verify a signature. The body can still be decoded after it, unless its stream
can be read only once.

```php
$request->rawBody(); # {"amount":12.5}
```

Raises `RequestBodyIsIncomplete`, as every method that reads the body does, when the stream fails or was closed.

#### Forwarded

Reads the `Forwarded` header of RFC 7239, which tells the address of the client when the application is behind a proxy.
Each proxy adds an element at the end.

```php
$proxied = $psrRequest->withHeader('Forwarded', 'for=203.0.113.9, for="192.0.2.43:47011";proto=https');
$element = Forwarded::fromMessage(message: $proxied)->hopFromEnd(position: 1);
$element?->for()?->address(); # 192.0.2.43
```

**A client can send this header with any address**, as the first element above. Only the elements that your own proxies
added can be trusted, so the position is the number of proxies you control, counted from the end. With two of them, it
is 2, and gives what the outermost one added. Never take it from the request. The application must be reachable only
through those proxies, and each one must always add its element.

| Method                  | Returns                                                                                               |
|-------------------------|-------------------------------------------------------------------------------------------------------|
| `fromMessage(message:)` | The header of a PSR-7 message. A message without it gives no elements.                                |
| `from(value:)`          | The same, from the text of the header.                                                                |
| `hopFromEnd(position:)` | The element at that position from the end, starting at 1, or null when there is none.                 |
| `elements()`            | All the elements, in a [collection](https://github.com/tiny-blocks/collection). Use it only for logs. |

Raises `ForwardedIsInvalid` when the header does not follow the RFC, or has more than 8192 bytes or 64 elements. The
message never shows the value.

#### ForwardedElement and ForwardedNode

An element has `for()`, the node that made the request, `by()`, the proxy that received it, `host()`, and `proto()`.
Each one is null when absent.

```php
$element = ForwardedElement::from(value: 'for="[2001:db8::17]:47011";proto=https');
$element->for()?->port(); # 47011
$element->proto();        # https
```

`for()` and `by()` return a `ForwardedNode`. `toString()` returns it as it was written.

| Node                   | `address()`    | `port()` | True             |
|------------------------|----------------|----------|------------------|
| `192.0.2.43:80`        | `192.0.2.43`   | `80`     |                  |
| `[2001:db8::17]:80`    | `2001:db8::17` | `80`     |                  |
| `192.0.2.43:_https`    | `192.0.2.43`   | null     |                  |
| `unknown`              | null           | null     | `isUnknown()`    |
| `_edge`, a hidden name | null           | null     | `isObfuscated()` |

### Server responses

`Server\Response` creates a PSR-7 response with its status, body, and headers.

#### Creating a response

Each method creates a PSR-7 response with its status. The body comes first, and then any number of headers.

```php
Server\Response::notFound(body: ['error' => 'Order not found.']);
Server\Response::from(body: ['error' => 'Slow down.'], code: Code::TOO_MANY_REQUESTS);
Server\Response::noContent();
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

The interface of these methods is `Server\Responses`.

#### Response body

The body is written as JSON, and `Content-Type` is `application/json; charset=utf-8` unless you give a
[ContentType](#contenttype). A 1xx, 204, 205, or 304 cannot have content, so it gets neither.

| Body                                                                          | Written as                                                     |
|-------------------------------------------------------------------------------|----------------------------------------------------------------|
| Array, number, or boolean                                                     | JSON.                                                          |
| String                                                                        | The text as it is, without quotes.                             |
| `Serializable` of [tiny-blocks/mapper](https://github.com/tiny-blocks/mapper) | Its JSON.                                                      |
| `JsonSerializable` of PHP                                                     | Its JSON, and a text has quotes.                               |
| Backed enum                                                                   | Its value, in JSON.                                            |
| Enum without values                                                           | The name of the case, without quotes.                          |
| Null                                                                          | Nothing, and `Content-Type` is still JSON. Prefer `noContent`. |

```php
(string)Server\Response::ok(body: ['id' => 42, 'city' => 'São Paulo'])->getBody(); # {"id":42,"city":"São Paulo"}
```

An object inside an array is written by `json_encode`, so `JsonSerializable` works there. A `Serializable` without
`jsonSerialize()` that has only private properties is written as its `toArray()`. **One that also has public properties
shows only those, so give its `toArray()` instead.** A [collection](https://github.com/tiny-blocks/collection) inside an
array is written as its elements. Invalid UTF-8 is replaced by the character U+FFFD.

Raises `BodyTypeIsUnsupported` when the body is any other value, such as an open file, and `ResponseBodyIsNotEncodable`
when JSON cannot represent a value, such as `NAN`.

#### withStatus

Replaces the status, with an optional reason phrase, where line breaks and other control characters become a space.
Without one, the phrase is the message of the [Code](#code), or empty for a status that the enum does not have.

```php
$response->withStatus(299)->getStatusCode();               # 299
$response->withStatus(200, 'All good')->getReasonPhrase(); # All good
```

Raises `StatusCodeIsOutOfRange` outside 100 to 599.

#### withProtocolVersion

Replaces the version, which starts as `1.1`. The others are `1.0`, `2`, and `3`. An unknown minor version becomes the
highest known one of the same major.

```php
$response->withProtocolVersion('2.0')->getProtocolVersion(); # 2
$response->withProtocolVersion('1.9')->getProtocolVersion(); # 1.1
```

Raises `ProtocolVersionIsUnsupported` for any other major version, or a text that is not a version.

#### withHeader and withAddedHeader

`withHeader` replaces a header, and `withAddedHeader` keeps the values that are already there. Use them for a header
that has no class in this library.

```php
$response->withHeader('X-Trace-Id', 'abc-123')->getHeaderLine('X-Trace-Id');                   # abc-123
$response->withHeader('Vary', 'Accept')->withAddedHeader('Vary', 'Origin')->getHeader('Vary'); # ['Accept', 'Origin']
```

These rules apply to every header of a response, also to the ones given at its creation:

| Exception                    | Raised when                                                                                                                                                       |
|------------------------------|-------------------------------------------------------------------------------------------------------------------------------------------------------------------|
| `HeaderNameIsInvalid`        | The name is empty or has a character that is not allowed, such as a space.                                                                                        |
| `HeaderValueIsInvalid`       | The value has a control character, such as a line break, or is not a text, a number, or a list of them.                                                           |
| `HeaderIsConnectionSpecific` | The header belongs to the web server: `Connection`, `Keep-Alive`, `Proxy-Connection`, `Transfer-Encoding`, `Upgrade`, or `TE` with a value other than `trailers`. |

#### ContentType

Gives the media type of the response, with an optional charset. It replaces the JSON default.

```php
$page = Server\Response::ok('<h1>Hello</h1>', ContentType::textHtml(charset: Charset::UTF_8));
$page->getHeaderLine('Content-Type'); # text/html; charset=utf-8
```

| Method                        | `mimeType()` returns                    |
|-------------------------------|-----------------------------------------|
| `applicationJson()`           | `MimeType::APPLICATION_JSON`            |
| `applicationPdf()`            | `MimeType::APPLICATION_PDF`             |
| `applicationOctetStream()`    | `MimeType::APPLICATION_OCTET_STREAM`    |
| `applicationFormUrlencoded()` | `MimeType::APPLICATION_FORM_URLENCODED` |
| `textHtml()`                  | `MimeType::TEXT_HTML`                   |
| `textPlain()`                 | `MimeType::TEXT_PLAIN`                  |

`toString()` returns the value of the header. The cases of `Charset` are `UTF_8`, `UTF_16`, `ASCII`, `ISO_8859_1`,
`WINDOWS_1252`, `BIG5`, `EUC_KR`, `GB2312`, `KOI8_R`, and `SHIFT_JIS`.

#### CacheControl

Tells browsers and proxies how to keep the response.

```php
$oneHour = ResponseCacheDirectives::maxAge(seconds: MaxAge::ONE_HOUR);
$cacheControl = CacheControl::fromResponseDirectives(ResponseCacheDirectives::private(), $oneHour);
Server\Response::ok(['id' => 42], $cacheControl)->getHeaderLine('Cache-Control'); # private, max-age=3600
```

Give a single directive to the response as it is, without `CacheControl`.

**Without `private()`, a proxy may give the response of one user to another, even when it sets a cookie.** `public()`,
`sharedMaxAge()`, and `mustRevalidate()` allow it also for a request with `Authorization`.

| `ResponseCacheDirectives`           | Meaning                                                                    |
|-------------------------------------|----------------------------------------------------------------------------|
| `maxAge(seconds:)`                  | The response is fresh for this time.                                       |
| `sharedMaxAge(seconds:)`            | The same, only for shared caches, where it replaces `maxAge`.              |
| `private()`                         | Only the browser of the user may keep it.                                  |
| `public()`                          | Any cache may keep it.                                                     |
| `noCache()`                         | It may be kept, but must be checked with the server before each use.       |
| `noStore()`                         | It must not be kept at all. Use it for private data.                       |
| `noTransform()`                     | Proxies must not change it.                                                |
| `immutable()`                       | While fresh, it does not change, so a reload does not ask for it again.    |
| `mustRevalidate()`                  | Once stale, it must not be used without a check.                           |
| `proxyRevalidate()`                 | The same, only for shared caches.                                          |
| `staleIfErrorFor(seconds:)`         | Once stale, it may still be used for this time when the server fails.      |
| `staleWhileRevalidateFor(seconds:)` | Once stale, it may still be used for this time while a new one is fetched. |

#### MaxAge

Names the usual lifetimes, for [CacheControl](#cachecontrol) and [Cookie](#cookie-1). A number of seconds is accepted in
the same place.

The cases are `ONE_MINUTE`, `FIVE_MINUTES`, `TEN_MINUTES`, `ONE_HOUR`, `ONE_DAY`, `ONE_WEEK`, `THIRTY_DAYS`, and
`ONE_YEAR`.

```php
MaxAge::ONE_WEEK->value;                                  # 604800
ResponseCacheDirectives::maxAge(seconds: 90)->toString(); # max-age=90
```

#### Cookie

Sets a cookie. Give several to set more than one. **A cookie has no protection until you ask for it**, so use `secure()`
and `httpOnly()` for anything that identifies a user.

```php
$session = Cookie::create(name: 'session', value: 'abc123')->secure()->httpOnly()->withPath(path: '/');
$lasting = $session->withMaxAge(seconds: MaxAge::ONE_WEEK)->withSameSite(sameSite: SameSite::STRICT);
Server\Response::ok(['ok' => true], $lasting)->getHeaderLine('Set-Cookie');
# session=abc123; Max-Age=604800; Path=/; Secure; HttpOnly; SameSite=Strict
```

| Method                    | Effect                                                                                                     |
|---------------------------|------------------------------------------------------------------------------------------------------------|
| `secure()`                | Sent only over `https`.                                                                                    |
| `httpOnly()`              | Not readable by JavaScript.                                                                                |
| `withSameSite(sameSite:)` | How it is sent with requests from other sites: `STRICT`, `LAX`, or `NONE`, which also turns `secure()` on. |
| `withPath(path:)`         | Sent only below this path.                                                                                 |
| `withDomain(domain:)`     | Sent to this domain and its subdomains.                                                                    |
| `withMaxAge(seconds:)`    | Lasts this time. Replaces `withExpires`.                                                                   |
| `withExpires(expires:)`   | Lasts until this date. Replaces `withMaxAge`.                                                              |
| `partitioned()`           | Kept apart for each site that embeds yours. Also turns `secure()` on.                                      |
| `withValue(value:)`       | Replaces the value.                                                                                        |

A name that starts with `__Secure-` or `__Host-` turns `secure()` on, and `__Host-` also sets the path `/`. Browsers
ignore a `__Host-` cookie with a domain or another path, and any cookie whose name and value pass 4,096 bytes together.
The domain is a host name only, without scheme, port, or path.

Raises `CookieNameIsInvalid`, `CookieValueIsInvalid`, `CookiePathIsInvalid`, or `CookieDomainIsInvalid`, which are
`InvalidArgumentException`, for a character that is not allowed, or an empty name. Encode a value that can have spaces,
commas, semicolons, double quotes, or backslashes.

#### Deleting a cookie

Build the cookie as it was created and call `expired()`, which tells the browser to delete it.

```php
$session = Cookie::create(name: 'session', value: '')->secure()->withPath(path: '/');
Server\Response::noContent($session->expired())->getHeaderLine('Set-Cookie');
# session=; Max-Age=0; Expires=Thu, 01 Jan 1970 00:00:00 GMT; Path=/; Secure
```

`Cookie::expire(name:)` does it from the name alone. Repeat the path, the domain, `partitioned()`, and
`withSameSite(sameSite: SameSite::NONE)` that the cookie was created with, or the browser keeps it.

#### Link

Writes the pagination links of RFC 8288 in the `Link` header. The cases of `LinkRelation` are `FIRST`, `PREVIOUS`,
`NEXT`, `LAST`, and `SELF`.

```php
$links = Link::to(uri: 'https://api.example.com/items?page=1', relation: LinkRelation::PREVIOUS)
    ->and(uri: 'https://api.example.com/items?page=3', relation: LinkRelation::NEXT);
Server\Response::ok(['data' => []], $links)->getHeaderLine('Link');
# <https://api.example.com/items?page=1>; rel="prev", <https://api.example.com/items?page=3>; rel="next"
```

Raises `LinkUriIsInvalid` when the URI is empty or has a line break or an angle bracket.

### Client

`Http` sends a `Client\Request` to one base URL and returns a `Client\Response`. A `Client\Transport` does the sending.

#### Http

Needs a base URL and a transport. The path of the base URL is kept, and the URL of each request is added to it.

```php
$http = Http::create()->withBaseUrl(url: 'https://api.example.com/v1')->withTransport(transport: $transport)->build();
$http = Http::with(baseUrl: 'https://api.example.com/v1', transport: $transport);
```

The two lines do the same. The options [withBaseUrlSchemes](#withbaseurlschemes) and
[withDefaultHeaders](#withdefaultheaders) of the builder are also arguments of `with`.

Raises `BaseUrlIsInvalid` when the base URL is not `http` or `https`, has no valid host and port, or has a fragment, and
`HttpConfigurationInvalid` from `build()` when the base URL or the transport is missing.

#### NetworkTransport

Sends the requests for real, through a PSR-18 client and a PSR-17 factory.

```php
<?php

declare(strict_types=1);

use GuzzleHttp\Client;
use GuzzleHttp\Psr7\HttpFactory;
use TinyBlocks\Http\Client\Transports\NetworkTransport;
use TinyBlocks\Http\Http;

$guzzle = new Client(config: ['timeout' => 30, 'connect_timeout' => 5]);
$factory = new HttpFactory();

$http = Http::with(
    baseUrl: 'https://api.example.com/v1',
    transport: NetworkTransport::with(client: $guzzle, factory: $factory)
);
```

The short examples below use these `$guzzle` and `$factory`.

**Set the timeouts on the PSR-18 client, or a request can wait forever.** PSR-18 has no timeout, so this library has
none to set:

| Client                             | Total time     | Other limits                                        |
|------------------------------------|----------------|-----------------------------------------------------|
| Guzzle                             | `timeout`      | `connect_timeout`, for the connection.              |
| Symfony, through its `Psr18Client` | `max_duration` | `timeout`, for the time without receiving any data. |

#### withBaseUrlSchemes

Refuses a base URL that is not `https`, so a wrong configuration fails before any request is sent. Choose the case by
the environment when the local one uses `http`. `Http::with` takes the same in `baseUrlSchemes`.

| `BaseUrlSchemes` | Base URL accepted                             |
|------------------|-----------------------------------------------|
| `HTTP_AND_HTTPS` | `http`, `https`, or empty. It is the default. |
| `HTTPS_ONLY`     | `https`.                                      |

```php
$builder = Http::create()->withBaseUrl(url: 'https://api.example.com')->withTransport(transport: $transport);
$http = $builder->withBaseUrlSchemes(schemes: BaseUrlSchemes::HTTPS_ONLY)->build();
BaseUrlSchemes::HTTPS_ONLY->accepts(baseUrl: 'http://localhost'); # false
```

```php
$http = Http::with(
    baseUrl: 'https://api.example.com',
    transport: $transport,
    baseUrlSchemes: BaseUrlSchemes::HTTPS_ONLY
);
```

It does not cover redirects, which have their own [option](#httpsonly-and-withoutdowngrade).

Raises `BaseUrlIsNotHttps` from `build()` or `with()` when `HTTPS_ONLY` refuses the base URL. The message names the base
URL without its user, password, query, and fragment. **The path is kept, so a secret in it is in the message.** To
refuse an address of your own, raise it with `BaseUrlIsNotHttps::for(url: $url)`.

#### withDefaultHeaders

Sets headers that go with every request. `Http::with` takes the same in `defaultHeaders`.

```php
$defaults = Headers::fromArray(entries: ['Authorization' => 'Bearer token']);
$http = Http::with(baseUrl: 'https://api.example.com', transport: $transport, defaultHeaders: $defaults);
```

A header of the request wins over a default one, and both win over the ones of the library: `Accept: application/json`
on every request, and `Content-Type: application/json` on a request that has a body. For a server that demands the type
on a request without a body, set it here or with `withHeader`. A header set by you is always sent. For a value that
changes, use [HeaderSettingClient](#headersettingclient).

#### HeaderSettingClient

Decorates a PSR-18 client and sets headers whose values are read again on every request. Use it for a token that is
renewed or for a correlation identifier.

```php
$token = static fn(): string => sprintf('Bearer %s', trim(file_get_contents('/run/secrets/token')));
$client = Client\HeaderSettingClient::with(client: $guzzle, headerValues: ['Authorization' => $token]);
```

The value replaces the header of the request. An empty one leaves the request as it is. Give the result to
[NetworkTransport](#networktransport) in place of the client.

#### InMemoryTransport

Replaces the network in tests. It returns the prepared responses in order, and keeps the requests it received.

```php
$transport->lastReceivedRequest()?->url();         # https://api.example.com/v1/charges
$transport->lastReceivedRequest()?->encodedBody(); # {"order":42,"amount":12.5}
count($transport->receivedRequests());             # 1
```

| Method                                                    | Use                                             |
|-----------------------------------------------------------|-------------------------------------------------|
| `Client\Response::with(code:, body:, headers:)`           | Prepares a JSON response. The body is optional. |
| `Client\Response::withContent(code:, content:, headers:)` | Prepares a response with any text, such as CSV. |
| `lastReceivedRequest()`                                   | Returns the last request, or null.              |
| `receivedRequests()`                                      | Returns every request, in order.                |

In a received request, the query is already part of `url()`. To compare two responses, compare `content()` or `body()`,
since equal `Client\Response` objects can differ after `body()` is called.

Raises `NoMoreResponses` on one request more than the prepared responses. `content` and `stream` of a prepared response
raise `ResponseBodyIsNotEncodable` when JSON cannot represent its body.

#### Transport

Implement `Client\Transport` to add behavior around every request, or to send it in another way. The request arrives
with its complete URL and headers.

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

To send the request yourself, `encodedBody()` gives the body and `headers()->applyTo(message: $psrRequest)` copies the
headers. Create the result from the PSR-7 response with `Response::from`, or with `Response::streamed` to leave its body
unread. Both take the [limit](#response-body-limit) in `maxBytes`.

### Client requests

A `Client\Request` is immutable. Each `with...` method returns a copy.

#### Creating a request

There is one method for each HTTP method. An array body is sent as JSON.

| Method                                           | Takes                                                 |
|--------------------------------------------------|-------------------------------------------------------|
| `get()`, `head()`, `delete()`                    | `url`, `headers`, `queryParameters`                   |
| `post()`, `put()`, `patch()`                     | `url`, `body`, `headers`, `queryParameters`           |
| `for()`, for `OPTIONS` or a `DELETE` with a body | `method`, `url`, `body`, `headers`, `queryParameters` |

```php
Client\Request::post(url: '/charges', body: ['amount' => 1000]);
Client\Request::for(method: Method::OPTIONS, url: '/charges');
```

The URL is sent as given, so a value that goes in the path belongs in [withPathParameters](#withpathparameters).
Invalid UTF-8 in a JSON body is replaced by the character U+FFFD, and a form keeps the bytes.

Raises these when the request is sent:

- `MalformedPath` when the URL has a scheme, a host, or a control character, or goes above the base URL with `..`. A
  request cannot leave the base URL.
- `RequestBodyIsNotEncodable` when JSON cannot represent a value of the body, such as `INF`. `encodedBody()` raises it
  too, and [InMemoryTransport](#inmemorytransport) never does.

#### withPathParameters

Writes values in the path, each one in the place of the name in braces. A value is a text, a number, or an enum that has
values, and it is encoded, so it cannot lead to another path, whatever it has.

```php
Client\Request::get(url: '/users/{userId}/cards')->withPathParameters(pathParameters: ['userId' => 'a/b']);
# Sent to /users/a%2Fb/cards
```

Raises `MalformedPath` when the request is sent and a value is empty, `.`, or `..`, or when the names are not the ones
in the path.

#### queryParameters

Adds parameters to the query of the URL, encoded. `withQueryParameters` replaces the ones of an existing request.

```php
Client\Request::get(url: '/charges?page=2', queryParameters: ['status' => 'paid', 'limit' => 50]);
# Sent to /charges?page=2&status=paid&limit=50
```

A name that is also in the URL is sent twice. The values are sent as the ones of [withFormBody](#withformbody).

#### withFormBody

Sends the body as a form, `application/x-www-form-urlencoded`, with any method. It also sets the `Content-Type`, unless
the request already has one.

```php
$form = Client\Request::post(url: '/oauth/token')->withFormBody(fields: ['scope' => 'read write', 'force' => true]);
$form->encodedBody(); # scope=read+write&force=1
```

| Field             | Sent as                                           |
|-------------------|---------------------------------------------------|
| `true` or `false` | `1` or `0`. For the word, give the text `'true'`. |
| Null or `[]`      | Nothing. The field is left out.                   |
| An empty string   | `name=`                                           |
| `['a', 'b']`      | `tags[0]=a&tags[1]=b`, with the brackets encoded. |
| `['city' => 'X']` | `address[city]=X`, with the brackets encoded.     |
| A `DateTime`      | Nothing. Give it as text.                         |

Only this method sends a form. An array body with a form `Content-Type` set by hand is still sent as JSON.

#### withObjectBody

Sends the body as a JSON object, also when it has no fields. An empty array body is sent as `[]`, which an API that
expects an object refuses.

```php
Client\Request::patch(url: '/charges/1')->withObjectBody(fields: [])->encodedBody(); # {}
```

#### Inspecting a request

| Method                         | Use                                                     |
|--------------------------------|---------------------------------------------------------|
| `url()`, `method()`            | Read the URL and the [Method](#method-1).               |
| `headers()`                    | Reads the [Headers](#headers).                          |
| `queryParameters()`            | Reads the parameters given apart from the URL, or null. |
| `pathParameters()`             | Reads the values given for the path, or null.           |
| `body()`                       | Reads the body as it was given, or null.                |
| `encodedBody()`                | Reads the body as it is sent, JSON or form, or null.    |
| `withUrl(url:)`                | Replaces the URL.                                       |
| `withHeader(name:, value:)`    | Sets one header.                                        |
| `withoutHeader(name:)`         | Leaves one header out, also a default one.              |
| `withMergedHeaders(defaults:)` | Adds the headers that are missing.                      |

```php
$post = Client\Request::post(url: '/charges', body: ['amount' => 1000])->withHeader(name: 'X-Trace-Id', value: 'abc');
$post->headers()->get(name: 'x-trace-id'); # abc
$post->encodedBody();                      # {"amount":1000}
```

#### Headers

The headers of a request or of a response, which `headers()` returns. Names are not case-sensitive, and a header with
several values has them joined by a comma.

```php
$headers = Headers::from(ContentType::applicationJson(), UserAgent::from(product: 'MyApp'));
Client\Request::post(url: '/charges', body: ['amount' => 1000], headers: $headers);
$headers->get(name: 'user-agent'); # MyApp
```

| Method                                         | Use                                                                                        |
|------------------------------------------------|--------------------------------------------------------------------------------------------|
| `from(...)`                                    | Joins [Headerable](#headerable) objects. The last one wins, and every cookie is kept.      |
| `fromArray(entries:)`, `fromMessage(message:)` | Read them from an array, or from any PSR-7 message.                                        |
| `empty()`                                      | Has no headers.                                                                            |
| `get(name:)`, `attribute(name:)`               | Return a value as text or as an [Attribute](#attribute), or null.                          |
| `lines(name:)`                                 | Returns the lines of a header. `Set-Cookie` has one for each cookie, and `get` joins them. |
| `has(name:)`, `toArray()`                      | Tell whether a header is there, and return all of them.                                    |
| `with(name:, value:)`, `without(name:)`        | Set one header, and remove one.                                                            |
| `mergedWith(other:)`                           | Adds the headers that are missing, and keeps the existing ones.                            |
| `applyTo(message:)`                            | Copies them to a PSR-7 message.                                                            |

Raises `HeaderNameIsInvalid` or `HeaderValueIsInvalid`, by the rules of
[withHeader](#withheader-and-withaddedheader).

#### Headerable

The interface of everything that can be given as a header, to a request or to a response. `ContentType`, `CacheControl`,
`ResponseCacheDirectives`, `Cookie`, `Link`, `Forwarded`, and `UserAgent` implement it. Implement it to give a type to a
header of your own.

```php
<?php

declare(strict_types=1);

use TinyBlocks\Http\Client\Request;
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

$headers = Headers::from(new IdempotencyKey(value: 'order-42'));
$request = Request::post(url: '/charges', body: ['amount' => 1000], headers: $headers);

$request->headers()->toArray(); # ['Idempotency-Key' => 'order-42']
```

#### UserAgent

Writes the `User-Agent` header from a product and an optional version.

```php
UserAgent::from(product: 'MyApp', version: '1.2.3')->toArray(); # ['User-Agent' => 'MyApp/1.2.3']
```

Raises `UserAgentProductIsEmpty` when the product is empty, and `UserAgentValueIsInvalid` when the product has a slash
or either of them has a control character.

#### Writing Forwarded

An application that is itself a proxy adds an element about the request it received, and sends the header with the
outbound request.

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

`ForwardedNode::of` takes an IP address, and `ForwardedNode::from` takes any node as the header writes it. To drop what
the client sent, start from `Forwarded::of(element: $element)`.

Raises `ForwardedIsInvalid` when an address, a host, a protocol, or a port is not valid.

### Client responses

`send` returns a `Client\Response` whatever its status, so check it before you read the body.

#### orFail

Returns the same response when its status is 200 to 299.

```php
$charge->orFail()->body()->get(key: 'id')->toString(); # ch_1
```

Raises `HttpResponseUnsuccessful` for any other status. The exception has the status in `statusCode()` and `code()`, the
decoded body in `body()`, and the whole response in `response()`, for its headers and for a body that is not JSON.

#### statusCode and code

`statusCode` returns the status as an integer, and `code` as a case of [Code](#code). `isSuccess` tells whether it is
200 to 299, and `isError` whether it is 400 to 599.

```php
$charge->statusCode(); # 201
$charge->code();       # Code::CREATED
$charge->isSuccess();  # true
```

For a status that the enum does not have, such as the `520` of some proxies, `code` gives the one of its class, here
`Code::INTERNAL_SERVER_ERROR`, as [RFC 9110](https://www.rfc-editor.org/rfc/rfc9110#section-15) asks. Decide with
`code`, and log `statusCode`, which is always the status received.

#### body and bodyOrFail

Return the decoded JSON of the response, as a `Body` with `get` and `toArray`. They differ when the content is not a
JSON object or list, such as the HTML error page of a proxy: `body` returns an empty `Body`, and `bodyOrFail` raises
`ResponseBodyIsNotJson`.

```php
$page = Client\Response::withContent(code: Code::OK, content: '<h1>Maintenance</h1>');
$page->body()->toArray(); # []
$page->bodyOrFail();      # Raises ResponseBodyIsNotJson.
```

A response without content, such as a 204, gives an empty `Body` in both.

`Body::fromResponse` and `Body::fromServerRequest` decode a PSR-7 message that did not come through this library, and
`Body::fromArray` wraps an array. `fromResponse` has the same [limit](#response-body-limit), and leaves the stream open.

#### content

Returns the body as text. Use it for CSV and any other format that is not JSON.

```php
Client\Response::withContent(code: Code::OK, content: "id;name\n1;Hydra\n")->content(); # "id;name\n1;Hydra\n"
```

#### Response body limit

A body is read into memory up to 16 MiB. Change the limit with `maxBytes`, in bytes.

```php
Client\Transports\NetworkTransport::with(client: $guzzle, factory: $factory, maxBytes: 1024 * 1024);
```

Raises `ResponseBodyTooLarge` when the body is larger. `maxBytes()` of the exception has the limit.

#### stream and close

`stream` returns the body as a PSR-7 stream. To read a body that is too large for memory, create the transport with
`NetworkTransport::streaming`, and turn on the streaming of the PSR-18 client, which in Guzzle is the `stream` option.
The body is then read only when asked for.

```php
<?php

declare(strict_types=1);

use GuzzleHttp\Client;
use GuzzleHttp\Psr7\HttpFactory;
use TinyBlocks\Http\Client\Request;
use TinyBlocks\Http\Client\Transports\NetworkTransport;
use TinyBlocks\Http\Http;

$guzzle = new Client(config: ['stream' => true, 'timeout' => 600, 'connect_timeout' => 5]);

$http = Http::with(
    baseUrl: 'https://files.example.com',
    transport: NetworkTransport::streaming(client: $guzzle, factory: new HttpFactory())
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

To read line by line, `stream()->detach()` gives the PHP resource for `fgets`. Close it with `fclose`, since `close` no
longer reaches it.

`stream` has no size limit. `content` and `body` read the whole body under the [limit](#response-body-limit), keep it,
and close the stream. **Read a streamed body in one way only:** after `stream` gave a part of it, `content` and `body`
return only the rest.

**With Guzzle 7 and its `stream` option, a body cut by the network ends without an error.** Compare its size with the
`Content-Length`, or use Guzzle 8, which raises a failure.

Raises `ResponseStreamIsConsumed` when `stream` is called after them, `ResponseStreamIsClosed` when the body is read
after `close`, and `ResponseBodyIsIncomplete` when the connection fails while `content` or `body` reads it.

#### raw

Returns the PSR-7 response that the PSR-18 client gave.

```php
$charge->raw(); # Raises SynthesizedResponseHasNoRaw.
```

Raises `SynthesizedResponseHasNoRaw` for a response made with `with` or `withContent`, as in
[tests](#inmemorytransport), since there is no PSR-7 response behind it.

#### Handling failures

Every exception that this library raises in `send`, and while a response is read, implements `HttpFailure`. Catch the
specific ones first.

```php
<?php

declare(strict_types=1);

use TinyBlocks\Http\Client\Request;
use TinyBlocks\Http\Client\Response;
use TinyBlocks\Http\Client\Transports\InMemoryTransport;
use TinyBlocks\Http\Code;
use TinyBlocks\Http\Exceptions\HttpFailure;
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
} catch (HttpFailure $exception) {
    # Any other failure, such as an invalid path or a refused redirect.
    echo $exception->getMessage();
}
```

`NetworkTransport` raises a `TransportFailure` when the PSR-18 client fails. It has `url()`, `method()`, and `reason()`,
and is one of these:

| Exception            | Cause                                                     |
|----------------------|-----------------------------------------------------------|
| `HttpNetworkFailed`  | DNS, refused or lost connection, or timeout.              |
| `HttpRequestInvalid` | The client refused the request, or could not complete it. |
| `HttpRequestFailed`  | Any other failure of the client.                          |

The exceptions of [RedirectPolicy](#redirectpolicy) are not a `TransportFailure`.

Messages and `reason()` are safe to log, because a URL in them has no user, password, query, or fragment, and a refused
header value is never shown. Control characters are written as escapes, such as `\x0A`. `url()`, `getRequest()`, and the
message of `getPrevious()` can have the complete URL, so keep them out of logs.

### Redirects

#### RedirectPolicy

Follows redirects, up to a number of hops. Without it, a redirect is returned as a response.

```php
$redirecting = Client\RedirectPolicy::upTo(maxHops: 5)->httpsOnly()->applyTo(client: $guzzle, factory: $factory);
$network = Client\Transports\NetworkTransport::with(client: $redirecting, factory: $factory);
```

| Response                                  | What is sent next                                |
|-------------------------------------------|--------------------------------------------------|
| 303                                       | A `GET` without a body. A `HEAD` stays a `HEAD`. |
| 301, 302, 307, or 308                     | The same method and body, to another server too. |
| The same, when the body cannot be rewound | Nothing. The redirect is returned as a response. |
| No `Location` header                      | Nothing. The redirect is returned as a response. |

A relative `Location` is resolved against the URL that was redirected. Apply the policy to the client closest to the
network, beneath the other [decorators](#01-in-which-order-do-the-client-decorators-go), and turn off the redirects of
that client. Guzzle already has them off when it is used through PSR-18.

Raises `RedirectLimitExceeded` for one redirect more than the limit, and `RedirectTargetRefused` for a target that is
not a valid `http` or `https` URL. `getRequest()` of both has the request that was redirected.

#### httpsOnly and withoutDowngrade

Choose the targets that [RedirectPolicy](#redirectpolicy) refuses with `RedirectTargetRefused`. Without them, a redirect
from `https` to `http` is followed.

| Method               | Refuses                                          |
|----------------------|--------------------------------------------------|
| `httpsOnly()`        | Every `http` target.                             |
| `withoutDowngrade()` | An `http` target, only when coming from `https`. |

```php
$policy = Client\RedirectPolicy::upTo(maxHops: 5)->withoutDowngrade();
```

#### withCredentialHeaders

Names more headers to remove when a redirect goes to another scheme, host, or port. `Authorization`,
`Proxy-Authorization`, and `Cookie` are always removed. **Any other header reaches the other server**, so name every
header of yours that has a secret.

```php
$policy = Client\RedirectPolicy::upTo(maxHops: 5)->withCredentialHeaders('X-Api-Key', 'X-Signature');
```

Raises `HeaderNameIsInvalid` when a name is not a valid header name.

### Retries

The classes of this group are in `TinyBlocks\Http\Client\Resilience`.

#### RetryingClient

Decorates a PSR-18 client and sends a request again after a failure that may pass. **Only a request that is safe to
repeat is retried:** a `GET`, `HEAD`, `PUT`, `DELETE`, `OPTIONS`, `TRACE`, or `QUERY`, and any request with an
`Idempotency-Key` header, which the server must support. Any other is sent once, because a `POST` that failed may
already have been processed, and a second one could create a second charge.

```php
<?php

declare(strict_types=1);

use GuzzleHttp\Client;
use GuzzleHttp\Psr7\HttpFactory;
use TinyBlocks\Http\Client\Resilience\RetryAfter;
use TinyBlocks\Http\Client\Resilience\RetryingClient;
use TinyBlocks\Http\Client\Transports\NetworkTransport;
use TinyBlocks\Http\Http;

$retrying = RetryingClient::create()
    ->withClient(client: new Client(config: ['timeout' => 10, 'connect_timeout' => 5]))
    ->withRetryAfter(retryAfter: RetryAfter::upTo(seconds: 30))
    ->withMaxAttempts(maxAttempts: 3)
    ->build();

$http = Http::with(
    baseUrl: 'https://api.example.com',
    transport: NetworkTransport::with(client: $retrying, factory: new HttpFactory())
);
```

| Failure                             | `AttemptOutcome`   | Retried                                        |
|-------------------------------------|--------------------|------------------------------------------------|
| A timeout, or a 408 or 504 response | `TIMEOUT`          | Yes                                            |
| Any other network failure           | `CONNECTION_RESET` | Yes                                            |
| Any other 5xx response              | `SERVER_ERROR`     | Yes                                            |
| Any other 4xx response              | `CLIENT_ERROR`     | Only a 429, with [RetryAfter](#withretryafter) |

When the attempts end, the last response is returned or the last failure is raised. The timeout of the client is for
each attempt, so the total time can reach the attempts times the timeout, plus the waits. A request whose body cannot be
rewound is sent once.

Each call changes the builder itself, so create one for each client.

Raises `ClientNotConfigured` from `build()` without `withClient`. In the short examples below, `$builder` is
`RetryingClient::create()->withClient(client: $guzzle)`.

#### withMaxAttempts

Sets the number of attempts, the first one included, so 2 means one retry. It is 3 when omitted.

```php
$builder->withMaxAttempts(maxAttempts: 2)->build();
```

#### withNonIdempotentRequests

Retries every request, a `POST` or a `PATCH` without an `Idempotency-Key` header included. Use it only when the server
does no harm by processing the same request twice. A client that is already built has the same method, which returns a
copy.

```php
$builder->withNonIdempotentRequests()->build();
```

#### withBackoff

Sets the wait between the attempts. Implement `Backoff` for another rule. Its `delayFor` receives the number of the
attempt that failed and returns microseconds.

| `Backoff`                                   | Waits                                                                                                   |
|---------------------------------------------|---------------------------------------------------------------------------------------------------------|
| `ExponentialBackoff::with(randomizer:)`     | 100 ms, then 200 ms, 400 ms, and so on, each one up to 30 percent shorter or longer. It is the default. |
| `FixedDelay::ofMicroseconds(microseconds:)` | Always the same.                                                                                        |

```php
$builder->withBackoff(backoff: Client\Resilience\FixedDelay::ofMicroseconds(microseconds: 500_000))->build();
```

The variation keeps many clients from trying again at the same moment.

#### withRetryAfter

Waits what the server asks in the `Retry-After` header of a 429 or a 503, up to a maximum in seconds. A 429 is retried
only with this option.

```php
$builder->withRetryAfter(retryAfter: Client\Resilience\RetryAfter::upTo(seconds: 30))->build();
```

| `Retry-After`                        | Wait                                    |
|--------------------------------------|-----------------------------------------|
| A number of seconds, or an HTTP date | That time, never more than the maximum. |
| A date in the past                   | None.                                   |
| Absent or unreadable                 | The one of the [backoff](#withbackoff). |

To test a date, `RetryAfter::withClock` takes a `WallClock` of [tiny-blocks/time](https://github.com/tiny-blocks/time),
such as its `FixedWallClock`. `delayFor` of the policy returns the wait for a PSR-7 response in microseconds, or null
when the backoff is used, and `covers` tells whether its status is one of the two.

Raises `RetryAfterMaximumIsNegative` from `upTo` when the maximum is negative.

#### withListener

Reports every failed attempt to a `RetryListener`, the last one included. Successful attempts are not reported.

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

$retrying = RetryingClient::create()
    ->withClient(client: new Client(config: ['timeout' => 10, 'connect_timeout' => 5]))
    ->withListener(listener: new PrintingRetryListener())
    ->build();
```

The outcomes are in the table of [RetryingClient](#retryingclient). `isRetryable` of an outcome is false only for
`CLIENT_ERROR`, even when a 429 is retried. `AttemptOutcome::fromStatusCode` and `AttemptOutcome::fromThrowable`
classify a failure in code of your own.

#### withSleeper

Replaces the `Sleeper` of [tiny-blocks/time](https://github.com/tiny-blocks/time) that waits between the attempts. The
default, `TinyBlocks\Time\SystemSleeper`, blocks the process. In a coroutine runtime, give it the pause functions of the
runtime, such as the ones of `Swoole\Coroutine`:

```php
$pause = static fn(int $seconds): mixed => Coroutine::sleep($seconds);
$shortPause = static fn(int $microseconds): mixed => Coroutine::sleep($microseconds / 1_000_000);
$sleeper = SystemSleeper::using(pauseSeconds: $pause, pauseMicroseconds: $shortPause);
```

In tests, give functions that do nothing, so a retry does not wait. Implement `Sleeper` for anything else.

#### withClock

Replaces the `MonotonicClock` of [tiny-blocks/time](https://github.com/tiny-blocks/time) that measures the time of each
attempt for the [listener](#withlistener). Use it to have a fixed time in tests. The default is the clock of the system,
`TinyBlocks\Time\SystemMonotonicClock`.

```php
$builder->withClock(clock: new SystemMonotonicClock())->build();
```

#### InterruptionDetectingClient

Makes a connection lost in the middle of the response body be retried. Guzzle does not report it as a network failure,
so put this decorator around the Guzzle client. It needs Guzzle 8.3 or later.

```php
$detecting = Client\Resilience\InterruptionDetectingClient::from(client: $guzzle);
$retrying = Client\Resilience\RetryingClient::create()->withClient(client: $detecting)->build();
```

The server had already answered, so it may have processed the request. A response with a status that is not retried,
such as a 404, keeps the failure of Guzzle, and a body read with the `stream` option of Guzzle is not covered.

Raises `ResponseInterrupted`, a PSR-18 network failure. When it remains after the last attempt, `Http` raises it as
`HttpNetworkFailed`.

### Status codes and methods

#### Code

An enum with the HTTP status codes.

```php
Code::NOT_FOUND->value;     # 404
Code::NOT_FOUND->message(); # Not Found
Code::from(404);            # Code::NOT_FOUND
```

| Method              | True for    |
|---------------------|-------------|
| `isInformational()` | 1xx         |
| `isSuccess()`       | 2xx         |
| `isRedirection()`   | 3xx         |
| `isClientError()`   | 4xx         |
| `isServerError()`   | 5xx         |
| `isError()`         | 4xx and 5xx |
| `isTimeout()`       | 408 and 504 |

#### Checking an integer

These static methods of `Code` take a status as an integer, even one that the enum does not have.

| Method                   | Returns                                                        |
|--------------------------|----------------------------------------------------------------|
| `isSuccessCode(code:)`   | Whether it is 200 to 299.                                      |
| `isErrorCode(code:)`     | Whether it is 400 to 599.                                      |
| `isValidCode(code:)`     | Whether the enum has a case for it.                            |
| `tryFromNullable(code:)` | The case, or null when there is none or when the code is null. |

```php
Code::isSuccessCode(code: 299);   # true
Code::isValidCode(code: 299);     # false
Code::tryFromNullable(code: 299); # null
```

#### Method

An enum with the HTTP methods: `GET`, `HEAD`, `POST`, `PUT`, `PATCH`, `DELETE`, `OPTIONS`, `TRACE`, `CONNECT`, and
`QUERY`.

| Method           | True when                                                     | Cases                                      |
|------------------|---------------------------------------------------------------|--------------------------------------------|
| `isSafe()`       | The request only reads.                                       | `GET`, `HEAD`, `OPTIONS`, `TRACE`, `QUERY` |
| `isIdempotent()` | Sending it twice leaves the server in the same state as once. | The safe ones, `PUT`, `DELETE`             |

```php
Method::PUT->isSafe();       # false
Method::PUT->isIdempotent(); # true
```

## FAQ

### 01. In which order do the client decorators go?

From the network outward: the PSR-18 client, `InterruptionDetectingClient`, `RedirectPolicy`, `HeaderSettingClient`, and
`RetryingClient`, which goes into `NetworkTransport`. Each redirect then leaves without the secrets of another server,
and each retry reads the headers again. A decorator beneath `RedirectPolicy` would set its headers again on every hop.

### 02. Can the decorators be used without `Http`?

Yes. `RetryingClient`, `HeaderSettingClient`, `InterruptionDetectingClient`, and the result of `RedirectPolicy` are
PSR-18 clients, so any code that takes a `ClientInterface` accepts them.

## License

**Http** is licensed under [MIT](LICENSE).

## Contributing

Please follow the [contributing guidelines](https://github.com/tiny-blocks/.github/blob/main/CONTRIBUTING.md) to
contribute to the project.
