<?php

declare(strict_types=1);

namespace Test\TinyBlocks\Http\Unit;

use InvalidArgumentException;
use Nyholm\Psr7\Factory\Psr17Factory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use stdClass;
use TinyBlocks\Http\Charset;
use TinyBlocks\Http\ContentType;
use TinyBlocks\Http\Cookie;
use TinyBlocks\Http\Exceptions\HeaderValueIsInvalid;
use TinyBlocks\Http\Headers;

final class HeadersTest extends TestCase
{
    public function testGetWhenMissingKeyGivenThenReturnsNull(): void
    {
        /** @Given headers with one entry */
        $headers = Headers::fromArray(entries: ['Content-Type' => 'application/json']);

        /** @When looking up a non-existent header */
        /** @Then null is returned */
        self::assertNull($headers->get('X-Missing'));
    }

    public function testWithWhenNewNameGivenThenAppendsHeader(): void
    {
        /** @Given headers with one entry */
        $headers = Headers::fromArray(entries: ['Accept' => 'application/json']);

        /** @When adding a header with a name not already present */
        $updated = $headers->with(name: 'X-Trace-Id', value: 'abc-123');

        /** @Then the new header is appended, and the original is preserved */
        self::assertSame('application/json', $updated->get('Accept'));
        self::assertSame('abc-123', $updated->get('X-Trace-Id'));

        /** @And the original instance is unchanged */
        self::assertNull($headers->get('X-Trace-Id'));
    }

    public function testHasWhenMissingKeyGivenThenReturnsFalse(): void
    {
        /** @Given empty headers */
        $headers = Headers::fromArray(entries: []);

        /** @When checking for a non-existent header */
        /** @Then has() returns false */
        self::assertFalse($headers->has('Content-Type'));
    }

    public function testAttributeWhenHeaderAbsentThenReturnsNull(): void
    {
        /** @Given headers carrying a single entry */
        $headers = Headers::fromArray(entries: ['X-Trace-Id' => 'abc-123']);

        /** @When asking for a header that is not present */
        /** @Then null is returned */
        self::assertNull($headers->attribute(name: 'X-Missing'));
    }

    #[DataProvider('invalidHeaderNameProvider')]
    public function testWithWhenInvalidHeaderNameGivenThenThrows(string $name): void
    {
        /** @Given a valid Headers instance */
        $headers = Headers::fromArray(entries: []);

        /** @Then an exception indicating the name is invalid is thrown */
        $this->expectException(InvalidArgumentException::class);

        /** @When adding a header with an invalid name */
        $headers->with(name: $name, value: 'value');
    }

    #[DataProvider('invalidHeaderValueProvider')]
    public function testWithWhenInvalidHeaderValueGivenThenThrows(string $value): void
    {
        /** @Given a valid Headers instance */
        $headers = Headers::fromArray(entries: []);

        /** @Then an exception indicating the value is invalid is thrown */
        $this->expectException(InvalidArgumentException::class);

        /** @When adding a header with an invalid value */
        $headers->with(name: 'X-Custom', value: $value);
    }

    public function testApplyToWhenEntriesGivenThenAttachesHeaders(): void
    {
        /** @Given a Headers instance with one entry */
        $headers = Headers::fromArray(entries: ['X-Trace' => 'abc']);

        /** @And a PSR-7 request */
        $psrRequest = new Psr17Factory()->createRequest('GET', 'https://api.example.com');

        /** @When applying the headers to the request */
        $applied = $headers->applyTo(message: $psrRequest);

        /** @Then the resulting message carries the header */
        self::assertSame('abc', $applied->getHeaderLine('X-Trace'));
    }

    public function testWithWhenExistingNameGivenThenReplacesEntry(): void
    {
        /** @Given headers with a Content-Type entry */
        $headers = Headers::fromArray(entries: ['Content-Type' => 'application/json']);

        /** @When replacing the Content-Type value */
        $updated = $headers->with(name: 'Content-Type', value: 'text/plain');

        /** @Then the value is replaced on the updated instance */
        self::assertSame('text/plain', $updated->get('Content-Type'));

        /** @And the original instance retains its original value */
        self::assertSame('application/json', $headers->get('Content-Type'));
    }

