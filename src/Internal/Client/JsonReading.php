<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Internal\Client;

use TinyBlocks\Http\Body;
use TinyBlocks\Http\Internal\JsonPayload;

final readonly class JsonReading
{
    private function __construct(private Body $body, private JsonPayload $payload)
    {
    }

    public static function from(string $content): JsonReading
    {
        $payload = JsonPayload::from(content: $content);

        return new JsonReading(body: Body::fromArray(data: $payload->toArray()), payload: $payload);
    }

    public function body(): Body
    {
        return $this->body;
    }

    public function bodyOrFail(): Body
    {
        $this->payload->ensureDecoded();

        return $this->body;
    }
}
