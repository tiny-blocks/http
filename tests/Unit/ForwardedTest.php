<?php

declare(strict_types=1);

namespace Test\TinyBlocks\Http\Unit;

use Nyholm\Psr7\Factory\Psr17Factory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use TinyBlocks\Http\Exceptions\ForwardedIsInvalid;
use TinyBlocks\Http\Forwarded;
use TinyBlocks\Http\ForwardedElement;
use TinyBlocks\Http\ForwardedNode;
use TinyBlocks\Http\Headers;

final class ForwardedTest extends TestCase
{
    private const string SYNTAX_PATTERN = '/^Forwarded header is malformed\. It must follow the RFC 7239 syntax\.$/D';

    #[DataProvider('lists')]
    public function testFromWhenListGivenThenReadsItsElements(string $value, array $expected): void
    {
        /** @Given a header value */
        /** @When it is read */
        $forwarded = Forwarded::from(value: $value);

        /** @Then the elements keep their order */
        self::assertSame(
            $expected,
            $forwarded->elements()
                ->map(transformations: static fn(ForwardedElement $element): string => $element->toString())
                ->toArray()
        );
    }

    public function testToArrayWhenNoElementsThenCarriesNoHeader(): void
    {
        /** @Given a header without elements */
        $forwarded = Forwarded::from(value: '');

        /** @When it is written */
        $headers = $forwarded->toArray();

        /** @Then no header is written */
        self::assertSame([], $headers);
    }

    #[DataProvider('oversizedLists')]
    public function testFromWhenListIsTooLargeThenForwardedIsInvalid(string $value): void
    {
        /** @Given a header value above one of the limits */
        /** @Then an exception naming the limits is raised */
        $this->expectException(ForwardedIsInvalid::class);
        $this->expectExceptionMessage(
            'Forwarded header is too large. It must have at most 8192 bytes and 64 elements.'
        );

        /** @When it is read */
        Forwarded::from(value: $value);
    }

    #[DataProvider('malformedLists')]
    public function testFromWhenListIsMalformedThenForwardedIsInvalid(string $value): void
    {
        /** @Given a malformed header value */
        /** @Then an exception that does not carry the value is raised */
        $this->expectException(ForwardedIsInvalid::class);
        $this->expectExceptionMessageMatches(self::SYNTAX_PATTERN);

        /** @When it is read */
        Forwarded::from(value: $value);
    }

    #[DataProvider('hops')]
    public function testHopFromEndWhenPositionGivenThenCountsFromTheEnd(?string $expected, int $position): void
    {
        /** @Given a header whose first element was forged by the client, followed by two proxies */
        $forwarded = Forwarded::from(value: 'for=203.0.113.9, for=192.0.2.43, for=198.51.100.17');

        /** @When a hop is named by its position */
        $element = $forwarded->hopFromEnd(position: $position);

        /** @Then it is the one at that position counted from the end */
        self::assertSame($expected, $element?->for()?->address());
    }

    #[DataProvider('largestLists')]
    public function testFromWhenListReachesTheLimitsThenReadsEveryElement(string $value, int $expected): void
    {
        /** @Given a header value at one of the limits */
        /** @When it is read */
        $forwarded = Forwarded::from(value: $value);

        /** @Then every element is carried */
        self::assertSame($expected, $forwarded->elements()->count());
    }

    public function testFromMessageWhenHeaderIsAbsentThenCarriesNoElements(): void
    {
        /** @Given a message without the header */
        $message = new Psr17Factory()->createRequest('GET', '/');

        /** @When the header is read from it */
        $forwarded = Forwarded::fromMessage(message: $message);

        /** @Then there are no elements */
        self::assertTrue($forwarded->elements()->isEmpty());
    }

    public function testFromMessageWhenALineIsMalformedThenForwardedIsInvalid(): void
    {
        /** @Given a message whose first line leaves a quote open that the second line would close */
        $message = new Psr17Factory()
            ->createRequest('GET', '/')
            ->withHeader('Forwarded', 'a="b')
            ->withAddedHeader('Forwarded', 'c";for=192.0.2.43');

        /** @Then the lines are not joined, and an exception is raised */
        $this->expectException(ForwardedIsInvalid::class);
        $this->expectExceptionMessage('Forwarded header is malformed.');

        /** @When the header is read from it */
        Forwarded::fromMessage(message: $message);
    }