    public function testGetWhenSeveralCookiesGivenThenJoinsTheLines(): void
    {
        /** @Given headers with two cookies */
        $headers = Headers::from(
            Cookie::create(name: 'sid', value: 'abc'),
            Cookie::create(name: 'csrf', value: 'def')
        );

        /** @When the value of the header is asked for */
        $value = $headers->get(name: 'Set-Cookie');

        /** @Then it has both cookies */
        self::assertSame('sid=abc, csrf=def', $value);
    }

    public function testWithoutWhenHeaderIsAbsentThenKeepsTheOthers(): void
    {
        /** @Given headers with one entry */
        $headers = Headers::fromArray(entries: ['Accept' => 'application/json']);

        /** @When a header that is not there is removed */
        $updated = $headers->without(name: 'Content-Type');

        /** @Then the entry is kept */
        self::assertSame(['Accept' => 'application/json'], $updated->toArray());
    }

    #[DataProvider('validHeaderNameProvider')]
    public function testFromArrayWhenValidHeaderNameGivenThenAccepts(string $name): void
    {
        /** @Given a valid header name */

        /** @When creating Headers from an array with that name */
        $headers = Headers::fromArray(entries: [$name => 'value']);

        /** @Then the header is present */
        self::assertTrue($headers->has($name));
    }

    #[DataProvider('invalidHeaderNameProvider')]
    public function testFromArrayWhenInvalidHeaderNameGivenThenThrows(string $name): void
    {
        /** @Given an invalid header name */

        /** @Then an exception indicating the name is invalid is thrown */
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('is invalid');

        /** @When creating Headers from an array with that name */
        Headers::fromArray(entries: [$name => 'value']);
    }

    #[DataProvider('validHeaderValueProvider')]
    public function testFromArrayWhenValidHeaderValueGivenThenAccepts(string $value): void
    {
        /** @Given a valid header value */

        /** @When creating Headers from an array with that value */
        $headers = Headers::fromArray(entries: ['X-Custom' => $value]);

        /** @Then the header value is present */
        self::assertSame($value, $headers->get('X-Custom'));
    }

    public function testFromWhenSeveralCookiesGivenThenEachOneIsALine(): void
    {
        /** @Given a session cookie */
        $session = Cookie::create(name: 'sid', value: 'abc')->httpOnly();

        /** @And a second cookie */
        $token = Cookie::create(name: 'csrf', value: 'def');

        /** @When headers are built from both */
        $headers = Headers::from($session, $token);

        /** @Then no cookie is lost */
        self::assertSame(['sid=abc; HttpOnly', 'csrf=def'], $headers->lines(name: 'set-cookie'));
    }

    public function testHasWhenMixedCaseKeyGivenThenIsCaseInsensitive(): void
    {
        /** @Given headers with a mixed-case key */
        $headers = Headers::fromArray(entries: ['X-Trace' => 'abc']);

        /** @When checking existence with different casing */
        /** @Then has() returns true regardless of case */
        self::assertTrue($headers->has('x-trace'));
        self::assertTrue($headers->has('X-TRACE'));
        self::assertTrue($headers->has('X-Trace'));
    }

    public function testLinesWhenHeaderIsAbsentThenReturnsAnEmptyList(): void
    {
        /** @Given headers without cookies */
        $headers = Headers::fromArray(entries: ['Accept' => 'application/json']);

        /** @When the lines of the cookies are asked for */
        $lines = $headers->lines(name: 'Set-Cookie');

        /** @Then there is none */
        self::assertSame([], $lines);
    }

    public function testToArrayWhenMultipleEntriesGivenThenReturnsAll(): void
    {
        /** @Given headers with two entries */
        $headers = Headers::fromArray(entries: ['X-Trace' => 'abc', 'X-Request-ID' => '123']);

        /** @When converting to array */
        $array = $headers->toArray();

        /** @Then all entries are present */
        self::assertSame('abc', $array['X-Trace']);
        self::assertSame('123', $array['X-Request-ID']);
        self::assertCount(2, $array);
    }

