<?php

declare(strict_types=1);

namespace App\Site;

use NeoPHP\Component\Container\Attribute\Autowire;

/** The logs of the operations, and one lock per site held by the running process. */
class OperationStore
{
    private const MAX_LOG = 200_000;

    private string $directory;

    public function __construct(#[Autowire('%kernel.root_path%')] string $rootPath)
    {
        $this->directory = $rootPath . '/var/operations';
    }

    public function logPath(int $id): string
    {
        $this->prepare();

        return $this->directory . '/' . $id . '.log';
    }

    public function log(int $id): string
    {
        $path = $this->logPath($id);

        if (!is_file($path)) {
            return '';
        }

        $log = (string) file_get_contents($path, offset: max(0, (int) filesize($path) - self::MAX_LOG));
        $log = mb_scrub((string) preg_replace('/\e\[[0-9;?]*[A-Za-z]/', '', $log), 'UTF-8');

        // Progress lines rewritten in place: only the last state is kept
        return trim((string) preg_replace('/^.*\r(?!\n)/m', '', $log));
    }

    /** Called by the background process, leader of its process group (setsid). */
    public function savePid(int $id): void
    {
        file_put_contents($this->pidPath($id), (string) getmypid());
    }

    public function pid(int $id): int
    {
        return is_file($this->pidPath($id)) ? (int) file_get_contents($this->pidPath($id)) : 0;
    }

    public function removePid(int $id): void
    {
        @unlink($this->pidPath($id));
    }

    /** @return resource|null null when another process holds the lock */
    public function lock(string $domain): mixed
    {
        $this->prepare();
        $handle = fopen($this->directory . '/' . $domain . '.lock', 'c');

        return $handle !== false && flock($handle, LOCK_EX | LOCK_NB) ? $handle : null;
    }

    private function pidPath(int $id): string
    {
        $this->prepare();

        return $this->directory . '/' . $id . '.pid';
    }

    private function prepare(): void
    {
        if (!is_dir($this->directory)) {
            @mkdir($this->directory, 0o700, true);
        }
    }
}
