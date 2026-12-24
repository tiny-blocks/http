<?php

declare(strict_types=1);

namespace Test\TinyBlocks\Http\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use TinyBlocks\Http\Exceptions\ForwardedIsInvalid;
use TinyBlocks\Http\ForwardedNode;

final class ForwardedNodeTest extends TestCase
{
    private const string NODE_PATTERN = '/^Forwarded node is invalid\. It must be an IPv4 address, a bracketed IPv6 '
        . 'address, unknown, or an obfuscated identifier, with an optional port\.$/D';

    #[DataProvider('unknownNodes')]
    public function testFromWhenNodeIsUnknownThenTellsSo(string $value): void
    {
        /** @Given a node the proxy did not know */
        /** @When it is read */
        $node = ForwardedNode::from(value: $value);

        /** @Then it is unknown */
        self::assertTrue($node->isUnknown());

        /** @And it is not obfuscated */
        self::assertFalse($node->isObfuscated());
    }

    #[DataProvider('obfuscatedNodes')]
    public function testFromWhenNodeIsObfuscatedThenTellsSo(string $value): void
    {
        /** @Given a node the proxy obfuscated */
        /** @When it is read */
        $node = ForwardedNode::from(value: $value);

        /** @Then it is obfuscated */
        self::assertTrue($node->isObfuscated());

        /** @And it is not unknown */
        self::assertFalse($node->isUnknown());
    }

    #[DataProvider('ports')]
    public function testWithPortWhenPortGivenThenReplacesIt(string $value, string $expected): void
    {
        /** @Given a node */
        $node = ForwardedNode::from(value: $value);

        /** @When the port is replaced */
        $updated = $node->withPort(port: 47011);

        /** @Then the node is written with the port */
        self::assertSame($expected, $updated->toString());

        /** @And the port is exposed */
        self::assertSame(47011, $updated->port());

        /** @And the original node is kept as it was */
        self::assertSame($value, $node->toString());
    }

    #[DataProvider('addresses')]
    public function testOfWhenAddressGivenThenRendersTheNode(string $address, string $expected): void
    {
        /** @Given an IP address */
        /** @When a node is created from it */
        $node = ForwardedNode::of(address: $address);

        /** @Then the node is written as RFC 7239 defines */
        self::assertSame($expected, $node->toString());

        /** @And it exposes the address without brackets */
        self::assertSame($address, $node->address());

        /** @And it has no port */
        self::assertNull($node->port());
    }

    #[DataProvider('nodes')]
    public function testFromWhenValidNodeGivenThenExposesItsParts(?int $port, string $value, ?string $address): void
    {
        /** @Given a node as it is written in the header */
        /** @When it is read */
        $node = ForwardedNode::from(value: $value);

        /** @Then the port is exposed */
        self::assertSame($port, $node->port());

        /** @And the address is exposed */
        self::assertSame($address, $node->address());

        /** @And the node is written as it was read */
        self::assertSame($value, $node->toString());
    }

    #[DataProvider('refusedPorts')]
    public function testWithPortWhenOutOfRangeThenForwardedIsInvalid(int $port): void
    {
        /** @Given a node */
        $node = ForwardedNode::of(address: '2001:db8::17');

        /** @Then an exception describing the refused node is raised */
        $this->expectException(ForwardedIsInvalid::class);
        $this->expectExceptionMessage('Forwarded node is invalid.');

        /** @When a port out of range is set */
        $node->withPort(port: $port);
    }

    #[DataProvider('refusedNodes')]
    public function testFromWhenNodeIsNotAllowedThenForwardedIsInvalid(string $value): void
    {
        /** @Given a value that is not an RFC 7239 node */
        /** @Then an exception that does not carry the value is raised */
        $this->expectException(ForwardedIsInvalid::class);
        $this->expectExceptionMessageMatches(self::NODE_PATTERN);

        /** @When it is read */
        ForwardedNode::from(value: $value);
    }

    #[DataProvider('refusedAddresses')]
    public function testOfWhenAddressIsNotAnIpAddressThenForwardedIsInvalid(string $address): void
    {
        /** @Given a value that is not an IP address */
        /** @Then an exception describing the refused node is raised */
        $this->expectException(ForwardedIsInvalid::class);
        $this->expectExceptionMessage('Forwarded node is invalid.');

        /** @When a node is created from it */
        ForwardedNode::of(address: $address);
    }

