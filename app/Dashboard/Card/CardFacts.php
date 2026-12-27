<?php

declare(strict_types=1);

namespace App\Dashboard\Card;

use App\Dashboard\Dlc\DlcStatus;
use App\Dashboard\Game\Status;
use Illuminate\Support\Str;

/**
 * Facts read from a game (the array of the game service) for the game card:
 * missing data, release state, review links, DLC count, playthrough times.
 *
 * @author Mariusz Waloszczyk
 */
final readonly class CardFacts
{
    private const STEAM_REVIEWS = 'https://store.steampowered.com/app/%s/#app_reviews_hash';

    private const METACRITIC = 'https://www.metacritic.com/search/%s/?category=13';

    private const YOUTUBE = 'https://www.youtube.com/results?search_query=%s';

    private const GRY_ONLINE = 'https://www.gry-online.pl/szukaj/?q=%s';

    /**
     * Data the game database should have given but did not; games before release are not counted.
     *
     * @param  array<string, mixed>  $game
     * @return list<string>
     */
    public static function missing(array $game, string $today): array
    {
        if (self::unreleased($game, $today)) {
            return [];
        }
        $has = [
            __('cover') => $game['coverUrl'] !== null,
            __('developer') => (bool) $game['developer'],
            __('publisher') => (bool) $game['publisher'],
            __('genre') => $game['genres'] !== [],
            __('country') => (bool) $game['country'],
            __('release date') => (bool) $game['releaseDate'],
            __('playthrough time') => $game['hltbMain'] !== null || $game['hltbExtra'] !== null
                || $game['hltbComplete'] !== null,
            __('review score') => $game['steamScore'] !== null || $game['criticScore'] !== null,
        ];

        return array_keys(array_filter($has, static fn (bool $present): bool => ! $present));
    }

    /**
     * A game before its release. A partial date counts to the end of its period; without a date
     * it is a game that is not owned.
     *
     * @param  array<string, mixed>  $game
     */
    public static function unreleased(array $game, string $today): bool
    {
        $date = $game['releaseDate'];
        if ($date === null || $date === '') {
            return ! Status::from($game['status'])->isOwned();
        }
        $end = match (strlen($date)) {
            4 => $date.'-12-31',
            7 => date('Y-m-t', (int) strtotime($date.'-01')),
            default => $date,
        };

        return $end > $today;
    }

    /**
     * Review links for games to check or to buy; before the release a trailer search instead.
     *
     * @param  array<string, mixed>  $game
     * @return array{label: string, links: array<string, string>}|null
     */
    public static function reviewLinks(array $game, string $today): ?array
    {
        if (! in_array(Status::from($game['status']), [Status::ToCheck, Status::ToBuy], true)) {
            return null;
        }
        $query = static fn (string $suffix = ''): string => rawurlencode($game['title'].$suffix);
        if (self::unreleased($game, $today)) {
            return ['label' => __('Trailer'), 'links' => ['YouTube' => sprintf(self::YOUTUBE, $query(' trailer'))]];
        }
        $links = [];
        if ($game['steamAppId']) {
            $links['Steam'] = sprintf(self::STEAM_REVIEWS, rawurlencode((string) $game['steamAppId']));
        }
        $links['Metacritic'] = sprintf(self::METACRITIC, $query());
        $links['YouTube'] = sprintf(self::YOUTUBE, $query(' recenzja'));
        $links['GRYOnline'] = sprintf(self::GRY_ONLINE, $query());

        return ['label' => __('Reviews'), 'links' => $links];
    }

    /**
     * Finished / all DLCs, without the skipped and the hidden ones.
     *
     * @param  array<string, mixed>  $game
     * @return array{done: int, total: int}
     */
    public static function dlcCount(array $game): array
    {
        $counted = array_filter(
            $game['dlcs'],
            static fn (array $dlc): bool => ! $dlc['hidden'] && $dlc['status'] !== DlcStatus::Skipped->value,
        );
        $done = array_filter(
            $counted,
            static fn (array $dlc): bool => $dlc['status'] === DlcStatus::Finished->value,
        );

        return ['done' => count($done), 'total' => count($counted)];
    }

    /**
     * @param  array<string, mixed>  $game
     */
    public static function dlcSummary(array $game): string
    {
        $count = self::dlcCount($game);

        return $count['total'] > 0
            ? __('finished :done of :total', $count)
            : __('all skipped');
    }

    /**
     * Playthrough times from the game database plus the player's own time, with the bar share of each.
     *
     * @param  array<string, mixed>  $game
     * @return list<array{label: string, value: string, share: float, mine: bool}>
     */
    public static function times(array $game): array
    {
        $rows = array_filter([
            __('Story') => $game['hltbMain'],
            __('+ extras') => $game['hltbExtra'],
            '100%' => $game['hltbComplete'],
        ], static fn (?float $hours): bool => $hours !== null);
        $max = max([1.0, (float) ($game['playtimeHours'] ?? 0), ...array_values($rows)]);
        $out = [];
        foreach ($rows as $label => $hours) {
            $out[] = [
                'label' => (string) $label,
                'value' => CardFormat::hours($hours),
                'share' => max(4.0, round(100 * $hours / $max, 1)),
                'mine' => false,
            ];
        }
        if ($game['playtimeHours'] !== null) {
            $out[] = [
                'label' => __('My time'),
                'value' => self::playtime($game),
                'share' => max(4.0, round(100 * $game['playtimeHours'] / $max, 1)),
                'mine' => true,
            ];
        }

        return $out;
    }

    /**
     * @param  array<string, mixed>  $game
     */
    public static function playtime(array $game): string
    {
        return $game['playtimeHours'] === null
            ? ''
            : ($game['playtimeApprox'] ? '~' : '').CardFormat::hours($game['playtimeHours']);
    }

    /**
     * @param  array<string, mixed>  $game
     * @return array<string, string>
     */
    public static function gameFacts(array $game): array
    {
        return [
            __('PC release') => CardFormat::date($game['releaseDate']),
            __('Developer') => (string) $game['developer'],
            __('Publisher') => (string) $game['publisher'],
            __('Country') => (string) $game['country'],
        ];
    }

    /**
     * @param  array<string, mixed>  $game
     * @return array<string, string>
     */
    public static function historyFacts(array $game): array
    {
        $platforms = CardLabels::ownedOn();
        $playtime = $game['playtimeHours'] === null ? '' : CardFormat::hours($game['playtimeHours'])
            .' · '.($game['playtimeApprox'] ? __('approximate') : __('exact'));

        return [
            __('Owned on') => implode(', ', array_map(
                static fn (string $id): string => $platforms[$id] ?? $id,
                $game['ownedOn'],
            )),
            __('Bought on') => CardFormat::date($game['purchaseDate']),
            __('Purchase price') => $game['purchasePrice'] === null ? '' : CardFormat::money($game['purchasePrice']),
            __('Started') => CardFormat::date($game['startedAt']),
            __('Finished on') => CardFormat::date($game['finishedAt']),
            __('My playtime') => $playtime,
        ];
    }

    /**
     * Folds a title for searching: lower case, no diacritics.
     */
    public static function fold(string $text): string
    {
        return mb_strtolower(Str::ascii($text));
    }
}
