<?php

namespace App\Tests\Scenario;

use App\Entity\User;
use App\Security\MailRouteLimiter;
use Symfony\Component\BrowserKit\Cookie;
use Symfony\Component\HttpFoundation\Request;

/**
 * Open sign-up: the routes that mail an address a stranger typed are capped per address
 * (3 per hour) and per client IP (20 per hour). Over the cap nothing is sent and the answer
 * is the same as for any other address.
 *
 * The limiter state lives in the persistent app cache (a pool that resets between requests would hide
 * the very thing under test), so every test uses its own random client IP and random addresses:
 * nothing depends on a clean cache and a rerun inside the same hour cannot collide with an earlier one.
 */
final class MailRouteRateLimitScenarioTest extends ScenarioTestCase
{
    private string $ip;
    private string $run;

    protected function setUp(): void
    {
        parent::setUp();
        $this->ip = sprintf('10.%d.%d.%d', random_int(1, 254), random_int(1, 254), random_int(1, 254));
        $this->run = bin2hex(random_bytes(4));
        $this->client->setServerParameter('REMOTE_ADDR', $this->ip);
    }

    public function testAddressBucketAllowsThreeThenRefuses(): void
    {
        $limiter = static::getContainer()->get(MailRouteLimiter::class);
        $request = Request::create('/', 'POST', server: ['REMOTE_ADDR' => $this->ip]);
        $a = "one-{$this->run}@test.local";

        self::assertTrue($limiter->accept($request, $a, MailRouteLimiter::RESET));
        self::assertTrue($limiter->accept($request, strtoupper($a) . ' ', MailRouteLimiter::RESET), 'case and padding do not make a new address');
        self::assertTrue($limiter->accept($request, $a, MailRouteLimiter::RESET));
        self::assertFalse($limiter->accept($request, $a, MailRouteLimiter::RESET));
        self::assertTrue($limiter->accept($request, "two-{$this->run}@test.local", MailRouteLimiter::RESET), 'another address from the same IP has room');
    }

    public function testExhaustingOnePurposeDoesNotBlockTheOthersForTheSameAddress(): void
    {
        $limiter = static::getContainer()->get(MailRouteLimiter::class);
        $request = Request::create('/', 'POST', server: ['REMOTE_ADDR' => $this->ip]);
        $a = "purpose-{$this->run}@test.local";

        for ($i = 0; $i < 3; ++$i) {
            self::assertTrue($limiter->accept($request, $a, MailRouteLimiter::RESET));
        }
        self::assertFalse($limiter->accept($request, $a, MailRouteLimiter::RESET));
        self::assertTrue($limiter->accept($request, $a, MailRouteLimiter::VERIFY), 'verification mail is a separate budget');
    }

    public function testAClientRefusedOnItsIpSpendsNoAddressBudget(): void
    {
        $limiter = static::getContainer()->get(MailRouteLimiter::class);
        $blocked = Request::create('/', 'POST', server: ['REMOTE_ADDR' => $this->ip]);
        for ($i = 0; $i < 20; ++$i) {
            $limiter->accept($blocked, "pad-$i-{$this->run}@test.local", MailRouteLimiter::VERIFY);
        }
        $victim = "victim-{$this->run}@test.local";
        for ($i = 0; $i < 10; ++$i) {
            self::assertFalse($limiter->accept($blocked, $victim, MailRouteLimiter::RESET), 'the blocked client is refused');
        }

        // the victim, from another IP, still has the whole address budget
        $other = Request::create('/', 'POST', server: ['REMOTE_ADDR' => '192.0.2.' . random_int(1, 254)]);
        for ($i = 0; $i < 3; ++$i) {
            self::assertTrue($limiter->accept($other, $victim, MailRouteLimiter::RESET), "victim request $i");
        }
    }

    public function testIpBucketAllowsTwentyThenRefusesEvenForNewAddresses(): void
    {
        $limiter = static::getContainer()->get(MailRouteLimiter::class);
        $request = Request::create('/', 'POST', server: ['REMOTE_ADDR' => $this->ip]);

        for ($i = 0; $i < 20; ++$i) {
            self::assertTrue($limiter->accept($request, "ip-$i-{$this->run}@test.local", MailRouteLimiter::VERIFY), "request $i");
        }
        self::assertFalse($limiter->accept($request, "fresh-{$this->run}@test.local", MailRouteLimiter::VERIFY));
        $other = Request::create('/', 'POST', server: ['REMOTE_ADDR' => '192.0.2.' . random_int(1, 254)]);
        self::assertTrue($limiter->accept($other, "fresh-{$this->run}@test.local", MailRouteLimiter::VERIFY), 'a different client is unaffected');
    }

