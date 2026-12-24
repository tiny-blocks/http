<?php

declare(strict_types=1);

namespace Test\TinyBlocks\Http\Unit;

use Nyholm\Psr7\Factory\Psr17Factory;
use PHPUnit\Framework\TestCase;
use TinyBlocks\Http\Body;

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
}
