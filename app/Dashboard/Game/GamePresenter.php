<?php

declare(strict_types=1);

namespace App\Dashboard\Game;

/** Wiersz z bazy → JSON dla frontendu (z efektywnymi wartościami zależnymi od statusu) */
final class GamePresenter
{
    /**
     * @param  array<string, mixed>  $row
     * @param  list<string>  $genres
     * @param  list<array<string, mixed>>  $dlcs
     * @return array<string, mixed>
     */
    public static function present(array $row, array $genres, array $dlcs = []): array
    {
        $status = Status::from((string) $row['status']);
        $image = static fn (?string $file): ?string => $file === null ? null : '/images/'.$file;
        $float = static fn (mixed $v): ?float => $v === null ? null : (float) $v;
        $int = static fn (mixed $v): ?int => $v === null ? null : (int) $v;

        return [
            'id' => (int) $row['id'],
            'title' => $row['title'],
            'coverUrl' => $image($row['cover_image']),
            'heroUrl' => $image($row['hero_image']),
            'developer' => $row['developer'],
            'publisher' => $row['publisher'],
            'country' => $row['country'],
            'releaseDate' => $row['release_date'],
            'genres' => $genres,
            'status' => $status->value,
            'priority' => $status->hasPriority() ? ($row['priority'] ?? Priority::Normal->value) : null,
            'playingNow' => (bool) $row['playing_now'],
            'weakHardware' => (bool) $row['weak_hardware'],
            'coopTogether' => (bool) $row['coop_together'],
            'completion' => $status === Status::Finished ? ($row['completion'] ?? Completion::Bronze->value) : null,
            'badge' => $status->isOwned() ? $row['badge'] : null,
            'badgeNote' => $row['badge_note'],
            'ownedOn' => json_decode((string) $row['owned_on'], true) ?: [],
            'note' => $row['note'],
            'purchaseDate' => $row['purchase_date'],
            'purchasePrice' => $row['purchase_price_cents'] === null ? null : $row['purchase_price_cents'] / 100,
            'startedAt' => $row['started_at'],
            'finishedAt' => $row['finished_at'],
            'playtimeHours' => $float($row['playtime_hours']),
            'playtimeApprox' => (bool) $row['playtime_approx'],
            'steamScore' => $int($row['steam_score']),
            'steamLabel' => $row['steam_label'],
            'criticScore' => $int($row['critic_score']),
            'hltbMain' => $float($row['hltb_main']),
            'hltbExtra' => $float($row['hltb_extra']),
            'hltbComplete' => $float($row['hltb_complete']),
            'igdbId' => $int($row['igdb_id']),
            'steamAppId' => $row['steam_app_id'],
            'sequelOf' => $int($row['sequel_of']),
            'sequelAlwaysShow' => (bool) $row['sequel_always_show'],
            'dlcs' => $dlcs,
            'createdAt' => $row['created_at'],
            'statusChangedAt' => $row['status_changed_at'],
            'updatedAt' => $row['updated_at'],
        ];
    }
}
