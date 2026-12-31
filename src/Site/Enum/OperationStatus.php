<?php

declare(strict_types=1);

namespace App\Site\Enum;

enum OperationStatus: string
{
    case Pending = 'pending';
    case Running = 'running';
    case Success = 'success';
    case Failed = 'failed';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'En attente',
            self::Running => 'En cours',
            self::Success => 'Terminée',
            self::Failed => 'Échouée',
        };
    }

    /** Class and icon of the badge (templates/_badge.html.twig). */
    public function level(): string
    {
        return match ($this) {
            self::Success => 'good',
            self::Failed => 'critical',
            default => 'unknown',
        };
    }

    public function isActive(): bool
    {
        return $this === self::Pending || $this === self::Running;
    }
}
