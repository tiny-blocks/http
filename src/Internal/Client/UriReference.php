<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Internal\Client;

use InvalidArgumentException;
use Psr\Http\Message\UriFactoryInterface;
use Psr\Http\Message\UriInterface;

final readonly class UriReference
{
    private const string PATTERN = '~^(?:(?<scheme>[^:/?#]+):)?(?://(?<authority>[^/?#]*))?'
        . '(?<path>[^?#]*)(?:\?(?<query>[^#]*))?~';

    private function __construct(
        private string $path,
        private ?string $query,
        private ?string $scheme,
        private ?string $authority
    ) {
    }

    public static function from(string $value): UriReference
    {
        preg_match(UriReference::PATTERN, $value, $parts, PREG_UNMATCHED_AS_NULL);

        return new UriReference(
            path: ($parts['path'] ?? ''),
            query: ($parts['query'] ?? null),
            scheme: ($parts['scheme'] ?? null),
            authority: ($parts['authority'] ?? null)
        );
    }

    public function scheme(): string
    {
        return strtolower(($this->scheme ?? ''));
    }

    public function toString(): string
    {
        $template = '%s%s%s%s';
        $queryTemplate = '?%s';
        $schemeTemplate = '%s:';
        $authorityTemplate = '//%s';

        return sprintf(
            $template,
            is_null($this->scheme) ? '' : sprintf($schemeTemplate, $this->scheme),
            is_null($this->authority) ? '' : sprintf($authorityTemplate, $this->authority),
            $this->path,
            is_null($this->query) ? '' : sprintf($queryTemplate, $this->query)
        );
    }

    public function toUriOver(UriFactoryInterface $factory, array $schemes): ?UriInterface
    {
        $isAbsolute = (($this->authority ?? '') !== '');

        if (!$isAbsolute || !in_array($this->scheme(), $schemes, true)) {
            return null;
        }

        try {
            return $factory->createUri($this->toString());
        } catch (InvalidArgumentException) {
            return null;
        }
    }

    public function isSameOriginAs(UriReference $other): bool
    {
        $origin = Origin::of(scheme: $this->scheme, authority: $this->authority);

        return $origin === Origin::of(scheme: $other->scheme, authority: $other->authority);
    }

    public function resolvedAgainst(UriReference $base): UriReference
    {
        if (!is_null($this->scheme) || !is_null($this->authority)) {
            return new UriReference(
                path: ReferencePath::withoutDotSegments(path: $this->path),
                query: $this->query,
                scheme: ($this->scheme ?? $base->scheme),
                authority: $this->authority
            );
        }

        return new UriReference(
            path: ReferencePath::merged(path: $this->path, basePath: $base->path),
            query: ($this->path === '' ? ($this->query ?? $base->query) : $this->query),
            scheme: $base->scheme,
            authority: $base->authority
        );
    }
}
