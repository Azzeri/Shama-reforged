<?php

declare(strict_types=1);

namespace App\Dashboard\Screens;

/**
 * My own history of a game. Optional, so never a gap; completeness is counted
 * for owned games only.
 *
 * @author Mariusz Waloszczyk
 */
enum HistoryField
{
    case OwnedOn;
    case PurchasePrice;
    case Playtime;
    case FinishedAt;
    case PurchaseDate;

    public function label(): string
    {
        return match ($this) {
            self::OwnedOn => __('Where I have it'),
            self::PurchasePrice => __('Purchase price'),
            self::Playtime => __('My playtime'),
            self::FinishedAt => __('Finished on (finished games)'),
            self::PurchaseDate => __('Purchase date'),
        };
    }

    /** Counted among finished games only. */
    public function onlyFinished(): bool
    {
        return $this === self::FinishedAt;
    }

    /**
     * @param  array<string, mixed>  $game
     */
    public function has(array $game): bool
    {
        return match ($this) {
            self::OwnedOn => $game['ownedOn'] !== [],
            self::PurchasePrice => $game['purchasePrice'] !== null,
            self::Playtime => $game['playtimeHours'] !== null,
            self::FinishedAt => $game['finishedAt'] !== null,
            self::PurchaseDate => $game['purchaseDate'] !== null,
        };
    }
}
