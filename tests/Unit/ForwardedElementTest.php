<?php

declare(strict_types=1);

namespace Test\TinyBlocks\Http\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use TinyBlocks\Http\Exceptions\ForwardedIsInvalid;
use TinyBlocks\Http\ForwardedElement;
use TinyBlocks\Http\ForwardedNode;

final class ForwardedElementTest extends TestCase
{
    #[DataProvider('hosts')]
    public function testWithHostWhenHostGivenThenExposesIt(string $host): void
    {
        /** @Given an element of an unknown node */
        $element = ForwardedElement::of(for: ForwardedNode::from(value: 'unknown'));

        /** @When the host is set */
        $updated = $element->withHost(host: $host);

        /** @Then the host is exposed as it was given */
        self::assertSame($host, $updated->host());
    }

    public function testFromWhenEveryParameterGivenThenExposesEachOne(): void
    {
        /** @Given an element with every parameter, in mixed case and quoted or not */
        $value = 'For="[2001:db8::17]:4711";BY=_proxy;hOsT="api.example.com:8443";Proto=HTTPS';

        /** @When it is read */
        $element = ForwardedElement::from(value: $value);

        /** @Then the node that made the request is exposed */
        self::assertSame('[2001:db8::17]:4711', $element->for()?->toString());

        /** @And the node of the proxy is exposed */
        self::assertSame('_proxy', $element->by()?->toString());

        /** @And the host is exposed */
        self::assertSame('api.example.com:8443', $element->host());

        /** @And the protocol is exposed in lowercase */
        self::assertSame('https', $element->proto());
    }

    public function testOfWhenOnlyTheNodeGivenThenOtherPartsAreAbsent(): void
    {
        /** @Given a node */
        $node = ForwardedNode::of(address: '192.0.2.43');

        /** @When an element is created from it */
        $element = ForwardedElement::of(for: $node);

        /** @Then it carries the node */
        self::assertEquals($node, $element->for());

        /** @And nothing else */
        self::assertSame([null, null, null], [$element->by(), $element->host(), $element->proto()]);
    }

    #[DataProvider('renderedElements')]
    public function testToStringWhenElementReadThenKeepsEveryParameter(string $value, string $expected): void
    {
        /** @Given an element as it is written in the header */
        /** @When it is read and written back */
        $rendered = ForwardedElement::from(value: $value)->toString();

        /** @Then every parameter is kept, in the same order */
        self::assertSame($expected, $rendered);

        /** @And reading it again gives the same element */
        self::assertSame($expected, ForwardedElement::from(value: $rendered)->toString());
    }

    #[DataProvider('malformedElements')]
    public function testFromWhenElementIsMalformedThenForwardedIsInvalid(string $value, string $message): void
    {
        /** @Given a malformed element */
        /** @Then an exception describing the violation is raised */
        $this->expectException(ForwardedIsInvalid::class);
        $this->expectExceptionMessage($message);

        /** @When it is read */
        ForwardedElement::from(value: $value);
    }

    #[DataProvider('refusedHosts')]
    public function testWithHostWhenHostIsNotAllowedThenForwardedIsInvalid(string $host): void
    {
        /** @Given an element */
        $element = ForwardedElement::of(for: ForwardedNode::from(value: 'unknown'));

        /** @Then an exception describing the refused host is raised */
        $this->expectException(ForwardedIsInvalid::class);
        $this->expectExceptionMessage('Forwarded host is invalid. It must be a host with an optional port.');

        /** @When a value that is not a host is set */
        $element->withHost(host: $host);
    }

    public function testToStringWhenEveryPartReplacedThenRendersTheLastOnes(): void
    {
        /** @Given an element carrying every part */
        $element = ForwardedElement::from(value: 'proto=http;host=old.example.com;by=_old;for=unknown');

        /** @When every part but the node that made the request is replaced */
        $updated = $element
            ->withBy(node: ForwardedNode::of(address: '2001:db8::17')->withPort(port: 443))
            ->withHost(host: 'api.example.com')
            ->withProto(proto: 'HTTPS');

        /** @Then each parameter is written once, with its value quoted */
        self::assertSame(
            'for="unknown";by="[2001:db8::17]:443";host="api.example.com";proto="https"',
            $updated->toString()
        );
    }

