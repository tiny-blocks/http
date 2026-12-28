<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Internal\Client\Exceptions;

use InvalidArgumentException;
use SensitiveParameter;
use TinyBlocks\Http\Internal\RedactedUrl;

final class PathLeavesBaseUrl extends InvalidArgumentException
{
    private const string REASON_TEMPLATE = 'Path "%s" must not go above the base URL.';

    private function __construct(#[SensitiveParameter] string $path)
    {
        $template = PathLeavesBaseUrl::REASON_TEMPLATE;

        parent::__construct(message: sprintf($template, RedactedUrl::from(url: $path)->toString()));
    }

    public static function create(#[SensitiveParameter] string $path): PathLeavesBaseUrl
    {
        return new PathLeavesBaseUrl(path: $path);
    }
}
