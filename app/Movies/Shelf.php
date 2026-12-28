<?php

namespace App\Movies;

/**
 * A shelf of the library, derived from the states of the two viewers. A title stands on
 * one shelf or, when the viewers differ (one watched it, the other wants to), on two.
 * A shelf is also a one-tap preset: putting a title on it sets both states at once.
 *
 * @author Mariusz Waloszczyk
 */
enum Shelf: string
{
    case WantTogether = 'want_together';
    case WantMe = 'want_me';
    case WantPartner = 'want_partner';
    case ToCheck = 'to_check';
    case WatchedTogether = 'watched_together';
    case WatchedMe = 'watched_me';
    case WatchedPartner = 'watched_partner';

    public function label(): string
    {
        return match ($this) {
            self::WantTogether => __('We want to watch'),
            self::WantMe => __('Wants — :name', ['name' => Viewer::Me->label()]),
            self::WantPartner => __('Wants — :name', ['name' => Viewer::Partner->label()]),
            self::ToCheck => __('To check'),
            self::WatchedTogether => __('Watched together'),
            self::WatchedMe => __('Watched — :name', ['name' => Viewer::Me->label()]),
            self::WatchedPartner => __('Watched — :name', ['name' => Viewer::Partner->label()]),
        };
    }

    /**
     * Tone of the shelf's badge (see the ui.badge component).
     */
    public function tone(): string
    {
        return match ($this) {
            self::WantTogether, self::WantMe, self::WantPartner => 'todo',
            self::ToCheck => 'watch',
            self::WatchedTogether, self::WatchedMe, self::WatchedPartner => 'done',
        };
    }

    /**
     * The states the shelf stands for when used as a preset: mine first, then the partner's.
     *
     * @return array{?ViewerState, ?ViewerState}
     */
    public function states(): array
    {
        return match ($this) {
            self::WantTogether => [ViewerState::Wants, ViewerState::Wants],
            self::WantMe => [ViewerState::Wants, null],
            self::WantPartner => [null, ViewerState::Wants],
            self::ToCheck => [null, null],
            self::WatchedTogether => [ViewerState::Watched, ViewerState::Watched],
            self::WatchedMe => [ViewerState::Watched, null],
            self::WatchedPartner => [null, ViewerState::Watched],
        };
    }

    /**
     * The one viewer the shelf belongs to; none for the shelves of both and for "to check".
     */
    public function viewer(): ?Viewer
    {
        return match ($this) {
            self::WantMe, self::WatchedMe => Viewer::Me,
            self::WantPartner, self::WatchedPartner => Viewer::Partner,
            default => null,
        };
    }

    /**
     * Shelves of titles somebody wants to watch: one per audience, both viewers first.
     *
     * @return list<self>
     */
    public static function wanted(): array
    {
        return [self::WantTogether, self::WantMe, self::WantPartner];
    }

    /**
     * Shelves of titles somebody has already watched: one per audience, both viewers first.
     *
     * @return list<self>
     */
    public static function behind(): array
    {
        return [self::WatchedTogether, self::WatchedMe, self::WatchedPartner];
    }

    /**
     * The shelves a title with these states stands on: watched ones first.
     *
     * @return list<self>
     */
    public static function of(?ViewerState $me, ?ViewerState $partner): array
    {
        if ($me === null && $partner === null) {
            return [self::ToCheck];
        }

        $watched = [self::WatchedTogether, self::WatchedMe, self::WatchedPartner];
        $wanted = [self::WantTogether, self::WantMe, self::WantPartner];

        return array_values(array_filter([
            self::shared($me, $partner, ViewerState::Watched, ...$watched),
            self::shared($me, $partner, ViewerState::Wants, ...$wanted),
        ]));
    }

    private static function shared(
        ?ViewerState $me,
        ?ViewerState $partner,
        ViewerState $state,
        self $both,
        self $mine,
        self $theirs,
    ): ?self {
        return match (true) {
            $me === $state && $partner === $state => $both,
            $me === $state => $mine,
            $partner === $state => $theirs,
            default => null,
        };
    }
}
