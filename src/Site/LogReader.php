<?php

declare(strict_types=1);

namespace App\Site;

/** The logs written by a site in var/log. */
class LogReader
{
    private const MAX_LENGTH = 200_000;

    /** @return list<string> names, latest first */
    public function files(string $path): array
    {
        $files = glob($path . '/var/log/*.log') ?: [];
        usort($files, static fn (string $a, string $b): int => (int) @filemtime($b) <=> (int) @filemtime($a));

        return array_map(basename(...), $files);
    }

    /** End of a file returned by files(). */
    public function read(string $path, string $name): string
    {
        if (!in_array($name, $this->files($path), true)) {
            return '';
        }

        $file = $path . '/var/log/' . $name;
        $offset = max(0, (int) @filesize($file) - self::MAX_LENGTH);
        $content = mb_scrub((string) @file_get_contents($file, offset: $offset), 'UTF-8');

        // Starts at a full line
        return trim($offset > 0 ? (string) strstr($content, "\n") : $content);
    }
}
