<?php

declare(strict_types=1);

namespace App\Server;

use DateTimeImmutable;

final readonly class ServerStatus
{
    /**
     * @param list<Gauge>                          $gauges
     * @param array<string, array<string, string>> $panels title => label => value
     */
    public function __construct(
        public string $name,
        public array $gauges,
        public array $panels,
        public DateTimeImmutable $readAt,
    ) {
    }

    public function level(): Level
    {
        $levels = array_map(static fn (Gauge $gauge): Level => $gauge->level, $this->gauges);
        usort($levels, static fn (Level $a, Level $b): int => $b->severity() <=> $a->severity());

        return $levels[0] ?? Level::Unknown;
    }

    public function summary(): string
    {
        $level = $this->level();
        $labels = implode(', ', array_map(
            static fn (Gauge $gauge): string => $gauge->label,
            array_filter($this->gauges, static fn (Gauge $gauge): bool => $gauge->level === $level),
        ));

        return match ($level) {
            Level::Good => 'Tout fonctionne normalement',
            Level::Warning => 'À surveiller : ' . $labels,
            Level::Critical => 'Critique : ' . $labels,
            Level::Unknown => 'Mesure indisponible : ' . $labels,
        };
    }
}
