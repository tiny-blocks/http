<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Internal\Server\Response;

use TinyBlocks\Http\Code;
use TinyBlocks\Http\Exceptions\StatusCodeIsOutOfRange;

final readonly class ResponseStatus
{
    private const int LOWEST = 100;
    private const int HIGHEST = 599;
    private const array WITHOUT_CONTENT = [
        Code::NO_CONTENT->value,
        Code::RESET_CONTENT->value,
        Code::NOT_MODIFIED->value
    ];
    private const string CONTROL_CHARACTERS_PATTERN = '/[\x00-\x08\x0A-\x1F\x7F]+/';

    private function __construct(public int $value, private string $phrase)
    {
    }

    public static function of(Code $code): ResponseStatus
    {
        return new ResponseStatus(value: $code->value, phrase: '');
    }

    public static function from(int $value, string $reasonPhrase): ResponseStatus
    {
        if ($value < ResponseStatus::LOWEST || $value > ResponseStatus::HIGHEST) {
            throw StatusCodeIsOutOfRange::for(code: $value);
        }

        $phrase = preg_replace(ResponseStatus::CONTROL_CHARACTERS_PATTERN, ' ', $reasonPhrase);

        return new ResponseStatus(value: $value, phrase: $phrase);
    }

    public function reasonPhrase(): string
    {
        return $this->phrase === '' ? (Code::tryFrom($this->value)?->message() ?? '') : $this->phrase;
    }

    public function allowsContent(): bool
    {
        return $this->value >= Code::OK->value && !in_array($this->value, ResponseStatus::WITHOUT_CONTENT, true);
    }
}
