<?php

declare(strict_types=1);

namespace App\Server;

final readonly class Gauge
{
    public Level $level;

    public function __construct(
        public string $label,
        public ?float $percent,
        public string $detail,
    ) {
        $this->level = Level::fromPercent($percent);
    }
}
