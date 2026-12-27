<?php

use App\Models\MovieTitle;
use App\Movies\Library;
use App\Movies\MediaType;
use App\Movies\MovieSourceUnavailable;
use App\Movies\Poster;
use App\Movies\Shelf;
use App\Movies\TitleAlreadyInLibrary;
use App\Movies\TitleSummary;
use App\Movies\Tmdb\TmdbClient;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * Adding titles: the shelf is chosen once, then every search result goes to the library with one tap.
 */
new #[Layout('layouts::app')] class extends Component {
    private const MIN_QUERY = 2;

    public string $query = '';

    public string $shelf = Shelf::WantTogether->value;

    /** @var list<array{type: string, tmdbId: int, title: string, original: string|null, year: string|null, poster: string|null}> */
    public array $results = [];

    public bool $searched = false;

    public ?string $error = null;

    /** @var array{id: int, title: string}|null the title added last */
    public ?array $added = null;

    public function render()
    {
        return $this->view()->title(__('Add title'));
    }

    #[Computed]
    public function configured(): bool
    {
        return app(TmdbClient::class)->configured();
    }

    /**
     * @return array<string, MovieTitle> library titles among the results, by reference ("movie-603")
     */
    #[Computed]
    public function owned(): array
    {
        $owned = [];
        $titles = MovieTitle::query()->whereIn('tmdb_id', array_column($this->results, 'tmdbId'))->get();
        foreach ($titles as $title) {
            $owned[$title->media_type->value.'-'.$title->tmdb_id] = $title;
        }

        return $owned;
    }

    public function updatedQuery(): void
    {
        $this->error = null;
        $this->results = [];
        $this->searched = false;
        $query = trim($this->query);
        if (mb_strlen($query) < self::MIN_QUERY) {
            return;
        }

        try {
            $found = app(TmdbClient::class)->search($query);
        } catch (MovieSourceUnavailable $e) {
            $this->error = $e->getMessage();

            return;
        }
        $this->results = array_map(static fn (TitleSummary $title): array => [
            'type' => $title->type->value,
            'tmdbId' => $title->tmdbId,
            'title' => $title->title,
            'original' => $title->originalTitle !== $title->title ? $title->originalTitle : null,
            'year' => $title->year(),
            'poster' => Poster::url($title->posterPath, Poster::THUMB),
        ], $found);
        $this->searched = true;
    }

    public function add(string $type, int $tmdbId): void
    {
        $this->error = null;
        $mediaType = MediaType::tryFrom($type);
        $shelf = Shelf::tryFrom($this->shelf);
        if ($mediaType === null || $shelf === null) {
            return;
        }

        try {
            $title = app(Library::class)->add($mediaType, $tmdbId, $shelf);
            $this->added = ['id' => $title->id, 'title' => $title->title];
        } catch (TitleAlreadyInLibrary|MovieSourceUnavailable $e) {
            $this->error = $e->getMessage();
        }
        unset($this->owned);
    }
}; ?>

