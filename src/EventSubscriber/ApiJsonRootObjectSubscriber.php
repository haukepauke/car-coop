<?php

namespace App\EventSubscriber;

use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * GHSA-f4fw-x2vr-6r6w: api-platform/core before 4.4.13 accepts a bare JSON string as the body of a write and resolves
 * it as the IRI of an existing item, which it loads without that item's Get security and hands to the operation as
 * its data (a create processor then rewrites the existing row). The fixed release refuses any root that is not an
 * object; 4.4.13 needs Symfony 7.4, so this app (Symfony 6.4) applies the same rule itself: a JSON write to an API
 * Platform operation whose root is not an object answers 400 before API Platform reads or deserializes anything. IRIs stay valid for relations.
 * Remove once api-platform/core is at 4.4.13 or later.
 */
final class ApiJsonRootObjectSubscriber implements EventSubscriberInterface
{
    private const WRITE_METHODS = ['POST', 'PUT', 'PATCH'];

    public static function getSubscribedEvents(): array
    {
        // After the firewall (8), before API Platform's read (4) and deserialize (2) listeners.
        return [KernelEvents::REQUEST => ['onKernelRequest', 5]];
    }

    public function onKernelRequest(RequestEvent $event): void
    {
        $request = $event->getRequest();
        if (!$event->isMainRequest()
            || !\in_array($request->getMethod(), self::WRITE_METHODS, true)
            // The same attribute API Platform's read and deserialize listeners act on; set by the router from the
            // decoded path, so an encoded path (/%61pi/..., /api%2F...) cannot slip past a raw prefix test.
            || !$request->attributes->has('_api_resource_class')
            || !str_contains(strtolower((string) $request->headers->get('Content-Type')), 'json')) {
            return;
        }

        $content = trim($request->getContent());
        if ('' === $content) {
            return;
        }

        try {
            $root = json_decode($content, false, 512, \JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return; // malformed JSON: API Platform answers it with its own 400
        }

        if (!\is_object($root)) {
            throw new BadRequestHttpException('The request body must be a JSON object.');
        }
    }
}
