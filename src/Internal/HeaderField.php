<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Internal;

use SensitiveParameter;
use Stringable;
use TinyBlocks\Http\Exceptions\HeaderIsConnectionSpecific;
use TinyBlocks\Http\Exceptions\HeaderNameIsInvalid;
use TinyBlocks\Http\Exceptions\HeaderValueIsInvalid;

final readonly class HeaderField
{
    private const string TE = 'te';
    private const string TRAILERS = 'trailers';
    private const string SET_COOKIE = 'set-cookie';
    private const string CONTENT_TYPE = 'content-type';
    private const string NAME_PATTERN = '/^[!#$%&\'*+\-.^_`|~0-9A-Za-z]+$/D';
    private const array CONNECTION_SPECIFIC = [
        'upgrade',
        'connection',
        'keep-alive',
        'proxy-connection',
        'transfer-encoding'
    ];
    private const string FORBIDDEN_CONTROL_PATTERN = '/[\x00-\x08\x0A-\x1F\x7F]/';

    private function __construct(public string $key, public string $name, public array $lines)
    {
    }

    public static function from(string $name, #[SensitiveParameter] mixed $value): HeaderField
    {
        if (preg_match(HeaderField::NAME_PATTERN, $name) !== 1) {
            throw HeaderNameIsInvalid::for(name: $name);
        }

        $lines = [];

        foreach (is_array($value) ? $value : [$value] as $line) {
            $text = match (true) {
                is_scalar($line), $line instanceof Stringable => (string)$line,
                default                                       => throw HeaderValueIsInvalid::ofType(
                    type: get_debug_type($line)
                )
            };
            $lines[] = match (preg_match(HeaderField::FORBIDDEN_CONTROL_PATTERN, $text)) {
                1       => throw HeaderValueIsInvalid::for(value: $text),
                default => $text
            };
        }

        return new HeaderField(key: strtolower($name), name: $name, lines: $lines);
    }

    public static function folded(string $name, #[SensitiveParameter] mixed $value): HeaderField
    {
        if (!is_array($value)) {
            return HeaderField::from(name: $name, value: $value);
        }

        if (strtolower($name) === HeaderField::SET_COOKIE) {
            $lines = array_filter($value, static fn(mixed $line): bool => !is_null($line));

            return HeaderField::from(name: $name, value: $lines === [] ? '' : $lines);
        }

        $lines = array_map(static fn(mixed $line): mixed => ($line ?? ''), $value);
        $field = HeaderField::from(name: $name, value: $lines);

        return clone($field, ['lines' => [$field->value()]]);
    }

    public function value(): string
    {
        return implode(', ', $this->lines);
    }

    public function addedTo(?HeaderField $existing): HeaderField
    {
        return is_null($existing) ? $this : new HeaderField(
            key: $this->key,
            name: $existing->name,
            lines: [...$existing->lines, ...$this->lines]
        );
    }

    public function joining(?HeaderField $existing): HeaderField
    {
        return $this->key === HeaderField::CONTENT_TYPE
            ? $this->replacing(existing: $existing)
            : $this->addedTo(existing: $existing);
    }

    public function replacing(?HeaderField $existing): HeaderField
    {
        return is_null($existing)
            ? $this
            : new HeaderField(key: $this->key, name: $existing->name, lines: $this->lines);
    }

    public function forResponse(): HeaderField
    {
        $isOtherThanTrailers = static fn(string $line): bool => strtolower(trim($line)) !== HeaderField::TRAILERS;

        if (
            in_array($this->key, HeaderField::CONNECTION_SPECIFIC, true)
            || ($this->key === HeaderField::TE && array_any($this->lines, $isOtherThanTrailers))
        ) {
            throw HeaderIsConnectionSpecific::for(name: $this->name);
        }

        return $this;
    }
}
