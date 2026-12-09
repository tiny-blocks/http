<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Internal\Client\Resilience;

use TinyBlocks\Time\Exceptions\InvalidInstant;
use TinyBlocks\Time\Instant;

final readonly class HttpDate
{
    private const array MONTHS = [
        'Jan' => '01',
        'Feb' => '02',
        'Mar' => '03',
        'Apr' => '04',
        'May' => '05',
        'Jun' => '06',
        'Jul' => '07',
        'Aug' => '08',
        'Sep' => '09',
        'Oct' => '10',
        'Nov' => '11',
        'Dec' => '12'
    ];

    private const array FORMATS = [
        '/^[A-Z][a-z]{2}, (?<day>\d\d) (?<month>[A-Z][a-z]{2}) (?<year>\d{4}) (?<time>\d\d:\d\d:\d\d) GMT$/',
        '/^[A-Z][a-z]+day, (?<day>\d\d)-(?<month>[A-Z][a-z]{2})-(?<year>\d\d) (?<time>\d\d:\d\d:\d\d) GMT$/',
        '/^[A-Z][a-z]{2} (?<month>[A-Z][a-z]{2}) (?<day>[ \d]\d) (?<time>\d\d:\d\d:\d\d) (?<year>\d{4})$/'
    ];

    private function __construct(private array $parts)
    {
    }

    public static function from(string $value): ?HttpDate
    {
        foreach (HttpDate::FORMATS as $pattern) {
            if (preg_match($pattern, $value, $parts) === 1) {
                return new HttpDate(parts: $parts);
            }
        }

        return null;
    }

    public function secondsAfter(Instant $now): ?int
    {
        $template = '%04d-%s-%02dT%s+00:00';
        $dateTime = sprintf(
            $template,
            HttpDateYear::from(now: $now, digits: $this->parts['year']),
            (HttpDate::MONTHS[strval($this->parts['month'])] ?? ''),
            $this->parts['day'],
            $this->parts['time']
        );

        try {
            return (Instant::fromString(value: $dateTime)->toUnixSeconds() - $now->toUnixSeconds());
        } catch (InvalidInstant) {
            return null;
        }
    }
}
