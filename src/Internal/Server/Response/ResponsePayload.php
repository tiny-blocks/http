<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Internal\Server\Response;

use BackedEnum;
use JsonSerializable;
use Psr\Http\Message\StreamInterface;
use TinyBlocks\Http\Exceptions\BodyTypeIsUnsupported;
use TinyBlocks\Http\Internal\Stream\BufferedStream;
use TinyBlocks\Mapper\Serializable;
use UnitEnum;

final readonly class ResponsePayload
{
    private function __construct(private string $content)
    {
    }

    public static function from(mixed $body): ResponsePayload
    {
        $content = match (true) {
            is_null($body)                   => '',
            is_string($body)                 => $body,
            $body instanceof Serializable    => JsonBody::fromSerializable(body: $body)->toString(),
            $body instanceof BackedEnum      => JsonBody::from(body: $body->value)->toString(),
            $body instanceof UnitEnum        => $body->name,
            $body instanceof JsonSerializable,
            is_array($body),
            is_scalar($body)                 => JsonBody::from(body: $body)->toString(),
            default                          => throw BodyTypeIsUnsupported::for(class: get_debug_type($body))
        };

        return new ResponsePayload(content: $content);
    }

    public function toStream(): StreamInterface
    {
        return BufferedStream::from(content: $this->content);
    }
}
