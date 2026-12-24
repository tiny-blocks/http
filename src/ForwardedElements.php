<?php

declare(strict_types=1);

namespace TinyBlocks\Http;

use TinyBlocks\Collection\Collection;

/**
 * Immutable, type-safe collection of the elements of a Forwarded header, the one of the closest proxy last.
 *
 * <p>Meant for logs and diagnostics. The client can forge the leading elements, so <code>first()</code> and any other
 * position counted from the start give what the client wrote. Name the hop you trust with
 * {@see Forwarded::hopFromEnd()} instead.</p>
 *
 * @extends Collection<ForwardedElement>
 */
final class ForwardedElements extends Collection
{
}
