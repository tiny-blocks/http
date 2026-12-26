<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Internal\Server\Request;

use Psr\Http\Message\ServerRequestInterface;
use TinyBlocks\Http\Internal\JsonPayload;
use TinyBlocks\Http\Internal\Server\Stream\StreamFactory;

final readonly class RequestPayload
{
    private const string CONTENT_TYPE = 'Content-Type';

    private function __construct(private ServerRequestInterface $request)
    {
    }

    public static function from(ServerRequestInterface $request): RequestPayload
    {
        return new RequestPayload(request: $request);
    }

    public function toArray(): array
    {
        $parsedBody = $this->request->getParsedBody();
        $fields = is_array($parsedBody) ? $parsedBody : [];
        $stream = StreamFactory::fromStream(stream: $this->request->getBody());

        if ($stream->isEmptyContent()) {
            return $fields;
        }

        $payload = JsonPayload::from(content: $stream->content());
        $formEncoding = FormEncoding::tryFromHeader(line: $this->request->getHeaderLine(RequestPayload::CONTENT_TYPE));

        if (is_null($formEncoding) || $payload->isDecoded()) {
            return $payload->toArray();
        }

        return empty($fields) ? $formEncoding->decode(content: $stream->content()) : $fields;
    }
}
