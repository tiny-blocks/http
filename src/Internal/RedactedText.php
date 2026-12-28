<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Internal;

final readonly class RedactedText
{
    private const string URL_PATTERN = '~[/\\\\]{2}\S++~';
    private const string QUERY_PATTERN = '~\?[^\s=?]*+=\S*+~';

    private function __construct(private string $value)
    {
    }

    public static function from(string $text): RedactedText
    {
        $value = preg_replace(RedactedText::QUERY_PATTERN, '', (string)preg_replace_callback(
            RedactedText::URL_PATTERN,
            static fn(array $url): string => RedactedUrl::from(url: $url[0])->toString(),
            $text
        ));

        return new RedactedText(value: ControlCharacters::in(text: (string)$value)->escaped());
    }

    public function toString(): string
    {
        return $this->value;
    }
}
