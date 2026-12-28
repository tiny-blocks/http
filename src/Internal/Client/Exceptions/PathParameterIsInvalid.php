<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Internal\Client\Exceptions;

use InvalidArgumentException;
use SensitiveParameter;
use TinyBlocks\Http\Internal\ControlCharacters;
use TinyBlocks\Http\Internal\RedactedUrl;

final class PathParameterIsInvalid extends InvalidArgumentException
{
    private const string REFUSED_TEMPLATE = 'Path "%s" needs a text other than "." and ".." for its parameter "%s".';
    private const string UNMATCHED_TEMPLATE = 'Path "%s" and its parameters do not have the same names: %s.';

    private function __construct(#[SensitiveParameter] string $path, string $names, string $template)
    {
        parent::__construct(message: sprintf(
            $template,
            RedactedUrl::from(url: $path)->toString(),
            ControlCharacters::in(text: $names)->escaped()
        ));
    }

    public static function refused(string $name, #[SensitiveParameter] string $path): PathParameterIsInvalid
    {
        return new PathParameterIsInvalid(
            path: $path,
            names: $name,
            template: PathParameterIsInvalid::REFUSED_TEMPLATE
        );
    }

    public static function unmatched(#[SensitiveParameter] string $path, string $names): PathParameterIsInvalid
    {
        return new PathParameterIsInvalid(
            path: $path,
            names: $names,
            template: PathParameterIsInvalid::UNMATCHED_TEMPLATE
        );
    }
}