<section class="w-full space-y-4">
    <x-ui.sub-header :title="__('Add title')" :back-href="route('movies.index')" :back-label="__('Films and series')">
        <p class="text-[13px] text-muted">{{ __('Choose the shelf, find the title and add it – the data comes from the film database.') }}</p>
    </x-ui.sub-header>

    @unless ($this->configured)
    <x-movies.missing-key class="lg:max-w-[720px]" />
    @else
    @if ($added)
    <div role="status" class="flex flex-wrap items-center gap-x-2 gap-y-1 rounded-[14px] bg-sage-light px-3.5 py-3 text-[14px] text-forest lg:max-w-[720px]">
        <x-icon.check class="size-4" />
        <span>{{ __('Added “:title”.', ['title' => $added['title']]) }}</span>
        <a href="{{ route('movies.show', $added['id']) }}" wire:navigate class="font-semibold underline">{{ __('Open the card') }}</a>
    </div>
    @endif

    <x-ui.card class="flex min-h-[360px] flex-col gap-3 p-4 lg:max-w-[720px] lg:p-5">
        <div class="space-y-2">
            <x-ui.section-label>{{ __('Add as') }}</x-ui.section-label>
            <div role="group" aria-label="{{ __('Add as') }}" class="flex flex-wrap gap-2">
                @foreach (Shelf::cases() as $option)
                <x-ui.chip :active="$shelf === $option->value" wire:click="$set('shelf', '{{ $option->value }}')">{{ $option->label() }}</x-ui.chip>
                @endforeach
            </div>
        </div>

        <label for="tmdb-query" class="pt-1 text-[15px] font-semibold text-ink">{{ __('Find a film or a series') }}</label>
        <div class="relative">
            <x-icon.search class="pointer-events-none absolute left-3 top-1/2 size-[18px] -translate-y-1/2 text-muted" />
            <input id="tmdb-query" type="search" enterkeyhint="search" autocomplete="off" autofocus wire:model.live.debounce.400ms="query" placeholder="{{ __('Title') }}" class="h-11 w-full rounded-xl border border-field bg-surface pl-10 pr-3 text-base text-ink placeholder:text-muted focus:border-ink focus:outline-none focus:ring-1 focus:ring-ink" />
        </div>
        <p class="min-h-5 text-[13px] text-muted" aria-live="polite">
            <span wire:loading wire:target="query">{{ __('Searching…') }}</span>
            <span wire:loading wire:target="add">{{ __('Fetching the data from the film database…') }}</span>
            <span wire:loading.remove wire:target="query, add">
                @if ($searched)
                {{ trans_choice(':count result from the film database|:count results from the film database', count($results)) }}
                @else
                {{ __('Type at least two letters.') }}
                @endif
            </span>
        </p>

        @if ($error)
        <p role="alert" class="rounded-[14px] bg-today px-3.5 py-2.5 text-[14px] font-medium text-today-ink">{{ $error }}</p>
        @endif

        @if ($results !== [])
        <ul class="flex flex-col gap-1.5">
            @foreach ($results as $result)
            @php($inLibrary = $this->owned[$result['type'] . '-' . $result['tmdbId']] ?? null)
            <li wire:key="tmdb-{{ $result['type'] }}-{{ $result['tmdbId'] }}" class="flex items-center gap-3 rounded-[14px] border border-line bg-surface p-2">
                <span class="relative block aspect-[2/3] w-11 shrink-0 overflow-hidden rounded-[6px] bg-sand">
                    @if ($result['poster'])
                    <img src="{{ $result['poster'] }}" alt="" loading="lazy" referrerpolicy="no-referrer" class="absolute inset-0 size-full object-cover">
                    @endif
                </span>
                <span class="flex min-w-0 flex-1 flex-col">
                    <span class="text-[15px] font-semibold text-ink">{{ $result['title'] }}</span>
                    <span class="text-[13px] text-muted">{{ implode(' · ', array_filter([$result['year'], MediaType::from($result['type'])->label(), $result['original']])) }}</span>
                </span>
                @if ($inLibrary)
                <a href="{{ route('movies.show', $inLibrary) }}" wire:navigate class="shrink-0 text-[13px] font-semibold text-terracotta">{{ __('In the library – open') }}</a>
                @else
                <button type="button" wire:click="add('{{ $result['type'] }}', {{ $result['tmdbId'] }})" wire:loading.attr="disabled" class="inline-flex h-10 shrink-0 items-center gap-1 rounded-full bg-terracotta px-3.5 text-[14px] font-semibold text-white transition-colors hover:bg-terracotta-dark disabled:opacity-45">
                    <x-icon.plus class="size-4" />{{ __('Add') }}
                </button>
                @endif
            </li>
            @endforeach
        </ul>
        @endif
    </x-ui.card>
    @endunless

    <x-movies.attribution />
</section>
