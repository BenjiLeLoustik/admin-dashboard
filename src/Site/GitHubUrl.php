<?php

declare(strict_types=1);

namespace App\Site;

class GitHubUrl
{
    /** Same sources as deploy.sh: "user/repo" or the address of the repository. */
    public static function normalize(string $source): string
    {
        $pattern = '~^(?:https://github\.com/)?([A-Za-z0-9][A-Za-z0-9-]*)/([A-Za-z0-9._-]+?)(?:\.git)?/?$~D';

        if (preg_match($pattern, trim($source), $match) !== 1 || in_array($match[2], ['.', '..'], true)) {
            throw new SiteException('Dépôt invalide : écris user/repo ou https://github.com/user/repo.');
        }

        return sprintf('https://github.com/%s/%s.git', $match[1], $match[2]);
    }
}
