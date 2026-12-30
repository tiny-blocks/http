<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Internal\Client;

use SensitiveParameter;
use TinyBlocks\Http\Internal\RedactedText;
use TinyBlocks\Http\Internal\RedactedUrl;
use TinyBlocks\Http\Method;

final readonly class FailedRequest
{
    private function __construct(
        #[SensitiveParameter] public string $url,
        public Method $method,
        public string $reason
    ) {
    }

    public static function from(
        #[SensitiveParameter] string $url,
        Method $method,
        #[SensitiveParameter] string $reason
    ): FailedRequest {
        return new FailedRequest(url: $url, method: $method, reason: RedactedText::from(text: $reason)->toString());
    }

    public function describedBy(string $template): string
    {
        return sprintf($template, $this->method->value, RedactedUrl::from(url: $this->url)->toString(), $this->reason);
    }
}
