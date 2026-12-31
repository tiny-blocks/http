<?php

declare(strict_types=1);

namespace TinyBlocks\Http;

use DateTimeInterface;
use SensitiveParameter;
use TinyBlocks\Http\Exceptions\CookieDomainIsInvalid;
use TinyBlocks\Http\Exceptions\CookieNameIsInvalid;
use TinyBlocks\Http\Exceptions\CookiePathIsInvalid;
use TinyBlocks\Http\Exceptions\CookieValueIsInvalid;
use TinyBlocks\Http\Internal\Server\Cookies\CookieAttributes;
use TinyBlocks\Http\Internal\Server\Cookies\CookieDomain;
use TinyBlocks\Http\Internal\Server\Cookies\CookieName;
use TinyBlocks\Http\Internal\Server\Cookies\CookiePath;
use TinyBlocks\Http\Internal\Server\Cookies\CookieValue;
use TinyBlocks\Time\Exceptions\InvalidInstant;

/**
 * HTTP Set-Cookie header value carrying a name, value, and optional attributes.
 *
 * Instances are immutable. Each mutating operation returns a new Cookie with the replaced
 * attribute. Invariants are enforced by construction: <code>partitioned()</code> and
 * <code>withSameSite(SameSite::NONE)</code> automatically enable Secure. Max-Age and Expires are
 * mutually exclusive (last-write-wins), with the deliberate exception of <code>expire()</code> and
 * <code>expired()</code>, which emit both for legacy user-agent compatibility.
 *
 * <p>A browser ignores a cookie whose name starts with <code>__Secure-</code> or <code>__Host-</code>, in any casing,
 * unless it has the attributes the prefix stands for. Such a cookie is created with them: Secure, and
 * <code>Path=/</code> too for <code>__Host-</code>, which admits no other path and no domain.</p>
 *
 * @see https://developer.mozilla.org/en-US/docs/Web/HTTP/Cookies
 */
