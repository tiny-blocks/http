<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Internal\Client;

use SensitiveParameter;
use TinyBlocks\Http\Internal\Client\Exceptions\PathParameterIsInvalid;

final readonly class PathTemplate
{
    private const string AFTER_THE_PATH = '?#';
    private const string PLACEHOLDER_PATTERN = '/\{([^{}]*)\}/';

    private function __construct(private string $url)
    {
    }

    public static function from(#[SensitiveParameter] string $url): PathTemplate
    {
        return new PathTemplate(url: $url);
    }

    public function expandedWith(#[SensitiveParameter] array $parameters): string
    {
        $pathLength = strcspn($this->url, PathTemplate::AFTER_THE_PATH);
        $path = substr($this->url, 0, $pathLength);
        preg_match_all(PathTemplate::PLACEHOLDER_PATTERN, $path, $placeholders);
        $names = array_keys($parameters);

        $unmatchedNames = [...array_diff($placeholders[1], $names), ...array_diff($names, $placeholders[1])];

        if ($unmatchedNames !== []) {
            throw PathParameterIsInvalid::unmatched(path: $path, names: implode(', ', $unmatchedNames));
        }

        $template = '{%s}';
        $replacements = [];

        foreach ($parameters as $name => $value) {
            $parameter = PathParameter::from(name: (string)$name, value: $value);
            $replacements[sprintf($template, $name)] = $parameter->encodedFor(path: $path);
        }

        return substr_replace($this->url, strtr($path, $replacements), 0, $pathLength);
    }
}
