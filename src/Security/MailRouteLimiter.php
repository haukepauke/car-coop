<?php

namespace App\Security;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;

/**
 * Caps the routes that send mail to an address a stranger typed: sign-up, resend verification
 * and password reset. Two buckets: per client IP (shared by the three routes) and per target
 * address and purpose (so one inbox cannot be flooded from many IPs, and exhausting the reset
 * budget of an address does not also block its verification mail). Both must have room.
 *
 * A client already refused on its IP never spends an address budget, so a blocked client cannot
 * keep burning other people's budgets. An address budget can still be spent by any client that
 * has IP room (3 mails per purpose per hour); that only delays a NEW mail, links already sent keep working.
 */
final class MailRouteLimiter
{
    public const SIGNUP = 'signup';
    public const VERIFY = 'verify';
    public const RESET = 'reset';

    public function __construct(
        private readonly RateLimiterFactoryInterface $mailIpLimiter,
        private readonly RateLimiterFactoryInterface $mailAddressLimiter,
    ) {
    }

    public function accept(Request $request, string $email, string $purpose): bool
    {
        if (!$this->mailIpLimiter->create((string) ($request->getClientIp() ?? 'unknown'))->consume()->isAccepted()) {
            return false;
        }

        return $this->mailAddressLimiter->create($purpose . ':' . hash('sha256', strtolower(trim($email))))->consume()->isAccepted();
    }
}
