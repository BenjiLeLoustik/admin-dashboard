<?php

declare(strict_types=1);

namespace App\Site;

use NeoPHP\Component\HttpClient\HttpClientManagerInterface;
use Throwable;

/** The checks that need the network: called by assets/js/sites.js once the page is displayed. */
class SiteChecker
{
    public function __construct(private HttpClientManagerInterface $http, private Git $git)
    {
    }

    /** @return array{level: string, label: string} */
    public function online(Site $site): array
    {
        try {
            $status = $this->http->get($site->url(), ['timeout' => 5, 'max_redirects' => 0])->getStatusCode();
        } catch (Throwable) {
            return ['level' => 'critical', 'label' => 'Hors ligne'];
        }

        return match (true) {
            $status >= 500 => ['level' => 'critical', 'label' => 'Erreur ' . $status],
            $status >= 400 => ['level' => 'warning', 'label' => 'Réponse ' . $status],
            default => ['level' => 'good', 'label' => 'En ligne'],
        };
    }

    /** @return array{level: string, label: string} */
    public function version(Site $site): array
    {
        if (!$site->updatable()) {
            return ['level' => 'unknown', 'label' => 'Sans dépôt Git'];
        }

        $remote = $this->git->read($site->path, 'ls-remote', 'origin', 'refs/heads/' . $site->branch);

        return match (true) {
            $remote === null || $remote === '' => ['level' => 'unknown', 'label' => 'Dépôt injoignable'],
            str_starts_with($remote, (string) $site->commit) => ['level' => 'good', 'label' => 'À jour'],
            default => ['level' => 'warning', 'label' => 'Mise à jour disponible'],
        };
    }
}
