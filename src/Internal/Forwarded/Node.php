<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Internal\Forwarded;

use SensitiveParameter;
use TinyBlocks\Http\Exceptions\ForwardedIsInvalid;

final readonly class Node
{
    private const string PATTERN = '/^(?<name>(?|(?<address>[\d.]+)|\[(?<address>[\da-f.]*:[\da-f:.]*)\])'
        . '|unknown|_[\w.\-]+)(?<port>(?::(?:\d{1,5}|_[\w.\-]+))?)$/iD';
    private const string UNKNOWN = 'unknown';
    private const string OBFUSCATED_PREFIX = '_';

    private function __construct(private string $name, private NodePort $port)
    {
    }

    public static function of(#[SensitiveParameter] string $address): Node
    {
        if (filter_var($address, FILTER_VALIDATE_IP) === false) {
            throw ForwardedIsInvalid::node();
        }

        $template = str_contains($address, ':') ? '[%s]' : '%s';

        return Node::from(value: sprintf($template, $address));
    }

    public static function from(#[SensitiveParameter] string $value): Node
    {
        if (preg_match(Node::PATTERN, $value, $parts) !== 1) {
            throw ForwardedIsInvalid::node();
        }

        if ($parts['address'] !== '' && filter_var($parts['address'], FILTER_VALIDATE_IP) === false) {
            throw ForwardedIsInvalid::node();
        }

        return new Node(name: $parts['name'], port: NodePort::from(suffix: $parts['port']));
    }

    public function port(): ?int
    {
        return $this->port->toInteger();
    }

    public function address(): ?string
    {
        return filter_var(trim($this->name, '[]'), FILTER_VALIDATE_IP, FILTER_NULL_ON_FAILURE);
    }

    public function toString(): string
    {
        $template = '%s%s';

        return sprintf($template, $this->name, $this->port->toString());
    }

    public function withPort(int $port): Node
    {
        $template = '%s:%d';

        return Node::from(value: sprintf($template, $this->name, $port));
    }

    public function isUnknown(): bool
    {
        return strtolower($this->name) === Node::UNKNOWN;
    }

    public function isObfuscated(): bool
    {
        return str_starts_with($this->name, Node::OBFUSCATED_PREFIX);
    }
}
