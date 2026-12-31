<?php

declare(strict_types=1);

namespace TinyBlocks\Http;

use TinyBlocks\Http\Internal\ExactScalar;
use TinyBlocks\Http\Internal\LenientScalar;

/**
 * Typed wrapper around a scalar or array value extracted from an HTTP message.
 *
 * Provides coercion methods that convert the wrapped value to a requested primitive type,
 * falling back to a safe zero-value when conversion is not possible.
 */
final readonly class Attribute
{
    private function __construct(private mixed $value)
    {
    }

    /**
     * Creates an Attribute wrapping the given value.
     *
     * @param mixed $value The value carried by the Attribute.
     * @return Attribute An Attribute wrapping the supplied value.
     */
    public static function from(mixed $value): Attribute
    {
        return new Attribute(value: $value);
    }

    /**
     * Returns the Attribute of an entry of the wrapped array.
     *
     * <p>A nested field is read by chaining the calls. It never raises: an absent key, or a wrapped value that is not
     * an array, gives an absent value, and so does every read that follows.</p>
     *
     * @param string $key The key to look up in the wrapped array. In a list, it is the position, such as
     *                    <code>'0'</code>.
     * @return Attribute The Attribute wrapping the entry, or wrapping <code>null</code> when absent.
     */
    public function get(string $key): Attribute
    {
        return Attribute::from(value: is_array($this->value) ? ($this->value[$key] ?? null) : null);
    }

    /**
     * Returns the Attribute as an array.
     *
     * @return array<int|string, mixed> The wrapped value when it is an array, otherwise an empty array.
     */
    public function toArray(): array
    {
        return is_array($this->value) ? $this->value : [];
    }

    /**
     * Returns the Attribute as a float.
     *
     * @return float The wrapped value coerced to a float, or <code>0.00</code> when it is not scalar.
     */
    public function toFloat(): float
    {
        return is_scalar($this->value) ? (float)$this->value : 0.00;
    }

    /**
     * Returns the Attribute as a string.
     *
     * <p>A float is written with the fewest digits that read back as the same number, such as <code>12.5</code>, and
     * as an integer when it has no decimals.</p>
     *
     * @return string The wrapped value coerced to a string, or an empty string when it is not scalar.
     */
    public function toString(): string
    {
        return LenientScalar::toText(value: $this->value);
    }

    /**
     * Returns the Attribute as a boolean.
     *
     * @return bool The wrapped value coerced to a boolean, or <code>false</code> when it is not scalar.
     */
    public function toBoolean(): bool
    {
        return is_scalar($this->value) ? (bool)$this->value : false;
    }

    /**
     * Returns the Attribute as an integer.
     *
     * <p>The decimals of a number are dropped, so <code>12.9</code> gives <code>12</code>. A float that PHP writes as
     * an integer gives that integer. With the default <code>precision</code> directive, of 14 digits, the float
     * <code>1998.9999999999998</code>, which is how a client computes 19.99 * 100, gives <code>1999</code>. The same
     * number in a text, as in a query, gives <code>1998</code>.</p>
     *
     * <p>A number outside the range of a native integer has no integer form, so it gives <code>0</code> like any other
     * value that cannot be converted. When it was sent as an integer, {@see Attribute::toString()} keeps all of its
     * digits.</p>
     *
     * @return int The wrapped value coerced to an integer, or <code>0</code> when it is not scalar or does not fit.
     */
    public function toInteger(): int
    {
        return LenientScalar::toInteger(value: $this->value);
    }

    /**
     * Returns the Attribute as an array, or null when it does not hold one.
     *
     * @return array<int|string, mixed>|null The wrapped array, or null for any other value.
     */
    public function toArrayOrNull(): ?array
    {
        return is_array($this->value) ? $this->value : null;
    }

    /**
     * Returns the Attribute as a float, or null when it does not hold a number.
     *
     * <p>A text is accepted when the whole of it is a number, such as <code>12.5</code>. Null means that the value is
     * absent or that it is not a number, so a field that must be refused when it is wrong needs its own check.</p>
     *
     * @return float|null The wrapped number, or null for any other value, INF and NAN included.
     */
    public function toFloatOrNull(): ?float
    {
        return ExactScalar::toFloat(value: $this->value);
    }

    /**
     * Returns the Attribute as a string, or null when it does not hold a text or a number.
     *
     * <p>An empty text is kept, and a number is written as {@see Attribute::toString()} writes it. Null means that the
     * value is absent or that it is a boolean, a list or an object, so a field that must be refused when it is wrong
     * needs its own check.</p>
     *
     * @return string|null The wrapped text or number, or null for any other value.
     */
    public function toStringOrNull(): ?string
    {
        return is_scalar($this->value) && !is_bool($this->value) ? $this->toString() : null;
    }

    /**
     * Returns the Attribute as a boolean, or null when it does not hold one.
     *
     * <p>Besides a boolean, it accepts <code>1</code> and <code>0</code>, and the texts <code>true</code>,
     * <code>false</code>, <code>1</code>, <code>0</code>, <code>yes</code>, <code>no</code>, <code>on</code> and
     * <code>off</code> in any casing. The text <code>false</code> is false here and true in
     * {@see Attribute::toBoolean()}. Null means that the value is absent or that it is none of these, so a field that
     * must be refused when it is wrong needs its own check.</p>
     *
     * @return bool|null The wrapped boolean, or null for any other value.
     */
    public function toBooleanOrNull(): ?bool
    {
        return ExactScalar::toBoolean(value: $this->value);
    }

    /**
     * Returns the Attribute as an integer, or null when it does not hold one that fits a native integer.
     *
     * <p>A float is accepted when it has no decimals, and a text when the whole of it is an integer. A text with
     * leading zeros, such as <code>007</code>, is not one, although {@see Attribute::toInteger()} gives 7. Null means
     * that the value is absent or that it is not an integer, so a field that must be refused when it is wrong needs its
     * own check.</p>
     *
     * @return int|null The wrapped integer, or null for any other value.
     */
    public function toIntegerOrNull(): ?int
    {
        return ExactScalar::toInteger(value: $this->value);
    }
}
