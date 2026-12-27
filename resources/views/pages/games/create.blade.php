<?php

use App\Dashboard\Dashboard;
use App\Dashboard\Game\OwnedOn;
use App\Dashboard\Game\Priority;
use App\Dashboard\Game\Status;
use App\Dashboard\Game\ValidationError;
use App\Dashboard\Igdb\IgdbUnavailable;
use App\Dashboard\Library\GameIntake;
use App\Dashboard\Library\LibraryLabels;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithFileUploads;

/**
 * Adding a game: step 1 – find it in the game database, step 2 – the form with the fetched data
 * to correct (or filled in by hand). Without the game database keys only the form is shown.
 */
new #[Layout('layouts::app')] class extends Component {
    use WithFileUploads;

    public const int STEP_SEARCH = 1;

    public const int STEP_FORM = 2;

    private const int MIN_QUERY = 2;

    private const string COVER_RULE = 'image|mimes:jpg,jpeg,png,webp,gif|max:10240';

    private const string COVER_KIND = 'cover';

    private const string COVER_CLEARED = 'cover-cleared';

    public int $step = self::STEP_SEARCH;

    public string $query = '';

    /** @var list<array<string, mixed>> */
    #[Locked]
    public array $results = [];

    #[Locked]
    public bool $searched = false;

    /** Data from the game database the form was filled from (kept as the reference for later comparisons). */
    #[Locked]
    public ?array $igdb = null;

    public string $title = '';

    public string $developer = '';

    public string $publisher = '';

    public string $releaseDate = '';

    public string $country = '';

    /** @var list<string> */
    public array $genres = [];

    public string $newGenre = '';

    public string $status = Status::ToCheck->value;

    public string $priority = Priority::Normal->value;

    public bool $coopTogether = false;

    public bool $weakHardware = false;

    /** @var list<string> */
    public array $ownedOn = [];

    public string $note = '';

    public string $purchaseDate = '';

    public string $purchasePrice = '';

    public string $startedAt = '';

    public string $finishedAt = '';

    public string $playtimeHours = '';

    public bool $playtimeApprox = true;

    /** @var \Livewire\Features\SupportFileUploads\TemporaryUploadedFile|null */
    public $cover = null;

    public ?string $error = null;

    /** The game saved with "Add and next": shown as a confirmation above the next search. */
    #[Locked]
    public ?array $added = null;

    public function mount(): void
    {
        if (! $this->igdbConfigured) {
            $this->step = self::STEP_FORM;
        }
    }

    public function render()
    {
        return $this->view()->title(__('Add game'));
    }

    #[Computed]
    public function igdbConfigured(): bool
    {
        return Dashboard::igdbClient()->isConfigured();
    }

    /**
     * Genres to choose from: the saved list plus the ones the game database gave for this game.
     *
     * @return list<string>
     */
    #[Computed]
    public function genreOptions(): array
    {
        return array_values(array_unique([...Dashboard::genres()->names(), ...$this->genres]));
    }

    public function updatedQuery(): void
    {
        $this->error = null;
        $this->results = [];
        $this->searched = false;
        if (mb_strlen(trim($this->query)) < self::MIN_QUERY) {
            return;
        }
        try {
            $this->results = $this->intake()->search($this->query);
            $this->searched = true;
        } catch (IgdbUnavailable $e) {
            $this->error = $e->getMessage();
        }
    }

    /**
     * A search result was chosen: a game already in the library opens its card, a new one fills the form.
     */
    public function pick(int $igdbId): void
    {
        foreach ($this->results as $result) {
            if ($result[GameIntake::IGDB_ID] === $igdbId && $result[GameIntake::GAME_ID] !== null) {
                $this->redirectRoute('games.show', ['game' => $result[GameIntake::GAME_ID]], navigate: true);

                return;
            }
        }
        $this->fetch($igdbId);
    }

    /**
     * "Fetch again": fresh data from the game database overwrite the form.
     */
    public function refetch(): void
    {
        if ($this->igdb !== null) {
            $this->fetch((int) $this->igdb[GameIntake::IGDB_ID]);
        }
    }

    public function manual(): void
    {
        $this->resetGameData();
        $this->step = self::STEP_FORM;
    }

    public function backToSearch(): void
    {
        $this->error = null;
        $this->step = self::STEP_SEARCH;
    }

    public function addGenre(): void
    {
        $name = trim($this->newGenre);
        if ($name === '') {
            return;
        }
        try {
            Dashboard::genres()->add($name);
        } catch (ValidationError $e) {
            $this->error = $e->getMessage();

            return;
        }
        $this->error = null;
        $this->newGenre = '';
        if (! in_array($name, $this->genres, true)) {
            $this->genres[] = $name;
        }
        unset($this->genreOptions);
    }

    public function updatedCover(): void
    {
        $this->resetErrorBag(self::COVER_KIND);
        try {
            $this->validateOnly(self::COVER_KIND, [self::COVER_KIND => self::COVER_RULE]);
        } catch (ValidationException) {
            $this->removeCover();
            $this->addError(self::COVER_KIND, __('Supported formats: JPG, PNG, WebP, GIF, up to 10 MB.'));
        }
    }

    public function removeCover(): void
    {
        $this->reset(self::COVER_KIND);
        $this->dispatch(self::COVER_CLEARED);
    }

    public function save(bool $next = false): void
    {
        $this->error = null;
        $this->added = null;
        if (trim($this->title) === '') {
            $this->error = __('Enter the game title.');

            return;
        }
        try {
            $id = $this->intake()->create($this->input());
            if ($this->cover !== null) {
                Dashboard::games()->setImage($id, self::COVER_KIND, $this->cover->getRealPath());
            }
        } catch (ValidationError $e) {
            $this->error = $e->getMessage();
            if (! isset($id)) {
                return;
            }
        }

        if (! $next) {
            $this->redirectRoute('games.show', ['game' => $id], navigate: true);

            return;
        }
        $this->added = ['id' => $id, 'title' => trim($this->title)];
        $this->resetGameData();
        $this->reset('note', 'purchaseDate', 'purchasePrice', 'startedAt', 'finishedAt', 'playtimeHours');
        $this->reset('playtimeApprox', 'query', 'results', 'searched');
        $this->step = $this->igdbConfigured ? self::STEP_SEARCH : self::STEP_FORM;
    }

    /**
     * The form as the games service takes it.
     *
     * @return array<string, mixed>
     */
    private function input(): array
    {
        $status = Status::tryFrom($this->status);
        $input = [
            'title' => $this->title,
            'developer' => $this->developer,
            'publisher' => $this->publisher,
            'releaseDate' => $this->releaseDate,
            'country' => $this->country,
            'genres' => $this->genres,
            'status' => $this->status,
            'priority' => $this->priority,
            'playingNow' => false,
            'coopTogether' => $this->coopTogether,
            'weakHardware' => $this->weakHardware,
            'ownedOn' => $status?->isOwned() ? $this->ownedOn : [],
            'note' => $this->note,
            'purchaseDate' => $this->purchaseDate,
            'purchasePrice' => $this->purchasePrice,
            'startedAt' => $this->startedAt,
            'finishedAt' => $this->finishedAt,
            'playtimeHours' => $this->playtimeHours,
            'playtimeApprox' => $this->playtimeApprox,
            'coverSource' => $this->cover !== null ? null : ($this->igdb['coverSource'] ?? null),
            'heroSource' => $this->igdb['heroSource'] ?? null,
        ];
        if ($this->igdb !== null) {
            $input[GameIntake::IGDB_ID] = $this->igdb[GameIntake::IGDB_ID];
            $input['steamAppId'] = $this->igdb['steamAppId'] ?? null;
            $input['igdbSnapshot'] = $this->igdb;
        }

        return $input;
    }

    private function fetch(int $igdbId): void
    {
        $this->error = null;
        try {
            $details = Dashboard::igdb()->details($igdbId);
        } catch (IgdbUnavailable $e) {
            $this->error = $e->getMessage();

            return;
        }
        if ($details === null) {
            $this->error = __('This game is no longer in the game database.');

            return;
        }
        $this->igdb = $details;
        $this->title = (string) $details['title'];
        $this->developer = (string) ($details['developer'] ?? '');
        $this->publisher = (string) ($details['publisher'] ?? '');
        $this->releaseDate = (string) ($details['releaseDate'] ?? '');
        $this->country = (string) ($details['country'] ?? '');
        $this->genres = array_values($details['genres'] ?? []);
        $this->removeCover();
        $this->step = self::STEP_FORM;
    }

    private function resetGameData(): void
    {
        $this->reset('igdb', 'title', 'developer', 'publisher', 'releaseDate', 'country', 'genres', 'newGenre');
        $this->removeCover();
    }

    private function intake(): GameIntake
    {
        return new GameIntake(Dashboard::games(), Dashboard::igdb(), Dashboard::dlcs(), Dashboard::refresh());
    }
}; ?>