    public function testToArrayWhenElementAppendedThenRendersItAfterTheOthers(): void
    {
        /** @Given a header received with one element */
        $received = Forwarded::from(value: 'for=192.0.2.43;proto=https');

        /** @And the element of this proxy */
        $element = ForwardedElement::of(for: ForwardedNode::of(address: '2001:db8::17')->withPort(port: 4711));

        /** @When the element is appended */
        $forwarded = $received->and(element: $element);

        /** @Then the header is written with it at the end */
        self::assertSame(
            ['Forwarded' => ['for="192.0.2.43";proto="https", for="[2001:db8::17]:4711"']],
            $forwarded->toArray()
        );
    }

    public function testFromMessageWhenSeveralLinesGivenThenReadsThemAsOneList(): void
    {
        /** @Given a message with the header on two lines */
        $message = new Psr17Factory()
            ->createRequest('GET', '/')
            ->withHeader('Forwarded', 'for=203.0.113.9, for=192.0.2.43')
            ->withAddedHeader('Forwarded', 'for=198.51.100.17');

        /** @When the header is read from it */
        $forwarded = Forwarded::fromMessage(message: $message);

        /** @Then the elements of both lines are carried in order */
        self::assertSame(
            ['Forwarded' => ['for="203.0.113.9", for="192.0.2.43", for="198.51.100.17"']],
            $forwarded->toArray()
        );
    }

    public function testOfWhenComposedWithHeadersThenRendersTheForwardedHeader(): void
    {
        /** @Given a header carrying one element */
        $forwarded = Forwarded::of(element: ForwardedElement::of(for: ForwardedNode::of(address: '192.0.2.43')));

        /** @When it is composed into the headers of a request */
        $headers = Headers::from($forwarded);

        /** @Then the header is written */
        self::assertSame('for="192.0.2.43"', $headers->get(name: 'Forwarded'));
    }

    public function testFromMessageWhenTheLinesTogetherAreTooLargeThenForwardedIsInvalid(): void
    {
        /** @Given a message with two lines, each one within the limits */
        $message = new Psr17Factory()
            ->createRequest('GET', '/')
            ->withHeader('Forwarded', implode(',', array_fill(0, 40, 'for=_a')))
            ->withAddedHeader('Forwarded', implode(',', array_fill(0, 40, 'for=_b')));

        /** @Then an exception naming the limits is raised */
        $this->expectException(ForwardedIsInvalid::class);
        $this->expectExceptionMessage('Forwarded header is too large.');

        /** @When the header is read from it */
        Forwarded::fromMessage(message: $message);
    }

    public static function hops(): array
    {
        return [
            'the closest proxy'         => ['198.51.100.17', 1],
            'the outermost proxy'       => ['192.0.2.43', 2],
            'what the client forged'    => ['203.0.113.9', 3],
            'past the first element'    => [null, 4],
            'no position'               => [null, 0],
            'a position from the start' => [null, -1]
        ];
    }

    public static function lists(): array
    {
        return [
            'empty'                      => ['', []],
            'only empty entries'         => [' , ,', []],
            'one element'                => ['for=unknown', ['for="unknown"']],
            'whitespace around elements' => [" for=unknown\t,\t by=_a ", ['for="unknown"', 'by="_a"']],
            'no whitespace'              => ['for=unknown,by=_a', ['for="unknown"', 'by="_a"']],
            'empty entries between them' => [',for=unknown,, by=_a,', ['for="unknown"', 'by="_a"']],
            'a comma in quotes'          => ['a="b,c",by=_a', ['a="b,c"', 'by="_a"']],
            'an escaped quote in quotes' => ['a="b\",c",by=_a', ['a="b\",c"', 'by="_a"']]
        ];
    }

    public static function largestLists(): array
    {
        $template = 'a="%s"';

        return [
            '8192 bytes'                         => [sprintf($template, str_repeat('b', 8188)), 1],
            '64 elements'                        => [implode(',', array_fill(0, 64, 'for=_a')), 64],
            '64 elements with empty ones around' => [implode(',, ,', array_fill(0, 64, 'for=_a')), 64]
        ];
    }

    public static function malformedLists(): array
    {
        return [
            'a quote left open'        => ['for=192.0.2.43, a="b, for=198.51.100.17'],
            'a quote closed too early' => ['a="b\\\\", c", for=198.51.100.17'],
            'an entry that is a zero'  => ['for=192.0.2.43, 0'],
            'a line feed'              => ["for=192.0.2.43\n"],
            'a line feed in quotes'    => ["a=\"b\\\nc\""],
            'a stray semicolon'        => ['for=192.0.2.43, ;']
        ];
    }

    public static function oversizedLists(): array
    {
        $template = 'a="%s"';

        return [
            '8193 bytes'  => [sprintf($template, str_repeat('b', 8189))],
            '65 elements' => [implode(',', array_fill(0, 65, 'for=_a'))]
        ];
    }
}
