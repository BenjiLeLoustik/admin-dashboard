<?php

declare(strict_types=1);

namespace App\Site;

use DateTimeImmutable;
use NeoPHP\Component\Container\Attribute\Autowire;

/** Lists the sites from the directories used by deploy.sh: nothing to declare by hand. */
class SiteFinder
{
    private const LABEL = '[a-z0-9](?:[a-z0-9-]*[a-z0-9])?';

    public function __construct(
        private Git $git,
        #[Autowire(config: 'sites.domain')] private string $domain,
        #[Autowire(config: 'sites.main_path')] private string $mainPath,
        #[Autowire(config: 'sites.wildcard_path')] private string $wildcardPath,
        #[Autowire('%kernel.root_path%')] private string $rootPath,
    ) {
    }

    /** @return list<Site> */
    public function all(): array
    {
        return array_map(fn (string $domain): Site => $this->load($domain), $this->domains());
    }

    public function find(string $domain): ?Site
    {
        return in_array($domain, $this->domains(), true) ? $this->load($domain) : null;
    }

    public function domain(): string
    {
        return $this->domain;
    }

    public function wildcardPath(): string
    {
        return $this->wildcardPath;
    }

    public function canCreate(): bool
    {
        return is_dir($this->wildcardPath) && is_writable($this->wildcardPath);
    }

    /** Full domain of a new site, from "blog" or "blog.neophp.fr". */
    public function newDomain(string $name): string
    {
        $name = strtolower(trim($name));
        $suffix = '.' . $this->domain;
        $name = str_ends_with($name, $suffix) ? substr($name, 0, -strlen($suffix)) : $name;

        if (strlen($name) > 63 || preg_match('/^' . self::LABEL . '$/D', $name) !== 1) {
            throw new SiteException('Sous-domaine invalide : lettres, chiffres et tirets uniquement.');
        }

        if (file_exists($this->path($name . $suffix))) {
            throw new SiteException(sprintf('%s existe déjà.', $name . $suffix));
        }

        return $name . $suffix;
    }

    public function path(string $domain): string
    {
        return $domain === $this->domain ? $this->mainPath : $this->wildcardPath . '/' . $domain;
    }

    /** @return list<string> */
    private function domains(): array
    {
        $pattern = '/^' . self::LABEL . preg_quote('.' . $this->domain, '/') . '$/D';
        $domains = array_values(array_filter(
            @scandir($this->wildcardPath) ?: [],
            fn (string $name): bool => preg_match($pattern, $name) === 1 && is_dir($this->path($name)),
        ));

        return is_dir($this->mainPath) ? [$this->domain, ...$domains] : $domains;
    }

    private function load(string $domain): Site
    {
        $path = $this->path($domain);
        $protected = $domain === $this->domain || realpath($path) === realpath($this->rootPath);
        $neophp = is_file($path . '/bin/neo');

        if (!file_exists($path . '/.git')) {
            return new Site($domain, $path, $protected, $neophp);
        }

        $commit = explode("\x1f", (string) $this->git->read($path, 'log', '-1', '--format=%H%x1f%s%x1f%cI'), 3);
        $repository = $this->git->read($path, 'config', '--get', 'remote.origin.url');

        return new Site(
            $domain,
            $path,
            $protected,
            $neophp,
            // An access token written in the URL is never displayed
            $repository !== null ? preg_replace('~^(https?://)[^/@]*@~', '$1', $repository) : null,
            $this->git->read($path, 'symbolic-ref', '--short', 'HEAD'),
            $commit[0] !== '' ? $commit[0] : null,
            $commit[1] ?? null,
            isset($commit[2]) ? new DateTimeImmutable($commit[2]) : null,
        );
    }
}
