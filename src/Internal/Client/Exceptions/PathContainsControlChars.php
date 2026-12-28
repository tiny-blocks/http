<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Internal\Client\Exceptions;

use InvalidArgumentException;
use SensitiveParameter;
use TinyBlocks\Http\Internal\RedactedUrl;

final class PathContainsControlChars extends InvalidArgumentException
{
    private const string REASON_TEMPLATE = 'Path "%s" must not contain control characters.';

    private function __construct(#[SensitiveParameter] string $path)
    {
        $template = PathContainsControlChars::REASON_TEMPLATE;

        parent::__construct(message: sprintf($template, RedactedUrl::from(url: $path)->toString()));
    }

    public static function create(#[SensitiveParameter] string $path): PathContainsControlChars
    {
        return new PathContainsControlChars(path: $path);
    }
}
