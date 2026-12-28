<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Internal;

final readonly class ControlCharacters
{
    private const string BYTES_PATTERN = '/[\x00-\x1F\x7F]/';
    private const string CODE_POINTS_PATTERN = '/[\x00-\x1F\x7F-\x{9F}\x{61C}\x{200E}\x{200F}\x{2028}-\x{202E}'
        . '\x{2066}-\x{2069}]/u';

    private function __construct(private string $text)
    {
    }

    public static function in(string $text): ControlCharacters
    {
        return new ControlCharacters(text: $text);
    }

    public function escaped(): string
    {
        $escape = static function (array $match): string {
            $byteTemplate = '\x%02X';
            $codePointTemplate = '\u{%s}';
            $character = $match[0];

            return strlen($character) === 1
                ? sprintf($byteTemplate, ord($character))
                : sprintf($codePointTemplate, strtoupper(substr(json_encode($character), 3, 4)));
        };

        return (preg_replace_callback(ControlCharacters::CODE_POINTS_PATTERN, $escape, $this->text)
            ?? preg_replace_callback(ControlCharacters::BYTES_PATTERN, $escape, $this->text));
    }

    public function arePresent(): bool
    {
        return preg_match(ControlCharacters::BYTES_PATTERN, $this->text) === 1;
    }
}
