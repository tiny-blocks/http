<?php

declare(strict_types=1);

namespace TinyBlocks\Http;

use Psr\Http\Message\MessageInterface;
use SensitiveParameter;
use TinyBlocks\Http\Exceptions\HeaderNameIsInvalid;
use TinyBlocks\Http\Exceptions\HeaderValueIsInvalid;
use TinyBlocks\Http\Internal\GivenHeader;
use TinyBlocks\Http\Internal\HeaderField;

/**
 * Case-insensitive collection of HTTP headers represented as a name-to-value map.
 *
 * The lines of a header are folded into a single comma-separated string on construction. <code>Set-Cookie</code> is
 * the exception, since RFC 9110 section 5.3 does not let its lines be combined: each one is kept and is read through
 * {@see Headers::lines()}.
 *
 * @see https://developer.mozilla.org/en-US/docs/Web/HTTP/Headers
 */
final readonly class Headers
{
    private function __construct(private array $fields)
    {
    }

    /**
     * Creates a Headers from a list of Headerable contributors, with the last one winning on collision.
     *
     * <p>Names collide regardless of casing, and the name written first is the one kept. A <code>Set-Cookie</code>
     * never replaces another: every cookie is carried.</p>
     *
     * @param Headerable ...$headers The Headerable contributors merged into the result.
     * @return Headers A Headers carrying every entry from the supplied contributors.
     */
    public static function from(Headerable ...$headers): Headers
    {
        $given = [];

        foreach ($headers as $header) {
            foreach ($header->toArray() as $name => $value) {
                $entry = GivenHeader::from(name: (string)$name, value: $value);
                $key = $entry->key;
                $given[$key] = $entry->overriding(existing: ($given[$key] ?? null));
            }
        }

        return new Headers(fields: array_map(static fn(GivenHeader $entry): HeaderField => $entry->toField(), $given));
    }

    /**
     * Creates an empty Headers carrying no entries.
     *
     * @return Headers A Headers with no entries.
     */
    public static function empty(): Headers
    {
        return new Headers(fields: []);
    }

    /**
     * Creates a Headers from a name-to-value map.
     *
     * <p>Of two names that differ only by casing, the first name and the last value are kept.</p>
     *
     * @param array<string, string> $entries The header name to single folded value map. A list of lines is
     *                                       folded with commas, except the ones of <code>Set-Cookie</code>.
     * @return Headers A Headers wrapping the supplied entries.
     * @throws HeaderNameIsInvalid If any entry key violates RFC 9110 token rules.
     * @throws HeaderValueIsInvalid If any entry value contains a forbidden control character.
     */
    public static function fromArray(#[SensitiveParameter] array $entries): Headers
    {
        $fields = [];

        foreach ($entries as $name => $value) {
            $field = HeaderField::folded(name: (string)$name, value: $value);
            $key = $field->key;
            $fields[$key] = $field->replacing(existing: ($fields[$key] ?? null));
        }

        return new Headers(fields: $fields);
    }

    /**
     * Creates a Headers from a PSR-7 message, folding multi-value headers with commas.
     *
     * <p>The lines of <code>Set-Cookie</code> are kept apart, and each one is read through
     * {@see Headers::lines()}.</p>
     *
     * @param MessageInterface $message The PSR-7 message providing the headers.
     * @return Headers A Headers carrying each header from the message, with multi-value entries folded.
     */
    public static function fromMessage(MessageInterface $message): Headers
    {
        return Headers::fromArray(entries: $message->getHeaders());
    }

    /**
     * Returns the value associated with the given header name, looking up case-insensitively.
     *
     * @param string $name The header name to look up.
     * @return string|null The folded header value, or <code>null</code> when no entry matches.
     */
    public function get(string $name): ?string
    {
        $field = ($this->fields[strtolower($name)] ?? null);

        return $field instanceof HeaderField ? $field->value() : null;
    }

    /**
     * Tells whether a header with the given name exists, case-insensitively.
     *
     * @param string $name The header name to look up.
     * @return bool True when a header with that name is present regardless of casing, otherwise false.
     */
    public function has(string $name): bool
    {
        return isset($this->fields[strtolower($name)]);
    }

    /**
     * Returns a copy of these Headers with the named entry replaced or appended.
     *
     * The lookup is case-insensitive: <code>with('content-type', 'text/plain')</code> replaces
     * an existing <code>Content-Type</code> entry regardless of how it was originally cased.
     * When no entry matches, the new header is appended under the supplied name. Every line of an
     * existing <code>Set-Cookie</code> is replaced.
     *
     * @param string $name The header name.
     * @param string $value The replacement or new header value.
     * @return Headers A new instance carrying the updated header.
     * @throws HeaderNameIsInvalid If the name violates RFC 9110 token rules.
     * @throws HeaderValueIsInvalid If the value contains a forbidden control character.
     */
    public function with(string $name, #[SensitiveParameter] string $value): Headers
    {
        $replacement = HeaderField::from(name: $name, value: $value);
        $key = $replacement->key;
        $fields = $this->fields;
        $fields[$key] = $replacement->replacing(existing: ($fields[$key] ?? null));

        return new Headers(fields: $fields);
    }

    /**
     * Returns the lines of the given header, looking up case-insensitively.
     *
     * <p>Only <code>Set-Cookie</code> can have more than one, a line for each cookie. The value of any other header
     * is a single line, folded with commas.</p>
     *
     * @param string $name The header name to look up.
     * @return list<string> The lines of the header, or an empty list when no entry matches.
     */
    public function lines(string $name): array
    {
        $field = ($this->fields[strtolower($name)] ?? null);

        return $field instanceof HeaderField ? $field->lines : [];
    }

    /**
     * Applies every header in this collection to the given PSR-7 message, returning a new instance.
     *
     * <p>A header of the message with the same name is replaced, <code>Set-Cookie</code> included. Each line of
     * <code>Set-Cookie</code> is written as a line of its own.</p>
     *
     * @template T of MessageInterface
     * @param T $message The PSR-7 message that receives the headers.
     * @return T A new message instance carrying every header.
     */
    public function applyTo(MessageInterface $message): MessageInterface
    {
        return array_reduce(
            $this->fields,
            static fn(MessageInterface $applied, HeaderField $field): MessageInterface => $applied->withHeader(
                $field->name,
                $field->lines
            ),
            $message
        );
    }

    /**
     * Returns the headers as a name to value map.
     *
     * @return array<string, string> The header name to single folded value map.
     */
    public function toArray(): array
    {
        return array_map(
            static fn(array $lines): string => implode(', ', $lines),
            array_column($this->fields, 'lines', 'name')
        );
    }

    /**
     * Returns a copy of these Headers without the named entry.
     *
     * <p>The lookup is case-insensitive, and every line of an existing <code>Set-Cookie</code> is removed. A name
     * that matches no entry leaves the headers as they are.</p>
     *
     * @param string $name The header name to remove.
     * @return Headers A new instance without the header.
     */
    public function without(string $name): Headers
    {
        $fields = $this->fields;
        unset($fields[strtolower($name)]);

        return new Headers(fields: $fields);
    }

    /**
     * Returns the header value wrapped as a typed Attribute, or null when no entry matches.
     *
     * @param string $name The header name to look up, case-insensitively.
     * @return Attribute|null The Attribute wrapping the folded value, or null when absent.
     */
    public function attribute(string $name): ?Attribute
    {
        $value = $this->get(name: $name);

        return is_null($value) ? null : Attribute::from(value: $value);
    }

    /**
     * Returns a copy of these Headers merged with another instance, with existing entries winning on collision.
     *
     * @param Headers $other The Headers whose entries are merged under the existing ones.
     * @return Headers A new instance carrying the union of both sets of headers.
     */
    public function mergedWith(Headers $other): Headers
    {
        return new Headers(fields: ($this->fields + $other->fields));
    }
}
