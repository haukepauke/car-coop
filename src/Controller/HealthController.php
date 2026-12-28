<?php

namespace App\Controller;

use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Liveness probe for uptime checks: answers 200 when the kernel serves requests. It touches no database, starts
 * no session (its firewall is `security: false`) and is never cached.
 */
class HealthController
{
    #[Route('/up', name: 'app_health_up', methods: ['GET', 'HEAD'])]
    public function up(): Response
    {
        $response = new Response("ok\n", Response::HTTP_OK, ['Content-Type' => 'text/plain; charset=UTF-8']);
        $response->setPrivate();
        $response->headers->addCacheControlDirective('no-store');

        return $response;
    }
}
