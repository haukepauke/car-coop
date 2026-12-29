<?php

namespace App\Tests\Scenario;

use App\Entity\PushPreference;
use App\Entity\PushSubscription;
use App\Notification\DeliveryResult;
use App\Notification\NotificationType;
use App\Notification\PushPayload;
use App\Notification\WebPushKeys;
use App\Notification\WebPushTransport;
use Minishlink\WebPush\VAPID;
use Nyholm\Psr7\Response;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;

final class WebPushScenarioTest extends ScenarioTestCase
{
    private ?string $previous;
    private WebPushKeys $keys;

    protected function setUp(): void
    {
        $this->previous = $_SERVER['WEB_PUSH_KEYS'] ?? null;
        $_SERVER['WEB_PUSH_KEYS'] = WebPushKeys::generate();
        $this->keys = new WebPushKeys($_SERVER['WEB_PUSH_KEYS'], 'test@example.org');
        parent::setUp();
    }

    protected function tearDown(): void
    {
        if ($this->previous === null) {
            unset($_SERVER['WEB_PUSH_KEYS']);
        } else {
            $_SERVER['WEB_PUSH_KEYS'] = $this->previous;
        }
        parent::tearDown();
    }

    private function settings(): string
    {
        $page = $this->client->request('GET', '/admin/push');
        self::assertResponseIsSuccessful();
        self::assertSame($this->keys->publicKey(), $page->filterXPath('//form[@id="push-browser"]')->attr('data-key'));
        self::assertStringNotContainsString($this->keys->vapid()['privateKey'], $this->client->getResponse()->getContent());

        return $page->filterXPath('//form[@id="push-browser"]//input[@name="_token"]')->attr('value');
    }

    private function data(): array
    {
        return [
            '_token' => $this->settings(), 'name' => 'Phone',
            'endpoint' => 'https://fcm.googleapis.com/fcm/send/random-token',
            'p256dh' => VAPID::createVapidKeys()['publicKey'],
            'auth' => rtrim(strtr(base64_encode(random_bytes(16)), '+/', '-_'), '='),
        ];
    }

    public function testRegistrationRotationPreferencesAndLogout(): void
    {
        $user = $this->createUser('user@example.org');
        $this->createCarMembership($user);
        $this->client->loginUser($user);
        $data = $this->data();
        $this->client->request('POST', '/admin/push/subscribe', ['_token' => ''] + $data);
        self::assertResponseStatusCodeSame(403);
        foreach (['http://127.0.0.1/x', 'https://fcm.googleapis.com@localhost/a', 'https://example.org/a'] as $bad) {
            $this->client->request('POST', '/admin/push/subscribe', ['endpoint' => $bad] + $data);
            self::assertResponseStatusCodeSame(422);
        }
        foreach (['first', 'second'] as $suffix) {
            $this->client->request('POST', '/admin/push/subscribe', ['endpoint' => $data['endpoint'].$suffix] + $data);
            self::assertResponseStatusCodeSame(204);
            $devices = $this->em()->getRepository(PushSubscription::class)->findAll();
            self::assertCount(1, $devices);
            self::assertSame($data['endpoint'].$suffix, $this->keys->open($devices[0]->endpoint));
            self::assertSame($data['auth'], $this->keys->open($devices[0]->authSecret));
            $id ??= $devices[0]->installationId;
            self::assertSame($id, $devices[0]->installationId);
        }

        $token = $this->settings();
        self::assertStringContainsString('Phone', $this->client->getCrawler()->filterXPath('//form[@id="push-remove-current"]')->text());
        $this->client->request('POST', '/admin/push/preferences', [
            '_token' => $token, 'enabled' => ['booking.created'], 'own' => ['booking.created'],
        ]);
        self::assertResponseRedirects('/admin/push');
        $this->client->followRedirect();
        self::assertCount(2, $this->client->getCrawler()->filterXPath('//input[@checked]'));
        self::assertSame(7, $this->em()->getRepository(PushPreference::class)->count([]));
        $this->client->submit($this->client->getCrawler()->filterXPath('//form[@id="logout-form"]')->form());
        self::assertResponseRedirects();
        self::assertSame(0, $this->em()->getRepository(PushSubscription::class)->count([]));
    }

