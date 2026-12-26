<?php

namespace App\Service;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

final class ServerConfiguration
{
    public function __construct(
        #[Autowire('%kernel.project_dir%')] private readonly string $projectDir,
        #[Autowire('%app.release%')] private readonly string $release,
        private readonly ReleaseChecker $releaseChecker,
    ) {}

    public function details(): array
    {
        return [
            'release' => $this->release,
            'releaseStatus' => $this->releaseChecker->check($this->release),
            'phpVersion' => PHP_VERSION,
            'extensions' => $this->requiredExtensions(),
        ];
    }

    /** @return array<string, bool> Extension name => loaded in the web runtime. */
    private function requiredExtensions(): array
    {
        // The image and database drivers are deployment requirements outside Composer.
        $requirements = array_fill_keys(['ext-gd', 'ext-imagick', 'ext-intl', 'ext-pdo', 'ext-pdo_mysql'], '*');
        $lockFile = $this->projectDir.'/composer.lock';
        $lock = json_decode(file_get_contents($lockFile), true, flags: JSON_THROW_ON_ERROR);
        $requirements += $lock['platform'];
        foreach ($lock['packages'] as $package) {
            $requirements += $package['require'] ?? [];
        }
        $extensions = [];
        foreach (array_keys($requirements) as $requirement) {
            if (str_starts_with($requirement, 'ext-')) {
                $name = substr($requirement, 4);
                $extensions[$name] = extension_loaded($name);
            }
        }
        ksort($extensions);
        asort($extensions); // Missing first, alphabetical within each group.

        return $extensions;
    }
}
