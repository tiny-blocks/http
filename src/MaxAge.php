<?php

declare(strict_types=1);

namespace TinyBlocks\Http;

/**
 * Common lifetimes, in seconds, for the Cache-Control max-age and stale-if-error directives and the Max-Age cookie
 * attribute.
 *
 * <p>Wherever a lifetime is accepted, a plain number of seconds is accepted as well, so any other value
 * remains possible.</p>
 *
 * @see https://www.rfc-editor.org/rfc/rfc9111#section-5.2.2.1
 * @see https://www.rfc-editor.org/rfc/rfc6265#section-4.1.2.2
 * @see https://www.rfc-editor.org/rfc/rfc5861#section-4
 */
enum MaxAge: int
{
    case ONE_MINUTE = 60;
    case FIVE_MINUTES = 300;
    case TEN_MINUTES = 600;
    case ONE_HOUR = 3600;
    case ONE_DAY = 86400;
    case ONE_WEEK = 604800;
    case THIRTY_DAYS = 2592000;
    case ONE_YEAR = 31536000;
}
