<?php

namespace App\Service;

use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Absolute URLs for links that leave the app (copied by hand, or sent by mail).
 *
 * A link that someone pastes or clicks later belongs under the app's public address, so this one takes the scheme,
 * host and port of APP_HOMEPAGE_URL and the router's path (which already carries the app's base path, so the
 * homepage's own path is not added a second time). An empty or unusable APP_HOMEPAGE_URL falls back to the router's absolute URL.
 *
 * Twig: {{ public_url('app_register_invited', {hash: invitation.hash}) }} (App\Twig\PublicUrlExtension).
 */
class PublicUrl
{
    private readonly ?string $origin;

    public function __construct(
        private readonly UrlGeneratorInterface $urlGenerator,
        string $homepageUrl,
    ) {
        $this->origin = self::originOf($homepageUrl);
    }

    /** @param array<string, mixed> $parameters */
    public function generate(string $route, array $parameters = []): string
    {
        if (null === $this->origin) {
            return $this->urlGenerator->generate($route, $parameters, UrlGeneratorInterface::ABSOLUTE_URL);
        }

        return $this->origin.$this->urlGenerator->generate($route, $parameters, UrlGeneratorInterface::ABSOLUTE_PATH);
    }

    private static function originOf(string $url): ?string
    {
        $parts = parse_url(trim($url));
        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $host = (string) ($parts['host'] ?? '');
        if (!\in_array($scheme, ['http', 'https'], true) || '' === $host) {
            return null;
        }

        return $scheme.'://'.$host.(isset($parts['port']) ? ':'.$parts['port'] : '');
    }
}
