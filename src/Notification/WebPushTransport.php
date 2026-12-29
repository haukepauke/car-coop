<?php

namespace App\Notification;

use App\Entity\PushSubscription;
use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\WebPush;
use Psr\Http\Client\ClientInterface;
use Psr\Log\NullLogger;
use Symfony\Component\HttpClient\HttpClient;
use Symfony\Component\HttpClient\NoPrivateNetworkHttpClient;
use Symfony\Component\HttpClient\Psr18Client;

final readonly class WebPushTransport implements PushTransportInterface
{
    public function __construct(private WebPushKeys $keys, private ClientInterface $client) {}

    public static function create(WebPushKeys $keys): self
    {
        // Keep capability URLs out of application HTTP traces. Never follow redirects.
        $client = HttpClient::create(['max_redirects' => 0, 'timeout' => 3, 'max_duration' => 5]);

        return new self($keys, new Psr18Client(new NoPrivateNetworkHttpClient($client)));
    }

    public static function acceptsEndpoint(string $endpoint): bool
    {
        return strlen($endpoint) <= 2048 && preg_match(
            '~\Ahttps://(?:fcm\.googleapis\.com|updates\.push\.services\.mozilla\.com|web\.push\.apple\.com|[a-z0-9-]+\.notify\.windows\.com)/[a-zA-Z0-9_./:?=&%+-]+\z~D',
            $endpoint,
        ) === 1;
    }

    public function send(PushSubscription $device, PushPayload $payload): DeliveryResult
    {
        if (!$this->keys->publicKey() || $device->platform !== 'web') {
            return DeliveryResult::Failed;
        }
        $endpoint = $this->keys->open($device->endpoint);
        if (!self::acceptsEndpoint($endpoint)) {
            return DeliveryResult::Failed;
        }

        $sender = new WebPush(['VAPID' => $this->keys->vapid()], client: $this->client, logger: new NullLogger());
        $report = $sender->sendOneNotification(
            new Subscription($endpoint, $device->publicKey, $this->keys->open($device->authSecret), 'aes128gcm'),
            json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            ['TTL' => PushPayload::TTL],
        );
        if ($report->isSubscriptionExpired()) {
            return DeliveryResult::InvalidSubscription;
        }
        if (!$report->getResponse()) {
            return DeliveryResult::Unknown;
        }

        $status = $report->getResponse()->getStatusCode();
        return $status >= 200 && $status < 300 ? DeliveryResult::Accepted : DeliveryResult::Failed;
    }
}