    public function testWithoutWhenHeaderIsPresentThenRemovesItsLines(): void
    {
        /** @Given headers with a cookie and another header */
        $headers = Headers::from(Cookie::create(name: 'a', value: '1'), ContentType::textPlain());

        /** @When the cookie is removed, in another casing */
        $updated = $headers->without(name: 'set-cookie');

        /** @Then only the other header is left */
        self::assertSame(['Content-Type' => 'text/plain'], $updated->toArray());

        /** @And the original headers are unchanged */
        self::assertTrue($headers->has('Set-Cookie'));
    }

    public function testApplyToWhenANameIsNumericThenAttachesTheHeader(): void
    {
        /** @Given headers whose name is a number */
        $headers = Headers::fromArray(entries: ['123' => 'x']);

        /** @When they are applied to a PSR-7 request */
        $applied = $headers->applyTo(message: new Psr17Factory()->createRequest('GET', 'https://api.example.com'));

        /** @Then the message carries the header */
        self::assertSame('x', $applied->getHeaderLine('123'));
    }

    #[DataProvider('invalidHeaderValueProvider')]
    public function testFromArrayWhenInvalidHeaderValueGivenThenThrows(string $value): void
    {
        /** @Given an invalid header value */

        /** @Then an exception indicating the value is invalid is thrown */
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('is invalid');

        /** @When creating Headers from an array with that value */
        Headers::fromArray(entries: ['X-Custom' => $value]);
    }

    public function testFromArrayWhenALineIsAListThenHeaderValueIsInvalid(): void
    {
        /** @Given a header whose second line is itself a list */
        $entries = ['Accept' => ['text/html', ['application/json']]];

        /** @Then the list is refused instead of being written as the word Array */
        $this->expectException(HeaderValueIsInvalid::class);
        $this->expectExceptionMessage('Header value of type <array> is invalid.');

        /** @When creating Headers from an array with that header */
        Headers::fromArray(entries: $entries);
    }

    public function testFromArrayWhenALineIsNullThenItIsFoldedAsEmpty(): void
    {
        /** @Given a header with a null between two lines */
        $entries = ['Accept' => ['text/html', null, 'application/json']];

        /** @When creating Headers from an array with that header */
        $headers = Headers::fromArray(entries: $entries);

        /** @Then the null is an empty element of the folded value */
        self::assertSame('text/html, , application/json', $headers->get(name: 'Accept'));
    }

    public function testWithWhenCasingDiffersThenReplacesExistingEntry(): void
    {
        /** @Given headers with a Content-Type entry stored under mixed case */
        $headers = Headers::fromArray(entries: ['Content-Type' => 'application/json']);

        /** @When replacing using a different casing */
        $updated = $headers->with(name: 'content-type', value: 'text/plain');

        /** @Then only one Content-Type entry exists, and it carries the new value */
        self::assertSame('text/plain', $updated->get('Content-Type'));
        self::assertCount(1, $updated->toArray());
    }

    public function testConstructorWhenEntriesGivenThenExposesEachEntry(): void
    {
        /** @Given an array of headers */
        $entries = ['Content-Type' => 'application/json', 'Accept' => 'application/json'];

        /** @When creating Headers from an array */
        $headers = Headers::fromArray(entries: $entries);

        /** @Then the entries are accessible */
        self::assertSame('application/json', $headers->get('Content-Type'));
        self::assertSame('application/json', $headers->get('Accept'));
    }

    public function testFromWhenNoArgumentsGivenThenReturnsEmptyHeaders(): void
    {
        /** @When creating Headers with no headerable arguments */
        $headers = Headers::from();

        /** @Then the headers are empty */
        self::assertSame([], $headers->toArray());
    }

    #[DataProvider('cookieListProvider')]
    public function testFromWhenAListOfCookiesIsGivenThenEachTextIsALine(array $lists, array $expected): void
    {
        /** @Given lists of cookies written by hand */
        $contributors = array_map(
            static fn(array $list): RawHeader => new RawHeader(name: 'Set-Cookie', value: $list),
            $lists
        );

        /** @When headers are built from them */
        $headers = Headers::from(...$contributors);

        /** @Then every cookie is a line, and a null is none */
        self::assertSame($expected, $headers->lines(name: 'Set-Cookie'));
    }

