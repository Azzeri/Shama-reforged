<?php

declare(strict_types=1);

namespace App\Quests;

/**
 * Mod projects whose quest lists are tracked, with the UESP pages they come from.
 *
 * @author Mariusz Waloszczyk
 */
enum QuestSource: string
{
    case TamrielRebuilt = 'tr';
    case ProjectCyrodiil = 'pc';
    case SkyrimHomeOfTheNords = 'shotn';

    public function title(): string
    {
        return match ($this) {
            self::TamrielRebuilt => 'Tamriel Rebuilt',
            self::ProjectCyrodiil => 'Project Cyrodiil',
            self::SkyrimHomeOfTheNords => 'Skyrim: Home of the Nords',
        };
    }

    /** Wiki page with the whole quest list. */
    public function listPage(): string
    {
        return match ($this) {
            self::TamrielRebuilt => 'Tamriel_Rebuilt:Quests',
            self::ProjectCyrodiil => 'Project_Tamriel:Cyrodiil/Quests',
            self::SkyrimHomeOfTheNords => 'Project_Tamriel:Skyrim/Quests',
        };
    }

    /** Start of the wiki page name of every quest of the project. */
    public function prefix(): string
    {
        return match ($this) {
            self::TamrielRebuilt => 'Tamriel_Rebuilt:',
            self::ProjectCyrodiil => 'Project_Tamriel:Cyrodiil/',
            self::SkyrimHomeOfTheNords => 'Project_Tamriel:Skyrim/',
        };
    }
}
