<?php

namespace App\Enums;

/**
 * Parts of the app a user can be given access to. Only modules that are
 * already built can be opened; the others show up on the hub as planned.
 *
 * @author Mariusz Waloszczyk
 */
enum Module: string
{
    case Meals = 'meals';
    case Entertainment = 'entertainment';
    case Learning = 'learning';
    case Finance = 'finance';
    case Wishlist = 'wishlist';
    case Trips = 'trips';
    case Genealogy = 'genealogy';

    public function label(): string
    {
        return match ($this) {
            self::Meals => __('Meals'),
            self::Entertainment => __('Entertainment'),
            self::Learning => __('Learning'),
            self::Finance => __('Finance'),
            self::Wishlist => __('For later'),
            self::Trips => __('Trips'),
            self::Genealogy => __('Genealogy'),
        };
    }

    public function icon(): string
    {
        return match ($this) {
            self::Meals => 'meals',
            self::Entertainment => 'gamepad',
            self::Learning => 'learning',
            self::Finance => 'wallet',
            self::Wishlist => 'bag',
            self::Trips => 'suitcase',
            self::Genealogy => 'family-tree',
        };
    }

    public function isAvailable(): bool
    {
        return $this->homeRoute() !== null;
    }

    public function homeRoute(): ?string
    {
        return match ($this) {
            self::Meals => 'meals.index',
            self::Entertainment => 'games.index',
            self::Finance => 'savings.index',
            self::Genealogy => 'genealogy.index',
            default => null,
        };
    }

    /**
     * URL prefixes of the module's screens, used to mark it as the current one.
     *
     * @return list<string>
     */
    public function paths(): array
    {
        return match ($this) {
            self::Meals => ['/meals', '/recipes', '/shopping-list', '/ingredients'],
            self::Entertainment => ['/rozrywka'],
            self::Finance => ['/finanse'],
            self::Genealogy => ['/genealogia'],
            default => [],
        };
    }

    /**
     * Screens listed in the module's own menu on desktops.
     *
     * @return list<array{route: string, paths: list<string>, icon: string, label: string}>
     */
    public function menu(): array
    {
        return match ($this) {
            self::Meals => [
                self::item('meals.index', '/meals', 'calendar', __('Plan')),
                self::item('recipes.index', '/recipes', 'book', __('Recipes')),
                self::item('shopping-list.index', '/shopping-list', 'cart', __('Shopping')),
                self::item('ingredients.index', '/ingredients', 'pantry', __('Ingredients')),
            ],
            self::Entertainment => [
                self::item('games.index', '/rozrywka/gry', 'gamepad', __('Library')),
                self::item('trophies.index', '/rozrywka/trofea', 'trophy', __('Trophies')),
                self::item('recommendations.index', '/rozrywka/rekomendacje', 'sparkle', __('Recommendations')),
                self::item('prices.index', '/rozrywka/ceny', 'tag', __('Prices')),
                self::item('data-review.index', '/rozrywka/przeglad', 'alert', __('Data review')),
                self::item('quests.index', '/rozrywka/quest-journal', 'project-tamriel', __('Project Tamriel')),
                self::item('movies.index', '/rozrywka/filmy', 'film', __('Films and series')),
            ],
            self::Finance => [
                self::item('savings.index', '/finanse/oszczednosci', 'wallet', __('Savings')),
            ],
            self::Genealogy => [
                self::item('genealogy.index', '/genealogia/drzewo', 'family-tree', __('Tree')),
                self::item('genealogy.people', '/genealogia/osoby', 'search', __('People')),
            ],
            default => [],
        };
    }

    /**
     * Tabs of the module's bottom bar on phones (the "Start" tab is added by the bar itself).
     * A module with more screens than fit keeps the rest behind a "More" tab.
     *
     * @return list<array{route: string, paths: list<string>, icon: string, label: string}>
     */
    public function tabs(): array
    {
        return match ($this) {
            self::Entertainment => [
                self::item('games.index', '/rozrywka/gry', 'gamepad', __('Games')),
                self::item('trophies.index', '/rozrywka/trofea', 'trophy', __('Trophies')),
                self::item('prices.index', '/rozrywka/ceny', 'tag', __('Prices')),
                [
                    'route' => 'entertainment.more',
                    'paths' => [
                        '/rozrywka/wiecej', '/rozrywka/rekomendacje', '/rozrywka/przeglad', '/rozrywka/quest-journal',
                        '/rozrywka/filmy',
                    ],
                    'icon' => 'dots',
                    'label' => __('More'),
                ],
            ],
            default => $this->menu(),
        };
    }

    /**
     * Routes of the module's main screens: the ones that show the bottom bar on phones.
     * Besides the menu and the tabs these are screens reached by a switch inside another main screen.
     *
     * @return list<string>
     */
    public function mainRoutes(): array
    {
        return array_values(array_unique([
            ...array_column($this->menu(), 'route'),
            ...array_column($this->tabs(), 'route'),
            ...match ($this) {
                self::Entertainment => ['movies.recommendations'],
                default => [],
            },
        ]));
    }

    /**
     * @return array{route: string, paths: list<string>, icon: string, label: string}
     */
    private static function item(string $route, string $path, string $icon, string $label): array
    {
        return ['route' => $route, 'paths' => [$path], 'icon' => $icon, 'label' => $label];
    }

    public static function forPath(string $path): ?self
    {
        foreach (self::cases() as $module) {
            foreach ($module->paths() as $prefix) {
                if ($path === $prefix || str_starts_with($path, $prefix.'/')) {
                    return $module;
                }
            }
        }

        return null;
    }
}