final readonly class Cookie implements Headerable
{
    private function __construct(
        private CookieName $name,
        private CookieValue $value,
        private CookieAttributes $attributes
    ) {
    }

    /**
     * Creates a Cookie from a name and a value, with no attributes but the ones a prefix of the name requires.
     *
     * @param string $name The cookie name.
     * @param string $value The cookie value.
     * @return Cookie A Cookie carrying the given name and value, and the attributes of its prefix, if any.
     * @throws CookieNameIsInvalid If the name is empty or contains forbidden characters.
     * @throws CookieValueIsInvalid If the value contains forbidden characters.
     */
    public static function create(string $name, #[SensitiveParameter] string $value): Cookie
    {
        $cookieName = CookieName::from(value: $name);

        return new Cookie(
            name: $cookieName,
            value: CookieValue::from(value: $value),
            attributes: $cookieName->requiredAttributes()
        );
    }

    /**
     * Creates a Cookie that instructs the browser to discard an existing cookie with the given name.
     *
     * The returned cookie carries both Max-Age=0 and Expires set to the Unix epoch. Modern
     * browsers honor Max-Age. The Expires fallback ensures correct behavior on legacy user
     * agents that pre-date RFC 6265's Max-Age support.
     *
     * <p>The browser discards a cookie only when the path, the domain and <code>partitioned()</code> are the ones it
     * was created with, and it ignores a <code>__Host-</code> or <code>__Secure-</code> cookie without the attributes
     * of its prefix, which are already set here. Repeat <code>withSameSite()</code> too for a cookie used from another
     * site. {@see Cookie::expired()} keeps all of them.</p>
     *
     * @param string $name The cookie name being expired.
     * @return Cookie A Cookie with an empty value, <code>Max-Age=0</code>, <code>Expires</code> set to the Unix epoch,
     *                and the attributes of the prefix of its name, if any.
     * @throws CookieNameIsInvalid If the name is empty or contains forbidden characters.
     * @see https://www.rfc-editor.org/rfc/rfc6265#section-5.3
     */
    public static function expire(string $name): Cookie
    {
        return Cookie::create(name: $name, value: '')->expired();
    }

    /**
     * Returns a copy of the Cookie with the <code>Secure</code> attribute enabled.
     *
     * @return Cookie A new instance carrying the <code>Secure</code> attribute.
     */
    public function secure(): Cookie
    {
        return clone($this, ['attributes' => $this->attributes->secure()]);
    }

    /**
     * Returns a copy of the Cookie that instructs the browser to discard it.
     *
     * <p>The value becomes empty, Max-Age becomes 0, and Expires becomes the Unix epoch. Every other attribute is kept,
     * so the copy of a cookie built as it was created is the one the browser recognizes.</p>
     *
     * @return Cookie A new instance with an empty value, <code>Max-Age=0</code>, and <code>Expires</code> set to the
     *                Unix epoch.
     */
    public function expired(): Cookie
    {
        return clone($this, ['value' => CookieValue::from(value: ''), 'attributes' => $this->attributes->expired()]);
    }

    public function toArray(): array
    {
        $template = '%s=%s';
        $pair = sprintf($template, $this->name->toString(), $this->value->toString());

        return ['Set-Cookie' => [implode('; ', [$pair, ...$this->attributes->toArray()])]];
    }

    /**
     * Returns a copy of the Cookie with the <code>HttpOnly</code> attribute enabled.
     *
     * @return Cookie A new instance carrying the <code>HttpOnly</code> attribute.
     */
    public function httpOnly(): Cookie
    {
        return clone($this, ['attributes' => $this->attributes->httpOnly()]);
    }

    /**
     * Returns a copy of the Cookie with the path replaced.
     *
     * @param string $path The replacement path.
     * @return Cookie A new instance carrying the replaced path.
     * @throws CookiePathIsInvalid If the path contains forbidden characters.
     */
    public function withPath(string $path): Cookie
    {
        return clone($this, ['attributes' => $this->attributes->withPath(path: CookiePath::from(value: $path))]);
    }

    /**
     * Returns a copy of the Cookie with the value replaced.
     *
     * @param string $value The replacement value.
     * @return Cookie A new instance carrying the replaced value.
     * @throws CookieValueIsInvalid If the value contains forbidden characters.
     */
    public function withValue(#[SensitiveParameter] string $value): Cookie
    {
        return clone($this, ['value' => CookieValue::from(value: $value)]);
    }

    /**
     * Returns a copy of the Cookie with the domain replaced.
     *
     * @param string $domain The replacement domain.
     * @return Cookie A new instance carrying the replaced domain.
     * @throws CookieDomainIsInvalid If the domain contains forbidden characters.
     */
    public function withDomain(string $domain): Cookie
    {
        $attributes = $this->attributes->withDomain(domain: CookieDomain::from(value: $domain));

        return clone($this, ['attributes' => $attributes]);
    }

    /**
     * Returns a copy of the Cookie with Max-Age replaced and Expires cleared.
     *
     * Max-Age and Expires are mutually exclusive in this library: setting one clears the other
     * (last-write-wins). RFC 6265 §4.1.2.2 specifies that Max-Age takes precedence over Expires
     * when both are present, so emitting both is redundant at best and conflicting at worst.
     *
     * @param int|MaxAge $seconds The replacement lifetime, in seconds or as a named MaxAge lifetime.
     * @return Cookie A new instance carrying the replaced <code>Max-Age</code> and no <code>Expires</code>.
     * @see https://www.rfc-editor.org/rfc/rfc6265#section-4.1.2.2
     */
    public function withMaxAge(int|MaxAge $seconds): Cookie
    {
        return clone($this, ['attributes' => $this->attributes->withMaxAge(maxAge: $seconds)]);
    }

    /**
     * Returns a copy of the Cookie with the <code>Partitioned</code> attribute enabled.
     *
     * The returned Cookie also has Secure set automatically. Browsers reject Partitioned
     * cookies that lack the Secure flag.
     *
     * @return Cookie A new instance carrying the <code>Partitioned</code> and <code>Secure</code> attributes.
     * @see https://developer.mozilla.org/en-US/docs/Web/Privacy/Guides/Third-party_cookies/Partitioned_cookies
     */
    public function partitioned(): Cookie
    {
        return clone($this, ['attributes' => $this->attributes->partitioned()]);
    }

    /**
     * Returns a copy of the Cookie with Expires replaced (normalized to UTC) and Max-Age cleared.
     *
     * Max-Age and Expires are mutually exclusive in this library: setting one clears the other
     * (last-write-wins). RFC 6265 §4.1.2.2 specifies that Max-Age takes precedence over Expires
     * when both are present, so emitting both is redundant at best and conflicting at worst.
     *
     * @param DateTimeInterface $expires The replacement expiration timestamp, normalized to UTC.
     * @return Cookie A new instance carrying the replaced <code>Expires</code> and no <code>Max-Age</code>.
     * @throws InvalidInstant If the timestamp falls after the year 9999, which an HTTP date cannot write.
     * @see https://www.rfc-editor.org/rfc/rfc6265#section-4.1.2.2
     */
    public function withExpires(DateTimeInterface $expires): Cookie
    {
        return clone($this, ['attributes' => $this->attributes->withExpires(expires: $expires)]);
    }

    /**
     * Returns a copy of the Cookie with the SameSite attribute replaced.
     *
     * When the supplied SameSite value is None, the returned Cookie also has Secure
     * set automatically. Browsers reject SameSite=None cookies that lack the Secure
     * flag, so enforcing it here removes a common footgun without changing the
     * cookie's effective behavior.
     *
     * @param SameSite $sameSite The replacement <code>SameSite</code> attribute.
     * @return Cookie A new instance carrying the replaced <code>SameSite</code> attribute.
     * @see https://developer.mozilla.org/en-US/docs/Web/HTTP/Headers/Set-Cookie#samesitesamesite-value
     */
    public function withSameSite(SameSite $sameSite): Cookie
    {
        return clone($this, ['attributes' => $this->attributes->withSameSite(sameSite: $sameSite)]);
    }
}
