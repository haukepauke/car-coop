<?php

namespace App\Twig;

use App\Service\PublicUrl;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/**
 * {{ public_url(route, parameters) }}: an absolute URL under APP_HOMEPAGE_URL, for links that leave the app
 * (see App\Service\PublicUrl). Use url() for links that stay on the page that renders them.
 */
class PublicUrlExtension extends AbstractExtension
{
    public function __construct(private readonly PublicUrl $publicUrl)
    {
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('public_url', $this->publicUrl->generate(...)),
        ];
    }
}
