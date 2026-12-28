<?php

declare(strict_types=1);

namespace TinyBlocks\Http\Client;

use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\StreamFactoryInterface;
use Psr\Http\Message\UriFactoryInterface;
use TinyBlocks\Http\Exceptions\HeaderNameIsInvalid;
use TinyBlocks\Http\Internal\Client\DroppedHeaders;
use TinyBlocks\Http\Internal\Client\RedirectedRequest;
use TinyBlocks\Http\Internal\Client\RedirectingClient;
use TinyBlocks\Http\Internal\Client\RedirectSchemes;

/**
 * Opt-in policy that follows 301, 302, 303, 307 and 308 redirects up to a number of hops.
 *
 * <p>The policy is applied to a PSR-18 client as a decorator. Apply it to the client that talks to
 * the network, beneath every decorator that sets headers, such as {@see HeaderSettingClient}, so
 * that each hop leaves through the policy and no credential set by an outer layer reaches another
 * origin.</p>
 *
 * <p>A relative <code>Location</code> is resolved against the URL of the request that was redirected,
 * following RFC 3986, and an absolute one is the next target once normalized the same way: dot segments
 * removed and the fragment dropped. No reference to a redirect response is kept, so it is released
 * before the next hop is sent, and when the limit or a refused target is raised. Its stream closes once
 * nothing else references it, so a body that the final response shares stays open. A 303 is followed
 * with a GET without a body and without the headers that describe one, unless the request was a HEAD.
 * Every other redirect keeps the method and the body, and is returned unfollowed when that body cannot
 * be rewound. The <code>Authorization</code>, <code>Proxy-Authorization</code> and <code>Cookie</code>
 * headers are dropped when the target leaves the origin of the request, whichever layer set them.</p>
 *
 * <p><strong>Every other header, and the body unless it is a 303, reaches the new origin.</strong> Name a
 * header that carries a credential of your own, such as <code>X-Api-Key</code>, through
 * {@see RedirectPolicy::withCredentialHeaders()}. A redirect from https to http is followed unless
 * {@see RedirectPolicy::withoutDowngrade()} or {@see RedirectPolicy::httpsOnly()} refuses it.</p>
 *
 * <p>A redirect beyond the last hop allowed raises {@see RedirectLimitExceeded}, and a target that is
 * not an absolute <code>http</code> or <code>https</code> URL, or not <code>https</code> for an
 * https-only policy, raises {@see RedirectTargetRefused}. So does a redirect whose <code>Location</code>
 * lines name different targets. A redirect without a <code>Location</code> is returned as the response.</p>
 *
 * @see https://www.rfc-editor.org/rfc/rfc9110#section-15.4
 */
final readonly class RedirectPolicy
{
    private function __construct(
        private int $maxHops,
        private RedirectSchemes $schemes,
        private DroppedHeaders $credentials
    ) {
    }

    /**
     * Creates a RedirectPolicy that follows up to the given number of hops, over http and https.
     *
     * @param int $maxHops The number of redirects followed for a single request. Values below one follow none,
     *                     and a redirect then raises RedirectLimitExceeded.
     * @return RedirectPolicy The created instance.
     */
    public static function upTo(int $maxHops): RedirectPolicy
    {
        return new RedirectPolicy(
            maxHops: $maxHops,
            schemes: RedirectSchemes::HTTP_AND_HTTPS,
            credentials: DroppedHeaders::credentials()
        );
    }

    /**
     * Returns a PSR-18 client that sends through the given one and follows redirects under this policy.
     *
     * @param ClientInterface $client The client each hop is sent through, the one closest to the network.
     * @param UriFactoryInterface&StreamFactoryInterface $factory The PSR-17 factory used to build the URI of
     *                                                            each target and the empty body of a 303.
     * @return ClientInterface A client following redirects under this policy.
     */
    public function applyTo(
        ClientInterface $client,
        UriFactoryInterface&StreamFactoryInterface $factory
    ): ClientInterface {
        return new RedirectingClient(
            client: $client,
            maxHops: $this->maxHops,
            redirected: RedirectedRequest::using(
                factory: $factory,
                schemes: $this->schemes,
                credentials: $this->credentials
            )
        );
    }

    /**
     * Returns a copy of the RedirectPolicy that follows https targets only.
     *
     * @return RedirectPolicy A new instance refusing every target that is not https.
     */
    public function httpsOnly(): RedirectPolicy
    {
        return clone($this, ['schemes' => RedirectSchemes::HTTPS_ONLY]);
    }

    /**
     * Returns a copy of the RedirectPolicy that never goes from https to http.
     *
     * <p>A redirect from http may still lead to either scheme. An https-only policy stays https-only.</p>
     *
     * @return RedirectPolicy A new instance refusing an http target once the request went over https.
     */
    public function withoutDowngrade(): RedirectPolicy
    {
        return clone($this, ['schemes' => $this->schemes->withoutDowngrade()]);
    }

    /**
     * Returns a copy of the RedirectPolicy that drops more headers when a redirect leaves the origin of the request.
     *
     * <p>They are added to <code>Authorization</code>, <code>Cookie</code>, <code>Proxy-Authorization</code> and to
     * the names given by an earlier call.</p>
     *
     * @param string ...$names The names of the headers carrying a credential, matched without regard to case.
     * @return RedirectPolicy A new instance keeping those headers within the origin of the request.
     * @throws HeaderNameIsInvalid If a name violates RFC 9110 token rules.
     */
    public function withCredentialHeaders(string ...$names): RedirectPolicy
    {
        return clone($this, ['credentials' => $this->credentials->with(...$names)]);
    }
}
