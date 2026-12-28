<?php

declare(strict_types=1);

namespace Test\TinyBlocks\Http\Unit;

use Nyholm\Psr7\Factory\Psr17Factory;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use TinyBlocks\Http\Body;
use TinyBlocks\Http\Exceptions\ResponseBodyIsIncomplete;

final class BodyTest extends TestCase
{
    public function testFromResponseWhenPayloadIsJsonThenDecodesIt(): void
    {
        /** @Given a factory of PSR-7 messages */
        $factory = new Psr17Factory();

        /** @And a response carrying a JSON payload */
        $response = $factory->createResponse()->withBody($factory->createStream('{"id":1,"name":"dragon"}'));

        /** @When creating the body from the response */
        $body = Body::fromResponse(response: $response);

        /** @Then it carries the decoded payload */
        self::assertSame(['id' => 1, 'name' => 'dragon'], $body->toArray());
    }

    public function testFromResponseWhenTheConnectionFailsThenThrowsResponseBodyIsIncomplete(): void
    {
        /** @Given a body whose connection fails after its first bytes */
        $stream = new BrokenStream(failure: new RuntimeException('connection reset'), payload: '{"id":1');

        /** @Then an exception telling the body is incomplete is raised */
        $this->expectException(ResponseBodyIsIncomplete::class);

        /** @When creating the body from a response carrying it */
        Body::fromResponse(response: new Psr17Factory()->createResponse()->withBody($stream));
    }
}
