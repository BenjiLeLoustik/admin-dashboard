<?php

declare(strict_types=1);

namespace App\Site\Enum;

enum OperationType: string
{
    case Create = 'create';
    case Update = 'update';
    case Migrate = 'migrate';
    case Configure = 'configure';
    case Delete = 'delete';
    case Command = 'command';
    case Sql = 'sql';

    public function label(): string
    {
        return match ($this) {
            self::Create => 'Création',
            self::Update => 'Mise à jour',
            self::Migrate => 'Base de données',
            self::Configure => 'Application de la configuration',
            self::Delete => 'Suppression',
            self::Command => 'Commande',
            self::Sql => 'Requête SQL',
        };
    }
}
