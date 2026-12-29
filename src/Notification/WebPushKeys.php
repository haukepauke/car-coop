<?php

namespace App\Notification;

use Minishlink\WebPush\VAPID;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

final readonly class WebPushKeys
{
    private array $keys;

    public function __construct(
        #[Autowire('%env(default::WEB_PUSH_KEYS)%')]
        #[\SensitiveParameter] ?string $encoded,
        private string $mailerFromEmail,
    ) {
        $this->keys = $encoded ? json_decode(base64_decode($encoded, true), true, flags: JSON_THROW_ON_ERROR) : [];
    }

    public static function generate(): string
    {
        return base64_encode(json_encode(VAPID::createVapidKeys() + [
            'storage' => base64_encode(random_bytes(SODIUM_CRYPTO_SECRETBOX_KEYBYTES)),
        ], JSON_THROW_ON_ERROR));
    }

    public function publicKey(): ?string
    {
        return $this->keys['publicKey'] ?? null;
    }

    public function vapid(): array
    {
        return [
            'subject' => 'mailto:'.$this->mailerFromEmail,
            'publicKey' => $this->keys['publicKey'],
            'privateKey' => $this->keys['privateKey'],
        ];
    }

    public function seal(#[\SensitiveParameter] string $value): string
    {
        $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        return base64_encode($nonce.sodium_crypto_secretbox($value, $nonce, base64_decode($this->keys['storage'])));
    }

    public function open(string $encoded): string
    {
        $data = base64_decode($encoded, true);
        $nonce = substr($data, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        $value = sodium_crypto_secretbox_open(substr($data, strlen($nonce)), $nonce, base64_decode($this->keys['storage']));
        if ($value === false) {
            throw new \RuntimeException('Cannot open Web Push credentials.');
        }

        return $value;
    }
}