    public function testFromWhenNodeIsAnAddressThenIsNeitherUnknownNorObfuscated(): void
    {
        /** @Given a node carrying an address and an obfuscated port */
        /** @When it is read */
        $node = ForwardedNode::from(value: '192.0.2.43:_https');

        /** @Then it is not unknown */
        self::assertFalse($node->isUnknown());

        /** @And it is not obfuscated */
        self::assertFalse($node->isObfuscated());
    }

    public static function nodes(): array
    {
        return [
            'IPv4'                       => [null, '192.0.2.43', '192.0.2.43'],
            'unknown'                    => [null, 'unknown', null],
            'obfuscated'                 => [null, '_hidden', null],
            'IPv4 and port'              => [47011, '192.0.2.43:47011', '192.0.2.43'],
            'bracketed IPv6'             => [null, '[2001:db8::17]', '2001:db8::17'],
            'IPv4-mapped IPv6'           => [null, '[::ffff:192.0.2.43]', '::ffff:192.0.2.43'],
            'capitalized IPv6'           => [80, '[2001:DB8::17]:80', '2001:DB8::17'],
            'the lowest port'            => [1, '192.0.2.43:1', '192.0.2.43'],
            'the highest port'           => [65535, '[2001:db8::17]:65535', '2001:db8::17'],
            'unknown and port'           => [47011, 'unknown:47011', null],
            'every obfuscated character' => [null, '_Gaz.onk-1_', null],
            'obfuscated port'            => [null, '192.0.2.43:_https.1-a', '192.0.2.43'],
            'obfuscated port of digits'  => [null, '192.0.2.43:_443', '192.0.2.43']
        ];
    }

    public static function ports(): array
    {
        return [
            'an IPv4'          => ['192.0.2.43', '192.0.2.43:47011'],
            'an IPv6'          => ['[2001:db8::17]', '[2001:db8::17]:47011'],
            'an unknown'       => ['unknown', 'unknown:47011'],
            'another port'     => ['192.0.2.43:80', '192.0.2.43:47011'],
            'an obfuscated'    => ['_hidden', '_hidden:47011'],
            'a port of a name' => ['192.0.2.43:_https', '192.0.2.43:47011']
        ];
    }

    public static function addresses(): array
    {
        return [
            'IPv4' => ['192.0.2.43', '192.0.2.43'],
            'IPv6' => ['2001:db8::17', '[2001:db8::17]']
        ];
    }

    public static function refusedNodes(): array
    {
        return [
            'empty'                      => [''],
            'a bare IPv6'                => ['2001:db8::17'],
            'an IPv4 in brackets'        => ['[192.0.2.43]'],
            'an invalid IPv4'            => ['192.0.2.256'],
            'an invalid IPv6'            => ['[2001:db8::17::1]'],
            'an IPv6 with a zone'        => ['[fe80::1%eth0]'],
            'an unclosed bracket'        => ['[2001:db8::17'],
            'a host name'                => ['proxy.example.com'],
            'text before the node'       => ['x192.0.2.43'],
            'text after the node'        => ['192.0.2.43 x'],
            'a line feed after it'       => ["192.0.2.43\n"],
            'port zero'                  => ['192.0.2.43:0'],
            'a port above the range'     => ['192.0.2.43:65536'],
            'a port of six digits'       => ['192.0.2.43:000080'],
            'an empty port'              => ['192.0.2.43:'],
            'a port that is a word'      => ['192.0.2.43:http'],
            'a lone underscore'          => ['_'],
            'a lone underscore as port'  => ['192.0.2.43:_'],
            'an obfuscated with a slash' => ['_hidden/1']
        ];
    }

    public static function refusedPorts(): array
    {
        return [
            'zero'            => [0],
            'negative'        => [-1],
            'above the range' => [65536]
        ];
    }

    public static function unknownNodes(): array
    {
        return [
            'lowercase'   => ['unknown'],
            'with a port' => ['unknown:47011'],
            'capitalized' => ['Unknown']
        ];
    }

    public static function obfuscatedNodes(): array
    {
        return [
            'an identifier'           => ['_hidden'],
            'named unknown'           => ['_unknown'],
            'with an obfuscated port' => ['_hidden:_port']
        ];
    }

    public static function refusedAddresses(): array
    {
        return [
            'empty'                  => [''],
            'unknown'                => ['unknown'],
            'an obfuscated name'     => ['_hidden'],
            'a bracketed IPv6'       => ['[2001:db8::17]'],
            'an address with a port' => ['192.0.2.43:80']
        ];
    }
}
