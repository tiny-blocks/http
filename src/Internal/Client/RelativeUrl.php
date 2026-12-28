<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Internal\Client;

use SensitiveParameter;
use TinyBlocks\Http\Internal\Client\Exceptions\PathContainsControlChars;
use TinyBlocks\Http\Internal\Client\Exceptions\PathContainsScheme;
use TinyBlocks\Http\Internal\Client\Exceptions\PathLeavesBaseUrl;
use TinyBlocks\Http\Internal\ControlCharacters;

final readonly class RelativeUrl
{
    private const string ENCODED_DOT = '%2e';
    private const string AFTER_THE_PATH = '?#';
    private const string SCHEME_OR_PROTOCOL_RELATIVE_PATTERN = '#^(?://|\\\\\\\\|[a-z][a-z0-9+.-]*:)#i';

    private function __construct(private string $value, private string $template)
    {
    }

    public static function from(
        #[SensitiveParameter] string $template,
        #[SensitiveParameter] ?array $pathParameters
    ): RelativeUrl {
        $value = is_null($pathParameters)
            ? $template
            : PathTemplate::from(url: $template)->expandedWith(parameters: $pathParameters);

        if (preg_match(RelativeUrl::SCHEME_OR_PROTOCOL_RELATIVE_PATTERN, $value) === 1) {
            throw PathContainsScheme::create(path: $template);
        }

        if (ControlCharacters::in(text: $value)->arePresent()) {
            throw PathContainsControlChars::create(path: $template);
        }

        return new RelativeUrl(value: $value, template: $template);
    }

    public function under(#[SensitiveParameter] string $baseUrl): string
    {
        $depth = 0;
        $path = substr($this->value, 0, strcspn($this->value, RelativeUrl::AFTER_THE_PATH));

        foreach (explode('/', str_ireplace(RelativeUrl::ENCODED_DOT, '.', $path)) as $segment) {
            $depth += match ($segment) {
                '..'    => -1,
                '', '.' => 0,
                default => 1
            };

            if ($depth < 0) {
                throw PathLeavesBaseUrl::create(path: $this->template);
            }
        }

        $template = '%s/%s';

        return sprintf($template, rtrim($baseUrl, '/'), ltrim($this->value, '/'));
    }

    public function toString(): string
    {
        return $this->value;
    }
}
