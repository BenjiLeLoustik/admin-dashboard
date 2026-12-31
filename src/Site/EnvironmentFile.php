<?php

declare(strict_types=1);

namespace App\Site;

use FilesystemIterator;
use NeoPHP\Package\Dotenv\DotenvManagerInterface;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Throwable;

/** The .env.local of a site: its settings and secrets, never in Git. */
class EnvironmentFile
{
    private const NAME = '/.env.local';

    private const MAX_LENGTH = 65536;

    public function __construct(private DotenvManagerInterface $dotenv)
    {
    }

    public function read(string $path): string
    {
        return is_file($path . self::NAME) ? (string) @file_get_contents($path . self::NAME) : '';
    }

    public function write(string $path, string $content): void
    {
        if (strlen($content) > self::MAX_LENGTH) {
            throw new SiteException('Fichier trop long.');
        }

        $content = rtrim(str_replace(["\r\n", "\r"], "\n", $content)) . "\n";
        $temporary = $path . self::NAME . '.' . bin2hex(random_bytes(4)) . '.local';

        // Written beside, then renamed: the site never reads a half-written file
        if (@file_put_contents($temporary, '') === false
            || !chmod($temporary, 0o600)
            || @file_put_contents($temporary, $content) !== strlen($content)
            || !@rename($temporary, $path . self::NAME)
        ) {
            @unlink($temporary);

            throw new SiteException('Écriture impossible : vérifie que le dossier du site appartient à l’utilisateur de PHP.');
        }
    }

    public function initialize(string $path, string $domain): void
    {
        $this->write($path, implode("\n", [
            'APP_ENV=prod',
            'APP_DEBUG=0',
            'APP_SECRET=' . bin2hex(random_bytes(32)),
            'APP_URL=https://' . $domain,
            'TRUSTED_HOSTS=' . $domain,
            '',
            '# DATABASE_URL="mysql://user:password@127.0.0.1:3306/base?charset=utf8mb4"',
        ]));
    }

    /** Lists the missing variables at the end of the file, to be filled in by the administrator. @param list<string> $names */
    public function suggest(string $path, array $names): void
    {
        $lines = array_map(static fn (string $name): string => '# ' . $name . '=', $names);
        $this->write($path, $this->read($path) . "\n# À renseigner : le site en a besoin pour démarrer\n" . implode("\n", $lines));
    }

    /**
     * Variables used by the YAML configuration of a NeoPHP site but defined nowhere:
     * with a single one, neither the site nor bin/neo can start.
     *
     * @return list<string>
     */
    public function missing(string $path): array
    {
        if (!is_dir($path . '/config')) {
            return [];
        }

        $names = [];
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($path . '/config', FilesystemIterator::SKIP_DOTS));

        foreach ($files as $file) {
            if (!in_array($file->getExtension(), ['yaml', 'yml'], true)) {
                continue;
            }

            $yaml = (string) preg_replace('/(?:^|\s)#.*$/m', '', (string) @file_get_contents($file->getPathname()));
            preg_match_all('/%env\((?:\w+:)?([A-Za-z_]\w*)\)%/', $yaml, $matches);
            $names = [...$names, ...$matches[1]];
        }

        $missing = array_values(array_diff(array_unique($names), array_keys($this->values($path))));
        sort($missing);

        return $missing;
    }

    /** Same files and same order as NeoPHP. @return array<string, string> */
    public function values(string $path): array
    {
        $values = $this->load($path, ['.env', '.env.local']);
        $environment = $values['APP_ENV'] ?? 'dev';

        return [...$values, ...$this->load($path, ['.env.' . $environment, '.env.' . $environment . '.local'])];
    }

    /**
     * @param list<string> $names
     *
     * @return array<string, string>
     */
    private function load(string $path, array $names): array
    {
        $values = [];

        foreach ($names as $name) {
            $file = $path . '/' . $name;

            if (is_file($file)) {
                try {
                    $values = [...$values, ...$this->dotenv->parse((string) @file_get_contents($file), $name)];
                } catch (Throwable) {
                    throw new SiteException(sprintf('Le fichier %s du site est illisible.', $name));
                }
            }
        }

        return $values;
    }
}
