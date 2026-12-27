<?php

declare(strict_types=1);

namespace App\Dashboard\Library;

use App\Dashboard\Game\Badge;
use App\Dashboard\Game\Completion;
use App\Dashboard\Game\OwnedOn;
use App\Dashboard\Game\Priority;
use App\Dashboard\Game\Status;

/**
 * Names shown in the library and on the add-game screen for the values kept with a game.
 *
 * @author Mariusz Waloszczyk
 */
final readonly class LibraryLabels
{
    public static function status(Status $status): string
    {
        return match ($status) {
            Status::ToPlay => __('To play'),
            Status::Finished => __('Finished'),
            Status::Endless => __('Endless'),
            Status::Dropped => __('Dropped'),
            Status::ToCheck => __('To check'),
            Status::ToBuy => __('To buy'),
            Status::NotWorth => __('Not worth it'),
        };
    }

    public static function priority(Priority $priority): string
    {
        return match ($priority) {
            Priority::OnRadar => __('On radar'),
            Priority::Normal => __('Normal'),
            Priority::Someday => __('Someday'),
        };
    }

    public static function completion(Completion $completion): string
    {
        return match ($completion) {
            Completion::Bronze => __('Bronze'),
            Completion::Silver => __('Silver'),
            Completion::Gold => __('Gold'),
        };
    }

    public static function badge(Badge $badge): string
    {
        return match ($badge) {
            Badge::Silver => __('Silver (badge)'),
            Badge::Gold => __('Gold (badge)'),
        };
    }

    public static function ownedOn(OwnedOn $place): string
    {
        return match ($place) {
            OwnedOn::Steam => 'Steam',
            OwnedOn::Gog => 'GOG',
            OwnedOn::Epic => 'Epic',
            OwnedOn::GamePass => 'Game Pass',
            OwnedOn::Other => __('Other'),
        };
    }

    /**
     * @return array<string, string> status value => name, in the order of the enum
     */
    public static function statuses(): array
    {
        $labels = [];
        foreach (Status::cases() as $status) {
            $labels[$status->value] = self::status($status);
        }

        return $labels;
    }

    /**
     * @return array<string, string> priority value => name, most important first
     */
    public static function priorities(): array
    {
        $labels = [];
        foreach (Priority::cases() as $priority) {
            $labels[$priority->value] = self::priority($priority);
        }

        return $labels;
    }

    /**
     * @return array<string, string> completion value => name
     */
    public static function completions(): array
    {
        $labels = [];
        foreach (Completion::cases() as $completion) {
            $labels[$completion->value] = self::completion($completion);
        }

        return $labels;
    }

    /**
     * @return array<string, string> badge value => name
     */
    public static function badges(): array
    {
        $labels = [];
        foreach (Badge::cases() as $badge) {
            $labels[$badge->value] = self::badge($badge);
        }

        return $labels;
    }

    /**
     * @return array<string, string> place value => name
     */
    public static function places(): array
    {
        $labels = [];
        foreach (OwnedOn::cases() as $place) {
            $labels[$place->value] = self::ownedOn($place);
        }

        return $labels;
    }
}
