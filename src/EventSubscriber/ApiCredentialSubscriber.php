<?php

namespace App\EventSubscriber;

use App\Entity\User;
use Lexik\Bundle\JWTAuthenticationBundle\Event\JWTAuthenticatedEvent;
use Lexik\Bundle\JWTAuthenticationBundle\Event\JWTCreatedEvent;
use Lexik\Bundle\JWTAuthenticationBundle\Events;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\Security\Core\Exception\BadCredentialsException;

final class ApiCredentialSubscriber implements EventSubscriberInterface
{
    public static function getSubscribedEvents(): array
    {
        return [
            Events::JWT_CREATED => 'onCreated',
            Events::JWT_AUTHENTICATED => 'onAuthenticated',
        ];
    }

    public function onCreated(JWTCreatedEvent $event): void
    {
        $user = $event->getUser();
        if ($user instanceof User) {
            $data = $event->getData();
            $data['account_id'] = $user->getId();
            $data['credential_version'] = $user->getCredentialVersion();
            $event->setData($data);
        }
    }

    public function onAuthenticated(JWTAuthenticatedEvent $event): void
    {
        $user = $event->getToken()->getUser();
        $data = $event->getPayload();
        // An old email can later belong to a different account.
        if (!$user instanceof User || !$user->isVerified() || !$user->isActive()
            || ($data['account_id'] ?? null) !== $user->getId()
            || ($data['credential_version'] ?? null) !== $user->getCredentialVersion()) {
            throw new BadCredentialsException();
        }
    }
}
