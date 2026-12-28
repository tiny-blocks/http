<?php

declare(strict_types=1);

namespace Test\TinyBlocks\Http\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use TinyBlocks\Http\Attribute;

final class AttributeTest extends TestCase
{
    #[DataProvider('nestedEntries')]
    public function testGetWhenKeysAreChainedThenReadsTheNestedEntry(array $keys, mixed $expected): void
    {
        /** @Given an attribute holding a payload of several levels */
        $payload = Attribute::from(value: [
            'tags'  => ['new', 'sale'],
            'text'  => 'plain',
            'price' => ['value' => 1250, 'terms' => null]
        ]);

        /** @When each key is read from the entry before it */
        $entry = array_reduce(
            $keys,
            static fn(Attribute $level, string $key): Attribute => $level->get(key: $key),
            $payload
        );

        /** @Then the last entry holds the value of that path, or an absent one */
        self::assertEquals(Attribute::from(value: $expected), $entry);
    }

    #[DataProvider('arrays')]
    public function testToArrayOrNullWhenValueGivenThenReadsOnlyAnArray(mixed $value, ?array $expected): void
    {
        /** @Given an attribute holding the value */
        $attribute = Attribute::from(value: $value);

        /** @When it is read as an array that may be absent */
        $actual = $attribute->toArrayOrNull();

        /** @Then only an array is read */
        self::assertSame($expected, $actual);
    }

    #[DataProvider('floats')]
    public function testToFloatOrNullWhenValueGivenThenReadsOnlyANumber(mixed $value, ?float $expected): void
    {
        /** @Given an attribute holding the value */
        $attribute = Attribute::from(value: $value);

        /** @When it is read as a float that may be absent */
        $actual = $attribute->toFloatOrNull();

        /** @Then only a finite number is read, with all of its digits */
        self::assertSame($expected, $actual);
    }

    #[DataProvider('booleans')]
    public function testToBooleanOrNullWhenValueGivenThenReadsOnlyABoolean(mixed $value, ?bool $expected): void
    {
        /** @Given an attribute holding the value */
        $attribute = Attribute::from(value: $value);

        /** @When it is read as a boolean that may be absent */
        $actual = $attribute->toBooleanOrNull();

        /** @Then only a boolean, or one written as a number or a word, is read */
        self::assertSame($expected, $actual);
    }

    #[DataProvider('integers')]
    public function testToIntegerOrNullWhenValueGivenThenReadsOnlyAnInteger(mixed $value, ?int $expected): void
    {
        /** @Given an attribute holding the value */
        $attribute = Attribute::from(value: $value);

        /** @When it is read as an integer that may be absent */
        $actual = $attribute->toIntegerOrNull();

        /** @Then only an integer that fits a native one is read */
        self::assertSame($expected, $actual);
    }

    #[DataProvider('strings')]
    public function testToStringOrNullWhenValueGivenThenReadsOnlyATextOrANumber(mixed $value, ?string $expected): void
    {
        /** @Given an attribute holding the value */
        $attribute = Attribute::from(value: $value);

        /** @When it is read as a string that may be absent */
        $actual = $attribute->toStringOrNull();

        /** @Then only a text or a number is read */
        self::assertSame($expected, $actual);
    }

    public static function arrays(): array
    {
        return [
            'a map'      => ['value' => ['id' => 1], 'expected' => ['id' => 1]],
            'a text'     => ['value' => 'id', 'expected' => null],
            'an absence' => ['value' => null, 'expected' => null],
            'empty list' => ['value' => [], 'expected' => []]
        ];
    }

    public static function floats(): array
    {
        return [
            'a word'               => ['value' => 'abc', 'expected' => null],
            'a list'               => ['value' => [1.5], 'expected' => null],
            'a float'              => ['value' => 1234567890123.45, 'expected' => 1234567890123.45],
            'infinity'             => ['value' => INF, 'expected' => null],
            'an integer'           => ['value' => 12, 'expected' => 12.0],
            'an absence'           => ['value' => null, 'expected' => null],
            'a boolean'            => ['value' => true, 'expected' => null],
            'a written float'      => ['value' => '12.5', 'expected' => 12.5],
            'an empty text'        => ['value' => '', 'expected' => null],
            'a number and a word'  => ['value' => '12abc', 'expected' => null],
            'a float out of range' => ['value' => '1e999', 'expected' => null]
        ];
    }

    public static function strings(): array
    {
        return [
            'a text'        => ['value' => 'Hydra', 'expected' => 'Hydra'],
            'a list'        => ['value' => ['Hydra'], 'expected' => null],
            'a float'       => ['value' => 100000000000000.0, 'expected' => '100000000000000'],
            'an integer'    => ['value' => 0, 'expected' => '0'],
            'an absence'    => ['value' => null, 'expected' => null],
            'a boolean'     => ['value' => true, 'expected' => null],
            'an empty text' => ['value' => '', 'expected' => '']
        ];
    }

    public static function booleans(): array
    {
        return [
            'one'               => ['value' => 1, 'expected' => true],
            'zero'              => ['value' => 0, 'expected' => false],
            'two'               => ['value' => 2, 'expected' => null],
            'true'              => ['value' => true, 'expected' => true],
            'false'             => ['value' => false, 'expected' => false],
            'a list'            => ['value' => [true], 'expected' => null],
            'a float'           => ['value' => 1.0, 'expected' => null],
            'an absence'        => ['value' => null, 'expected' => null],
            'a blank text'      => ['value' => ' ', 'expected' => null],
            'an empty text'     => ['value' => '', 'expected' => null],
            'the word on'       => ['value' => 'on', 'expected' => true],
            'the word false'    => ['value' => 'false', 'expected' => false],
            'an unrelated word' => ['value' => 'maybe', 'expected' => null]
        ];
    }

    public static function integers(): array
    {
        return [
            'a list'                     => ['value' => [1], 'expected' => null],
            'a float'                    => ['value' => 1.5, 'expected' => null],
            'infinity'                   => ['value' => INF, 'expected' => null],
            'an integer'                 => ['value' => 12, 'expected' => 12],
            'an absence'                 => ['value' => null, 'expected' => null],
            'a boolean'                  => ['value' => true, 'expected' => null],
            'the lowest float'           => ['value' => -9223372036854775808.0, 'expected' => PHP_INT_MIN],
            'an empty text'              => ['value' => '', 'expected' => null],
            'a whole float'              => ['value' => 12.0, 'expected' => 12],
            'leading zeros'              => ['value' => '007', 'expected' => null],
            'a written float'            => ['value' => '12.5', 'expected' => null],
            'a written integer'          => ['value' => '-12', 'expected' => -12],
            'a float above the range'    => ['value' => 9223372036854775808.0, 'expected' => null],
            'a float below the range'    => ['value' => -9223372036854777856.0, 'expected' => null],
            'a float that is almost one' => ['value' => 1.000000000000001, 'expected' => null]
        ];
    }

    public static function nestedEntries(): array
    {
        return [
            'the first position'    => ['keys' => ['tags', '0'], 'expected' => 'new'],
            'a nested field'        => ['keys' => ['price', 'value'], 'expected' => 1250],
            'a field of a text'     => ['keys' => ['text', 'value'], 'expected' => null],
            'a field of a null'     => ['keys' => ['price', 'terms', 'days'], 'expected' => null],
            'a field of an absence' => ['keys' => ['missing', 'price', 'value'], 'expected' => null]
        ];
    }
}
