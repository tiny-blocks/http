<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Internal\Client\Resilience;

use Throwable;

final readonly class FailureMessage
{
    private const string TIMEOUT_OUTSIDE_URLS_PATTERN = '~(?<!\S)\S*//\S+(*SKIP)(*FAIL)|timed out(?!\S*//\S)|timeout~i';

    private function __construct(private string $text)
    {
    }

    public static function of(Throwable $throwable): FailureMessage
    {
        return new FailureMessage(text: $throwable->getMessage());
    }

    public function mentionsTimeout(): bool
    {
        return preg_match(FailureMessage::TIMEOUT_OUTSIDE_URLS_PATTERN, $this->text) === 1;
    }
}
