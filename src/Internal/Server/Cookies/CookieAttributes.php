<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Internal\Server\Cookies;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use TinyBlocks\Http\Internal\MaxAgeSeconds;
use TinyBlocks\Http\MaxAge;
use TinyBlocks\Http\SameSite;

final readonly class CookieAttributes
{
    private const array EXPIRED = [
        'Max-Age' => 'Max-Age=0',
        'Expires' => 'Expires=Thu, 01 Jan 1970 00:00:00 GMT'
    ];
    private const string EXPIRES_FORMAT = 'D, d M Y H:i:s \G\M\T';
    private const array ABSENT_IN_HEADER_ORDER = [
        'Max-Age'     => null,
        'Expires'     => null,
        'Path'        => null,
        'Domain'      => null,
        'Secure'      => null,
        'HttpOnly'    => null,
        'SameSite'    => null,
        'Partitioned' => null
    ];

    private function __construct(private array $attributes)
    {
    }

    public static function none(): CookieAttributes
    {
        return new CookieAttributes(attributes: CookieAttributes::ABSENT_IN_HEADER_ORDER);
    }

    public function secure(): CookieAttributes
    {
        return new CookieAttributes(attributes: [...$this->attributes, 'Secure' => 'Secure']);
    }

    public function expired(): CookieAttributes
    {
        return new CookieAttributes(attributes: [...$this->attributes, ...CookieAttributes::EXPIRED]);
    }

    public function toArray(): array
    {
        return array_filter($this->attributes);
    }

    public function httpOnly(): CookieAttributes
    {
        return new CookieAttributes(attributes: [...$this->attributes, 'HttpOnly' => 'HttpOnly']);
    }

    public function withPath(CookiePath $path): CookieAttributes
    {
        $template = 'Path=%s';

        return new CookieAttributes(attributes: [
            ...$this->attributes,
            'Path' => sprintf($template, $path->toString())
        ]);
    }

    public function withDomain(CookieDomain $domain): CookieAttributes
    {
        $template = 'Domain=%s';

        return new CookieAttributes(attributes: [
            ...$this->attributes,
            'Domain' => sprintf($template, $domain->toString())
        ]);
    }

    public function withMaxAge(int|MaxAge $maxAge): CookieAttributes
    {
        $template = 'Max-Age=%d';

        return new CookieAttributes(attributes: [
            ...$this->attributes,
            'Max-Age' => sprintf($template, MaxAgeSeconds::of(maxAge: $maxAge)),
            'Expires' => null
        ]);
    }

    public function partitioned(): CookieAttributes
    {
        return new CookieAttributes(attributes: [
            ...$this->attributes,
            'Secure'      => 'Secure',
            'Partitioned' => 'Partitioned'
        ]);
    }

    public function withExpires(DateTimeInterface $expires): CookieAttributes
    {
        $template = 'Expires=%s';
        $expiresInUtc = DateTimeImmutable::createFromInterface($expires)->setTimezone(new DateTimeZone('UTC'));

        return new CookieAttributes(attributes: [
            ...$this->attributes,
            'Max-Age' => null,
            'Expires' => sprintf($template, $expiresInUtc->format(CookieAttributes::EXPIRES_FORMAT))
        ]);
    }

    public function withSameSite(SameSite $sameSite): CookieAttributes
    {
        $template = 'SameSite=%s';
        $attributes = [...$this->attributes, 'SameSite' => sprintf($template, $sameSite->value)];

        return new CookieAttributes(
            attributes: $sameSite === SameSite::NONE ? [...$attributes, 'Secure' => 'Secure'] : $attributes
        );
    }
}