    public function testDevicesAreScopedToTheirOwnerAndNavigationChecksMembership(): void
    {
        $owner = $this->createUser('owner@example.org');
        [$car] = $this->createCarMembership($owner);
        $other = $this->createUser('other@example.org');
        $this->createCarMembership($other, 'Other car');
        $this->client->loginUser($owner);
        $data = $this->data();
        $this->client->request('POST', '/admin/push/subscribe', $data);
        self::assertResponseStatusCodeSame(204);
        $device = $this->em()->getRepository(PushSubscription::class)->findAll()[0];
        $path = '/admin/push/open/'.$car->getId().'/board';
        $this->client->request('GET', $path);
        self::assertResponseRedirects('/admin/messages');
        $this->client->restart();
        $this->client->loginUser($other);
        $token = $this->settings();
        self::assertCount(0, $this->client->getCrawler()->filterXPath('//form[@id="push-remove-current"]'));
        $this->client->request('POST', '/admin/push/remove/'.$device->installationId, ['_token' => $token]);
        self::assertSame(1, $this->em()->getRepository(PushSubscription::class)->count([]));
        $this->client->request('POST', '/admin/push/subscribe', ['_token' => $token] + $data);
        self::assertResponseStatusCodeSame(409);
        $this->client->request('GET', $path);
        self::assertResponseRedirects('/admin/car/show');
    }

    public function testLoginWithAnotherAccountRevokesPreviousBrowserRegistration(): void
    {
        $owner = $this->createUser('owner@example.org');
        $this->createCarMembership($owner);
        $other = $this->createUser('other@example.org');
        $this->createCarMembership($other, 'Other car');
        $this->client->loginUser($owner);
        $data = $this->data();
        $this->client->request('POST', '/admin/push/subscribe', $data);
        self::assertResponseStatusCodeSame(204);
        $cookie = $this->client->getCookieJar()->get('carcoop_push');
        $this->client->restart();
        $this->client->getCookieJar()->set($cookie);
        $this->loginThroughForm('other@example.org', 'ScenarioPass123!');
        self::assertResponseRedirects();
        self::assertSame(0, $this->em()->getRepository(PushSubscription::class)->count([]));
    }

    public function testRealEncryptionVapidAndImmediateDeliveryWithMockHttp(): void
    {
        $this->client->loginUser($this->createUser('user@example.org'));
        $data = $this->data();
        $this->client->request('POST', '/admin/push/subscribe', $data);
        self::assertResponseStatusCodeSame(204);
        $device = $this->em()->getRepository(PushSubscription::class)->findAll()[0];
        $payload = new PushPayload('id', NotificationType::BookingUpdated, time(), time() + 60, 'Private title', 'Private text', []);
        $http = $this->createMock(ClientInterface::class);
        $http->expects(self::exactly(3))->method('sendRequest')->with(self::callback(function (RequestInterface $request) use ($data) {
            self::assertSame($data['endpoint'], (string) $request->getUri());
            self::assertSame('0', $request->getHeaderLine('TTL'));
            self::assertSame('aes128gcm', $request->getHeaderLine('Content-Encoding'));
            self::assertStringStartsWith('vapid ', $request->getHeaderLine('Authorization'));
            self::assertStringNotContainsString('Private', (string) $request->getBody());
            return true;
        }))->willReturn(new Response(201), new Response(410), new Response(302));
        $sender = new WebPushTransport($this->keys, $http);
        self::assertSame(DeliveryResult::Accepted, $sender->send($device, $payload));
        self::assertSame(DeliveryResult::InvalidSubscription, $sender->send($device, $payload));
        self::assertSame(DeliveryResult::Failed, $sender->send($device, $payload));
    }
}
