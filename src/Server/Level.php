<?php

declare(strict_types=1);

namespace App\Server;

enum Level: string
{
    case Good = 'good';
    case Warning = 'warning';
    case Critical = 'critical';
    case Unknown = 'unknown';

    private const WARNING_FROM = 75;

    private const CRITICAL_FROM = 90;

    public static function fromPercent(?float $percent): self
    {
        return match (true) {
            $percent === null => self::Unknown,
            $percent >= self::CRITICAL_FROM => self::Critical,
            $percent >= self::WARNING_FROM => self::Warning,
            default => self::Good,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Good => 'Normal',
            self::Warning => 'À surveiller',
            self::Critical => 'Critique',
            self::Unknown => 'Indisponible',
        };
    }

    public function severity(): int
    {
        return match ($this) {
            self::Good => 0,
            self::Unknown => 1,
            self::Warning => 2,
            self::Critical => 3,
        };
    }
}
