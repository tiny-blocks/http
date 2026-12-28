<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Internal\Forwarded;

use SensitiveParameter;
use TinyBlocks\Http\Exceptions\ForwardedIsInvalid;

final readonly class Grammar
{
    private const int FLAGS = (PREG_SET_ORDER | PREG_UNMATCHED_AS_NULL);

    public function __construct(private string $tokenPattern)
    {
    }

    public function tokensOf(#[SensitiveParameter] string $value): array
    {
        preg_match_all($this->tokenPattern, $value, $tokens, Grammar::FLAGS);

        $covered = 0;

        foreach ($tokens as $token) {
            $covered += strlen($token[0]);
        }

        return $covered === strlen($value) ? $tokens : throw ForwardedIsInvalid::syntax();
    }

    public function tokensOfEach(#[SensitiveParameter] array $values): array
    {
        $tokens = [];

        foreach ($values as $value) {
            array_push($tokens, ...$this->tokensOf(value: $value));
        }

        return $tokens;
    }
}
