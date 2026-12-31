# Http

[![License](https://img.shields.io/badge/license-MIT-green)](https://github.com/tiny-blocks/http/blob/main/LICENSE)

* [Overview](#overview)
* [Installation](#installation)
* [How to use](#how-to-use)
    + [Server\Request](#serverrequest)
    + [DecodedRequest](#decodedrequest)
    + [Uri](#uri)
    + [QueryParameters](#queryparameters)
    + [Body](#body)
    + [Attribute](#attribute)
    + [Server\Response](#serverresponse)
    + [Server\Responses](#serverresponses)
    + [ContentType](#contenttype)
    + [MimeType](#mimetype)
    + [Charset](#charset)
    + [CacheControl](#cachecontrol)
    + [ResponseCacheDirectives](#responsecachedirectives)
    + [MaxAge](#maxage)
    + [Cookie](#cookie)
    + [SameSite](#samesite)
    + [Link](#link)
    + [LinkRelation](#linkrelation)
    + [Http](#http-1)
    + [HttpBuilder](#httpbuilder)
    + [BaseUrlSchemes](#baseurlschemes)
    + [Client\Request](#clientrequest)
    + [Client\Response](#clientresponse)
    + [NetworkTransport](#networktransport)
    + [InMemoryTransport](#inmemorytransport)
    + [Client\Transport](#clienttransport)
    + [HeaderSettingClient](#headersettingclient)
    + [RedirectPolicy](#redirectpolicy)
    + [RetryingClient](#retryingclient)
    + [RetryingClientBuilder](#retryingclientbuilder)
    + [Backoff](#backoff)
    + [ExponentialBackoff](#exponentialbackoff)
    + [FixedDelay](#fixeddelay)
    + [RetryAfter](#retryafter)
    + [RetryListener](#retrylistener)
    + [AttemptOutcome](#attemptoutcome)
    + [InterruptionDetectingClient](#interruptiondetectingclient)
    + [Headers](#headers)
    + [Headerable](#headerable)
    + [UserAgent](#useragent)
    + [Forwarded](#forwarded)
    + [ForwardedElement](#forwardedelement)
    + [ForwardedElements](#forwardedelements-1)
    + [ForwardedNode](#forwardednode)
    + [Code](#code)
    + [Method](#method)
* [FAQ](#faq)
* [License](#license)
* [Contributing](#contributing)

## Overview

[Http](https://tiny-blocks.github.io/http/) gives typed HTTP to PHP, on top of the PSR interfaces. On the server side,
it reads a PSR-7 request into typed values and creates PSR-7 responses with status, headers, and cookies. On the client
side, it sends requests through any PSR-18 client and adds retries, redirects, and typed failures.

It is not a framework, a router, or a network client. Bring the PSR-7 request from your framework, and a PSR-18 client
such as Guzzle to send requests.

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
use TinyBlocks\Http\Client\Transports\InMemoryTransport;
use TinyBlocks\Http\Code;
use TinyBlocks\Http\Http;
use TinyBlocks\Http\Server;

# Stands for the request that your framework gives to the handler.
$psrRequest = new ServerRequest('POST', '/orders/42/charges', ['X-Trace-Id' => 'abc-123'], '{"amount":12.5}')
    ->withQueryParams(['notify' => '1'])
    ->withAttribute('id', '42');

$transport = InMemoryTransport::with(responses: [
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
imported above, and every other class is imported by its name. A class is in `TinyBlocks\Http`, unless its section names
another namespace.

The examples use the PSR-7 messages, the PSR-17 factory, and the PSR-18 client of `guzzlehttp/guzzle`. Any other
implementation works.

The exceptions are in `TinyBlocks\Http\Exceptions`. All of them implement `HttpFailure`, so one `catch` of this
interface covers the library.

### Server\Request

Reads the PSR-7 request of your framework as typed values.

The methods that give the body read it on every call, so keep the result. The `Content-Type` decides how
[Server\Request::body](#serverrequestbody), [Server\Request::decode](#serverrequestdecode), and
[Server\Request::bodyOrFail](#serverrequestbodyorfail) read it:

| `Content-Type`                      | Body                                                                               |
|-------------------------------------|------------------------------------------------------------------------------------|
| `application/x-www-form-urlencoded` | The fields that the framework parsed, or the text of the body when there are none. |
| `multipart/form-data`               | The fields that the framework parsed.                                              |
| Any other, or none                  | JSON, up to 64 levels deep. When the body is empty, what the framework parsed.     |

A JSON object or list is read as JSON even when it is declared as a form, which `curl -d` does by default. **The
declared type is not checked, so an endpoint that authenticates by cookie needs `SameSite`, a token, or its own check of
`Content-Type` against a request that another site makes.**

Every method that reads the body raises `RequestBodyIsIncomplete` when the stream fails or was closed.

#### Server\Request::from

Creates the reader from a PSR-7 server request.

```php
Server\Request::from(request: $psrRequest)->method(); # Method::POST
```

#### Server\Request::decode

Returns a [DecodedRequest](#decodedrequest), with the route parameters, the query, and the body as typed values.

```php
$decoded = $request->decode();
$decoded->body()->get(key: 'amount')->toFloat();                     # 12.5
$decoded->uri()->queryParameters()->get(key: 'notify')->toBoolean(); # true
```

A body that cannot be read is empty, and not an error.

#### Server\Request::body

Returns the [Body](#body) of the request, by the same rules as [Server\Request::decode](#serverrequestdecode).

```php
$request->body()->toArray(); # ['amount' => 12.5]
```

#### Server\Request::bodyOrFail

Returns the [Body](#body) like [Server\Request::body](#serverrequestbody), but refuses one that cannot be read, such as
a truncated JSON.

```php
$request->bodyOrFail()->get(key: 'amount')->toFloat(); # 12.5
```

Raises `RequestBodyIsNotJson` when the body is neither empty, nor a form, nor a JSON object or list.

#### Server\Request::jsonBody

Returns the [Body](#body) read as JSON only, for an endpoint that accepts no form. The other methods give the fields of
a form, and this one never does, not even the ones that the framework parsed.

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

It raises no exception for these bodies. **Give it the request with the `Content-Type` that was received.** Without that
header, the fields that the framework parsed from a form are read as if they were JSON.

#### Server\Request::rawBody

Returns the exact bytes of the body, to verify a signature. The body can still be decoded after it, unless its stream
can be read only once.

```php
$request->rawBody(); # {"amount":12.5}
```

#### Server\Request::uri

Returns the [Uri](#uri) of the request, with its route parameters and its query. It does not read the body.

```php
$request->uri()->route()->get(key: 'id')->toInteger(); # 42
```

#### Server\Request::query

Returns the [QueryParameters](#queryparameters), without decoding the body.

```php
$request->query()->get(key: 'notify')->toString(); # 1
```

#### Server\Request::header

Returns one header as an [Attribute](#attribute), or `null` when it is absent. Names are not case-sensitive.

```php
$request->header(name: 'x-trace-id')?->toString(); # abc-123
```

Raises `HeaderValueIsInvalid` when the value has a control character, such as a line break.

#### Server\Request::headers

Returns all the headers as [Headers](#headers).

```php
$request->headers()->has(name: 'X-Trace-Id'); # true
```

Raises `HeaderNameIsInvalid` or `HeaderValueIsInvalid` when a header of the request is not valid.

#### Server\Request::cookie

Returns one cookie as an [Attribute](#attribute), or `null` when it is absent. Names are case-sensitive, and PHP
replaces their dots and spaces with underscores.

```php
$visit = Server\Request::from(request: $psrRequest->withCookieParams(['session' => 'abc123']));
$visit->cookie(name: 'session')?->toString(); # abc123
```

A cookie sent as `name[key]` is an array under `name`, for [Attribute::toArray](#attributetoarray).

#### Server\Request::method

Returns the HTTP method as a case of [Method](#method).

```php
$request->method(); # Method::POST
```

Raises `MethodIsUnknown` for a method outside the enum, such as `PROPFIND`.

### DecodedRequest

The result of [Server\Request::decode](#serverrequestdecode), in `TinyBlocks\Http\Server\Decoded`.

#### DecodedRequest::from

Creates it from a [Uri](#uri) and a [Body](#body). [Server\Request::decode](#serverrequestdecode) does it for you.

```php
$paid = DecodedRequest::from(uri: $request->uri(), body: Body::fromArray(data: ['status' => 'paid']));
$paid->body()->get(key: 'status')->toString(); # paid
```

#### DecodedRequest::uri

Returns the [Uri](#uri) of the request.

```php
$decoded->uri()->route()->get(key: 'id')->toString(); # 42
```

#### DecodedRequest::body

Returns the [Body](#body) of the request.

```php
$decoded->body()->toArray(); # ['amount' => 12.5]
```

### Uri

The URI of a received request, with its route parameters, in `TinyBlocks\Http\Server\Decoded`.

The route parameters are read from the PSR-7 attributes where common routers put them, such as `__route__` in Slim and
`_route_params` in Symfony, and then from an attribute with the name of the parameter.

#### Uri::from

Creates it from a PSR-7 server request. [Server\Request::uri](#serverrequesturi) does it for you.

```php
Uri::from(request: $psrRequest)->toString(); # /orders/42/charges
```

#### Uri::route

Returns the URI to read the route parameters. For a router that uses another attribute, give its name:

```php
$routed = Server\Request::from(request: $psrRequest->withAttribute('my_route', ['id' => '7']));
$routed->uri()->route(name: 'my_route')->get(key: 'id')->toInteger(); # 7
```

When that attribute is a plain value and not a list of parameters, [Uri::get](#uriget) returns it for every name.

#### Uri::get

Returns one route parameter as an [Attribute](#attribute), which is empty when the name does not exist.

```php
$request->uri()->route()->get(key: 'id')->toInteger(); # 42
```

#### Uri::only

Returns several route parameters at once, each one as an [Attribute](#attribute) under its name. A name that does not
exist gives an empty one.

```php
$request->uri()->route()->only(keys: ['id', 'slug'])['id']->toString(); # 42
```

#### Uri::queryParameters

Returns the [QueryParameters](#queryparameters), the same as [Server\Request::query](#serverrequestquery).

```php
$request->uri()->queryParameters()->toArray(); # ['notify' => '1']
```

#### Uri::toString

Returns the complete URI.

```php
$request->uri()->toString(); # /orders/42/charges
```

### QueryParameters

The query of a received request, in `TinyBlocks\Http\Server\Decoded`.

#### QueryParameters::from

Creates it from a PSR-7 server request. [Server\Request::query](#serverrequestquery) does it for you.

```php
$search = $psrRequest->withQueryParams(['status' => 'paid', 'page' => '2']);
QueryParameters::from(request: $search)->get(key: 'page')->toInteger(); # 2
```

#### QueryParameters::get

Returns one parameter as an [Attribute](#attribute), which is empty when the name does not exist.

```php
$request->query()->get(key: 'notify')->toBoolean(); # true
```

#### QueryParameters::toArray

Returns all the parameters as an array.

```php
$request->query()->toArray(); # ['notify' => '1']
```

### Body

The decoded body of a request or of a response.

#### Body::fromArray

Creates a body from an array.

```php
Body::fromArray(data: ['id' => 42])->get(key: 'id')->toInteger(); # 42
```

#### Body::fromResponse

Creates a body from the JSON of a PSR-7 response that did not come through this library. Content that is not a JSON
object or list gives an empty body. The stream is left open.

```php
$psrResponse = new GuzzleHttp\Psr7\Response(200, [], '{"status":"paid"}');
Body::fromResponse(response: $psrResponse)->get(key: 'status')->toString(); # paid
```

It reads up to 16 MiB, or up to `maxBytes`. Raises `ResponseBodyTooLarge` for a larger one, `ResponseStreamIsClosed`
when the stream was closed, and `ResponseBodyIsIncomplete` when the connection fails.

#### Body::fromServerRequest

Creates a body from a PSR-7 server request, by the rules of [Server\Request](#serverrequest).

```php
Body::fromServerRequest(request: $psrRequest)->get(key: 'amount')->toFloat(); # 12.5
```

Raises `RequestBodyIsIncomplete` when the stream fails or was closed.

#### Body::get

Returns one field as an [Attribute](#attribute), which is empty when the name does not exist.

```php
$body = Body::fromArray(data: ['price' => ['value' => 5]]);
$body->get(key: 'price')->get(key: 'value')->toInteger(); # 5
```

#### Body::toArray

Returns all the fields as an array.

```php
Body::fromArray(data: ['id' => 42])->toArray(); # ['id' => 42]
```

### Attribute

A value that was read from a request, a header, or a response body. It never raises an exception.

Each conversion returns a neutral value when the attribute is absent, or is a list or object. It has a twin, with
`OrNull` in the name, that returns `null` in place of that value, and also for a value of another kind. The conversions
without `OrNull` are the ones of PHP, so the text `"false"` is true and `"12abc"` is 12. Validate what your application
requires.

#### Attribute::from

Creates an attribute from any value.

```php
Attribute::from(value: 'pear')->toString(); # pear
```

#### Attribute::get

Returns a field of the value as another attribute. In a list, the key is the position, such as `'0'`. An absent key, or
a value that is not an array, gives an empty attribute, so the calls can be chained.

```php
Attribute::from(value: ['price' => ['value' => 5]])->get(key: 'price')->get(key: 'value')->toInteger(); # 5
```

#### Attribute::toString

Returns the value as a text, or `""`. An integer above `PHP_INT_MAX` in a JSON body keeps every digit here.

```php
Attribute::from(value: 12.5)->toString(); # 12.5
```

#### Attribute::toStringOrNull

Returns the value as a text, or `null` when it is not a text or a number. A boolean gives `null` too.

```php
Attribute::from(value: true)->toStringOrNull(); # null
```

#### Attribute::toInteger

Returns the value as an integer, or `0`. It drops the decimals, and gives `0` for a number above `PHP_INT_MAX`.

```php
Attribute::from(value: 12.9)->toInteger();    # 12
Attribute::from(value: '12abc')->toInteger(); # 12
```

The `1998.9999999999998` that JavaScript computes for `19.99 * 100` is 1999 in a JSON body, with the default `precision`
of PHP, and 1998 in a query or a form. [Attribute::toIntegerOrNull](#attributetointegerornull) gives `null`.

#### Attribute::toIntegerOrNull

Returns the value as an integer, or `null` when it is not a whole number that fits an integer. A text with leading
zeros, such as `007`, gives `null`.

```php
Attribute::from(value: '12abc')->toIntegerOrNull(); # null
```

#### Attribute::toFloat

Returns the value as a float, or `0.0`.

```php
Attribute::from(value: '12.5')->toFloat(); # 12.5
```

#### Attribute::toFloatOrNull

Returns the value as a float, or `null` when it is not a number.

```php
Attribute::from(value: '12.5 kg')->toFloatOrNull(); # null
```

#### Attribute::toBoolean

Returns the value as a boolean, or `false`. Any text except `""` and `"0"` is true.

```php
Attribute::from(value: 'false')->toBoolean(); # true
```

#### Attribute::toBooleanOrNull

Returns the value as a boolean, or `null` when it is not one. Besides a boolean, it accepts `1` and `0`, and the texts
`true`, `false`, `1`, `0`, `yes`, `no`, `on`, and `off`, in any casing.

```php
Attribute::from(value: 'false')->toBooleanOrNull(); # false
```

#### Attribute::toArray

Returns the value as an array, or `[]` when it is not one.

```php
Attribute::from(value: 'pear')->toArray(); # []
```

#### Attribute::toArrayOrNull

Returns the value as an array, or `null` when it is not one.

```php
Attribute::from(value: 'pear')->toArrayOrNull(); # null
```

### Server\Response

Creates PSR-7 responses. Each method creates one with its status. The body comes first, and then any number of headers,
which are [Headerable](#headerable) objects such as [ContentType](#contenttype), [CacheControl](#cachecontrol),
[Cookie](#cookie), and [Link](#link).

```php
$created = Server\Response::created(['id' => 42], Cookie::create(name: 'theme', value: 'dark'));
$created->getHeaderLine('Set-Cookie'); # theme=dark
```

The body is written as JSON, and `Content-Type` is `application/json; charset=utf-8` unless you give a
[ContentType](#contenttype). A 1xx, 204, 205, or 304 cannot have content, so it gets neither.

| Body                                                                          | Written as                                                       |
|-------------------------------------------------------------------------------|------------------------------------------------------------------|
| Array, number, or boolean                                                     | JSON.                                                            |
| String                                                                        | The text as it is, without quotes.                               |
| `Serializable` of [tiny-blocks/mapper](https://github.com/tiny-blocks/mapper) | Its JSON.                                                        |
| `JsonSerializable` of PHP                                                     | Its JSON, and a text has quotes.                                 |
| Backed enum                                                                   | Its value, in JSON.                                              |
| Enum without values                                                           | The name of the case, without quotes.                            |
| Null                                                                          | Nothing, and `Content-Type` is still JSON. Prefer `noContent()`. |

An object inside an array is written by `json_encode`, so `JsonSerializable` works there. A `Serializable` without
`jsonSerialize()` that has only private properties is written as its `toArray()`. **One that also has public properties
shows only those, so give its `toArray()` instead.** A [collection](https://github.com/tiny-blocks/collection) inside an
array is written as its elements. Invalid UTF-8 is replaced by the character U+FFFD.

Every method that takes a body raises `BodyTypeIsUnsupported` when it is any other value, such as an open file, and
`ResponseBodyIsNotEncodable` when JSON cannot represent a value, such as `NAN`.

For a header that has no class in this library, use the methods of PSR-7. `withHeader` replaces a header, and
`withAddedHeader` keeps the values that are already there:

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

`withStatus` replaces the status, with an optional reason phrase, where line breaks and other control characters become
a space. Without one, the phrase is [Code::message](#codemessage), or empty for a status that the enum does not have. It
raises `StatusCodeIsOutOfRange` outside 100 to 599.

```php
$response->withStatus(299)->getStatusCode();               # 299
$response->withStatus(200, 'All good')->getReasonPhrase(); # All good
```

`withProtocolVersion` replaces the version, which starts as `1.1`. The others are `1.0`, `2`, and `3`. An unknown minor
version becomes the highest known one of the same major. It raises `ProtocolVersionIsUnsupported` for any other major
version, or a text that is not a version.

```php
$response->withProtocolVersion('2.0')->getProtocolVersion(); # 2
$response->withProtocolVersion('1.9')->getProtocolVersion(); # 1.1
```

#### Server\Response::from

Creates a response with any status of [Code](#code).

```php
Server\Response::from(body: ['error' => 'Slow down.'], code: Code::TOO_MANY_REQUESTS)->getStatusCode(); # 429
```

#### Server\Response::ok

Creates a 200 response.

```php
(string)Server\Response::ok(body: ['id' => 42, 'city' => 'São Paulo'])->getBody(); # {"id":42,"city":"São Paulo"}
```

#### Server\Response::created

Creates a 201 response.

```php
$created = Server\Response::created(body: ['id' => 'ch_1'])->withHeader('Location', '/charges/ch_1');
$created->getHeaderLine('Location'); # /charges/ch_1
```

#### Server\Response::accepted

Creates a 202 response.

```php
Server\Response::accepted(body: ['job' => 'export-7', 'status' => 'queued'])->getStatusCode(); # 202
```

#### Server\Response::noContent

Creates a 204 response, which has no body. It takes only headers.

```php
Server\Response::noContent()->getStatusCode(); # 204
```

#### Server\Response::badRequest

Creates a 400 response.

```php
(string)Server\Response::badRequest(body: ['error' => 'The JSON is malformed.'])->getBody();
# {"error":"The JSON is malformed."}
```

#### Server\Response::unauthorized

Creates a 401 response.

```php
$expired = Server\Response::unauthorized(body: ['error' => 'The token has expired.']);
$expired->withHeader('WWW-Authenticate', 'Bearer')->getHeaderLine('WWW-Authenticate'); # Bearer
```

#### Server\Response::forbidden

Creates a 403 response.

```php
Server\Response::forbidden(body: ['error' => 'Only the owner can cancel this order.'])->getReasonPhrase(); # Forbidden
```

#### Server\Response::notFound

Creates a 404 response.

```php
(string)Server\Response::notFound(body: ['error' => 'Order not found.'])->getBody(); # {"error":"Order not found."}
```

#### Server\Response::conflict

Creates a 409 response.

```php
Server\Response::conflict(body: ['error' => 'The order was already paid.'])->getStatusCode(); # 409
```

#### Server\Response::unprocessableEntity

Creates a 422 response.

```php
$refused = Server\Response::unprocessableEntity(body: ['errors' => ['amount' => 'Must be positive.']]);
(string)$refused->getBody(); # {"errors":{"amount":"Must be positive."}}
```

#### Server\Response::internalServerError

Creates a 500 response.

```php
Server\Response::internalServerError(body: ['error' => 'Unexpected failure.'])->getStatusCode(); # 500
```

#### Server\Response::badGateway

Creates a 502 response.

```php
Server\Response::badGateway(body: ['error' => 'The card processor did not answer.'])->getReasonPhrase(); # Bad Gateway
```

#### Server\Response::serviceUnavailable

Creates a 503 response.

```php
$maintenance = Server\Response::serviceUnavailable(body: ['error' => 'Back in two minutes.']);
$maintenance->withHeader('Retry-After', '120')->getHeaderLine('Retry-After'); # 120
```

### Server\Responses

The interface of [Server\Response](#serverresponse), with the same methods.

### ContentType

The `Content-Type` header: a media type with an optional [Charset](#charset). Given to a response, it replaces the JSON
default.

```php
$page = Server\Response::ok('<h1>Hello</h1>', ContentType::textHtml(charset: Charset::UTF_8));
$page->getHeaderLine('Content-Type'); # text/html; charset=utf-8
```

It is a [Headerable](#headerable). Every method that creates one takes the `charset`.

#### ContentType::applicationJson

Creates the type `application/json`.

```php
ContentType::applicationJson(charset: Charset::UTF_8)->toString(); # application/json; charset=utf-8
```

#### ContentType::applicationPdf

Creates the type `application/pdf`.

```php
$invoice = Server\Response::ok('%PDF-1.7 ...', ContentType::applicationPdf());
$invoice->getHeaderLine('Content-Type'); # application/pdf
```

#### ContentType::applicationOctetStream

Creates the type `application/octet-stream`, for binary data.

```php
$backup = Server\Response::ok("\x1F\x8B\x08", ContentType::applicationOctetStream());
$backup->getHeaderLine('Content-Type'); # application/octet-stream
```

#### ContentType::applicationFormUrlencoded

Creates the type `application/x-www-form-urlencoded`.

```php
Headers::from(ContentType::applicationFormUrlencoded())->toArray();
# ['Content-Type' => 'application/x-www-form-urlencoded']
```

#### ContentType::textHtml

Creates the type `text/html`.

```php
ContentType::textHtml(charset: Charset::ISO_8859_1)->toString(); # text/html; charset=iso-8859-1
```

#### ContentType::textPlain

Creates the type `text/plain`.

```php
$robots = Server\Response::ok('User-agent: *', ContentType::textPlain());
$robots->getHeaderLine('Content-Type'); # text/plain
```

#### ContentType::mimeType

Returns the [MimeType](#mimetype), without the charset.

```php
ContentType::textHtml(charset: Charset::UTF_8)->mimeType(); # MimeType::TEXT_HTML
```

#### ContentType::toString

Returns the value of the header.

```php
ContentType::textPlain(charset: Charset::UTF_8)->toString(); # text/plain; charset=utf-8
```

### MimeType

An enum with the media types of [ContentType](#contenttype).

| Case                          | Value                               |
|-------------------------------|-------------------------------------|
| `APPLICATION_JSON`            | `application/json`                  |
| `APPLICATION_PDF`             | `application/pdf`                   |
| `APPLICATION_OCTET_STREAM`    | `application/octet-stream`          |
| `APPLICATION_FORM_URLENCODED` | `application/x-www-form-urlencoded` |
| `TEXT_HTML`                   | `text/html`                         |
| `TEXT_PLAIN`                  | `text/plain`                        |

### Charset

An enum with the character encodings of [ContentType](#contenttype).

| Case           | Value          |
|----------------|----------------|
| `UTF_8`        | `utf-8`        |
| `UTF_16`       | `utf-16`       |
| `ASCII`        | `ascii`        |
| `ISO_8859_1`   | `iso-8859-1`   |
| `WINDOWS_1252` | `windows-1252` |
| `BIG5`         | `big5`         |
| `EUC_KR`       | `euc-kr`       |
| `GB2312`       | `gb2312`       |
| `KOI8_R`       | `koi8-r`       |
| `SHIFT_JIS`    | `shift_jis`    |

#### Charset::toString

Returns the parameter as the header writes it.

```php
Charset::UTF_8->toString(); # charset=utf-8
```

### CacheControl

The `Cache-Control` header, which tells browsers and proxies how to keep the response. It is a
[Headerable](#headerable).

#### CacheControl::fromResponseDirectives

Creates the header from several [ResponseCacheDirectives](#responsecachedirectives). Give a single directive to the
response as it is, without `CacheControl`.

```php
$oneHour = ResponseCacheDirectives::maxAge(seconds: MaxAge::ONE_HOUR);
$cacheControl = CacheControl::fromResponseDirectives(ResponseCacheDirectives::private(), $oneHour);
Server\Response::ok(['id' => 42], $cacheControl)->getHeaderLine('Cache-Control'); # private, max-age=3600
```

### ResponseCacheDirectives

One directive of [CacheControl](#cachecontrol). It is a [Headerable](#headerable) too.

**Without `private()`, a proxy may give the response of one user to another, even when it sets a cookie.** `public()`,
`sharedMaxAge()`, and `mustRevalidate()` allow it also for a request with `Authorization`.

A method that takes `seconds` accepts a number or a [MaxAge](#maxage). A negative number is written as `0`.

#### ResponseCacheDirectives::maxAge

Creates `max-age`: the response is fresh for this time.

```php
ResponseCacheDirectives::maxAge(seconds: 90)->toString(); # max-age=90
```

#### ResponseCacheDirectives::sharedMaxAge

Creates `s-maxage`: the same as [ResponseCacheDirectives::maxAge](#responsecachedirectivesmaxage), only for shared
caches, where it replaces `max-age`.

```php
ResponseCacheDirectives::sharedMaxAge(seconds: MaxAge::TEN_MINUTES)->toString(); # s-maxage=600
```

#### ResponseCacheDirectives::private

Creates `private`: only the browser of the user may keep the response.

```php
Server\Response::ok(['name' => 'Ana'], ResponseCacheDirectives::private())->getHeaderLine('Cache-Control'); # private
```

#### ResponseCacheDirectives::public

Creates `public`: any cache may keep the response.

```php
$week = ResponseCacheDirectives::maxAge(seconds: MaxAge::ONE_WEEK);
$catalog = CacheControl::fromResponseDirectives(ResponseCacheDirectives::public(), $week);
Headers::from($catalog)->get(name: 'Cache-Control'); # public, max-age=604800
```

#### ResponseCacheDirectives::noCache

Creates `no-cache`: the response may be kept, but must be checked with the server before each use.

```php
ResponseCacheDirectives::noCache()->toString(); # no-cache
```

#### ResponseCacheDirectives::noStore

Creates `no-store`: the response must not be kept at all. Use it for private data.

```php
Server\Response::ok(['balance' => 1200], ResponseCacheDirectives::noStore())->getHeaderLine('Cache-Control'); # no-store
```

#### ResponseCacheDirectives::noTransform

Creates `no-transform`: proxies must not change the response.

```php
Headers::from(ResponseCacheDirectives::noTransform())->get(name: 'Cache-Control'); # no-transform
```

#### ResponseCacheDirectives::immutable

Creates `immutable`: while fresh, the response does not change, so a reload does not ask for it again. It acts only
together with `max-age`.

```php
$year = ResponseCacheDirectives::maxAge(seconds: MaxAge::ONE_YEAR);
$asset = CacheControl::fromResponseDirectives($year, ResponseCacheDirectives::immutable());
Headers::from($asset)->get(name: 'Cache-Control'); # max-age=31536000, immutable
```

#### ResponseCacheDirectives::mustRevalidate

Creates `must-revalidate`: once stale, the response must not be used without a check.

```php
$minute = ResponseCacheDirectives::maxAge(seconds: MaxAge::ONE_MINUTE);
$stock = CacheControl::fromResponseDirectives($minute, ResponseCacheDirectives::mustRevalidate());
Headers::from($stock)->get(name: 'Cache-Control'); # max-age=60, must-revalidate
```

#### ResponseCacheDirectives::proxyRevalidate

Creates `proxy-revalidate`: the same as
[ResponseCacheDirectives::mustRevalidate](#responsecachedirectivesmustrevalidate), only for shared caches.

```php
ResponseCacheDirectives::proxyRevalidate()->toString(); # proxy-revalidate
```

#### ResponseCacheDirectives::staleIfErrorFor

Creates `stale-if-error`: once stale, the response may still be used for this time when the server fails.

```php
$rates = Server\Response::ok(['EUR' => 1.08], ResponseCacheDirectives::staleIfErrorFor(seconds: MaxAge::ONE_HOUR));
$rates->getHeaderLine('Cache-Control'); # stale-if-error=3600
```

#### ResponseCacheDirectives::staleWhileRevalidateFor

Creates `stale-while-revalidate`: once stale, the response may still be used for this time while a new one is fetched.
It acts only together with `max-age`.

```php
$fresh = ResponseCacheDirectives::maxAge(seconds: MaxAge::TEN_MINUTES);
$feed = CacheControl::fromResponseDirectives($fresh, ResponseCacheDirectives::staleWhileRevalidateFor(seconds: 30));
Headers::from($feed)->get(name: 'Cache-Control'); # max-age=600, stale-while-revalidate=30
```

#### ResponseCacheDirectives::toString

Returns the directive as the header writes it.

```php
ResponseCacheDirectives::staleIfErrorFor(seconds: MaxAge::ONE_DAY)->toString(); # stale-if-error=86400
```

### MaxAge

An enum with the usual lifetimes, for [ResponseCacheDirectives](#responsecachedirectives) and [Cookie](#cookie). A
number of seconds is accepted in the same place.

| Case           | Seconds    |
|----------------|------------|
| `ONE_MINUTE`   | `60`       |
| `FIVE_MINUTES` | `300`      |
| `TEN_MINUTES`  | `600`      |
| `ONE_HOUR`     | `3600`     |
| `ONE_DAY`      | `86400`    |
| `ONE_WEEK`     | `604800`   |
| `THIRTY_DAYS`  | `2592000`  |
| `ONE_YEAR`     | `31536000` |

### Cookie

The `Set-Cookie` header. Give several to a response to set more than one. **A cookie has no protection until you ask for
it**, so use `secure()` and `httpOnly()` for anything that identifies a user.

```php
$session = Cookie::create(name: 'session', value: 'abc123')->secure()->httpOnly()->withPath(path: '/');
$lasting = $session->withMaxAge(seconds: MaxAge::ONE_WEEK)->withSameSite(sameSite: SameSite::STRICT);
Headers::from($lasting)->get(name: 'Set-Cookie');
# session=abc123; Max-Age=604800; Path=/; Secure; HttpOnly; SameSite=Strict
```

It is an immutable [Headerable](#headerable), so each option returns a copy.

A name that starts with `__Secure-` or `__Host-` turns `secure()` on, and `__Host-` also sets the path `/`. Browsers
ignore a `__Host-` cookie with a domain or another path, and any cookie whose name and value pass 4,096 bytes together.

The exceptions for a name, value, path, or domain that is not valid are `InvalidArgumentException`.

#### Cookie::create

Creates a cookie from its name and value. Encode a value that can have spaces, commas, semicolons, double quotes, or
backslashes.

```php
Headers::from(Cookie::create(name: '__Host-id', value: '7'))->get(name: 'Set-Cookie'); # __Host-id=7; Path=/; Secure
```

Raises `CookieNameIsInvalid` when the name is empty or has a character that is not allowed, and `CookieValueIsInvalid`
when the value has one.

#### Cookie::expire

Creates a cookie that tells the browser to delete the one with this name. Repeat the path, the domain, `partitioned()`,
and `withSameSite(sameSite: SameSite::NONE)` that the cookie was created with, or the browser keeps it.

```php
$logout = Cookie::expire(name: 'session')->withPath(path: '/account');
Headers::from($logout)->get(name: 'Set-Cookie');
# session=; Max-Age=0; Expires=Thu, 01 Jan 1970 00:00:00 GMT; Path=/account
```

Raises `CookieNameIsInvalid` as [Cookie::create](#cookiecreate) does.

#### Cookie::expired

Returns a copy that tells the browser to delete the cookie. Build the cookie as it was created and call this method,
which keeps its other attributes.

```php
$session = Cookie::create(name: 'session', value: '')->secure()->withPath(path: '/');
Headers::from($session->expired())->get(name: 'Set-Cookie');
# session=; Max-Age=0; Expires=Thu, 01 Jan 1970 00:00:00 GMT; Path=/; Secure
```

#### Cookie::secure

Sends the cookie only over `https`.

```php
Headers::from(Cookie::create(name: 'cart', value: 'c-81')->secure())->get(name: 'Set-Cookie'); # cart=c-81; Secure
```

#### Cookie::httpOnly

Makes the cookie not readable by JavaScript.

```php
$session = Cookie::create(name: 'session', value: 'abc123')->secure()->httpOnly();
Headers::from($session)->get(name: 'Set-Cookie'); # session=abc123; Secure; HttpOnly
```

#### Cookie::partitioned

Keeps the cookie apart for each site that embeds yours. It also turns `secure()` on.

```php
$chat = Cookie::create(name: 'chat', value: 'visitor-9')->partitioned()->withSameSite(sameSite: SameSite::NONE);
Headers::from($chat)->get(name: 'Set-Cookie'); # chat=visitor-9; Secure; SameSite=None; Partitioned
```

#### Cookie::withSameSite

Sets how the cookie is sent with requests from other sites, by a [SameSite](#samesite). `NONE` also turns `secure()` on.

```php
$campaign = Cookie::create(name: 'campaign', value: 'spring')->withSameSite(sameSite: SameSite::LAX);
Headers::from($campaign)->get(name: 'Set-Cookie'); # campaign=spring; SameSite=Lax
```

#### Cookie::withPath

Sends the cookie only below this path.

```php
$filter = Cookie::create(name: 'filter', value: 'open')->withPath(path: '/orders');
Headers::from($filter)->get(name: 'Set-Cookie'); # filter=open; Path=/orders
```

Raises `CookiePathIsInvalid` when the path has a character that is not allowed.

#### Cookie::withDomain

Sends the cookie to this domain and its subdomains. The domain is a host name only, without scheme, port, or path.

```php
$locale = Cookie::create(name: 'locale', value: 'pt-BR')->withDomain(domain: 'example.com');
Headers::from($locale)->get(name: 'Set-Cookie'); # locale=pt-BR; Domain=example.com
```

Raises `CookieDomainIsInvalid` when the domain has a character that is not allowed.

#### Cookie::withMaxAge

Makes the cookie last this time, in seconds or as a [MaxAge](#maxage). It replaces
[Cookie::withExpires](#cookiewithexpires).

```php
$remembered = Cookie::create(name: 'device', value: 'd-17')->withMaxAge(seconds: MaxAge::THIRTY_DAYS);
Headers::from($remembered)->get(name: 'Set-Cookie'); # device=d-17; Max-Age=2592000
```

#### Cookie::withExpires

Makes the cookie last until this date. It replaces [Cookie::withMaxAge](#cookiewithmaxage).

```php
$dated = Cookie::create(name: 'theme', value: 'dark')->withExpires(expires: new DateTimeImmutable('2030-01-01 UTC'));
Headers::from($dated)->get(name: 'Set-Cookie'); # theme=dark; Expires=Tue, 01 Jan 2030 00:00:00 GMT
```

Raises `InvalidInstant` of `TinyBlocks\Time\Exceptions` for a date after the year 9999.

#### Cookie::withValue

Replaces the value.

```php
$session = Cookie::create(name: 'session', value: 'abc123')->httpOnly();
Headers::from($session->withValue(value: 'def456'))->get(name: 'Set-Cookie'); # session=def456; HttpOnly
```

Raises `CookieValueIsInvalid` as [Cookie::create](#cookiecreate) does.

### SameSite

An enum that says how a [Cookie](#cookie) is sent with requests from other sites.

| Case     | The cookie is sent                                                  |
|----------|---------------------------------------------------------------------|
| `STRICT` | Only with the requests of your own site.                            |
| `LAX`    | Also when the user follows a link from another site to yours.       |
| `NONE`   | With every request. Browsers accept it only in a `secure()` cookie. |

#### SameSite::requiresSecure

Tells whether browsers accept the case only in a `secure()` cookie.

```php
SameSite::NONE->requiresSecure(); # true
```

### Link

The `Link` header of RFC 8288, for pagination links. It is a [Headerable](#headerable).

#### Link::to

Creates the header with one link, from its URI and a [LinkRelation](#linkrelation).

```php
$link = Link::to(uri: 'https://api.example.com/items?page=2', relation: LinkRelation::NEXT);
Headers::from($link)->get(name: 'Link'); # <https://api.example.com/items?page=2>; rel="next"
```

Raises `LinkUriIsInvalid` when the URI is empty or has a line break or an angle bracket.

#### Link::and

Returns a copy with one more link. It raises `LinkUriIsInvalid` as [Link::to](#linkto) does.

```php
$links = Link::to(uri: 'https://api.example.com/items?page=1', relation: LinkRelation::PREVIOUS)
    ->and(uri: 'https://api.example.com/items?page=3', relation: LinkRelation::NEXT);
Server\Response::ok(['data' => []], $links)->getHeaderLine('Link');
# <https://api.example.com/items?page=1>; rel="prev", <https://api.example.com/items?page=3>; rel="next"
```

### LinkRelation

An enum with the relations of [Link](#link).

| Case       | Value   |
|------------|---------|
| `FIRST`    | `first` |
| `PREVIOUS` | `prev`  |
| `NEXT`     | `next`  |
| `LAST`     | `last`  |
| `SELF`     | `self`  |

### Http

Sends each [Client\Request](#clientrequest) to one base URL, through a [Client\Transport](#clienttransport), and returns
a [Client\Response](#clientresponse). The path of the base URL is kept, and the URL of each request is added to it.

#### Http::with

Creates the client from a base URL and a transport.

```php
$http = Http::with(baseUrl: 'https://api.example.com/v1', transport: $transport);
```

It also takes `defaultHeaders`, as [HttpBuilder::withDefaultHeaders](#httpbuilderwithdefaultheaders), and
`baseUrlSchemes`, as [HttpBuilder::withBaseUrlSchemes](#httpbuilderwithbaseurlschemes):

```php
$http = Http::with(
    baseUrl: 'https://api.example.com',
    transport: $transport,
    defaultHeaders: Headers::fromArray(entries: ['Authorization' => 'Bearer token']),
    baseUrlSchemes: BaseUrlSchemes::HTTPS_ONLY
);
```

Raises `BaseUrlIsInvalid` when the base URL is not `http` or `https`, has no valid host and port, or has a control
character or a fragment. An empty one is accepted. Raises `BaseUrlIsNotHttps` when `HTTPS_ONLY` refuses it.

#### Http::create

Returns an [HttpBuilder](#httpbuilder), to set the same options step by step.

```php
$http = Http::create()->withTransport(transport: $transport)->withBaseUrl(url: 'https://api.example.com')->build();
```

#### Http::send

Sends a request and returns the response, whatever its status. Call [Client\Response::orFail](#clientresponseorfail) to
have an error status refused.

Every exception that this library raises here, and while a response is read, implements `HttpFailure`. Catch the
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

A [NetworkTransport](#networktransport) raises a `TransportFailure` when the PSR-18 client fails. It has `url()`,
`method()`, and `reason()`, and is one of these:

| Exception            | Cause                                                     |
|----------------------|-----------------------------------------------------------|
| `HttpNetworkFailed`  | DNS, refused or lost connection, or timeout.              |
| `HttpRequestInvalid` | The client refused the request, or could not complete it. |
| `HttpRequestFailed`  | Any other failure of the client.                          |

The exceptions of [RedirectPolicy](#redirectpolicy) are not a `TransportFailure`.

Messages and `reason()` are safe to log, because a URL in them has no user, password, query, or fragment, and a refused
header value is never shown. Control characters are written as escapes, such as `\x0A`. `url()`, `getRequest()`, and the
message of `getPrevious()` can have the complete URL, so keep them out of logs.

### HttpBuilder

Creates an [Http](#http-1) step by step, starting from [Http::create](#httpcreate). It is immutable, so each option
returns a copy.

```php
$http = Http::create()->withBaseUrl(url: 'https://api.example.com/v1')->withTransport(transport: $transport)->build();
```

#### HttpBuilder::withBaseUrl

Sets the base URL, which is required.

```php
$builder = Http::create()->withBaseUrl(url: 'https://api.example.com/v1');
```

Raises `BaseUrlIsInvalid` at once, as [Http::with](#httpwith) does.

#### HttpBuilder::withTransport

Sets the [Client\Transport](#clienttransport), which is required.

```php
$network = NetworkTransport::with(client: $guzzle, factory: $factory);
$builder = Http::create()->withTransport(transport: $network);
```

#### HttpBuilder::withBaseUrlSchemes

Sets the [BaseUrlSchemes](#baseurlschemes) accepted in the base URL. With `HTTPS_ONLY`, a wrong configuration fails
before any request is sent. Choose the case by the environment when the local one uses `http`.

```php
$builder = Http::create()->withBaseUrl(url: 'https://api.example.com')->withTransport(transport: $transport);
$http = $builder->withBaseUrlSchemes(schemes: BaseUrlSchemes::HTTPS_ONLY)->build();
```

It does not cover redirects, which have [RedirectPolicy::httpsOnly](#redirectpolicyhttpsonly).

#### HttpBuilder::withDefaultHeaders

Sets [Headers](#headers) that go with every request.

```php
$defaults = Headers::fromArray(entries: ['Authorization' => 'Bearer token']);
$builder = Http::create()->withBaseUrl(url: 'https://api.example.com')->withTransport(transport: $transport);
$http = $builder->withDefaultHeaders(headers: $defaults)->build();
```

A header of the request wins over a default one, and both win over the ones of the library: `Accept: application/json`
on every request, and `Content-Type: application/json` on a request that has a body. For a server that demands the type
on a request without a body, set it here or with [Client\Request::withHeader](#clientrequestwithheader). A header set by
you is always sent.

For a value that changes, use [HeaderSettingClient](#headersettingclient).

#### HttpBuilder::build

Creates the [Http](#http-1).

```php
$transport = InMemoryTransport::with(responses: [Client\Response::with(code: Code::OK, body: ['id' => 'ch_1'])]);
$http = Http::create()->withBaseUrl(url: 'https://api.example.com/v1')->withTransport(transport: $transport)->build();
$http->send(request: Client\Request::get(url: '/charges/ch_1'))->statusCode(); # 200
```

Raises `HttpConfigurationInvalid` when the base URL or the transport is missing, and `BaseUrlIsNotHttps` when
`HTTPS_ONLY` refuses the base URL. The message names the base URL without its user, password, query, and fragment. **The
path is kept, so a secret in it is in the message.** To refuse an address of your own, raise it with
`BaseUrlIsNotHttps::for(url: $url)`.

### BaseUrlSchemes

An enum with the schemes accepted in a base URL.

| Case             | Base URL accepted                             |
|------------------|-----------------------------------------------|
| `HTTP_AND_HTTPS` | `http`, `https`, or empty. It is the default. |
| `HTTPS_ONLY`     | `https`.                                      |

#### BaseUrlSchemes::accepts

Tells whether a base URL uses one of the schemes.

```php
BaseUrlSchemes::HTTPS_ONLY->accepts(baseUrl: 'http://localhost'); # false
```

### Client\Request

A request to send with [Http::send](#httpsend). It is immutable, so each option returns a copy.

There is one method for each usual HTTP method, and [Client\Request::for](#clientrequestfor) for the others. All of them
take the `url`, the `headers`, and the `queryParameters`, and some take a `body`, an array that is sent as JSON.

```php
$headers = Headers::from(UserAgent::from(product: 'MyApp'));
$request = Client\Request::post(url: '/charges', body: ['amount' => 1000], headers: $headers);
```

The URL is sent as given, so a value that goes in the path belongs in
[Client\Request::withPathParameters](#clientrequestwithpathparameters). Invalid UTF-8 in a JSON body is replaced by the
character U+FFFD, and a form keeps the bytes.

[Http::send](#httpsend) raises these:

- `MalformedPath` when the URL has a scheme, a host, or a control character, or goes above the base URL with `..`. A
  request cannot leave the base URL. `path()` of the exception has the path.
- `RequestBodyIsNotEncodable` when JSON cannot represent a value of the body, such as `INF`.
  [Client\Request::encodedBody](#clientrequestencodedbody) raises it too, and [InMemoryTransport](#inmemorytransport)
  never does.

#### Client\Request::get

Creates a `GET` request, without a body. The `queryParameters` are added to the query of the URL, encoded.

```php
Client\Request::get(url: '/charges?page=2', queryParameters: ['status' => 'paid', 'limit' => 50]);
# Sent to /charges?page=2&status=paid&limit=50
```

A name that is also in the URL is sent twice. The values are written as the ones of
[Client\Request::withFormBody](#clientrequestwithformbody), with a space as `%20`.

#### Client\Request::head

Creates a `HEAD` request, without a body.

```php
Client\Request::head(url: '/reports/2026.csv')->method(); # Method::HEAD
```

#### Client\Request::delete

Creates a `DELETE` request, without a body. For one with a body, use [Client\Request::for](#clientrequestfor).

```php
Client\Request::delete(url: '/charges/ch_1', queryParameters: ['reason' => 'duplicate'])->queryParameters();
# ['reason' => 'duplicate']
```

#### Client\Request::post

Creates a `POST` request, with an optional body.

```php
Client\Request::post(url: '/charges', body: ['amount' => 1000])->encodedBody(); # {"amount":1000}
```

#### Client\Request::put

Creates a `PUT` request, with an optional body.

```php
$address = Client\Request::put(url: '/customers/7/address', body: ['city' => 'Lisbon', 'zip' => '1000-001']);
$address->encodedBody(); # {"city":"Lisbon","zip":"1000-001"}
```

#### Client\Request::patch

Creates a `PATCH` request, with an optional body.

```php
Client\Request::patch(url: '/customers/7', body: ['email' => 'ana@example.com'])->body();
# ['email' => 'ana@example.com']
```

#### Client\Request::for

Creates a request with any [Method](#method), such as `OPTIONS`, or a `DELETE` with a body.

```php
Client\Request::for(method: Method::DELETE, url: '/charges', body: ['ids' => [1, 2]])->encodedBody(); # {"ids":[1,2]}
```

#### Client\Request::withUrl

Replaces the URL.

```php
$first = Client\Request::get(url: '/charges?page=1');
$first->withUrl(url: '/charges?page=2')->url(); # /charges?page=2
```

#### Client\Request::withPathParameters

Writes values in the path, each one in the place of the name in braces. A value is a text, a number, or an enum that has
values, and it is encoded, so it cannot lead to another path, whatever it has.

```php
Client\Request::get(url: '/users/{userId}/cards')->withPathParameters(pathParameters: ['userId' => 'a/b']);
# Sent to /users/a%2Fb/cards
```

Some servers refuse the `%2F` of a slash. [Http::send](#httpsend) raises `MalformedPath` when a value is empty, `.`, or
`..`, or when the names are not the ones in the path.

#### Client\Request::withQueryParameters

Replaces the parameters that are added to the query of the URL, by the rules of
[Client\Request::get](#clientrequestget).

```php
$paid = Client\Request::get(url: '/charges')->withQueryParameters(queryParameters: ['status' => 'paid', 'page' => 3]);
$paid->queryParameters(); # ['status' => 'paid', 'page' => 3]
```

#### Client\Request::withHeader

Sets one header, in place of an existing one with the same name.

```php
$traced = Client\Request::get(url: '/charges')->withHeader(name: 'X-Trace-Id', value: 'abc');
$traced->headers()->get(name: 'x-trace-id'); # abc
```

Raises `HeaderNameIsInvalid` or `HeaderValueIsInvalid`, by the rules of [Server\Response](#serverresponse).

#### Client\Request::withoutHeader

Leaves one header out, also a default one.

```php
$download = Client\Request::get(url: '/reports/2026.csv')->withHeader(name: 'Accept', value: 'text/csv');
$download->withoutHeader(name: 'accept')->headers()->toArray(); # []
```

Raises `HeaderNameIsInvalid` when the name is not a valid header name.

#### Client\Request::withMergedHeaders

Adds the headers that are missing, and keeps the existing ones. It does not add one that
[Client\Request::withoutHeader](#clientrequestwithoutheader) left out.

```php
$defaults = Headers::fromArray(entries: ['Accept' => 'application/json', 'X-Tenant' => 'acme']);
$export = Client\Request::get(url: '/charges')->withHeader(name: 'Accept', value: 'text/csv');
$export->withMergedHeaders(defaults: $defaults)->headers()->toArray(); # ['Accept' => 'text/csv', 'X-Tenant' => 'acme']
```

#### Client\Request::withFormBody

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

#### Client\Request::withObjectBody

Sends the body as a JSON object, also when it has no fields. An empty array body is sent as `[]`, which an API that
expects an object refuses.

```php
Client\Request::patch(url: '/charges/1')->withObjectBody(fields: [])->encodedBody(); # {}
```

#### Client\Request::url

Returns the URL.

```php
Client\Request::get(url: '/charges', queryParameters: ['page' => 2])->url(); # /charges
```

#### Client\Request::method

Returns the [Method](#method).

```php
Client\Request::for(method: Method::OPTIONS, url: '/charges')->method()->isSafe(); # true
```

#### Client\Request::headers

Returns the [Headers](#headers).

```php
$signed = Client\Request::post(url: '/charges')->withHeader(name: 'Idempotency-Key', value: 'order-42');
$signed->headers()->get(name: 'idempotency-key'); # order-42
```

#### Client\Request::queryParameters

Returns the parameters given apart from the URL, or `null`.

```php
Client\Request::get(url: '/charges?page=2')->queryParameters(); # null
```

#### Client\Request::pathParameters

Returns the values given for the path, or `null`.

```php
$card = Client\Request::get(url: '/users/{userId}/cards')->withPathParameters(pathParameters: ['userId' => 7]);
$card->pathParameters(); # ['userId' => 7]
```

#### Client\Request::body

Returns the body as it was given, or `null`.

```php
Client\Request::post(url: '/charges', body: ['order' => 42, 'amount' => 12.5])->body();
# ['order' => 42, 'amount' => 12.5]
```

#### Client\Request::encodedBody

Returns the body as it is sent, JSON or form, or `null`.

```php
Client\Request::post(url: '/orders', body: ['tags' => ['gift', 'fast']])->encodedBody(); # {"tags":["gift","fast"]}
Client\Request::get(url: '/charges')->encodedBody();                                     # null
```

Raises `RequestBodyIsNotEncodable` when JSON cannot represent a value.

### Client\Response

The response to a request. Its status can be any, so check it before you read the body.

Responses arrive from [Http::send](#httpsend). The methods that create one are for tests and for a
[Client\Transport](#clienttransport) of your own.

A body is read into memory up to 16 MiB. Change this limit with `maxBytes`, in bytes, where the response is created:
[NetworkTransport::with](#networktransportwith), [NetworkTransport::streaming](#networktransportstreaming),
[Client\Response::from](#clientresponsefrom), and [Client\Response::streamed](#clientresponsestreamed). A larger body
raises `ResponseBodyTooLarge`, and `maxBytes()` of the exception has the limit.

#### Client\Response::from

Creates a response from a PSR-7 one, and reads its body at once.

```php
$psrResponse = new GuzzleHttp\Psr7\Response(200, ['X-Request-Id' => 'r-9'], '{"status":"paid"}');
$paid = Client\Response::from(response: $psrResponse, maxBytes: 1024);
$paid->body()->get(key: 'status')->toString(); # paid
```

Raises `ResponseBodyTooLarge`, `ResponseStreamIsClosed` when the stream was closed, and `ResponseBodyIsIncomplete` when
the connection fails while the body is read. Raises `HeaderNameIsInvalid` or `HeaderValueIsInvalid` when a header of the
PSR-7 response is not valid.

#### Client\Response::streamed

Creates a response from a PSR-7 one, and leaves its body unread until it is asked for.

```php
$psrResponse = new GuzzleHttp\Psr7\Response(200, [], "id,amount\n1,12.5\n");
Client\Response::streamed(response: $psrResponse)->stream()->read(9); # id,amount
```

Raises `HeaderNameIsInvalid` or `HeaderValueIsInvalid` as [Client\Response::from](#clientresponsefrom) does.

#### Client\Response::with

Creates a JSON response, for [InMemoryTransport](#inmemorytransport). The body is optional.

```php
$paid = Client\Response::with(code: Code::OK, body: ['status' => 'paid']);
$paid->content(); # {"status":"paid"}
```

#### Client\Response::withContent

Creates a response with any text, such as CSV.

```php
Client\Response::withContent(code: Code::OK, content: 'id;name')->content(); # id;name
```

#### Client\Response::orFail

Returns the same response when its status is 200 to 299.

```php
$charge->orFail()->body()->get(key: 'id')->toString(); # ch_1
```

Raises `HttpResponseUnsuccessful` for any other status. The exception has the status in `statusCode()` and `code()`, the
decoded body in `body()`, and the whole response in `response()`, for its headers and for a body that is not JSON.

#### Client\Response::statusCode

Returns the status as an integer. It is always the status received, so use it in logs.

```php
$charge->statusCode(); # 201
```

#### Client\Response::code

Returns the status as a case of [Code](#code). Use it to decide what to do.

```php
$charge->code(); # Code::CREATED
```

For a status that the enum does not have, such as the `520` of some proxies, it gives the one of its class, here
`Code::INTERNAL_SERVER_ERROR`, as [RFC 9110](https://www.rfc-editor.org/rfc/rfc9110#section-15) asks.

#### Client\Response::isSuccess

Tells whether the status is 200 to 299.

```php
$charge->isSuccess(); # true
```

#### Client\Response::isError

Tells whether the status is 400 to 599.

```php
Client\Response::with(code: Code::NOT_FOUND)->isError(); # true
```

#### Client\Response::headers

Returns the [Headers](#headers).

```php
$limits = Headers::fromArray(entries: ['X-RateLimit-Remaining' => '17']);
$listed = Client\Response::with(code: Code::OK, body: [], headers: $limits);
$listed->headers()->attribute(name: 'X-RateLimit-Remaining')?->toInteger(); # 17
```

#### Client\Response::body

Returns the decoded JSON as a [Body](#body). It is empty when the content is not a JSON object or list, such as the HTML
error page of a proxy, and for a response without content, such as a 204.

```php
$page = Client\Response::withContent(code: Code::OK, content: '<h1>Maintenance</h1>');
$page->body()->toArray(); # []
```

In a response that streams, it raises what [Client\Response::content](#clientresponsecontent) does.

#### Client\Response::bodyOrFail

Returns the same as [Client\Response::body](#clientresponsebody), but refuses content that is not JSON. A response
without content still gives an empty [Body](#body).

```php
$charge->bodyOrFail()->get(key: 'id')->toString(); # ch_1
```

Raises `ResponseBodyIsNotJson` when the content is neither empty nor a JSON object or list.

#### Client\Response::content

Returns the body as text. Use it for CSV and any other format that is not JSON.

```php
$charge->content(); # {"id":"ch_1"}
```

In a response that streams, it reads the whole body under the limit, keeps it, and closes the stream. It then raises
`ResponseBodyTooLarge` above the limit, `ResponseStreamIsClosed` when [Client\Response::close](#clientresponseclose) was
called before the first read, and `ResponseBodyIsIncomplete` when the connection fails.

A response made by [Client\Response::with](#clientresponsewith) raises `ResponseBodyIsNotEncodable` when JSON cannot
represent its body.

#### Client\Response::stream

Returns the body as a PSR-7 stream, without a size limit. For a body that is too large for memory, create the transport
with [NetworkTransport::streaming](#networktransportstreaming), which has a complete example.

```php
$charge->stream()->read(6); # {"id":
```

To read line by line, `stream()->detach()` gives the PHP resource for `fgets`. Close it with `fclose`, since `close` no
longer reaches it.

**Read a streamed body in one way only:** after `stream` gave a part of it, `content` and `body` return only the rest.

Raises `ResponseStreamIsConsumed` after `content` or `body` read a streamed body, `ResponseStreamIsClosed` when a
streamed body was closed before that, and `ResponseBodyIsNotEncodable` as
[Client\Response::content](#clientresponsecontent) does. A failure while the stream is read is a `RuntimeException` of
the PSR-7 implementation, and not an `HttpFailure`.

#### Client\Response::close

Closes the stream of the body, which ends the connection. It can be called more than once. A streamed body that was not
read whole can no longer be read.

```php
$psrResponse = new GuzzleHttp\Psr7\Response(200, [], 'id,amount');
Client\Response::streamed(response: $psrResponse)->close();
$psrResponse->getBody()->isReadable(); # false
```

#### Client\Response::raw

Returns the PSR-7 response that the PSR-18 client gave.

```php
$psrResponse = new GuzzleHttp\Psr7\Response(200, [], '{}', '2');
Client\Response::from(response: $psrResponse)->raw()->getProtocolVersion(); # 2
```

Raises `SynthesizedResponseHasNoRaw` for a response made by [Client\Response::with](#clientresponsewith) or
[Client\Response::withContent](#clientresponsewithcontent), since there is no PSR-7 response behind it.

### NetworkTransport

Sends the requests for real, through a PSR-18 client and a PSR-17 factory. It is a [Client\Transport](#clienttransport),
in `TinyBlocks\Http\Client\Transports`.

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

#### NetworkTransport::with

Creates a transport that reads each body into memory, up to 16 MiB. Change the limit with `maxBytes`, in bytes.

```php
NetworkTransport::with(client: $guzzle, factory: $factory, maxBytes: 1024 * 1024);
```

[Http::send](#httpsend) raises `ResponseBodyTooLarge` when a body is larger.

#### NetworkTransport::streaming

Creates a transport that leaves each body unread until it is asked for, for one that is too large for memory. Turn on
the streaming of the PSR-18 client too, which in Guzzle is the `stream` option.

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

Here `maxBytes` applies only to [Client\Response::content](#clientresponsecontent) and
[Client\Response::body](#clientresponsebody), which read the whole body.

**With Guzzle 7 and its `stream` option, a body cut by the network ends without an error.** Compare its size with the
`Content-Length`, or use Guzzle 8, which raises a failure.

### InMemoryTransport

Replaces the network in tests. It returns the prepared responses in order, and keeps the requests it received. It is a
[Client\Transport](#clienttransport), in `TinyBlocks\Http\Client\Transports`.

In a received request, the query is already part of `url()`. To compare two responses, compare `content()` or `body()`,
since equal [Client\Response](#clientresponse) objects can differ after `body()` is called.

#### InMemoryTransport::with

Creates the transport from the responses to return, made by [Client\Response::with](#clientresponsewith) or
[Client\Response::withContent](#clientresponsewithcontent).

```php
$transport = InMemoryTransport::with(responses: [Client\Response::with(code: Code::NO_CONTENT)]);
$http = Http::with(baseUrl: 'https://api.example.com', transport: $transport);
$http->send(request: Client\Request::delete(url: '/charges/1'))->statusCode(); # 204
```

[Http::send](#httpsend) raises `NoMoreResponses` on one request more than the prepared responses.

#### InMemoryTransport::lastReceivedRequest

Returns the last [Client\Request](#clientrequest), or `null` when there was none.

```php
$transport->lastReceivedRequest()?->url();         # https://api.example.com/v1/charges
$transport->lastReceivedRequest()?->encodedBody(); # {"order":42,"amount":12.5}
```

#### InMemoryTransport::receivedRequests

Returns every [Client\Request](#clientrequest), in order.

```php
count($transport->receivedRequests()); # 1
```

### Client\Transport

The interface of what sends the requests of [Http](#http-1). Implement it to add behavior around every request, or to
send it in another way.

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

#### Client\Transport::send

Receives the [Client\Request](#clientrequest), with its complete URL and headers, and returns the
[Client\Response](#clientresponse).

```php
$transport = InMemoryTransport::with(responses: [Client\Response::with(code: Code::ACCEPTED)]);
$transport->send(request: Client\Request::post(url: 'https://api.example.com/exports'))->statusCode(); # 202
```

To send the request yourself, `encodedBody()` gives the body and `headers()->applyTo(message: $psrRequest)` copies the
headers. Create the result from the PSR-7 response with [Client\Response::from](#clientresponsefrom), or with
[Client\Response::streamed](#clientresponsestreamed) to leave its body unread.

Raise an `HttpFailure` when the request cannot be sent.

### HeaderSettingClient

Decorates a PSR-18 client and sets headers whose values are read again on every request. Use it for a token that is
renewed or for a correlation identifier. It is a PSR-18 client, in `TinyBlocks\Http\Client`.

#### HeaderSettingClient::with

Creates the decorator from the client and a closure for each header.

```php
$token = static fn(): string => sprintf('Bearer %s', trim(file_get_contents('/run/secrets/token')));
$client = HeaderSettingClient::with(client: $guzzle, headerValues: ['Authorization' => $token]);
```

The value replaces the header of the request. An empty one, or `null`, leaves the request as it is. Give the result to
[NetworkTransport](#networktransport) in place of the client.

[Http::send](#httpsend) raises `HeaderNameIsInvalid` or `HeaderValueIsInvalid` when the name or the value cannot be a
header, such as a token read with the line break of its file.

### RedirectPolicy

Follows redirects, up to a number of hops. Without it, a redirect is returned as a response. It is in
`TinyBlocks\Http\Client`, and is immutable, so each option returns a copy.

```php
$redirecting = RedirectPolicy::upTo(maxHops: 5)->httpsOnly()->applyTo(client: $guzzle, factory: $factory);
$network = NetworkTransport::with(client: $redirecting, factory: $factory);
```

| Response                                  | What is sent next                                |
|-------------------------------------------|--------------------------------------------------|
| 303                                       | A `GET` without a body. A `HEAD` stays a `HEAD`. |
| 301, 302, 307, or 308                     | The same method and body, to another server too. |
| The same, when the body cannot be rewound | Nothing. The redirect is returned as a response. |
| No `Location` header                      | Nothing. The redirect is returned as a response. |

A relative `Location` is resolved against the URL that was redirected.

#### RedirectPolicy::upTo

Creates a policy that follows this number of redirects for each request. Without another option, a redirect from `https`
to `http` is followed.

```php
$redirecting = RedirectPolicy::upTo(maxHops: 3)->applyTo(client: $guzzle, factory: $factory);
```

[Http::send](#httpsend) raises `RedirectLimitExceeded` for one redirect more than the limit, so with `0` every redirect
raises it. `getRequest()` of the exception has the request that was redirected.

#### RedirectPolicy::httpsOnly

Refuses every `http` target.

```php
$policy = RedirectPolicy::upTo(maxHops: 3)->httpsOnly();
```

#### RedirectPolicy::withoutDowngrade

Refuses an `http` target, only when coming from `https`.

```php
$policy = RedirectPolicy::upTo(maxHops: 5)->withoutDowngrade();
```

#### RedirectPolicy::withCredentialHeaders

Names more headers to remove when a redirect goes to another scheme, host, or port. `Authorization`,
`Proxy-Authorization`, and `Cookie` are always removed. **Any other header reaches the other server**, so name every
header of yours that has a secret.

```php
$policy = RedirectPolicy::upTo(maxHops: 5)->withCredentialHeaders('X-Api-Key', 'X-Signature');
```

Raises `HeaderNameIsInvalid` when a name is not a valid header name.

#### RedirectPolicy::applyTo

Returns a PSR-18 client that sends through the given one and follows the redirects. Apply the policy to the client
closest to the network, beneath the [other decorators](#01-in-which-order-do-the-client-decorators-go), and turn off the
redirects of that client. Guzzle already has them off when it is used through PSR-18.

```php
$policy = RedirectPolicy::upTo(maxHops: 5)->withoutDowngrade();
$redirecting = $policy->applyTo(client: $guzzle, factory: $factory);
$retrying = RetryingClient::create()->withClient(client: $redirecting)->build();
```

[Http::send](#httpsend) raises `RedirectTargetRefused` for a target that is not a valid `http` or `https` URL, that the
policy refuses, or that differs between two `Location` lines. Its `getRequest()` has the request that was redirected.

### RetryingClient

Decorates a PSR-18 client and sends a request again after a failure that may pass. It is a PSR-18 client, in
`TinyBlocks\Http\Client\Resilience`.

**Only a request that is safe to repeat is retried:** a `GET`, `HEAD`, `PUT`, `DELETE`, `OPTIONS`, `TRACE`, or `QUERY`,
and any request with an `Idempotency-Key` header, which the server must support. Any other is sent once, because a
`POST` that failed may already have been processed, and a second one could create a second charge.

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

The table of [AttemptOutcome](#attemptoutcome) says which failures are retried. When the attempts end, the last response
is returned or the last failure is raised.

The timeout of the client is for each attempt, so the total time can reach the attempts times the timeout, plus the
waits. A request whose body cannot be rewound is sent once.

#### RetryingClient::create

Returns a [RetryingClientBuilder](#retryingclientbuilder). Prefer it to the constructor, which has no defaults.

```php
$retrying = RetryingClient::create()->withClient(client: $guzzle)->build();
```

#### RetryingClient::withNonIdempotentRequests

Returns a copy that retries every request, as
[RetryingClientBuilder::withNonIdempotentRequests](#retryingclientbuilderwithnonidempotentrequests) does.

```php
$reads = RetryingClient::create()->withClient(client: $guzzle)->build();
$everything = $reads->withNonIdempotentRequests();
```

### RetryingClientBuilder

Creates a [RetryingClient](#retryingclient), in `TinyBlocks\Http\Client\Resilience`. Each call changes the builder
itself, so create one for each client.

In the short examples below, `$builder` is `RetryingClient::create()->withClient(client: $guzzle)`.

#### RetryingClientBuilder::withClient

Sets the PSR-18 client that sends each attempt, which is required.

```php
$detecting = InterruptionDetectingClient::from(client: $guzzle);
$retrying = RetryingClient::create()->withClient(client: $detecting)->build();
```

#### RetryingClientBuilder::withMaxAttempts

Sets the number of attempts, the first one included, so 2 means one retry. It is 3 when omitted. Below 2, there is no
retry.

```php
$builder->withMaxAttempts(maxAttempts: 2)->build();
```

#### RetryingClientBuilder::withNonIdempotentRequests

Retries every request, a `POST` or a `PATCH` without an `Idempotency-Key` header included. Use it only when the server
does no harm by processing the same request twice.

```php
$builder->withNonIdempotentRequests()->build();
```

#### RetryingClientBuilder::withBackoff

Sets the [Backoff](#backoff), the wait between the attempts. It is an [ExponentialBackoff](#exponentialbackoff) when
omitted.

```php
$builder->withBackoff(backoff: FixedDelay::ofMicroseconds(microseconds: 500_000))->build();
```

#### RetryingClientBuilder::withRetryAfter

Sets a [RetryAfter](#retryafter), to wait what the server asks. A 429 is retried only with this option.

```php
$builder->withRetryAfter(retryAfter: RetryAfter::upTo(seconds: 30))->build();
```

#### RetryingClientBuilder::withListener

Sets the [RetryListener](#retrylistener) that receives every failed attempt.

```php
$builder->withListener(listener: new PrintingRetryListener())->build();
```

#### RetryingClientBuilder::withSleeper

Replaces the `Sleeper` of [tiny-blocks/time](https://github.com/tiny-blocks/time) that waits between the attempts. The
default, `TinyBlocks\Time\SystemSleeper`, blocks the process. In a coroutine runtime, give it the pause functions of the
runtime, such as the ones of `Swoole\Coroutine`:

```php
$pause = static fn(int $seconds): mixed => Coroutine::sleep($seconds);
$shortPause = static fn(int $microseconds): mixed => Coroutine::sleep($microseconds / 1_000_000);
$sleeper = SystemSleeper::using(pauseSeconds: $pause, pauseMicroseconds: $shortPause);
```

In tests, give functions that do nothing, so a retry does not wait. Implement `Sleeper` for anything else.

#### RetryingClientBuilder::withClock

Replaces the `MonotonicClock` of [tiny-blocks/time](https://github.com/tiny-blocks/time) that measures the time of each
attempt for the [RetryListener](#retrylistener). Use it to have a fixed time in tests. The default is the clock of the
system, `TinyBlocks\Time\SystemMonotonicClock`.

```php
$builder->withClock(clock: new SystemMonotonicClock())->build();
```

#### RetryingClientBuilder::build

Creates the [RetryingClient](#retryingclient).

```php
$retrying = $builder->withMaxAttempts(maxAttempts: 5)->build();
$network = NetworkTransport::with(client: $retrying, factory: $factory);
```

Raises `ClientNotConfigured` without [RetryingClientBuilder::withClient](#retryingclientbuilderwithclient).

### Backoff

The interface of the wait between two attempts, in `TinyBlocks\Http\Client\Resilience`.
[ExponentialBackoff](#exponentialbackoff) and [FixedDelay](#fixeddelay) implement it. Implement it for another rule:

```php
<?php

declare(strict_types=1);

use TinyBlocks\Http\Client\Resilience\Backoff;

final readonly class LinearBackoff implements Backoff
{
    public function delayFor(int $attempt): int
    {
        return $attempt * 200_000;
    }
}

new LinearBackoff()->delayFor(attempt: 3); # 600000
```

#### Backoff::delayFor

Receives the number of the attempt that failed, from 1, and returns the wait in microseconds.

```php
FixedDelay::ofMicroseconds(microseconds: 250_000)->delayFor(attempt: 1); # 250000
```

### ExponentialBackoff

A [Backoff](#backoff) that waits 100 ms, then 200 ms, 400 ms, and so on, each one up to 30 percent shorter or longer.
The variation keeps many clients from trying again at the same moment.

It has no maximum, so many attempts wait for long: 15 of them take about 27 minutes in all. It is in
`TinyBlocks\Http\Client\Resilience`.

#### ExponentialBackoff::with

Creates the backoff from the `Random\Randomizer` of PHP that draws the variation.

```php
$builder->withBackoff(backoff: ExponentialBackoff::with(randomizer: new Random\Randomizer()))->build();
```

### FixedDelay

A [Backoff](#backoff) that always waits the same, in `TinyBlocks\Http\Client\Resilience`.

#### FixedDelay::ofMicroseconds

Creates the backoff from its wait, in microseconds.

```php
FixedDelay::ofMicroseconds(microseconds: 500_000)->delayFor(attempt: 2); # 500000
```

### RetryAfter

Waits what the server asks in the `Retry-After` header of a 429 or a 503, up to a maximum. Give it to
[RetryingClientBuilder::withRetryAfter](#retryingclientbuilderwithretryafter). It is in
`TinyBlocks\Http\Client\Resilience`.

| `Retry-After`                        | Wait                                    |
|--------------------------------------|-----------------------------------------|
| A number of seconds, or an HTTP date | That time, never more than the maximum. |
| A date in the past                   | None.                                   |
| Absent or unreadable                 | The one of the [Backoff](#backoff).     |

#### RetryAfter::upTo

Creates the policy from the maximum wait, in seconds. With `0`, a response that asks for a wait is retried at once.

```php
$tooMany = new GuzzleHttp\Psr7\Response(429, ['Retry-After' => '5']);
RetryAfter::upTo(seconds: 30)->delayFor(response: $tooMany); # 5000000
```

Raises `RetryAfterMaximumIsNegative` when the maximum is negative.

#### RetryAfter::withClock

Returns a copy that reads the current time from another clock, to test a date. It takes a `WallClock` of
[tiny-blocks/time](https://github.com/tiny-blocks/time), such as its `FixedWallClock`.

```php
$clock = FixedWallClock::at(moment: Instant::fromString(value: '2026-01-01T12:00:00+00:00'));
$busy = new GuzzleHttp\Psr7\Response(503, ['Retry-After' => 'Thu, 01 Jan 2026 12:00:10 GMT']);
RetryAfter::upTo(seconds: 30)->withClock(clock: $clock)->delayFor(response: $busy); # 10000000
```

#### RetryAfter::covers

Tells whether the status of a PSR-7 response is a 429 or a 503.

```php
RetryAfter::upTo(seconds: 30)->covers(response: new GuzzleHttp\Psr7\Response(429)); # true
```

#### RetryAfter::delayFor

Returns the wait for a PSR-7 response, in microseconds, or `null` when the [Backoff](#backoff) is used.

```php
$busy = new GuzzleHttp\Psr7\Response(503, ['Retry-After' => '120']);
RetryAfter::upTo(seconds: 30)->delayFor(response: $busy); # 30000000
```

### RetryListener

The interface that receives every failed attempt of a [RetryingClient](#retryingclient), the last one included.
Successful attempts are not reported. It is in `TinyBlocks\Http\Client\Resilience`.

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

#### RetryListener::attemptFailed

Receives the time of the attempt, its [AttemptOutcome](#attemptoutcome), the PSR-7 request, and the number of the
attempt, from 1. It returns nothing.

```php
<?php

declare(strict_types=1);

use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use Psr\Http\Message\RequestInterface;
use TinyBlocks\Http\Client\Resilience\AttemptOutcome;
use TinyBlocks\Http\Client\Resilience\FixedDelay;
use TinyBlocks\Http\Client\Resilience\RetryingClient;
use TinyBlocks\Http\Client\Resilience\RetryListener;
use TinyBlocks\Time\Elapsed;

final class FailedAttempts implements RetryListener
{
    public array $outcomes = [];

    public function attemptFailed(
        Elapsed $elapsed,
        AttemptOutcome $outcome,
        RequestInterface $request,
        int $attemptNumber
    ): void {
        $this->outcomes[$attemptNumber] = $outcome->value;
    }
}

$failed = new FailedAttempts();
$answers = new MockHandler([new Response(503), new Response(504), new Response(200)]);

$retrying = RetryingClient::create()
    ->withClient(client: new Client(config: ['handler' => $answers]))
    ->withBackoff(backoff: FixedDelay::ofMicroseconds(microseconds: 1_000))
    ->withListener(listener: $failed)
    ->build();

$retrying->sendRequest(new Request('GET', 'https://api.example.com/charges'))->getStatusCode(); # 200

$failed->outcomes; # [1 => '5xx', 2 => 'timeout']
```

### AttemptOutcome

An enum with the kinds of failure of an attempt, in `TinyBlocks\Http\Client\Resilience`.

| Case               | Failure                             | Retried                                      |
|--------------------|-------------------------------------|----------------------------------------------|
| `TIMEOUT`          | A timeout, or a 408 or 504 response | Yes                                          |
| `CONNECTION_RESET` | Any other network failure           | Yes                                          |
| `SERVER_ERROR`     | Any other 5xx response              | Yes                                          |
| `CLIENT_ERROR`     | Any other 4xx response              | Only a 429, with a [RetryAfter](#retryafter) |

#### AttemptOutcome::fromStatusCode

Returns the outcome of a status, or `null` when it is not a failure. Use it to classify a failure in code of your own.

```php
AttemptOutcome::fromStatusCode(statusCode: 504); # AttemptOutcome::TIMEOUT
AttemptOutcome::fromStatusCode(statusCode: 200); # null
```

#### AttemptOutcome::fromThrowable

Returns the outcome of a network failure: `TIMEOUT` when its message mentions one, and `CONNECTION_RESET` for any other.

```php
AttemptOutcome::fromThrowable(throwable: new RuntimeException('Operation timed out')); # AttemptOutcome::TIMEOUT
```

#### AttemptOutcome::isRetryable

Tells whether the outcome is worth a retry. It is false only for `CLIENT_ERROR`, even when a 429 is retried.

```php
AttemptOutcome::SERVER_ERROR->isRetryable(); # true
```

### InterruptionDetectingClient

Makes a connection lost in the middle of the response body be retried. Guzzle does not report it as a network failure,
so put this decorator around the Guzzle client. It needs Guzzle 8.3 or later. It is a PSR-18 client, in
`TinyBlocks\Http\Client\Resilience`.

The server had already answered, so it may have processed the request. A response with a status that is not retried,
such as a 404, keeps the failure of Guzzle, and a body read with the `stream` option of Guzzle is not covered.

#### InterruptionDetectingClient::from

Creates the decorator from the Guzzle client.

```php
$detecting = InterruptionDetectingClient::from(client: $guzzle);
$retrying = RetryingClient::create()->withClient(client: $detecting)->build();
```

The client raises `ResponseInterrupted`, a PSR-18 network failure. When it remains after the last attempt,
[Http::send](#httpsend) raises it as `HttpNetworkFailed`.

### Headers

The headers of a request or of a response. Names are not case-sensitive, and a header with several values has them
joined by a comma. It is immutable, so each change returns a copy.

The methods that create or set a header raise `HeaderNameIsInvalid` or `HeaderValueIsInvalid`, by the rules of
[Server\Response](#serverresponse).

#### Headers::from

Joins [Headerable](#headerable) objects. The last one wins, and every cookie is kept.

```php
$headers = Headers::from(ContentType::applicationJson(), UserAgent::from(product: 'MyApp'));
$headers->get(name: 'user-agent'); # MyApp
```

#### Headers::fromArray

Creates the headers from an array of names and values.

```php
Headers::fromArray(entries: ['Accept' => 'text/csv'])->get(name: 'accept'); # text/csv
```

#### Headers::fromMessage

Creates the headers from any PSR-7 message.

```php
Headers::fromMessage(message: $psrRequest)->get(name: 'x-trace-id'); # abc-123
```

#### Headers::empty

Creates an object without headers.

```php
Headers::empty()->has(name: 'Accept'); # false
```

#### Headers::with

Sets one header, in place of an existing one.

```php
Headers::empty()->with(name: 'Accept', value: 'text/csv')->toArray(); # ['Accept' => 'text/csv']
```

#### Headers::without

Removes one header.

```php
$sent = Headers::fromArray(entries: ['Accept' => 'text/csv', 'Authorization' => 'Bearer token']);
$sent->without(name: 'authorization')->toArray(); # ['Accept' => 'text/csv']
```

#### Headers::mergedWith

Adds the headers that are missing, and keeps the existing ones.

```php
$own = Headers::fromArray(entries: ['Accept' => 'text/csv']);
$other = Headers::fromArray(entries: ['Accept' => 'text/html', 'X-Trace-Id' => 'abc']);
$own->mergedWith(other: $other)->toArray(); # ['Accept' => 'text/csv', 'X-Trace-Id' => 'abc']
```

#### Headers::get

Returns a value as text, or `null` when the header is absent.

```php
$languages = Headers::fromArray(entries: ['Accept-Language' => 'pt-BR']);
$languages->get(name: 'accept-language'); # pt-BR
$languages->get(name: 'Accept');          # null
```

#### Headers::attribute

Returns a value as an [Attribute](#attribute), or `null` when the header is absent.

```php
Headers::fromArray(entries: ['Content-Length' => '42'])->attribute(name: 'content-length')?->toInteger(); # 42
```

#### Headers::lines

Returns the lines of a header. `Set-Cookie` has one for each cookie, and [Headers::get](#headersget) joins them. Any
other header has one.

```php
$cookies = Headers::from(Cookie::create(name: 'a', value: '1'), Cookie::create(name: 'b', value: '2'));
$cookies->lines(name: 'Set-Cookie'); # ['a=1', 'b=2']
```

#### Headers::has

Tells whether a header is there.

```php
$request->headers()->has(name: 'authorization'); # false
```

#### Headers::applyTo

Copies the headers to a PSR-7 message, in place of the ones with the same name, and returns the new message.

```php
$headers = Headers::fromArray(entries: ['X-Trace-Id' => 'xyz-789']);
$headers->applyTo(message: $psrRequest)->getHeaderLine('X-Trace-Id'); # xyz-789
```

#### Headers::toArray

Returns all the headers as an array of names and values.

```php
Headers::from(ContentType::textPlain(), UserAgent::from(product: 'MyApp'))->toArray();
# ['Content-Type' => 'text/plain', 'User-Agent' => 'MyApp']
```

### Headerable

The interface of everything that can be given as a header, to a request or to a response. [ContentType](#contenttype),
[CacheControl](#cachecontrol), [ResponseCacheDirectives](#responsecachedirectives), [Cookie](#cookie), [Link](#link),
[Forwarded](#forwarded), and [UserAgent](#useragent) implement it. Implement it to give a type to a header of your own.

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

#### Headerable::toArray

Returns the header as an array, with its name as the key. The value is a text, or a list of them.

```php
ContentType::applicationPdf()->toArray();     # ['Content-Type' => ['application/pdf']]
UserAgent::from(product: 'MyApp')->toArray(); # ['User-Agent' => 'MyApp']
```

### UserAgent

The `User-Agent` header. It is a [Headerable](#headerable).

#### UserAgent::from

Creates the header from a product and an optional version.

```php
UserAgent::from(product: 'MyApp', version: '1.2.3')->toArray(); # ['User-Agent' => 'MyApp/1.2.3']
```

Raises `UserAgentProductIsEmpty` when the product is empty, and `UserAgentValueIsInvalid` when the product has a slash
or either of them has a control character.

### Forwarded

The `Forwarded` header of RFC 7239, which tells the address of the client when the application is behind a proxy. Each
proxy adds a [ForwardedElement](#forwardedelement) at the end. It is an immutable [Headerable](#headerable).

**A client can send this header with any address.** Only the elements that your own proxies added can be trusted, so
read them with [Forwarded::hopFromEnd](#forwardedhopfromend).

An application that is itself a proxy adds an element about the request it received, and sends the header with the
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

The methods that read a header raise `ForwardedIsInvalid` when it does not follow the RFC, or has more than 8192 bytes
or 64 elements. The message never shows the value.

#### Forwarded::fromMessage

Reads the header of a PSR-7 message. A message without it gives no elements.

```php
$proxied = $psrRequest->withHeader('Forwarded', 'for=203.0.113.9;proto=https, for=192.0.2.43');
Forwarded::fromMessage(message: $proxied)->elements()->count(); # 2
```

#### Forwarded::from

Reads the text of the header.

```php
Forwarded::from(value: 'for=192.0.2.43;proto=https')->hopFromEnd(position: 1)?->proto(); # https
```

#### Forwarded::of

Creates the header with one element. Start from it to drop what the client sent.

```php
$forwarded = Forwarded::of(element: ForwardedElement::of(for: ForwardedNode::of(address: '192.0.2.43')));
Headers::from($forwarded)->get(name: 'Forwarded'); # for="192.0.2.43"
```

#### Forwarded::and

Returns a copy with one more element at the end.

```php
$gateway = ForwardedElement::of(for: ForwardedNode::of(address: '10.0.0.4'));
$forwarded = Forwarded::from(value: 'for=203.0.113.9')->and(element: $gateway);
Headers::from($forwarded)->get(name: 'Forwarded'); # for="203.0.113.9", for="10.0.0.4"
```

#### Forwarded::hopFromEnd

Returns the [ForwardedElement](#forwardedelement) at a position from the end, starting at 1, or `null` when there is
none.

```php
$proxied = $psrRequest->withHeader('Forwarded', 'for=203.0.113.9, for="192.0.2.43:47011";proto=https');
$element = Forwarded::fromMessage(message: $proxied)->hopFromEnd(position: 1);
$element?->for()?->address(); # 192.0.2.43
```

**The position is the number of proxies you control.** With two of them, it is 2, and gives what the outermost one
added. Never take it from the request. The application must be reachable only through those proxies, and each one must
always add its element. The first element above is what the client sent, and can be false.

#### Forwarded::elements

Returns all the elements, as [ForwardedElements](#forwardedelements-1). Use it only for logs.

```php
$elements = Forwarded::from(value: 'for=203.0.113.9, for=192.0.2.43')->elements();
$elements->first()?->for()?->address(); # 203.0.113.9
```

### ForwardedElement

What one proxy says about the request it received. It is immutable, so each change returns a copy.

#### ForwardedElement::of

Creates an element from the [ForwardedNode](#forwardednode) that made the request.

```php
ForwardedElement::of(for: ForwardedNode::from(value: 'unknown'))->toString(); # for="unknown"
```

#### ForwardedElement::from

Reads an element from its text.

```php
$element = ForwardedElement::from(value: 'for="[2001:db8::17]:47011";proto=https');
$element->for()?->port(); # 47011
$element->proto();        # https
```

Raises `ForwardedIsInvalid` when the text does not follow the RFC, is empty, or repeats a parameter.

#### ForwardedElement::withBy

Sets the [ForwardedNode](#forwardednode) of the proxy that received the request.

```php
$element = ForwardedElement::of(for: ForwardedNode::of(address: '192.0.2.43'));
$element->withBy(node: ForwardedNode::from(value: '_edge'))->toString(); # for="192.0.2.43";by="_edge"
```

#### ForwardedElement::withHost

Sets the host that the request asked for, with an optional port.

```php
$element = ForwardedElement::from(value: 'for=192.0.2.43;host=old.example.com');
$element->withHost(host: 'api.example.com:8443')->host(); # api.example.com:8443
```

Raises `ForwardedIsInvalid` when it is not a valid host.

#### ForwardedElement::withProto

Sets the protocol of the request, such as `https`.

```php
ForwardedElement::from(value: 'for=192.0.2.43')->withProto(proto: 'HTTPS')->proto(); # https
```

Raises `ForwardedIsInvalid` when it is not a valid name of a protocol.

#### ForwardedElement::for

Returns the [ForwardedNode](#forwardednode) that made the request, or `null` when absent.

```php
ForwardedElement::from(value: 'for="192.0.2.43:47011"')->for()?->toString(); # 192.0.2.43:47011
```

#### ForwardedElement::by

Returns the [ForwardedNode](#forwardednode) of the proxy that received the request, or `null` when absent.

```php
$element = ForwardedElement::from(value: 'for=192.0.2.43;by=_edge');
$element->by()?->isObfuscated(); # true
```

#### ForwardedElement::host

Returns the host that the request asked for, or `null` when absent.

```php
ForwardedElement::from(value: 'for=192.0.2.43;host=api.example.com')->host(); # api.example.com
```

#### ForwardedElement::proto

Returns the protocol of the request, or `null` when absent.

```php
ForwardedElement::from(value: 'for=192.0.2.43')->proto(); # null
```

#### ForwardedElement::toString

Returns the element as the header writes it.

```php
ForwardedElement::from(value: 'for=192.0.2.43;proto=https')->toString(); # for="192.0.2.43";proto="https"
```

### ForwardedElements

The result of [Forwarded::elements](#forwardedelements): a [collection](https://github.com/tiny-blocks/collection) of
[ForwardedElement](#forwardedelement), with all the methods of that library. The first elements are what the client
sent, so do not take an address from them.

```php
Forwarded::from(value: 'for=203.0.113.9, for=192.0.2.43')->elements()->count(); # 2
```

### ForwardedNode

One side of a connection in a [ForwardedElement](#forwardedelement): an IP address, or a name that hides it, with an
optional port.

| Node                   | `address()`    | `port()` | True             |
|------------------------|----------------|----------|------------------|
| `192.0.2.43:80`        | `192.0.2.43`   | `80`     |                  |
| `[2001:db8::17]:80`    | `2001:db8::17` | `80`     |                  |
| `192.0.2.43:_https`    | `192.0.2.43`   | null     |                  |
| `unknown`              | null           | null     | `isUnknown()`    |
| `_edge`, a hidden name | null           | null     | `isObfuscated()` |

#### ForwardedNode::of

Creates a node from an IP address, without brackets.

```php
ForwardedNode::of(address: '2001:db8::17')->toString(); # [2001:db8::17]
```

Raises `ForwardedIsInvalid` when it is not an IP address.

#### ForwardedNode::from

Creates any node, from the text that the header has.

```php
ForwardedNode::from(value: '192.0.2.43:80')->port(); # 80
```

Raises `ForwardedIsInvalid` when the text is not a node, or its port is not valid.

#### ForwardedNode::withPort

Returns a copy with another port, from 1 to 65535.

```php
ForwardedNode::of(address: '2001:db8::17')->withPort(port: 443)->toString(); # [2001:db8::17]:443
```

Raises `ForwardedIsInvalid` for a port outside this range.

#### ForwardedNode::address

Returns the IP address, or `null` when the node has none.

```php
ForwardedNode::from(value: '[2001:db8::17]:80')->address(); # 2001:db8::17
```

#### ForwardedNode::port

Returns the port, or `null` when it is absent or hidden.

```php
ForwardedNode::from(value: '192.0.2.43:_https')->port(); # null
```

#### ForwardedNode::isUnknown

Tells whether the proxy did not say which node it is.

```php
ForwardedNode::from(value: 'unknown')->isUnknown(); # true
```

#### ForwardedNode::isObfuscated

Tells whether the node is a hidden name, which starts with an underscore and only means something to the proxy that
wrote it.

```php
ForwardedNode::from(value: '_edge')->isObfuscated(); # true
```

#### ForwardedNode::toString

Returns the node as it was written.

```php
ForwardedNode::from(value: '192.0.2.43:8080')->toString(); # 192.0.2.43:8080
```

### Code

An enum with the HTTP status codes, such as `OK`, `CREATED`, `NOT_FOUND`, and `TOO_MANY_REQUESTS`. The value of a case
is the status.

```php
Code::NOT_FOUND->value; # 404
Code::from(404);        # Code::NOT_FOUND
```

The static methods below take a status as an integer, even one that the enum does not have.

#### Code::isSuccessCode

Tells whether an integer is 200 to 299.

```php
Code::isSuccessCode(code: 299); # true
```

#### Code::isErrorCode

Tells whether an integer is 400 to 599.

```php
Code::isErrorCode(code: 520); # true
```

#### Code::isValidCode

Tells whether the enum has a case for an integer.

```php
Code::isValidCode(code: 299); # false
```

#### Code::tryFromNullable

Returns the case, or `null` when there is none or when the code is `null`.

```php
Code::tryFromNullable(code: 299); # null
```

#### Code::message

Returns the reason phrase of the status.

```php
Code::NOT_FOUND->message(); # Not Found
```

It is the phrase of the IANA registry, which can differ from the name of the case. For `UNPROCESSABLE_ENTITY`, it is
`Unprocessable Content`.

#### Code::isInformational

Tells whether the status is 1xx.

```php
Code::EARLY_HINTS->isInformational(); # true
```

#### Code::isSuccess

Tells whether the status is 2xx.

```php
Code::CREATED->isSuccess(); # true
Code::FOUND->isSuccess();   # false
```

#### Code::isRedirection

Tells whether the status is 3xx.

```php
Code::PERMANENT_REDIRECT->isRedirection(); # true
```

#### Code::isClientError

Tells whether the status is 4xx.

```php
Code::TOO_MANY_REQUESTS->isClientError(); # true
```

#### Code::isServerError

Tells whether the status is 5xx.

```php
Code::BAD_REQUEST->isServerError(); # false
```

#### Code::isError

Tells whether the status is 4xx or 5xx.

```php
Code::CONFLICT->isError();    # true
Code::BAD_GATEWAY->isError(); # true
```

#### Code::isTimeout

Tells whether the status is 408 or 504.

```php
Code::GATEWAY_TIMEOUT->isTimeout(); # true
```

### Method

An enum with the HTTP methods.

| Case      | `isSafe()` | `isIdempotent()` |
|-----------|------------|------------------|
| `GET`     | Yes        | Yes              |
| `HEAD`    | Yes        | Yes              |
| `OPTIONS` | Yes        | Yes              |
| `TRACE`   | Yes        | Yes              |
| `QUERY`   | Yes        | Yes              |
| `PUT`     | No         | Yes              |
| `DELETE`  | No         | Yes              |
| `POST`    | No         | No               |
| `PATCH`   | No         | No               |
| `CONNECT` | No         | No               |

#### Method::isSafe

Tells whether the request only reads.

```php
Method::PUT->isSafe(); # false
```

#### Method::isIdempotent

Tells whether sending the request twice leaves the server in the same state as once.

```php
Method::PUT->isIdempotent(); # true
```

## FAQ

### 01. In which order do the client decorators go?

From the network outward: the PSR-18 client, [InterruptionDetectingClient](#interruptiondetectingclient),
[RedirectPolicy](#redirectpolicy), [HeaderSettingClient](#headersettingclient), and [RetryingClient](#retryingclient),
which goes into [NetworkTransport](#networktransport). Each redirect then leaves without the secrets of another server,
and each retry reads the headers again. A decorator beneath `RedirectPolicy` would set its headers again on every hop.

### 02. Can the decorators be used without `Http`?

Yes. [RetryingClient](#retryingclient), [HeaderSettingClient](#headersettingclient),
[InterruptionDetectingClient](#interruptiondetectingclient), and the result of
[RedirectPolicy::applyTo](#redirectpolicyapplyto) are PSR-18 clients, so any code that takes a `ClientInterface` accepts
them.

## License

**Http** is licensed under [MIT](LICENSE).

## Contributing

Please follow the [contributing guidelines](https://github.com/tiny-blocks/.github/blob/main/CONTRIBUTING.md) to
contribute to the project.
