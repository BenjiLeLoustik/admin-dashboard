<?php

declare(strict_types=1);

namespace App\Site\Database;

use App\Site\EnvironmentFile;
use App\Site\Site;
use App\Site\SiteException;
use NeoPHP\Component\Database\Connection\UrlParser;
use NeoPHP\Component\Database\DatabaseManagerInterface;
use Throwable;

/** Opens the database of a site with the DATABASE_URL of its .env files. */
class SiteDatabaseFactory
{
    public function __construct(private EnvironmentFile $environment, private DatabaseManagerInterface $databases)
    {
    }

    public function open(Site $site): SiteDatabase
    {
        $url = $this->environment->values($site->path)['DATABASE_URL'] ?? '';

        if ($url === '') {
            throw new SiteException('Aucune base configurée : ajoute DATABASE_URL dans la configuration du site.');
        }

        try {
            $params = (new UrlParser())->parse(str_replace('%kernel.root_path%', $site->path, $url));
        } catch (Throwable) {
            // The message of the framework contains the URL, so the password
            throw new SiteException('L’adresse DATABASE_URL du site est invalide.');
        }

        if ($params['driver'] === 'sqlite') {
            $path = (string) ($params['path'] ?? '');
            $params['path'] = str_starts_with($path, '/') ? $path : $site->path . '/' . $path;

            // Opening it would create an empty file
            if ($path === '' || !is_file($params['path'])) {
                throw new SiteException('La base n’existe pas encore : lance les migrations depuis la vue d’ensemble.');
            }
        }

        try {
            $driver = $this->databases->getDriver($params['driver']);
            $pdo = $driver->connect($params);
        } catch (Throwable $exception) {
            throw new SiteException('Connexion à la base impossible : ' . $exception->getMessage(), 0, $exception);
        }

        return $params['driver'] === 'sqlite'
            ? new SiteDatabase($pdo, $driver, basename((string) $params['path']), 'fichier local')
            : new SiteDatabase($pdo, $driver, (string) ($params['dbname'] ?? ''), (string) ($params['host'] ?? 'localhost'));
    }
}
