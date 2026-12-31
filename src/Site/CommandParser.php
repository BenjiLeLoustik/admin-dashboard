<?php

declare(strict_types=1);

namespace App\Site;

use NeoPHP\Component\Container\Attribute\Autowire;

/**
 * Splits a typed command into a program and its arguments. There is no shell: no pipe, redirection or variable.
 * The list of programs avoids mistakes; it is not a sandbox, "php -r" can do anything www-data can.
 */
class CommandParser
{
    public const PROGRAMS = ['neo', 'composer', 'git', 'php'];

    public const MAX_LENGTH = 1000;

    public function __construct(private Git $git, #[Autowire(config: 'sites.php_binary')] private string $php)
    {
    }

    /** @return list<string> */
    public function parse(string $command, string $path): array
    {
        if (strlen($command) > self::MAX_LENGTH || preg_match('/[\x00-\x1f]/', $command) === 1) {
            throw new SiteException('Commande trop longue, ou sur plusieurs lignes.');
        }

        // Each word is a series of pieces: "quoted", 'quoted' or plain
        $piece = '"(?:[^"\\\\]|\\\\.)*"|\'[^\']*\'|[^\s"\']++';

        if (preg_match('/^\s*(?:(?:' . $piece . ')+(?:\s+|$))+$/D', $command) !== 1) {
            throw new SiteException('Commande illisible : vérifie les guillemets.');
        }

        preg_match_all('/(?:' . $piece . ')+/', $command, $words);
        $arguments = array_map(static fn (string $word): string => (string) preg_replace_callback(
            '/' . $piece . '/',
            static fn (array $match): string => match ($match[0][0]) {
                '"' => (string) preg_replace('/\\\\(["\\\\])/', '$1', substr($match[0], 1, -1)),
                "'" => substr($match[0], 1, -1),
                default => $match[0],
            },
            $word,
        ), $words[0]);
        $program = array_shift($arguments);

        return match ($program) {
            'neo' => is_file($path . '/bin/neo')
                ? [$this->php, 'bin/neo', ...$arguments]
                : throw new SiteException('Ce site n’est pas un projet NeoPHP.'),
            'php' => [$this->php, ...$arguments],
            'composer' => ['composer', '--no-interaction', ...$arguments],
            'git' => $this->git->command($path, '--no-pager', ...$arguments),
            default => throw new SiteException(sprintf('Commence par l’un de ces programmes : %s.', implode(', ', self::PROGRAMS))),
        };
    }
}
