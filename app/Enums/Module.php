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

    public function label(): string
    {
        return match ($this) {
            self::Meals => __('Meals'),
            self::Entertainment => __('Entertainment'),
            self::Learning => __('Learning'),
            self::Finance => __('Finance'),
            self::Wishlist => __('For later'),
            self::Trips => __('Trips'),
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
            default => [],
        };
    }

    /**
     * Screens listed in the module's own menu.
     *
     * @return list<array{route: string, paths: list<string>, icon: string, label: string}>
     */
    public function menu(): array
    {
        return match ($this) {
            self::Meals => [
                ['route' => 'meals.index', 'paths' => ['/meals'], 'icon' => 'calendar', 'label' => __('Plan')],
                ['route' => 'recipes.index', 'paths' => ['/recipes'], 'icon' => 'book', 'label' => __('Recipes')],
                [
                    'route' => 'shopping-list.index',
                    'paths' => ['/shopping-list'],
                    'icon' => 'cart',
                    'label' => __('Shopping'),
                ],
                [
                    'route' => 'ingredients.index',
                    'paths' => ['/ingredients'],
                    'icon' => 'pantry',
                    'label' => __('Ingredients'),
                ],
            ],
            default => [],
        };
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