    public function testResendVerificationStopsMailingAfterThreeRequestsForOneAddress(): void
    {
        $email = "unverified-{$this->run}@test.local";
        $this->createUser($email, verified: false);
        $token = $this->resendToken();

        $sent = $locations = [];
        for ($i = 0; $i < 5; ++$i) {
            $this->client->request('POST', '/register/resend-verification', ['email' => $email, '_token' => $token]);
            $sent[] = count(self::getMailerMessages());
            $locations[] = $this->client->getResponse()->headers->get('Location');
        }

        self::assertSame([1, 1, 1, 0, 0], $sent, 'five requests, three mails');
        self::assertSame(['/register/check-email'], array_values(array_unique($locations)), 'over the cap the answer must not differ');
    }

    public function testForgedForwardedForFromAnUntrustedPeerIsIgnored(): void
    {
        // No proxy is trusted in the test env: the peer address decides whatever X-Forwarded-For says, so
        // rotating that header must not give each request its own per-IP bucket (cap: 20 per hour).
        for ($i = 0; $i < 22; ++$i) {
            $this->createUser("forge-$i-{$this->run}@test.local", verified: false);
        }
        $token = $this->resendToken();

        $sent = [];
        for ($i = 0; $i < 22; ++$i) {
            $this->client->request('POST', '/register/resend-verification', [
                'email' => "forge-$i-{$this->run}@test.local",
                '_token' => $token,
            ], [], ['HTTP_X_FORWARDED_FOR' => "203.0.113.$i"]);
            $sent[] = count(self::getMailerMessages());
        }

        self::assertSame(20, array_sum($sent), 'the 21st and 22nd request are refused though each claims a new IP');
        self::assertSame([0, 0], array_slice($sent, 20));
    }

    public function testPasswordResetOverTheIpCapSendsNothingAndAnswersTheSame(): void
    {
        $email = "reset-{$this->run}@test.local";
        $this->createUser($email);
        $this->exhaustIpBucket();

        $crawler = $this->client->request('GET', '/en/reset-password');
        $this->ageRegistrationFormSession();
        $form = $crawler->filterXPath('//form')->form(['reset_password_request_form[email]' => $email]);
        $this->client->submit($form);

        self::assertEmailCount(0);
        $this->assertResponseRedirects('/en/reset-password/check-email');
    }

    public function testRegistrationOverTheIpCapIsRefusedWith429(): void
    {
        $email = "signup-{$this->run}@test.local";
        $this->exhaustIpBucket();

        $crawler = $this->client->request('GET', '/en/register');
        $this->ageRegistrationFormSession();
        $form = $crawler->filterXPath('//form')->form([
            'registration_form[email]' => $email,
            'registration_form[name]' => 'Limit Test',
            'registration_form[locale]' => 'en',
            'registration_form[plainPassword]' => 'ScenarioPass123!',
            'registration_form[agreeTerms]' => 1,
            'registration_form[website]' => '',
        ]);
        $this->client->submit($form);

        $this->assertResponseStatusCodeSame(429);
        self::assertEmailCount(0);
        self::assertNull($this->em()->getRepository(User::class)->findOneBy(['email' => $email]));
    }

    /** A session that already holds an address, so the check-email page renders the resend form with its CSRF token. */
    private function resendToken(): string
    {
        $session = static::getContainer()->get('session.factory')->createSession();
        $session->set('check_email_address', 'someone@test.local');
        $session->save();
        $this->client->getCookieJar()->set(new Cookie($session->getName(), $session->getId()));

        $crawler = $this->client->request('GET', '/register/check-email');

        return (string) $crawler->filterXPath('//form[@action="/register/resend-verification"]//input[@name="_token"]')->attr('value');
    }

    private function exhaustIpBucket(): void
    {
        $limiter = static::getContainer()->get(MailRouteLimiter::class);
        $request = Request::create('/', 'POST', server: ['REMOTE_ADDR' => $this->ip]);
        for ($i = 0; $i < 20; ++$i) {
            $limiter->accept($request, "burn-$i-{$this->run}@test.local", MailRouteLimiter::VERIFY);
        }
    }
}
