<?php

declare(strict_types=1);

namespace TinyBlocks\Http;

use SensitiveParameter;
use TinyBlocks\Http\Exceptions\LinkUriIsInvalid;
use TinyBlocks\Http\Internal\LinkValue;

/**
 * RFC 8288 Link header carrying one or more web links, each pairing a target URI with a relation type.
 *
 * @see https://www.rfc-editor.org/rfc/rfc8288
 */
final readonly class Link implements Headerable
{
    private function __construct(private string $value)
    {
    }

    /**
     * Creates a Link from a target URI and its relation type.
     *
     * @param string $uri The link target URI.
     * @param LinkRelation $relation The relation type folded into the link value.
     * @return Link A Link carrying the single web link.
     * @throws LinkUriIsInvalid If the URI is blank or carries a CR, LF, or angle bracket.
     */
    public static function to(#[SensitiveParameter] string $uri, LinkRelation $relation): Link
    {
        return new Link(value: LinkValue::from(uri: $uri, relation: $relation)->toString());
    }

    /**
     * Appends another web link and returns a new Link with every existing link plus the appended one.
     *
     * @param string $uri The link target URI.
     * @param LinkRelation $relation The relation type folded into the link value.
     * @return Link A new Link carrying every existing web link followed by the appended one.
     * @throws LinkUriIsInvalid If the URI is blank or carries a CR, LF, or angle bracket.
     */
    public function and(#[SensitiveParameter] string $uri, LinkRelation $relation): Link
    {
        $template = '%s, %s';
        $added = LinkValue::from(uri: $uri, relation: $relation);

        return new Link(value: sprintf($template, $this->value, $added->toString()));
    }

    public function toArray(): array
    {
        return ['Link' => [$this->value]];
    }
}
