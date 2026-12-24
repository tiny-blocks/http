<?php

declare(strict_types=1);

namespace Test\TinyBlocks\Http\Unit\Internal;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use TinyBlocks\Http\Internal\Client\Origin;
use TinyBlocks\Http\Internal\Client\ReferencePath;
use TinyBlocks\Http\Internal\Client\Resilience\HttpDateYear;
use TinyBlocks\Http\Internal\Client\Resilience\Microseconds;
use TinyBlocks\Http\Internal\Client\StatusCode;
use TinyBlocks\Http\Internal\MaxAgeSeconds;

final class StaticSurfaceTest extends TestCase
{
    #[DataProvider('staticSurfacesDataProvider')]
    public function testConstructWhenSurfaceIsStaticThenForbidsInstantiation(string $surface): void
    {
        /** @Given the reflection of a type that offers only static members */
        $reflection = new ReflectionClass($surface);

        /** @And the constructor reflected from that type */
        $constructor = $reflection->getMethod('__construct');

        /** @When invoking the empty constructor on a bare instance */
        $constructor->invoke($reflection->newInstanceWithoutConstructor());

        /** @Then the constructor is private to prevent direct instantiation */
        self::assertTrue($constructor->isPrivate());
    }

    public static function staticSurfacesDataProvider(): array
    {
        return [
            'Origin'          => ['surface' => Origin::class],
            'Status code'     => ['surface' => StatusCode::class],
            'Microseconds'    => ['surface' => Microseconds::class],
            'HTTP date year'  => ['surface' => HttpDateYear::class],
            'Reference path'  => ['surface' => ReferencePath::class],
            'Max age seconds' => ['surface' => MaxAgeSeconds::class]
        ];
    }
}