    public function testMergedWithWhenOtherCollidesThenExistingEntryWins(): void
    {
        /** @Given headers with a Content-Type entry */
        $headers = Headers::fromArray(entries: ['Content-Type' => 'application/json; charset=utf-8']);

        /** @When merging with a Headers carrying a default Content-Type */
        $merged = $headers->mergedWith(other: Headers::fromArray(entries: ['Content-Type' => 'application/json']));

        /** @Then the existing header wins */
        self::assertSame('application/json; charset=utf-8', $merged->get('Content-Type'));

        /** @And only one Content-Type entry exists in the merged result */
        self::assertCount(1, $merged->toArray());
    }

    public function testWithWhenSeveralCookiesExistThenReplacesEveryLine(): void
    {
        /** @Given headers with two cookies */
        $headers = Headers::from(
            Cookie::create(name: 'sid', value: 'abc'),
            Cookie::create(name: 'csrf', value: 'def')
        );

        /** @When the header is set */
        $replaced = $headers->with(name: 'set-cookie', value: 'lang=en');

        /** @Then only the given cookie is left */
        self::assertSame(['lang=en'], $replaced->lines(name: 'Set-Cookie'));
    }

    public function testFromWhenMultipleHeaderablesGivenThenMergesEntries(): void
    {
        /** @Given a Content-Type headerable */
        $contentType = ContentType::applicationJson(charset: Charset::UTF_8);

        /** @And a Cookie headerable */
        $cookie = Cookie::create(name: 'session', value: 'abc123');

        /** @When creating Headers from multiple headerables */
        $headers = Headers::from($contentType, $cookie);

        /** @Then both header entries are present */
        self::assertTrue($headers->has('Content-Type'));
        self::assertTrue($headers->has('Set-Cookie'));
    }

    public function testFromWhenNamesDifferOnlyInCaseThenTheLastValueWins(): void
    {
        /** @Given the media type written by the library */
        $contentType = ContentType::applicationJson();

        /** @And the same header under another casing */
        $override = new RawHeader(name: 'content-type', value: 'application/vnd.api+json');

        /** @When headers are built from both */
        $headers = Headers::from($contentType, $override);

        /** @Then they are one header, with the first name and the last value */
        self::assertSame(['Content-Type' => 'application/vnd.api+json'], $headers->toArray());
    }

    public function testApplyToWhenEntriesGivenThenLeavesOriginalUnchanged(): void
    {
        /** @Given a Headers instance with one entry */
        $headers = Headers::fromArray(entries: ['X-Trace' => 'abc']);

        /** @And a PSR-7 request */
        $psrRequest = new Psr17Factory()->createRequest('GET', 'https://api.example.com');

        /** @When applying the headers to the request */
        $headers->applyTo(message: $psrRequest);

        /** @Then the original request is unchanged */
        self::assertSame('', $psrRequest->getHeaderLine('X-Trace'));
    }

    public function testFromArrayWhenAListOfCookiesHasANullThenLeavesItOut(): void
    {
        /** @Given a list of cookies with a null */
        $entries = ['Set-Cookie' => ['sid=abc', null, 'csrf=def']];

        /** @When headers are created with it */
        $headers = Headers::fromArray(entries: $entries);

        /** @Then every cookie is a line, and the null is none */
        self::assertSame(['sid=abc', 'csrf=def'], $headers->lines(name: 'Set-Cookie'));
    }

    public function testFromWhenACookieFollowsANullThenOnlyTheCookieIsKept(): void
    {
        /** @Given a cookie that has no value yet */
        $first = new RawHeader(name: 'Set-Cookie', value: null);

        /** @And the same header with a cookie */
        $second = new RawHeader(name: 'Set-Cookie', value: 'sid=abc');

        /** @When headers are built from both */
        $headers = Headers::from($first, $second);

        /** @Then the cookie is the only line */
        self::assertSame(['sid=abc'], $headers->lines(name: 'Set-Cookie'));
    }

    public function testGetWhenMixedCaseKeyGivenThenLookupIsCaseInsensitive(): void
    {
        /** @Given headers with a mixed-case key */
        $headers = Headers::fromArray(entries: ['Content-Type' => 'application/json']);

        /** @When looking up with different casing */
        /** @Then the lookup succeeds */
        self::assertSame('application/json', $headers->get('content-type'));
        self::assertSame('application/json', $headers->get('CONTENT-TYPE'));
        self::assertSame('application/json', $headers->get('Content-Type'));
    }

