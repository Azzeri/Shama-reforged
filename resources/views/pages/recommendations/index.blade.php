<?php

use App\Dashboard\Dashboard;
use App\Dashboard\Game\Status;
use App\Dashboard\Game\ValidationError;
use App\Dashboard\Igdb\IgdbUnavailable;
use App\Dashboard\Recommend\Recommendations;
use App\Dashboard\Screens\RecommendedGame;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Renderless;
use Livewire\Component;

use function Illuminate\Support\defer;

/**
 * Recommended PC games by section; each can go to the library as "to check" or be dismissed.
 * A decision is one tap: the browser hides the card at once and sends the decisions one after
 * another without having the page drawn again; the lists are read anew when the taps stop
 * (see resources/js/decisions.js).
 */
new #[Layout('layouts::app')] class extends Component {
    private const PAGE = 12;

    private const ID = 'id';

    private const ERROR = 'error';

    /** @var array<string, int> how many cards each section shows */
    public array $shown = [
        Recommendations::CLASSICS => self::PAGE,
        Recommendations::NEW => self::PAGE,
        Recommendations::UPCOMING => self::PAGE,
    ];

    /** The first visit computes the list; until that is done the page says it is picking games. */
    public bool $loaded = false;

    public ?int $detailsId = null;

    public ?string $error = null;

    public function render()
    {
        return $this->view()->title(__('Recommendations'));
    }

    /**
     * @return array<string, mixed> the three sections, when they were computed and the dismissed games
     */
    #[Computed]
    public function data(): array
    {
        $service = Dashboard::recommendations();

        return $service->list() + ['dismissed' => $service->dismissed()];
    }

    /**
     * @return list<array{key: string, label: string, hint: string}>
     */
    #[Computed]
    public function sections(): array
    {
        return [
            [
                'key' => Recommendations::CLASSICS,
                'label' => __('Classics'),
                'hint' => __('Older than 5 years, highly rated, similar to the games you liked.'),
            ],
            [
                'key' => Recommendations::NEW,
                'label' => __('New releases'),
                'hint' => __('Released in the last 12 months, well rated.'),
            ],
            [
                'key' => Recommendations::UPCOMING,
                'label' => __('Upcoming'),
                'hint' => __('Releases in the next six months, the most awaited.'),
            ],
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    #[Computed]
    public function details(): ?array
    {
        return $this->detailsId === null ? null : $this->find($this->detailsId);
    }

    /** Called once the page is on screen: nothing computed yet means the first visit, so compute now. */
    public function firstLoad(): void
    {
        if ($this->data['computedAt'] === null) {
            $this->refresh();
        }
        $this->loaded = true;
    }

    public function refresh(): void
    {
        $this->attempt(static fn () => Dashboard::recommendations()->refresh());
        $this->loaded = true;
    }

    public function more(string $section): void
    {
        if (isset($this->shown[$section])) {
            $this->shown[$section] += self::PAGE;
        }
    }

    public function open(int $igdbId): void
    {
        $this->detailsId = $this->find($igdbId) === null ? null : $igdbId;
    }

    public function closeDetails(): void
    {
        $this->detailsId = null;
    }

    /**
     * Puts the game into the library as "to check", from what the recommendation already holds:
     * nothing is asked of the game database before the answer. The rest of its data is read once
     * the answer has gone out. The browser has hidden the card already, so nothing is drawn.
     *
     * @return array{id?: int, error?: string}
     */
    #[Renderless]
    public function add(int $igdbId): array
    {
        $rec = Dashboard::recommendations()->find($igdbId);
        if ($rec === null) {
            return [self::ERROR => __('This game is no longer among the recommendations.')];
        }
        if ($this->libraryGame($igdbId, null) !== null) {
            return [self::ERROR => __('“:title” is already in the library.', ['title' => $rec['title']])];
        }

        try {
            $gameId = RecommendedGame::addSuggested($rec);
        } catch (ValidationError $e) {
            return [self::ERROR => $e->getMessage()];
        }
        defer(static fn () => RecommendedGame::complete($gameId));

        return [self::ID => $gameId];
    }

    /**
     * A dismissed game does not come back in the recommendations until it is restored.
     *
     * @return array{error?: string}
     */
    #[Renderless]
    public function dismiss(int $igdbId): array
    {
        if (Dashboard::recommendations()->find($igdbId) === null) {
            return [self::ERROR => __('This game is no longer among the recommendations.')];
        }
        Dashboard::recommendations()->dismiss($igdbId);

        return [];
    }

    /**
     * Takes the last decision back: the dismissed game returns, the added one leaves the
     * library – as long as it is still only "to check".
     */
    #[Renderless]
    public function undo(int $igdbId): void
    {
        $gameId = $this->libraryGame($igdbId, Status::ToCheck);
        if ($gameId !== null) {
            Dashboard::games()->delete($gameId);
        }
        Dashboard::recommendations()->restore($igdbId);
    }

    public function restore(int $igdbId): void
    {
        $this->attempt(static fn () => Dashboard::recommendations()->restore($igdbId));
    }

    /**
     * Runs an action that may reach the game database and turns its failure into a message on the page.
     */
    private function attempt(callable $action): void
    {
        $this->error = null;
        try {
            $action();
        } catch (IgdbUnavailable|ValidationError $e) {
            $this->error = $e->getMessage();
        } finally {
            unset($this->data, $this->details);
        }
    }

    /**
     * Id of the library game linked with the game database entry, optionally only in the given status.
     */
    private function libraryGame(int $igdbId, ?Status $status): ?int
    {
        $id = DB::table('games')
            ->where('igdb_id', $igdbId)
            ->when($status !== null, static fn ($query) => $query->where('status', $status?->value))
            ->value('id');

        return $id === null ? null : (int) $id;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function find(int $igdbId): ?array
    {
        foreach ($this->sections as $section) {
            foreach ($this->data[$section['key']] as $rec) {
                if ((int) $rec['igdbId'] === $igdbId) {
                    return $rec;
                }
            }
        }

        return null;
    }
}; ?>

@use('App\Dashboard\Screens\PartialDateText')
@php
$data = $this->data;
$texts = [
    'added' => __('Added ":title" to "To check".'),
    'dismissed' => __('Dismissed ":title" – it will not come back in the recommendations.'),
    'failed' => __('Could not save the changes. Try again.'),
];
@endphp
<section class="w-full space-y-5 lg:max-w-[1180px] lg:space-y-8 lg:px-6 lg:pt-5" wire:init="firstLoad" x-data="oneTapDecisions(@js($texts))">
    <div class="space-y-1.5">
        <x-ui.page-header :title="__('Recommendations')">
            <x-ui.pill variant="outline" :icon="null" wire:click="refresh" wire:loading.attr="disabled" class="disabled:opacity-45">
                <span wire:loading.remove wire:target="refresh, firstLoad">{{ __('Refresh') }}</span>
                <span wire:loading wire:target="refresh, firstLoad">{{ __('Computing…') }}</span>
            </x-ui.pill>
        </x-ui.page-header>
        <p class="text-[14px] text-muted">
            {{ __('PC games picked for your library') }}@if ($data['computedAt']) · {{ __('computed :when', ['when' => PartialDateText::moment($data['computedAt'])]) }}@endif
        </p>
    </div>

    @if ($error)
    <div role="alert" class="rounded-[14px] border border-today-border bg-today px-3.5 py-3 text-[14px] font-medium text-today-ink">{{ $error }}</div>
    @endif

    <div x-show="failure" style="display: none" role="alert" class="rounded-[14px] border border-today-border bg-today px-3.5 py-3 text-[14px] font-medium text-today-ink" x-text="failure"></div>

    @if (! $loaded && $data['computedAt'] === null)
    <x-ui.card class="px-4 py-8 text-center">
        <p class="font-fraunces text-[20px] font-semibold text-ink">{{ __('Picking games…') }}</p>
        <p class="mt-1 text-[14px] text-muted">{{ __('The first computation takes a few seconds.') }}</p>
    </x-ui.card>
    @else
    @foreach ($this->sections as $section)
    @php($items = $data[$section['key']])
    <div class="space-y-3" wire:key="section-{{ $section['key'] }}">
        <div>
            <h2 class="flex items-baseline gap-2 font-fraunces text-[22px] font-semibold text-ink">
                {{ $section['label'] }}
                <span class="font-sans text-[14px] font-medium text-muted" x-text="left('{{ $section['key'] }}', {{ count($items) }})">{{ count($items) }}</span>
            </h2>
            <p class="text-[13px] text-muted">{{ $section['hint'] }}</p>
        </div>
        @if ($items === [])
        <p class="text-[14px] text-muted">{{ __('No suggestions – press "Refresh".') }}</p>
        @else
        <div data-section="{{ $section['key'] }}" class="grid grid-cols-2 gap-x-3 gap-y-6 sm:grid-cols-3 lg:grid-cols-4 lg:gap-x-4 xl:grid-cols-6">
            @foreach (array_slice($items, 0, $shown[$section['key']]) as $rec)
            <x-games.recommendations.card :rec="$rec" wire:key="rec-{{ $rec['igdbId'] }}" />
            @endforeach
        </div>
        @endif
        @if (count($items) > $shown[$section['key']])
        <div class="flex justify-center">
            <button type="button" wire:click="more('{{ $section['key'] }}')" class="inline-flex h-10 items-center rounded-full border border-field bg-surface px-4 text-[14px] font-semibold text-ink">{{ __('Show more') }}</button>
        </div>
        @endif
    </div>
    @endforeach
    @endif

    @if ($data['dismissed'] !== [])
    <x-ui.card>
        <div x-data="{ open: false }">
            <button type="button" x-on:click="open = ! open" x-bind:aria-expanded="open" class="flex min-h-[52px] w-full items-center gap-2 px-3.5 text-left text-[15px] font-semibold text-ink">
                <span class="flex-1">{{ __('Dismissed') }} ({{ count($data['dismissed']) }})</span>
                <x-icon.chevron-down class="size-[18px] text-muted transition-transform" x-bind:class="open ? 'rotate-180' : ''" />
            </button>
            <ul x-show="open" style="display: none">
                @foreach ($data['dismissed'] as $item)
                <li wire:key="dismissed-{{ $item['igdbId'] }}" class="flex min-h-[52px] items-center gap-3 border-t border-divider px-3.5 py-2">
                    <span class="min-w-0 flex-1 text-[15px] text-ink">{{ $item['title'] }}</span>
                    <span class="shrink-0 text-[13px] text-muted">{{ PartialDateText::day($item['dismissedAt']) }}</span>
                    <button type="button" wire:click="restore({{ $item['igdbId'] }})" wire:loading.attr="disabled" class="shrink-0 text-[14px] font-semibold text-terracotta">{{ __('Restore') }}</button>
                </li>
                @endforeach
            </ul>
        </div>
    </x-ui.card>
    @endif

    @if ($this->details)
    <x-games.recommendations.details :rec="$this->details" wire:key="details-{{ $detailsId }}" />
    @endif

    <x-ui.decision-toast :open-url="route('games.show', '__id__')" />
</section>
