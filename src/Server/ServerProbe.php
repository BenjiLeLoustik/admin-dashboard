<?php

declare(strict_types=1);

namespace App\Server;

use DateTimeImmutable;
use NeoPHP\Component\Container\Attribute\Autowire;

/**
 * Reads the state of the machine in /proc, without running any shell command.
 * A file that cannot be read (open_basedir...) gives an unavailable value, never an error.
 */
class ServerProbe
{
    /** Time between the two readings of the CPU counters, in microseconds. */
    private const CPU_WINDOW = 250_000;

    public function __construct(
        #[Autowire(env: 'VPS_PROC_PATH')] private string $procPath = '/proc',
        #[Autowire(env: 'VPS_DISK_PATH')] private string $diskPath = '/',
        #[Autowire(env: 'VPS_NAME')] private string $name = '',
    ) {
    }

    public function read(): ServerStatus
    {
        $cores = $this->cores();

        return new ServerStatus(
            $this->name !== '' ? $this->name : (string) gethostname(),
            [$this->cpu($cores), $this->memory(), $this->disk()],
            [
                'Activité' => [
                    'En ligne depuis' => $this->uptime(),
                    'Charge (1, 5, 15 min)' => $this->load($cores),
                    'Swap' => $this->swap(),
                ],
                'Système' => [
                    'Distribution' => $this->system(),
                    'Noyau' => php_uname('r'),
                    'PHP' => PHP_VERSION,
                ],
            ],
            new DateTimeImmutable(),
        );
    }

    private function cpu(int $cores): Gauge
    {
        $before = $this->cpuTimes();
        usleep(self::CPU_WINDOW);
        $after = $this->cpuTimes();
        $percent = null;

        if ($before !== null && $after !== null && $after['total'] > $before['total']) {
            $idle = ($after['idle'] - $before['idle']) / ($after['total'] - $before['total']);
            $percent = min(100.0, max(0.0, 100 * (1 - $idle)));
        }

        return new Gauge('Processeur', $percent, $cores > 0 ? sprintf('%d cœur%s', $cores, $cores > 1 ? 's' : '') : '');
    }

    private function memory(): Gauge
    {
        $memory = $this->memoryInfo();

        return $this->usage('Mémoire', $memory['MemTotal'] ?? null, $memory['MemAvailable'] ?? null);
    }

    private function disk(): Gauge
    {
        $total = @disk_total_space($this->diskPath);
        $free = @disk_free_space($this->diskPath);

        return $this->usage('Disque', $total === false ? null : $total, $free === false ? null : $free);
    }

    private function usage(string $label, ?float $total, ?float $free): Gauge
    {
        if ($total === null || $free === null || $total <= 0) {
            return new Gauge($label, null, '');
        }

        return new Gauge(
            $label,
            100 * ($total - $free) / $total,
            sprintf('%s utilisés sur %s', $this->bytes($total - $free), $this->bytes($total)),
        );
    }

    /** @return array{total: int, idle: int}|null */
    private function cpuTimes(): ?array
    {
        if (preg_match('/^cpu\s+(.+)$/m', $this->file('stat'), $match) !== 1) {
            return null;
        }

        // user nice system idle iowait irq softirq steal; guest times are already counted in user and nice
        $times = array_map(intval(...), array_slice(preg_split('/\s+/', trim($match[1])) ?: [], 0, 8));

        return ['total' => array_sum($times), 'idle' => ($times[3] ?? 0) + ($times[4] ?? 0)];
    }

    private function cores(): int
    {
        return (int) preg_match_all('/^cpu\d+ /m', $this->file('stat'));
    }

    /** @return array<string, float> bytes */
    private function memoryInfo(): array
    {
        preg_match_all('/^(\w+):\s+(\d+) kB$/m', $this->file('meminfo'), $matches);

        return array_map(static fn (string $value): float => 1024 * (float) $value, array_combine($matches[1], $matches[2]));
    }

    private function swap(): string
    {
        $memory = $this->memoryInfo();

        if (!isset($memory['SwapTotal'], $memory['SwapFree'])) {
            return Level::Unknown->label();
        }

        return $memory['SwapTotal'] > 0
            ? sprintf('%s sur %s', $this->bytes($memory['SwapTotal'] - $memory['SwapFree']), $this->bytes($memory['SwapTotal']))
            : 'Aucun';
    }

    private function load(int $cores): string
    {
        $values = array_slice(explode(' ', $this->file('loadavg')), 0, 3);

        if (count($values) < 3) {
            return Level::Unknown->label();
        }

        $load = implode(' · ', array_map(static fn (string $value): string => str_replace('.', ',', $value), $values));

        return $cores > 0 ? sprintf('%s (max. conseillé : %d)', $load, $cores) : $load;
    }

    private function uptime(): string
    {
        $seconds = (int) $this->file('uptime');

        if ($seconds <= 0) {
            return Level::Unknown->label();
        }

        $days = intdiv($seconds, 86400);
        $hours = intdiv($seconds % 86400, 3600);
        $minutes = intdiv($seconds % 3600, 60);

        return $days > 0 ? sprintf('%d j %d h', $days, $hours) : sprintf('%d h %02d min', $hours, $minutes);
    }

    private function system(): string
    {
        $release = (string) @file_get_contents('/etc/os-release');

        return preg_match('/^PRETTY_NAME="?([^"\n]+)/m', $release, $match) === 1 ? $match[1] : PHP_OS;
    }

    private function bytes(float $bytes): string
    {
        $units = ['o', 'Ko', 'Mo', 'Go', 'To'];
        $power = $bytes >= 1 ? min((int) floor(log($bytes, 1024)), count($units) - 1) : 0;

        return number_format($bytes / 1024 ** $power, $power >= 3 ? 1 : 0, ',', ' ') . ' ' . $units[$power];
    }

    private function file(string $name): string
    {
        return (string) @file_get_contents($this->procPath . '/' . $name);
    }
}