    public function testWithWhenUpperCaseNameGivenThenReplacesExistingEntry(): void
    {
        /** @Given headers with a Content-Type entry stored under mixed case */
        $headers = Headers::fromArray(entries: ['Content-Type' => 'application/json']);

        /** @When replacing using an entirely uppercase name */
        $updated = $headers->with(name: 'CONTENT-TYPE', value: 'text/plain');

        /** @Then only one Content-Type entry exists, and it carries the new value */
        self::assertSame('text/plain', $updated->get('Content-Type'));
        self::assertCount(1, $updated->toArray());
    }

    #[DataProvider('replacedValueProvider')]
    public function testFromWhenARefusedValueIsReplacedThenTheLastValueIsUsed(string|array $refused): void
    {
        /** @Given a value that cannot be written */
        $first = new RawHeader(name: 'X-Trace', value: $refused);

        /** @And the same header with a value that can */
        $second = new RawHeader(name: 'X-Trace', value: 'abc');

        /** @When headers are built from both */
        $headers = Headers::from($first, $second);

        /** @Then only the last value counts */
        self::assertSame(['X-Trace' => 'abc'], $headers->toArray());
    }

    public function testMergedWithWhenCasingDiffersThenStillTreatsAsCollision(): void
    {
        /** @Given headers with a lowercase key */
        $headers = Headers::fromArray(entries: ['content-type' => 'application/json; charset=utf-8']);

        /** @When merging with a Headers using mixed casing */
        $merged = $headers->mergedWith(other: Headers::fromArray(entries: ['Content-Type' => 'application/json']));

        /** @Then the existing header wins despite different casing */
        self::assertSame('application/json; charset=utf-8', $merged->get('content-type'));

        /** @And only one Content-Type entry exists in the merged result */
        self::assertCount(1, $merged->toArray());
    }

    public function testMergedWithWhenNamesAreNumericThenKeepsTheExistingOnes(): void
    {
        /** @Given headers whose name is a number */
        $headers = Headers::fromArray(entries: ['123' => 'mine']);

        /** @And others that repeat it and add another number */
        $other = Headers::fromArray(entries: ['123' => 'theirs', '456' => 'new']);

        /** @When they are merged */
        $merged = $headers->mergedWith(other: $other);

        /** @Then the existing one wins, and the other is added */
        self::assertSame('mine', $merged->get(name: '123'));
        self::assertSame('new', $merged->get(name: '456'));
    }

    public function testFromArrayWhenNamesDifferOnlyInCaseThenTheLastValueWins(): void
    {
        /** @Given two entries whose names differ only in case */
        $entries = ['Authorization' => 'Bearer old', 'Accept' => '*/*', 'authorization' => 'Bearer new'];

        /** @When headers are built from them */
        $headers = Headers::fromArray(entries: $entries);

        /** @Then they are one header, at the position of the first */
        self::assertSame(['Authorization' => 'Bearer new', 'Accept' => '*/*'], $headers->toArray());
    }

    public function testFromMessageWhenMultiValueHeaderGivenThenFoldsWithComma(): void
    {
        /** @Given a PSR-7 response with a header that carries multiple values */
        $psrResponse = new Psr17Factory()->createResponse(200)
            ->withHeader('Accept', 'application/json')
            ->withAddedHeader('Accept', 'text/html');

        /** @When building Headers from the message */
        $headers = Headers::fromMessage(message: $psrResponse);

        /** @Then the multi-value header is folded with a comma separator */
        self::assertSame('application/json, text/html', $headers->get('Accept'));
    }

    public function testMergedWithWhenBothHaveCookiesThenKeepsTheExistingLines(): void
    {
        /** @Given headers with a cookie */
        $headers = Headers::from(Cookie::create(name: 'sid', value: 'abc'));

        /** @When headers with another cookie are merged under them */
        $merged = $headers->mergedWith(other: Headers::from(Cookie::create(name: 'csrf', value: 'def')));

        /** @Then only the existing cookie is there */
        self::assertSame(['sid=abc'], $merged->lines(name: 'Set-Cookie'));
    }

