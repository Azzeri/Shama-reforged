<?php

declare(strict_types=1);

namespace App\Dashboard\Card;

use App\Dashboard\Dlc\DlcStatus;
use App\Dashboard\Game\Badge;
use App\Dashboard\Game\Completion;
use App\Dashboard\Game\OwnedOn;
use App\Dashboard\Game\Priority;
use App\Dashboard\Game\Status;

/**
 * Display names and badge tones of the game card's choices (status, priority,
 * completion, badge, platforms, DLC status, tags).
 *
 * @author Mariusz Waloszczyk
 */
final readonly class CardLabels
{
    public const TAG_COOP = 'coopTogether';

    public const TAG_WEAK_HARDWARE = 'weakHardware';

    public const TONE_TODO = 'todo';

    public const TONE_WATCH = 'watch';

    public const TONE_DONE = 'done';

    public const TONE_PLAIN = 'plain';

    public static function status(string $status): string
    {
        return match (Status::from($status)) {
            Status::ToPlay => __('To play'),
            Status::Finished => __('Finished'),
            Status::Endless => __('Endless'),
            Status::Dropped => __('Dropped'),
            Status::ToCheck => __('To check'),
            Status::ToBuy => __('To buy'),
            Status::NotWorth => __('Not worth it'),
        };
    }

    public static function statusTone(string $status): string
    {
        return match (Status::from($status)) {
            Status::ToPlay => self::TONE_TODO,
            Status::Finished => self::TONE_DONE,
            Status::ToCheck, Status::ToBuy => self::TONE_WATCH,
            default => self::TONE_PLAIN,
        };
    }

    /**
     * Statuses in the order of the picker, split into "I have it" and "I don't".
     *
     * @return array{owned: list<Status>, missing: list<Status>}
     */
    public static function statusGroups(): array
    {
        return [
            'owned' => [Status::ToPlay, Status::Finished, Status::Endless, Status::Dropped],
            'missing' => [Status::ToCheck, Status::ToBuy, Status::NotWorth],
        ];
    }

    /** @return array<string, string> */
    public static function priorities(): array
    {
        return [
            Priority::OnRadar->value => __('On the radar'),
            Priority::Normal->value => __('Normal'),
            Priority::Someday->value => __('Someday'),
        ];
    }

    /**
     * @return list<array{id: string, label: string, hint: string, hltb: string}>
     */
    public static function completions(): array
    {
        return [
            [
                'id' => Completion::Bronze->value,
                'label' => __('Bronze trophy'),
                'hint' => __('story'),
                'hltb' => 'hltbMain',
            ],
            [
                'id' => Completion::Silver->value,
                'label' => __('Silver trophy'),
                'hint' => __('within reason'),
                'hltb' => 'hltbExtra',
            ],
            [
                'id' => Completion::Gold->value,
                'label' => __('Gold trophy'),
                'hint' => __('everything'),
                'hltb' => 'hltbComplete',
            ],
        ];
    }

    public static function completion(string $completion): string
    {
        return match (Completion::from($completion)) {
            Completion::Bronze => __('Bronze set'),
            Completion::Silver => __('Silver set'),
            Completion::Gold => __('Gold set'),
        };
    }

    public static function badge(string $badge): string
    {
        return match (Badge::from($badge)) {
            Badge::Silver => __('Silver game'),
            Badge::Gold => __('Golden game'),
        };
    }

    /** @return array<string, string> the empty key means "no badge" */
    public static function badges(): array
    {
        return [
            '' => __('None'),
            Badge::Silver->value => '★ '.__('Silver badge'),
            Badge::Gold->value => '★ '.__('Golden badge'),
        ];
    }

    /** @return array<string, string> */
    public static function ownedOn(): array
    {
        return [
            OwnedOn::Steam->value => 'Steam',
            OwnedOn::Gog->value => 'GOG',
            OwnedOn::Epic->value => 'Epic',
            OwnedOn::GamePass->value => 'Game Pass',
            OwnedOn::Other->value => __('Other'),
        ];
    }

    /** @return array<string, string> */
    public static function dlcStatuses(): array
    {
        return [
            DlcStatus::Announced->value => __('Announced'),
            DlcStatus::ToBuy->value => __('To buy'),
            DlcStatus::ToPlay->value => __('To play'),
            DlcStatus::Finished->value => __('Finished'),
            DlcStatus::Skipped->value => __('Skipping'),
        ];
    }

    /** @return array<string, string> */
    public static function tags(): array
    {
        return [
            self::TAG_COOP => __('For two'),
            self::TAG_WEAK_HARDWARE => __('Weak hardware'),
        ];
    }
}