@php
$label = 'block text-[11px] font-semibold uppercase tracking-[0.09em] text-muted mb-1.5';
$input = 'w-full';
$missing = fn (string $value): bool => $this->igdb !== null && trim($value) === '';
$missingMark = '<span class="normal-case tracking-normal font-medium text-gold-dark">· '.e(__('missing in the database')).'</span>';
$missingHint = __('Fill in or leave empty');
$partialRelease = $releaseDate !== '' && ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $releaseDate);
$statusGroups = [
    __('I have it') => array_filter(Status::cases(), fn (Status $s): bool => $s->isOwned()),
    __('I do not have it') => array_filter(Status::cases(), fn (Status $s): bool => ! $s->isOwned()),
];
$withPriority = array_values(array_map(fn (Status $s): string => $s->value, array_filter(Status::cases(), fn (Status $s): bool => $s->hasPriority())));
$owned = array_values(array_map(fn (Status $s): string => $s->value, array_filter(Status::cases(), fn (Status $s): bool => $s->isOwned())));
$coverSource = $igdb['coverSource'] ?? null;
@endphp

<section class="w-full space-y-4">
    <x-ui.sub-header :title="__('Add game')" :back-href="route('games.index')" :back-label="__('Games')">
        <p class="text-[13px] text-muted">
            @if ($step === $this::STEP_SEARCH)
            {{ __('Step 1 of 2 · find the game') }}
            @elseif ($this->igdbConfigured)
            {{ __('Step 2 of 2 · fill in the data') }}
            @else
            {{ __('Enter the data by hand · no IGDB keys in .env') }}
            @endif
        </p>
    </x-ui.sub-header>

    @if ($added)
    <div class="flex flex-wrap items-center gap-x-2 gap-y-1 rounded-[14px] bg-sage-light px-3.5 py-3 text-[14px] text-forest">
        <x-icon.check class="size-4" />
        <span>{{ __('Added “:title”.', ['title' => $added['title']]) }}</span>
        <a href="{{ route('games.show', $added['id']) }}" wire:navigate class="font-semibold underline">{{ __('Open the game card') }}</a>
    </div>
    @endif

    @if ($step === $this::STEP_SEARCH)
    <x-ui.card class="flex min-h-[360px] flex-col gap-3 p-4 lg:max-w-[720px] lg:p-5">
        <label for="igdb-query" class="text-[15px] font-semibold text-ink">{{ __('Find the game in the game database') }}</label>
        <div class="relative">
            <x-icon.search class="pointer-events-none absolute left-3 top-1/2 size-[18px] -translate-y-1/2 text-muted" />
            <input id="igdb-query" type="search" enterkeyhint="search" autocomplete="off" autofocus wire:model.live.debounce.300ms="query" placeholder="{{ __('Game title') }}" class="h-11 w-full rounded-xl border border-field bg-surface pl-10 pr-3 text-base text-ink placeholder:text-muted focus:border-ink focus:outline-none focus:ring-1 focus:ring-ink" />
        </div>
        <p class="min-h-5 text-[13px] text-muted" aria-live="polite">
            <span wire:loading wire:target="query">{{ __('Searching…') }}</span>
            <span wire:loading wire:target="pick">{{ __('Fetching the data from the game database…') }}</span>
            <span wire:loading.remove wire:target="query, pick">
                @if ($searched)
                {{ trans_choice(':count result from the game database|:count results from the game database', count($results)) }}
                @else
                {{ __('Pick a result to go on.') }}
                @endif
            </span>
        </p>

        @if ($error)
        <p role="alert" class="rounded-[14px] bg-today px-3.5 py-2.5 text-[14px] font-medium text-today-ink">{{ $error }}</p>
        @endif

        @if ($results !== [])
        <ul class="flex flex-col gap-1.5">
            @foreach ($results as $result)
            <li wire:key="igdb-{{ $result['igdbId'] }}">
                <button type="button" wire:click="pick({{ $result['igdbId'] }})" class="flex w-full items-center gap-3 rounded-[14px] border border-line bg-surface p-2 text-left transition-colors hover:bg-selected">
                    <span class="relative block aspect-[3/4] w-10 shrink-0 overflow-hidden rounded-[6px] bg-sand">
                        @if ($result['coverThumb'])
                        <img src="{{ $result['coverThumb'] }}" alt="" loading="lazy" class="absolute inset-0 size-full object-cover">
                        @endif
                    </span>
                    <span class="flex min-w-0 flex-1 flex-col">
                        <span class="text-[15px] font-semibold text-ink">{{ $result['title'] }}</span>
                        <span class="text-[13px] text-muted">{{ implode(' · ', array_filter([$result['developer'], $result['year'], $result['kind']])) }}</span>
                    </span>
                    @if ($result['gameId'] !== null)
                    <span class="shrink-0 text-[13px] font-semibold text-terracotta">{{ __('In the library – open') }}</span>
                    @endif
                </button>
            </li>
            @endforeach
        </ul>
        @endif

        <button type="button" wire:click="manual" class="self-start text-[14px] font-semibold text-terracotta">{{ __('Not on the list? Add by hand') }}</button>

        <div class="mt-auto flex justify-end pt-2">
            <a href="{{ route('games.index') }}" wire:navigate class="inline-flex h-11 items-center rounded-full border border-field bg-surface px-[18px] text-[14px] font-semibold text-ink">{{ __('Cancel') }}</a>
        </div>
    </x-ui.card>
    @else
    <form wire:submit="save" class="space-y-4 pb-24 lg:pb-0">
        @if ($this->igdbConfigured)
        <div class="flex flex-wrap items-center gap-x-2 gap-y-1 rounded-[14px] bg-sand px-3.5 py-2.5 text-[14px] text-ink-soft">
            <span>{{ $igdb ? __('Chosen game:') : __('You are adding by hand') }}</span>
            @if ($igdb)
            <b class="font-semibold text-ink">{{ $igdb['title'] }}</b>
            @endif
            <button type="button" wire:click="backToSearch" class="ml-auto inline-flex h-9 items-center rounded-full border border-field bg-surface px-3.5 text-[13px] font-semibold text-ink">{{ $igdb ? __('Change the game') : __('Search the game database') }}</button>
        </div>
        @endif

        <div class="space-y-4 lg:grid lg:grid-cols-[220px_minmax(0,1fr)] lg:items-start lg:gap-6 lg:space-y-0">
            <div
                x-data="{ local: null, clear() { this.local = null; this.$refs.file.value = '' } }"
                x-on:cover-cleared.window="clear()"
                class="flex items-start gap-4 lg:flex-col lg:gap-3">
                <span class="relative block aspect-[3/4] w-28 shrink-0 overflow-hidden rounded-[14px] bg-sand lg:w-full">
                    <template x-if="local">
                        <img x-bind:src="local" alt="" class="absolute inset-0 size-full object-cover">
                    </template>
                    @if ($coverSource)
                    <img x-show="! local" src="{{ $coverSource }}" alt="" class="absolute inset-0 size-full object-cover">
                    @else
                    <span x-show="! local" class="absolute inset-x-3 bottom-3 font-fraunces text-[16px] font-semibold leading-tight text-ink">{{ $title !== '' ? $title : __('Cover') }}</span>
                    @endif
                </span>
                <div class="flex min-w-0 flex-1 flex-col items-start gap-2 lg:w-full">
                    <span class="text-[13px] text-muted">{{ $cover ? __('Cover from the disk') : ($coverSource ? __('Cover from the game database') : __('No cover')) }}</span>
                    <input x-ref="file" type="file" accept="image/*" wire:model="cover" class="sr-only" tabindex="-1" aria-label="{{ __('Cover') }}" x-on:change="local = $event.target.files[0] ? URL.createObjectURL($event.target.files[0]) : null" />
                    <button type="button" x-on:click="$refs.file.click()" class="inline-flex h-10 items-center rounded-full border border-dashed border-field bg-surface px-3.5 text-[14px] font-semibold text-ink">{{ $cover || $coverSource ? __('Change the cover') : __('Choose a cover') }}</button>
                    <span wire:loading wire:target="cover" class="text-[13px] text-muted">{{ __('Uploading…') }}</span>
                    @if ($cover)
                    <button type="button" wire:click="removeCover" class="text-[14px] font-semibold text-terracotta">{{ $coverSource ? __('Back to the cover from the database') : __('Remove the cover') }}</button>
                    @endif
                    <x-ui.field-error name="cover" />
                </div>
            </div>

            <div class="space-y-4">
                <x-ui.card class="space-y-4 p-4 lg:p-5">
                    <div class="flex flex-wrap items-baseline justify-between gap-x-3 gap-y-1">
                        <h2 class="font-fraunces text-[20px] font-semibold text-ink">{{ __('Game data') }}
                            @if ($igdb)
                            <span class="font-inter text-[13px] font-normal text-muted">· {{ __('fetched from the database, you can correct them') }}</span>
                            @endif
                        </h2>
                        @if ($igdb)
                        <button type="button" wire:click="refetch" wire:loading.attr="disabled" class="text-[14px] font-semibold text-terracotta disabled:opacity-45">{{ __('Fetch again') }}</button>
                        @endif
                    </div>
                    <div class="grid gap-4 lg:grid-cols-2">
                        <div class="lg:col-span-2">
                            <label for="game-title" class="{{ $label }}">{{ __('Title') }} <span aria-hidden="true">*</span></label>
                            <x-ui.text-input id="game-title" wire:model="title" class="{{ $input }}" required :autofocus="$igdb === null" />
                        </div>
                        <div>
                            <label for="game-developer" class="{{ $label }}">{{ __('Developer') }} @if ($missing($developer)){!! $missingMark !!}@endif</label>
                            <x-ui.text-input id="game-developer" wire:model.blur="developer" class="{{ $input }}" :placeholder="$missing($developer) ? $missingHint : null" />
                        </div>
                        <div>
                            <label for="game-publisher" class="{{ $label }}">{{ __('Publisher') }} @if ($missing($publisher)){!! $missingMark !!}@endif</label>
                            <x-ui.text-input id="game-publisher" wire:model.blur="publisher" class="{{ $input }}" :placeholder="$missing($publisher) ? $missingHint : null" />
                        </div>
                        <div>
                            <label for="game-release" class="{{ $label }}">{{ __('PC release date') }} @if ($missing($releaseDate)){!! $missingMark !!}@endif</label>
                            <x-ui.text-input id="game-release" type="date" min="1970-01-01" max="2100-12-31" wire:model.blur="releaseDate" class="{{ $input }}" />
                            @if ($partialRelease)
                            <p class="mt-1.5 text-[13px] text-muted">{{ __('Incomplete date: :date · it stays until you pick an exact one', ['date' => $releaseDate]) }}</p>
                            @endif
                        </div>
                        <div>
                            <label for="game-country" class="{{ $label }}">{{ __('Developer’s country') }} @if ($missing($country)){!! $missingMark !!}@endif</label>
                            <x-ui.text-input id="game-country" wire:model.blur="country" class="{{ $input }}" :placeholder="$missing($country) ? $missingHint : null" />
                        </div>
                        <fieldset class="lg:col-span-2">
                            <legend class="{{ $label }}">{{ __('Genres') }} <span class="normal-case tracking-normal font-normal">· {{ __('from the list, they are used in statistics') }}</span></legend>
                            <div class="flex flex-wrap gap-2" x-data="{ adding: false }">
                                @foreach ($this->genreOptions as $genre)
                                <x-ui.pill-checkbox wire:key="genre-{{ md5($genre) }}" wire:model="genres" :value="$genre" color="ink">{{ $genre }}</x-ui.pill-checkbox>
                                @endforeach
                                <button type="button" x-show="! adding" x-on:click="adding = true; $nextTick(() => $refs.genre.focus())" class="inline-flex h-9 items-center rounded-full border border-dashed border-field bg-surface px-3.5 text-[14px] font-medium text-ink">{{ __('New genre') }}</button>
                                <span x-show="adding" style="display: none" class="flex items-center gap-2">
                                    <input x-ref="genre" type="text" maxlength="40" wire:model="newGenre" aria-label="{{ __('Genre name') }}" x-on:keydown.enter.prevent="$wire.addGenre(); adding = false" x-on:keydown.escape.stop="adding = false" class="h-9 w-44 rounded-xl border border-field bg-surface px-3 text-[14px] text-ink focus:border-ink focus:outline-none focus:ring-1 focus:ring-ink" />
                                    <button type="button" x-on:click="$wire.addGenre(); adding = false" class="inline-flex h-9 items-center rounded-full border border-field bg-surface px-3.5 text-[14px] font-semibold text-ink">{{ __('Add') }}</button>
                                </span>
                            </div>
                        </fieldset>
                    </div>
                    <p class="text-[13px] text-muted">{{ __('A game with empty fields will show up in the data review.') }}</p>
                </x-ui.card>

                <x-ui.card class="space-y-4 p-4 lg:p-5">
                    <h2 class="font-fraunces text-[20px] font-semibold text-ink">{{ __('Mine') }}</h2>
                    <fieldset>
                        <legend class="{{ $label }}">{{ __('Status') }}</legend>
                        <div class="flex flex-col gap-2">
                            @foreach ($statusGroups as $groupLabel => $group)
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="w-16 shrink-0 text-[13px] text-muted">{{ $groupLabel }}</span>
                                @foreach ($group as $option)
                                <x-ui.pill-radio wire:key="status-{{ $option->value }}" wire:model="status" name="status" :value="$option->value">{{ LibraryLabels::status($option) }}</x-ui.pill-radio>
                                @endforeach
                            </div>
                            @endforeach
                        </div>
                    </fieldset>
                    <div class="flex flex-wrap items-start gap-x-6 gap-y-4">
                        <fieldset x-show="@js($withPriority).includes($wire.status)">
                            <legend class="{{ $label }}">{{ __('Priority') }}</legend>
                            <div class="flex flex-wrap gap-2">
                                @foreach (LibraryLabels::priorities() as $value => $name)
                                <x-ui.pill-radio wire:key="priority-{{ $value }}" wire:model="priority" name="priority" :value="$value" color="gold">{{ $name }}</x-ui.pill-radio>
                                @endforeach
                            </div>
                        </fieldset>
                        <fieldset>
                            <legend class="{{ $label }}">{{ __('Markers') }}</legend>
                            <div class="flex flex-wrap gap-2">
                                <x-ui.pill-checkbox wire:model="coopTogether" value="1" color="ink">{{ __('For two') }}</x-ui.pill-checkbox>
                                <x-ui.pill-checkbox wire:model="weakHardware" value="1" color="ink">{{ __('Weak hardware') }}</x-ui.pill-checkbox>
                            </div>
                        </fieldset>
                    </div>
                    <fieldset x-show="@js($owned).includes($wire.status)">
                        <legend class="{{ $label }}">{{ __('Where I have it') }}</legend>
                        <div class="flex flex-wrap gap-2">
                            @foreach (LibraryLabels::places() as $value => $name)
                            <x-ui.pill-checkbox wire:key="owned-{{ $value }}" wire:model="ownedOn" :value="$value" color="ink">{{ $name }}</x-ui.pill-checkbox>
                            @endforeach
                        </div>
                    </fieldset>
                    <div>
                        <label for="game-note" class="{{ $label }}">{{ __('Note') }}</label>
                        <x-ui.textarea id="game-note" rows="2" wire:model="note" placeholder="{{ __('E.g. where I heard about it') }}"></x-ui.textarea>
                    </div>
                </x-ui.card>

                <x-ui.card class="p-4 lg:p-5" x-data="{ open: false }">
                    <button type="button" x-on:click="open = ! open" x-bind:aria-expanded="open" class="flex w-full items-center gap-2 text-left">
                        <x-icon.chevron-down class="size-5 transition-transform" x-bind:class="open && 'rotate-180'" />
                        <span class="font-fraunces text-[20px] font-semibold text-ink">{{ __('History') }}</span>
                        <span class="text-[13px] text-muted">· {{ __('optional, empty fields are fine') }}</span>
                    </button>
                    <div x-show="open" style="display: none" class="mt-4 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                        <div>
                            <label for="game-purchase-date" class="{{ $label }}">{{ __('Purchase date') }}</label>
                            <x-ui.text-input id="game-purchase-date" type="date" min="1970-01-01" max="2100-12-31" wire:model="purchaseDate" class="{{ $input }}" />
                        </div>
                        <div>
                            <label for="game-purchase-price" class="{{ $label }}">{{ __('Purchase price') }}</label>
                            <div class="relative">
                                <x-ui.text-input id="game-purchase-price" inputmode="decimal" placeholder="0,00" wire:model="purchasePrice" class="{{ $input }} pr-10" />
                                <span aria-hidden="true" class="pointer-events-none absolute right-3 top-1/2 -translate-y-1/2 text-[15px] text-muted">zł</span>
                            </div>
                        </div>
                        <div>
                            <label for="game-started" class="{{ $label }}">{{ __('Started') }}</label>
                            <x-ui.text-input id="game-started" type="date" min="1970-01-01" max="2100-12-31" wire:model="startedAt" class="{{ $input }}" />
                        </div>
                        <div>
                            <label for="game-finished" class="{{ $label }}">{{ __('Finished on') }}</label>
                            <x-ui.text-input id="game-finished" type="date" min="1970-01-01" max="2100-12-31" wire:model="finishedAt" class="{{ $input }}" />
                        </div>
                        <div>
                            <label for="game-playtime" class="{{ $label }}">{{ __('My playtime') }}</label>
                            <x-ui.text-input id="game-playtime" inputmode="decimal" placeholder="{{ __('hours') }}" wire:model="playtimeHours" class="{{ $input }}" />
                            <label class="mt-2 flex cursor-pointer items-center gap-2 text-[14px] text-ink-soft">
                                <input type="checkbox" wire:model="playtimeApprox" class="size-4 rounded border-field text-terracotta focus:ring-ink" />
                                {{ __('approximate') }}
                            </label>
                        </div>
                    </div>
                </x-ui.card>

                @if ($igdb)
                <div class="flex flex-wrap items-center gap-x-3 gap-y-1 rounded-[14px] bg-sage-light px-3.5 py-3 text-[13px] text-forest">
                    <span class="font-semibold">{{ __('We will also fetch automatically:') }}</span>
                    <span>{{ __('Review score') }}</span>
                    <span>{{ __('Critic score and time to beat') }}</span>
                    <span>{{ __('DLC list') }}</span>
                    <span x-show="$wire.status === @js(Status::ToBuy->value)">{{ __('Prices in your shops') }}</span>
                </div>
                @endif

                @if ($error)
                <p role="alert" class="rounded-[14px] bg-today px-3.5 py-2.5 text-[14px] font-medium text-today-ink">{{ $error }}</p>
                @endif
            </div>
        </div>

        <div class="fixed inset-x-0 bottom-0 z-30 border-t border-line bg-cream/95 px-4 pt-3 pb-[calc(0.75rem+env(safe-area-inset-bottom))] backdrop-blur lg:static lg:border-0 lg:bg-transparent lg:p-0 lg:backdrop-blur-none">
            <div class="mx-auto flex max-w-xl items-center gap-2 lg:mx-0 lg:max-w-none lg:justify-end">
                <span wire:loading wire:target="save" class="mr-auto hidden text-[13px] text-muted lg:inline" aria-live="polite">{{ __('Saving…') }}</span>
                <span wire:loading wire:target="refetch" class="mr-auto hidden text-[13px] text-muted lg:inline" aria-live="polite">{{ __('Fetching the data from the game database…') }}</span>
                <a href="{{ route('games.index') }}" wire:navigate class="hidden h-12 items-center px-4 text-[15px] font-semibold text-ink lg:inline-flex">{{ __('Cancel') }}</a>
                <button type="button" wire:click="save(true)" wire:loading.attr="disabled" wire:target="save, cover" class="flex h-12 flex-1 items-center justify-center rounded-[14px] border border-field bg-surface px-4 text-[15px] font-semibold text-ink disabled:opacity-45 lg:flex-none">{{ __('Add and next') }}</button>
                <button type="submit" wire:loading.attr="disabled" wire:target="save, cover" class="flex h-12 flex-1 items-center justify-center rounded-[14px] bg-terracotta px-5 text-[15px] font-semibold text-white hover:bg-terracotta-dark disabled:opacity-45 lg:flex-none">{{ __('Add game') }}</button>
            </div>
        </div>
    </form>
    @endif
</section>