    public function testMergedWithWhenOtherHasNewEntriesThenBothAppearInResult(): void
    {
        /** @Given headers with one entry */
        $headers = Headers::fromArray(entries: ['Accept' => 'application/json']);

        /** @When merging with a Headers carrying a default that does not conflict */
        $merged = $headers->mergedWith(other: Headers::fromArray(entries: ['Content-Type' => 'application/json']));

        /** @Then both entries are present */
        self::assertSame('application/json', $merged->get('Accept'));
        self::assertSame('application/json', $merged->get('Content-Type'));
    }

    #[DataProvider('cookieHeaderNameProvider')]
    public function testApplyToWhenAMessageGaveSeveralCookiesThenWritesEachLine(string $name): void
    {
        /** @Given the cookies of an upstream response */
        $cookies = ['sid=abc; Expires=Wed, 21 Oct 2026 07:28:00 GMT; HttpOnly', 'csrf=def; Path=/'];

        /** @And the headers read from that response */
        $headers = Headers::fromMessage(
            message: new Psr17Factory()->createResponse()->withHeader($name, $cookies)
        );

        /** @When they are applied to another response */
        $answer = $headers->applyTo(message: new Psr17Factory()->createResponse());

        /** @Then each cookie keeps a line of its own */
        self::assertSame($cookies, $answer->getHeader('Set-Cookie'));
    }

    public function testApplyToWhenEmptyHeadersGivenThenReturnsMessageUnchanged(): void
    {
        /** @Given an empty Headers instance */
        $headers = Headers::fromArray(entries: []);

        /** @And a PSR-7 request */
        $psrRequest = new Psr17Factory()->createRequest('GET', 'https://api.example.com');

        /** @When applying the empty headers to the request */
        $applied = $headers->applyTo(message: $psrRequest);

        /** @Then the same request instance is returned without modification */
        self::assertSame($psrRequest, $applied);
    }

    public function testFromArrayWhenValueIsInvalidThenTheMessageDoesNotCarryIt(): void
    {
        /** @Given a credential read with the line break at its end */
        $entries = ['Authorization' => "Bearer SECRET\n"];

        /** @Then the exception describes the rule alone */
        $this->expectException(HeaderValueIsInvalid::class);
        $this->expectExceptionMessage(
            'Header value is invalid. Values must not contain control characters other than horizontal tab (0x09).'
        );

        /** @When headers are created with it */
        Headers::fromArray(entries: $entries);
    }

    public function testFromMessageWhenEmptyHeadersGivenThenReturnsEmptyHeaders(): void
    {
        /** @Given a PSR-7 response with no headers */
        $psrResponse = new Psr17Factory()->createResponse(200);

        /** @When building Headers from the message */
        $headers = Headers::fromMessage(message: $psrResponse);

        /** @Then the Headers instance is empty */
        self::assertSame([], $headers->toArray());
    }

    public function testLinesWhenHeaderHasSeveralValuesThenReturnsOneFoldedLine(): void
    {
        /** @Given a message with a header that repeats */
        $message = new Psr17Factory()->createResponse()->withHeader('Vary', ['Accept', 'Origin']);

        /** @When the lines of the header are asked for */
        $lines = Headers::fromMessage(message: $message)->lines(name: 'Vary');

        /** @Then it has a single one, folded with commas */
        self::assertSame(['Accept, Origin'], $lines);
    }

    public function testWithWhenMultipleHeadersExistThenOtherHeadersArePreserved(): void
    {
        /** @Given headers with two entries */
        $headers = Headers::fromArray(entries: ['Content-Type' => 'application/json', 'Accept' => 'application/json']);

        /** @When replacing the Content-Type header */
        $updated = $headers->with(name: 'Content-Type', value: 'text/plain');

        /** @Then the replaced entry is updated, and the other entry is unchanged */
        self::assertSame('text/plain', $updated->get('Content-Type'));
        self::assertSame('application/json', $updated->get('Accept'));
        self::assertCount(2, $updated->toArray());
    }

