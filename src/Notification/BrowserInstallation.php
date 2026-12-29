<?php

namespace App\Notification;

use App\Entity\User;
use Doctrine\DBAL\Connection;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Http\Event\LoginSuccessEvent;
use Symfony\Component\Security\Http\Event\LogoutEvent;

final readonly class BrowserInstallation
{
    private const COOKIE = 'carcoop_push';

    public function __construct(private Connection $db) {}

    /** @return array{string, Cookie} */
    public function registration(Request $request): array
    {
        $token = $request->cookies->get(self::COOKIE, '');
        if (!preg_match('/^[a-f0-9]{64}$/D', $token)) {
            $token = bin2hex(random_bytes(32));
        }

        $cookie = Cookie::create(self::COOKIE, $token, '+365 days', '/', null, $request->isSecure(), true, false, 'lax');

        return [$this->installationId($token), $cookie];
    }

    private function installationId(string $token): string
    {
        return substr(hash('sha256', $token), 0, 32);
    }

    public function id(Request $request): ?string
    {
        $token = $request->cookies->get(self::COOKIE);
        return $token ? $this->installationId($token) : null;
    }

    #[AsEventListener(dispatcher: 'security.event_dispatcher.main')]
    public function onLogout(LogoutEvent $event): void
    {
        $user = $event->getToken()?->getUser();
        $id = $this->id($event->getRequest());
        if ($user instanceof User && $id) {
            $this->db->delete('push_subscription', ['installation_id' => $id, 'user_id' => $user->getId(), 'platform' => 'web']);
        }
    }

    #[AsEventListener(dispatcher: 'security.event_dispatcher.main')]
    public function onLogin(LoginSuccessEvent $event): void
    {
        if ($id = $this->id($event->getRequest())) {
            $this->db->executeStatement(
                "DELETE FROM push_subscription WHERE installation_id = ? AND platform = 'web' AND user_id <> ?",
                [$id, $event->getUser()->getId()],
            );
        }
    }
}
