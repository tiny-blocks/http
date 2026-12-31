<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Internal;

use SensitiveParameter;
use TinyBlocks\Http\Exceptions\LinkUriIsInvalid;
use TinyBlocks\Http\LinkRelation;

final readonly class LinkValue
{
    private const string FORBIDDEN_PATTERN = '/[\r\n<>]/';

    private function __construct(private string $value)
    {
    }

    public static function from(#[SensitiveParameter] string $uri, LinkRelation $relation): LinkValue
    {
        if (trim($uri) === '' || preg_match(LinkValue::FORBIDDEN_PATTERN, $uri) === 1) {
            throw LinkUriIsInvalid::for(uri: $uri);
        }

        $template = '<%s>; rel="%s"';

        return new LinkValue(value: sprintf($template, $uri, $relation->value));
    }

    public function toString(): string
    {
        return $this->value;
    }
}
