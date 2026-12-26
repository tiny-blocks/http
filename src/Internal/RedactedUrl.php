<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Internal;

final readonly class RedactedUrl
{
    private const array CONFIDENTIAL_PARTS = [
        '~[?#].*$~sD'                                                          => '',
        '~^([^/\\\\@]*:[/\\\\]+|[/\\\\]{2,})?[^/\\\\]*@~'                      => '$1',
        '~^([^/\\\\@]*:[/\\\\]+|[/\\\\]{2,})[^/\\\\:\[]*:(?!\d*(?:/|$)).*@~sD' => '$1',
        '~^([^/]*//[^/:\[]*):(?!\d*(?:/|$))[^/]*~D'                            => '$1'
    ];

    private function __construct(private string $value)
    {
    }

    public static function from(string $url): RedactedUrl
    {
        $patterns = array_keys(RedactedUrl::CONFIDENTIAL_PARTS);

        return new RedactedUrl(value: (string)preg_replace($patterns, RedactedUrl::CONFIDENTIAL_PARTS, $url));
    }

    public function toString(): string
    {
        return $this->value;
    }
}