    public function testAttributeWhenHeaderPresentThenReturnsAttributeWrappingValue(): void
    {
        /** @Given headers carrying a single entry */
        $headers = Headers::fromArray(entries: ['X-Trace-Id' => 'abc-123']);

        /** @When asking for the header as a typed attribute */
        $actual = $headers->attribute(name: 'X-Trace-Id');

        /** @Then the attribute wraps the folded header value */
        self::assertSame('abc-123', $actual?->toString());
    }

    public function testApplyToWhenAHeaderableHasNoCookieLineThenTheMessageAcceptsIt(): void
    {
        /** @Given headers built from a list of cookies that is empty */
        $headers = Headers::from(new RawHeader(name: 'Set-Cookie', value: []));

        /** @When they are applied to a response */
        $answer = $headers->applyTo(message: new Psr17Factory()->createResponse());

        /** @Then the header is there without a value */
        self::assertSame([''], $answer->getHeader('Set-Cookie'));
    }

    public function testAttributeWhenHeaderPresentButEmptyThenReturnsAttributeWrappingEmptyString(): void
    {
        /** @Given headers carrying an entry with an empty value */
        $headers = Headers::fromArray(entries: ['X-Empty' => '']);

        /** @When asking for the header as a typed attribute */
        $actual = $headers->attribute(name: 'X-Empty');

        /** @Then a non-null attribute is returned, distinct from an absent header */
        self::assertNotNull($actual);

        /** @And it wraps the empty string */
        self::assertSame('', $actual->toString());
    }

    public static function cookieListProvider(): array
    {
        return [
            'Nothing but a null'       => [
                'lists'    => [[null]],
                'expected' => ['']
            ],
            'Null after a cookie'      => [
                'lists'    => [['sid=abc', null]],
                'expected' => ['sid=abc']
            ],
            'Null between cookies'     => [
                'lists'    => [['sid=abc', null, 'csrf=def']],
                'expected' => ['sid=abc', 'csrf=def']
            ],
            'Same key in both lists'   => [
                'lists'    => [['a' => 'sid=abc', 'b' => 'csrf=def'], ['a' => 'lang=pt', 'b' => 'theme=dark']],
                'expected' => ['sid=abc', 'csrf=def', 'lang=pt', 'theme=dark']
            ],
            'Empty list before a list' => [
                'lists'    => [[], ['sid=abc']],
                'expected' => ['sid=abc']
            ]
        ];
    }

    public static function replacedValueProvider(): array
    {
        return [
            'Text with a line break'     => ["foo\nbar"],
            'List with a line break'     => [["foo\nbar"]],
            'List that cannot be a text' => [[new stdClass()]]
        ];
    }

    public static function validHeaderNameProvider(): array
    {
        return [
            'Content-Type'  => ['Content-Type'],
            'X-Trace-Id'    => ['X-Trace-Id'],
            'Accept'        => ['Accept'],
            'Authorization' => ['Authorization']
        ];
    }

    public static function cookieHeaderNameProvider(): array
    {
        return [
            'as RFC 6265 writes it' => ['Set-Cookie'],
            'as HTTP/2 writes it'   => ['set-cookie']
        ];
    }

    public static function validHeaderValueProvider(): array
    {
        return [
            'application/json'          => ['application/json'],
            'text/plain with charset'   => ['text/plain; charset=utf-8'],
            'Value with horizontal tab' => ["has\ttab"]
        ];
    }

    public static function invalidHeaderNameProvider(): array
    {
        return [
            'Empty name'          => [''],
            'Name with space'     => ['foo bar'],
            'Name with colon'     => ['foo:bar'],
            'Name with CR'        => ["foo\r"],
            'Name with CRLF'      => ["foo\r\nbar"],
            'Name with tab'       => ["foo\tbar"],
            'Name with null byte' => ["foo\x00bar"],
            'Name ending in LF'   => ["foo\n"],
            'Name ending in CRLF' => ["foo\r\n"]
        ];
    }

    public static function invalidHeaderValueProvider(): array
    {
        return [
            'Value with LF'        => ["foo\nbar"],
            'Value with CR'        => ["foo\rbar"],
            'CRLF injection'       => ["foo\r\nbar: injected"],
            'Value with null byte' => ["foo\x00bar"],
            'Value ending in LF'   => ["foo\n"]
        ];
    }
}
