<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Internal\Server\Request;

use Psr\Http\Message\ServerRequestInterface;
use TinyBlocks\Http\Exceptions\RequestBodyIsNotJson;
use TinyBlocks\Http\Internal\JsonPayload;
use TinyBlocks\Http\Internal\Stream\StreamContent;

final readonly class RequestPayload
{
    private const string CONTENT_TYPE = 'Content-Type';

    private function __construct(private JsonPayload $payload)
    {
    }

    public static function from(ServerRequestInterface $request): RequestPayload
    {
        $parsedBody = $request->getParsedBody();
        $fields = is_array($parsedBody) ? $parsedBody : [];
        $content = StreamContent::of(stream: $request->getBody())->whole();

        if ($content === '') {
            return new RequestPayload(payload: JsonPayload::fromFields(fields: $fields));
        }

        $payload = JsonPayload::from(content: $content);
        $formEncoding = FormEncoding::tryFromHeader(line: $request->getHeaderLine(RequestPayload::CONTENT_TYPE));

        if (is_null($formEncoding) || $payload->isDecoded()) {
            return new RequestPayload(payload: $payload);
        }

        $formFields = empty($fields) ? $formEncoding->decode(content: $content) : $fields;

        return new RequestPayload(payload: JsonPayload::fromFields(fields: $formFields));
    }

    public static function fromJson(ServerRequestInterface $request): RequestPayload
    {
        $isForm = FormEncoding::isNamedIn(line: $request->getHeaderLine(RequestPayload::CONTENT_TYPE));
        $withoutFields = $isForm ? $request->withParsedBody(null) : $request;

        return RequestPayload::from(request: $withoutFields->withoutHeader(RequestPayload::CONTENT_TYPE));
    }

    public function toArray(): array
    {
        return $this->payload->toArray();
    }

    public function toArrayOrFail(): array
    {
        if (!$this->payload->isDecoded()) {
            throw RequestBodyIsNotJson::from(exception: $this->payload->failure());
        }

        return $this->payload->toArray();
    }
}