    #[DataProvider('refusedProtos')]
    public function testWithProtoWhenProtoIsNotAllowedThenForwardedIsInvalid(string $proto): void
    {
        /** @Given an element */
        $element = ForwardedElement::of(for: ForwardedNode::from(value: 'unknown'));

        /** @Then an exception describing the refused protocol is raised */
        $this->expectException(ForwardedIsInvalid::class);
        $this->expectExceptionMessage('Forwarded proto is invalid. It must be a URI scheme name.');

        /** @When a value that is not a scheme name is set */
        $element->withProto(proto: $proto);
    }

    public static function hosts(): array
    {
        return [
            'a name'               => ['api.example.com'],
            'a name and port'      => ['api.example.com:8443'],
            'an IPv4'              => ['192.0.2.43'],
            'an IPv6'              => ['[2001:DB8::17]'],
            'an IPv6 and port'     => ['[2001:db8::17]:8443'],
            'an escaped name'      => ['caf%C3%a9.example.com'],
            'every allowed symbol' => ["a_b-c.~!$&'()*+,;=d"]
        ];
    }

    public static function refusedHosts(): array
    {
        return [
            'empty'                 => [''],
            'a path'                => ['api.example.com/v1'],
            'user information'      => ['api.example.com@example.org'],
            'a space'               => ['api example.com'],
            'a leading space'       => [' api.example.com'],
            'a line feed after it'  => ["api.example.com\n"],
            'a port that is a word' => ['api.example.com:https'],
            'a port of six digits'  => ['api.example.com:123456'],
            'a broken escape'       => ['api%2.example.com'],
            'an unclosed bracket'   => ['[2001:db8::17']
        ];
    }

    public static function refusedProtos(): array
    {
        return [
            'empty'                => [''],
            'a leading digit'      => ['1http'],
            'a separator'          => ['https://'],
            'a line feed after it' => ["https\n"]
        ];
    }

    public static function renderedElements(): array
    {
        return [
            'an escaped quote'         => ['a="b\"c"', 'a="b\"c"'],
            'an escaped backslash'     => ['a="b\\\\c"', 'a="b\\\\c"'],
            'a needless escape'        => ['a="b\0\nc"', 'a="b0nc"'],
            'separators in quotes'     => ['a="b;c=d,e"', 'a="b;c=d,e"'],
            'a tab and a space'        => ["a=\"b\t c\"", "a=\"b\t c\""],
            'bytes above ASCII'        => ["a=\"\xC3\xA9\"", "a=\"\xC3\xA9\""],
            'an empty value'           => ['a=""', 'a=""'],
            'an unknown parameter'     => ['for=unknown;Secret=x;by=_a', 'for="unknown";secret="x";by="_a"'],
            'names that are numbers'   => ['7=a;3=b', '7="a";3="b"'],
            'every token character'    => ["!#$%&'*+-.^_`|~0aZ=1", "!#$%&'*+-.^_`|~0az=\"1\""],
            'empty pairs between them' => [';for=unknown;;proto=http;', 'for="unknown";proto="http"']
        ];
    }

    public static function malformedElements(): array
    {
        $syntax = 'Forwarded header is malformed. It must follow the RFC 7239 syntax.';
        $repeated = 'Forwarded element is invalid. A parameter must not occur more than once.';

        return [
            'empty'                        => ['', $syntax],
            'only a separator'             => [';', $syntax],
            'a name without a value'       => ['for', $syntax],
            'a value without a name'       => ['=unknown', $syntax],
            'an empty unquoted value'      => ['for=', $syntax],
            'a space around the equals'    => ['for= unknown', $syntax],
            'a space after the semicolon'  => ['for=unknown; proto=http', $syntax],
            'an unquoted port'             => ['for=192.0.2.43:80', $syntax],
            'an unclosed quote'            => ['for="unknown', $syntax],
            'an escape closing the quote'  => ['for="unknown\"', $syntax],
            'text after the closing quote' => ['for="unknown"x', $syntax],
            'a comma'                      => ['for=unknown,for=unknown', $syntax],
            'a line feed in quotes'        => ["a=\"b\nc\"", $syntax],
            'an escaped line feed'         => ["a=\"b\\\nc\"", $syntax],
            'a line feed after it'         => ["for=unknown\n", $syntax],
            'a repeated parameter'         => ['for=unknown;for=_hidden', $repeated],
            'one repeated in another case' => ['for=unknown;proto=http;FOR=unknown', $repeated],
            'an invalid node'              => ['for=proxy', 'Forwarded node is invalid.'],
            'an invalid proxy node'        => ['by=proxy', 'Forwarded node is invalid.'],
            'an invalid host'              => ['host="a/b"', 'Forwarded host is invalid.'],
            'an invalid proto'             => ['proto=1http', 'Forwarded proto is invalid.']
        ];
    }
}
