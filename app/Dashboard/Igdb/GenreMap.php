<?php

declare(strict_types=1);

namespace App\Dashboard\Igdb;

/** Gatunki i wybrane motywy (themes) z IGDB → polska lista gatunków. Motywy-scenerie (fantasy, sci-fi…) pomijamy. */
final class GenreMap
{
    private const MAP = [
        'Point-and-click' => 'Point & click',
        'Fighting' => 'Bijatyka',
        'Shooter' => 'Strzelanka',
        'Music' => 'Muzyczna',
        'Platform' => 'Platformówka',
        'Puzzle' => 'Logiczna',
        'Racing' => 'Wyścigi',
        'Real Time Strategy (RTS)' => 'RTS',
        'Role-playing (RPG)' => 'RPG',
        'Simulator' => 'Symulacja',
        'Sport' => 'Sportowa',
        'Strategy' => 'Strategia',
        'Turn-based strategy (TBS)' => 'Strategia turowa',
        'Tactical' => 'Taktyczna',
        "Hack and slash/Beat 'em up" => 'Hack and slash',
        'Quiz/Trivia' => 'Quiz',
        'Pinball' => 'Pinball',
        'Adventure' => 'Przygodowa',
        'Indie' => 'Indie',
        'Arcade' => 'Zręcznościowa',
        'Visual Novel' => 'Visual novel',
        'Card & Board Game' => 'Karciana i planszowa',
        'MOBA' => 'MOBA',
        'Action' => 'Akcja',
        'Open world' => 'Otwarty świat',
        'Sandbox' => 'Sandbox',
        'Survival' => 'Survival',
        'Horror' => 'Horror',
        'Stealth' => 'Skradanka',
        'Party' => 'Imprezowa',
        '4X (explore, expand, exploit, and exterminate)' => '4X',
    ];

    /**
     * @param  list<string>  $names  nazwy gatunków i motywów z IGDB
     * @return list<string>
     */
    public static function map(array $names): array
    {
        $out = [];
        foreach ($names as $name) {
            if (isset(self::MAP[$name])) {
                $out[] = self::MAP[$name];
            }
        }

        return array_values(array_unique($out));
    }
}
