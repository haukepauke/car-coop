<?php

namespace App\Service;

use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

final class ReleaseChecker
{
    private const LATEST_RELEASE = 'https://api.github.com/repos/haukepauke/car-coop/releases/latest';

    public function __construct(
        private readonly HttpClientInterface $client,
        private readonly CacheInterface $cache,
    ) {}

    /** @return array{tag: string, updateAvailable: bool}|null Null when the check is inconclusive. */
    public function check(string $installed): ?array
    {
        $current = self::version($installed);
        if ($current === null) {
            return null;
        }

        $tag = $this->cache->get('car_coop.latest_release', function (ItemInterface $item): ?string {
            $item->expiresAfter(300);
            try {
                $release = $this->client->request('GET', self::LATEST_RELEASE, [
                    'headers' => ['User-Agent' => 'Car-Coop', 'Accept' => 'application/vnd.github+json'],
                    'max_duration' => 2,
                ])->toArray();
            } catch (ExceptionInterface) {
                return null;
            }

            $tag = $release['tag_name'] ?? null;
            if (!is_string($tag) || self::version($tag) === null || !empty($release['draft']) || !empty($release['prerelease'])) {
                return null;
            }

            $item->expiresAfter(3600);

            return $tag;
        });

        if ($tag === null) {
            return null;
        }

        return [
            'tag' => $tag,
            'updateAvailable' => version_compare(self::version($tag), $current, '>'),
        ];
    }

    private static function version(string $tag): ?string
    {
        // Car Coop has used both v1.0.2 and v.1.3.0.
        return preg_match('/^(?:v\.?)?(\d+\.\d+(?:\.\d+)?)$/D', $tag, $matches) ? $matches[1] : null;
    }
}
