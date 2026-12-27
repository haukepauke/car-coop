<?php

namespace App\Tests\Unit\Migrations;

use PHPUnit\Framework\TestCase;

/**
 * The migrations that set the default of user.theme_preference form a chain in version order: each one's down() must
 * put back the default the migration before it set in up(). Upstream's migrations restore upstream's own earlier
 * defaults, which is wrong where the fork set a different one in between.
 */
final class ThemeDefaultMigrationChainTest extends TestCase
{
    public function testEachDownRestoresThePreviousDefault(): void
    {
        $chain = $this->themeDefaultChain();
        self::assertGreaterThanOrEqual(2, count($chain), 'the theme default migrations are not found');

        for ($i = 1; $i < count($chain); ++$i) {
            [$version, , $down] = $chain[$i];
            [$previous, $previousUp] = $chain[$i - 1];
            self::assertSame(
                $previousUp,
                $down,
                sprintf('%s down() sets the default to %s, but %s left it at %s', $version, var_export($down, true), $previous, $previousUp)
            );
        }
    }

    public function testTheLastDefaultIsTheForksAuto(): void
    {
        $chain = $this->themeDefaultChain();
        self::assertSame('auto', end($chain)[1]);
    }

    /**
     * @return list<array{0: string, 1: string, 2: ?string}> version, default set by up(), default set by down()
     */
    private function themeDefaultChain(): array
    {
        $files = glob(dirname(__DIR__, 3).'/migrations/Version*.php');
        sort($files, SORT_STRING);

        $chain = [];
        foreach ($files as $file) {
            $code = (string) file_get_contents($file);
            $up = $this->defaultIn($this->body($code, 'up'));
            if ($up === null) {
                continue;
            }
            $chain[] = [basename($file, '.php'), $up, $this->defaultIn($this->body($code, 'down'))];
        }

        return $chain;
    }

    private function body(string $code, string $method): string
    {
        if (!preg_match('/function '.$method.'\s*\(.*?\{(.*?)(?=\n    public function |\n}\s*$)/s', $code, $m)) {
            return '';
        }

        return $m[1];
    }

    private function defaultIn(string $body): ?string
    {
        $found = null;
        foreach (preg_split('/\R/', $body) as $line) {
            if (str_contains($line, 'theme_preference') && preg_match("/DEFAULT '([a-z]+)'/", $line, $m)) {
                $found = $m[1];
            }
        }

        return $found;
    }
}
