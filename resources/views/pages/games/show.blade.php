<?php

use App\Dashboard\Card\CardFacts;
use App\Dashboard\Card\CardFormat;
use App\Dashboard\Card\CardLabels;
use App\Dashboard\Dashboard;
use App\Dashboard\Dlc\DlcStatus;
use App\Dashboard\Game\Badge;
use App\Dashboard\Game\Priority;
use App\Dashboard\Game\Status;
use App\Dashboard\Game\ValidationError;
use App\Dashboard\Igdb\IgdbUnavailable;
use App\Dashboard\Screens\RecommendedGame;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

new #[Layout('layouts::app')] class extends Component {
    use WithFileUploads;

    public const SHEET_DATA = 'data';

    public const SHEET_HISTORY = 'history';

    public const SHEET_DLC = 'dlc';

    public const SHEET_DELETE = 'delete';

    public const KIND_COVER = 'cover';

    public const KIND_HERO = 'hero';

    public const DLC_ADD = 'add';

    public const DLC_EDIT = 'edit';

    public const DLC_BOUGHT = 'bought';

    private const SEQUEL_RESULTS = 8;

    private const SEQUEL_CHAIN_LIMIT = 50;

    #[Locked]
    public int $gameId;

    public ?string $sheet = null;

    public ?string $error = null;

    public string $note = '';

    public string $badgeNote = '';

    public string $newGenre = '';

    /** @var array<string, mixed> */
    public array $data = [
        'title' => '', 'developer' => '', 'publisher' => '', 'releaseDate' => '', 'country' => '', 'genres' => [],
    ];

    /**
     * Details from the game database the data form was filled with; saved as the reference
     * for later refreshes.
     *
     * @var array<string, mixed>|null
     */
    #[Locked]
    public ?array $igdb = null;

    public bool $takeImages = false;

    public bool $igdbSearching = false;

    public string $igdbQuery = '';

    /** @var list<array<string, mixed>> */
    public array $igdbResults = [];

    public string $newDataGenre = '';

    /** @var array<string, mixed> */
    public array $history = [
        'ownedOn' => [], 'purchaseDate' => '', 'purchasePrice' => '', 'startedAt' => '', 'finishedAt' => '',
        'playtimeHours' => '', 'playtimeApprox' => true,
    ];

    /** @var array<string, mixed> */
    public array $dlcForm = [
        'mode' => self::DLC_ADD, 'id' => null, 'manual' => true, 'heading' => '', 'title' => '', 'releaseDate' => '',
        'status' => '', 'purchaseDate' => '', 'purchasePrice' => '', 'note' => '',
    ];

    /**
     * Partial dates (a year or a month alone) of the open form, by field. A date picker cannot
     * hold them, so they wait here and are kept unless an exact date is picked.
     *
     * @var array<string, string>
     */
    public array $partial = [];

    public $coverUpload = null;

    public $heroUpload = null;

    public ?string $refreshMessage = null;

    public bool $refreshHasChanges = false;

    public bool $pickingSequel = false;

    public string $sequelQuery = '';

    /** @var array{previousId: int, title: string, series: ?string}|null */
    #[Locked]
    public ?array $sequelSuggestion = null;

    public bool $sequelSuggestionMissing = false;

    public function mount(string $game): void
    {
        $this->gameId = (int) $game;
        abort_if(Dashboard::games()->get($this->gameId) === null, 404);
        RecommendedGame::complete($this->gameId);
        $this->syncTexts();
    }

    public function render()
    {
        return $this->view()->title($this->game['title']);
    }

    /** @return array<string, mixed> */
    #[Computed]
    public function game(): array
    {
        return Dashboard::games()->get($this->gameId) ?? abort(404);
    }

    #[Computed]
    public function igdbConfigured(): bool
    {
        return Dashboard::igdbClient()->isConfigured();
    }

    /**
     * Light index of the library for the series section: id => title, status, previous part, cover.
     *
     * @return array<int, array{id: int, title: string, status: string, sequelOf: ?int, cover: ?string}>
     */
    #[Computed]
    public function library(): array
    {
        return DB::table('games')
            ->orderBy('title')
            ->get(['id', 'title', 'status', 'sequel_of', 'cover_image'])
            ->mapWithKeys(fn (object $row): array => [(int) $row->id => [
                'id' => (int) $row->id,
                'title' => (string) $row->title,
                'status' => (string) $row->status,
                'sequelOf' => $row->sequel_of === null ? null : (int) $row->sequel_of,
                'cover' => $row->cover_image,
            ]])
            ->all();
    }

    /** @return array{id: int, title: string, status: string, sequelOf: ?int, cover: ?string}|null */
    #[Computed]
    public function previousPart(): ?array
    {
        $previousId = $this->game['sequelOf'];

        return $previousId === null ? null : ($this->library[$previousId] ?? null);
    }

    /** @return list<array{id: int, title: string, status: string, sequelOf: ?int, cover: ?string}> */
    #[Computed]
    public function nextParts(): array
    {
        return array_values(array_filter(
            $this->library,
            fn (array $entry): bool => $entry['sequelOf'] === $this->gameId,
        ));
    }

    /**
     * Library games matching the query that can be the previous part: not this game and not
     * one of its own sequels (the service would refuse the loop anyway).
     *
     * @return list<array{id: int, title: string, status: string, sequelOf: ?int, cover: ?string}>
     */
    #[Computed]
    public function sequelResults(): array
    {
        $query = CardFacts::fold(trim($this->sequelQuery));
        if (mb_strlen($query) < 2) {
            return [];
        }
        $matches = array_filter(
            $this->library,
            fn (array $entry): bool => str_contains(CardFacts::fold($entry['title']), $query)
                && ! $this->comesAfterThisGame($entry),
        );

        return array_slice(array_values($matches), 0, self::SEQUEL_RESULTS);
    }

    /** @return list<string> */
    #[Computed]
    public function genreOptions(): array
    {
        $all = Dashboard::genres()->names();

        return [...$all, ...array_values(array_diff($this->data['genres'], $all))];
    }

    public function setStatus(string $status): void
    {
        $this->patch(['status' => $status]);
    }

    public function setPriority(string $priority): void
    {
        $this->patch(['priority' => $priority]);
    }

    public function toggleTag(string $tag): void
    {
        if (array_key_exists($tag, CardLabels::tags())) {
            $this->patch([$tag => ! $this->game[$tag]]);
        }
    }

    public function setCompletion(string $completion): void
    {
        $this->patch(['completion' => $completion]);
    }

    public function setBadge(string $badge): void
    {
        $this->patch(['badge' => $badge === '' ? null : $badge]);
    }

    public function updatedNote(): void
    {
        $this->patch(['note' => $this->note]);
    }

    public function updatedBadgeNote(): void
    {
        $this->patch(['badgeNote' => $this->badgeNote]);
    }

    public function addGenre(): void
    {
        $name = trim($this->newGenre);
        if ($name !== '' && $this->patch(['genres' => [...$this->game['genres'], $name]])) {
            $this->newGenre = '';
        }
    }

    /**
     * "Mark as finished": the status changes at once, then the history opens with today's date to confirm.
     */
    public function markFinished(): void
    {
        if ($this->patch(['status' => Status::Finished->value])) {
            $this->openHistory();
            $this->history['finishedAt'] = $this->history['finishedAt'] ?: $this->todayUnlessPartial('finishedAt');
        }
    }

    /**
     * "Bought": the game moves to "To play", then the history opens with today's purchase date to confirm.
     */
    public function markBought(): void
    {
        if ($this->patch(['status' => Status::ToPlay->value])) {
            $this->openHistory();
            $this->history['purchaseDate'] = $this->history['purchaseDate']
                ?: $this->todayUnlessPartial('purchaseDate');
        }
    }

    public function closeSheet(): void
    {
        $this->sheet = null;
        $this->error = null;
        $this->partial = [];
    }

    public function openData(): void
    {
        $game = $this->game;
        $this->data = [
            'title' => $game['title'],
            'developer' => (string) $game['developer'],
            'publisher' => (string) $game['publisher'],
            'releaseDate' => CardFormat::dateInput($game['releaseDate']),
            'country' => (string) $game['country'],
            'genres' => $game['genres'],
        ];
        $this->partial = $this->partialDates(['releaseDate' => $game['releaseDate']]);
        $this->igdb = null;
        $this->takeImages = false;
        $this->igdbSearching = false;
        $this->igdbQuery = '';
        $this->igdbResults = [];
        $this->newDataGenre = '';
        $this->error = null;
        $this->sheet = self::SHEET_DATA;
    }

    public function toggleIgdbSearch(): void
    {
        $this->igdbSearching = ! $this->igdbSearching;
        if ($this->igdbSearching && $this->igdbQuery === '') {
            $this->igdbQuery = $this->game['title'];
            $this->updatedIgdbQuery();
        }
    }

    public function updatedIgdbQuery(): void
    {
        $this->igdbResults = [];
        $this->attempt(function (): void {
            $known = DB::table('games')->whereNotNull('igdb_id')->pluck('id', 'igdb_id');
            $this->igdbResults = array_map(
                fn (array $result): array => $result + ['gameId' => $known[$result['igdbId']] ?? null],
                Dashboard::igdb()->search($this->igdbQuery),
            );
        });
    }

    /**
     * Fills the data form from the game database; nothing is saved until "Save".
     */
    public function loadFromIgdb(?int $igdbId = null): void
    {
        $igdbId ??= $this->igdb['igdbId'] ?? $this->game['igdbId'];
        if ($igdbId === null) {
            return;
        }
        $this->attempt(function () use ($igdbId): void {
            $details = Dashboard::igdb()->details($igdbId);
            if ($details === null) {
                throw new ValidationError(__('There is no such game in the game database.'));
            }
            $this->igdb = $details;
            $this->data = [
                'title' => (string) $details['title'],
                'developer' => (string) $details['developer'],
                'publisher' => (string) $details['publisher'],
                'releaseDate' => CardFormat::dateInput($details['releaseDate']),
                'country' => (string) $details['country'],
                'genres' => $details['genres'],
            ];
            $this->partial = $this->partialDates(['releaseDate' => $details['releaseDate']]);
            $this->takeImages = $this->game['coverUrl'] === null || $this->game['heroUrl'] === null;
            $this->igdbSearching = false;
        });
    }

    public function addDataGenre(): void
    {
        $name = trim($this->newDataGenre);
        if ($name === '') {
            return;
        }
        $added = $this->attempt(fn () => Dashboard::genres()->add($name));
        if ($added) {
            $this->data['genres'] = array_values(array_unique([...$this->data['genres'], $name]));
            $this->newDataGenre = '';
            unset($this->genreOptions);
        }
    }

    public function saveData(): void
    {
        $before = $this->game;
        $patch = [
            'title' => $this->data['title'],
            'developer' => $this->data['developer'],
            'publisher' => $this->data['publisher'],
            'releaseDate' => $this->dateValue('releaseDate', (string) $this->data['releaseDate']),
            'country' => $this->data['country'],
            'genres' => array_values($this->data['genres']),
        ];
        if ($this->igdb !== null) {
            $patch += [
                'igdbId' => $this->igdb['igdbId'],
                'steamAppId' => $this->igdb['steamAppId'],
                'igdbSnapshot' => $this->igdb,
                'coverSource' => $this->takeImages ? $this->igdb['coverSource'] : null,
                'heroSource' => $this->takeImages ? $this->igdb['heroSource'] : null,
            ];
        }
        if (! $this->patch($patch)) {
            return;
        }
        if ($this->igdb !== null && (int) $this->igdb['igdbId'] !== $before['igdbId']) {
            $this->afterLinked();
        }
        $this->closeSheet();
    }

    public function openHistory(): void
    {
        $game = $this->game;
        $this->history = [
            'ownedOn' => $game['ownedOn'],
            'purchaseDate' => CardFormat::dateInput($game['purchaseDate']),
            'purchasePrice' => CardFormat::moneyInput($game['purchasePrice']),
            'startedAt' => CardFormat::dateInput($game['startedAt']),
            'finishedAt' => CardFormat::dateInput($game['finishedAt']),
            'playtimeHours' => CardFormat::number($game['playtimeHours']),
            'playtimeApprox' => $game['playtimeApprox'],
        ];
        $this->partial = $this->partialDates([
            'purchaseDate' => $game['purchaseDate'],
            'startedAt' => $game['startedAt'],
            'finishedAt' => $game['finishedAt'],
        ]);
        $this->error = null;
        $this->sheet = self::SHEET_HISTORY;
    }

    public function saveHistory(): void
    {
        $saved = $this->patch([
            'ownedOn' => array_values($this->history['ownedOn']),
            'purchaseDate' => $this->dateValue('purchaseDate', (string) $this->history['purchaseDate']),
            'purchasePrice' => $this->history['purchasePrice'],
            'startedAt' => $this->dateValue('startedAt', (string) $this->history['startedAt']),
            'finishedAt' => $this->dateValue('finishedAt', (string) $this->history['finishedAt']),
            'playtimeHours' => $this->history['playtimeHours'],
            'playtimeApprox' => (bool) $this->history['playtimeApprox'],
        ]);
        if ($saved) {
            $this->closeSheet();
        }
    }

    public function updatedCoverUpload(): void
    {
        $this->storeUpload(self::KIND_COVER, $this->coverUpload);
        $this->coverUpload = null;
    }

    public function updatedHeroUpload(): void
    {
        $this->storeUpload(self::KIND_HERO, $this->heroUpload);
        $this->heroUpload = null;
    }

    public function removeImage(string $kind): void
    {
        if (in_array($kind, [self::KIND_COVER, self::KIND_HERO], true)) {
            $this->attempt(fn () => Dashboard::games()->setImage($this->gameId, $kind, null));
        }
    }

    /**
     * "Fetch again": scores, playthrough times, missing data and the DLC list; differences
     * in fixed data go to the data review.
     */
    public function refreshFromIgdb(): void
    {
        $this->refreshMessage = null;
        $this->refreshHasChanges = false;
        $this->attempt(function (): void {
            if ($this->game['igdbId'] === null) {
                throw new ValidationError(__('The game is not linked to the game database.'));
            }
            $stats = Dashboard::refresh()->run([$this->gameId], true);
            $this->refreshHasChanges = $stats['changes'] > 0;
            $this->refreshMessage = match (true) {
                $stats['changes'] > 0 => __('Changes to review: :count', ['count' => $stats['changes']]),
                $stats['filled'] > 0 => __('Fields filled in: :count', ['count' => $stats['filled']]),
                default => __('The data is up to date'),
            };
        });
    }

    public function setDlcStatus(int $dlcId, string $status): void
    {
        $dlc = $this->dlc($dlcId);
        if ($dlc !== null) {
            $this->updateDlc($dlcId, ['status' => $dlc['status'] === $status ? null : $status]);
        }
    }

    public function hideDlc(int $dlcId): void
    {
        $this->updateDlc($dlcId, ['hidden' => true]);
    }

    public function restoreDlc(int $dlcId): void
    {
        $this->updateDlc($dlcId, ['hidden' => false]);
    }

    public function saveDlcNote(int $dlcId, string $note): void
    {
        $this->updateDlc($dlcId, ['note' => $note]);
    }

    public function deleteDlc(int $dlcId): void
    {
        if ($this->dlc($dlcId) !== null) {
            $this->attempt(fn () => Dashboard::dlcs()->delete($dlcId));
        }
    }

    /**
     * "Fetch from the game database": new DLCs arrive without a status and wait for a decision.
     */
    public function syncDlcs(): void
    {
        $this->attempt(function (): void {
            $game = $this->game;
            if ($game['igdbId'] === null) {
                throw new ValidationError(__('The game is not linked to the game database.'));
            }
            Dashboard::dlcs()->syncFromIgdb($this->gameId, $game['title'], Dashboard::igdb()->dlcs($game['igdbId']));
        });
    }

    public function openDlcAdd(): void
    {
        $this->showDlcForm(self::DLC_ADD, null, __('Add DLC'));
    }

    public function openDlcEdit(int $dlcId): void
    {
        $dlc = $this->dlc($dlcId);
        if ($dlc !== null) {
            $this->showDlcForm(self::DLC_EDIT, $dlc, $dlc['title']);
        }
    }

    /**
     * "Bought →": the form opens with "To play" and today's purchase date, saved on confirm.
     */
    public function openDlcBought(int $dlcId): void
    {
        $dlc = $this->dlc($dlcId);
        if ($dlc === null) {
            return;
        }
        $this->showDlcForm(self::DLC_BOUGHT, $dlc, __('Bought: :name', ['name' => $dlc['title']]));
        $this->dlcForm['status'] = DlcStatus::ToPlay->value;
        $this->dlcForm['purchaseDate'] = Dashboard::today();
        unset($this->partial['dlcPurchaseDate']);
    }

    public function setDlcFormStatus(string $status): void
    {
        $this->dlcForm['status'] = $this->dlcForm['status'] === $status ? '' : $status;
    }

    public function saveDlc(): void
    {
        $form = $this->dlcForm;
        $patch = [
            'status' => $form['status'] === '' ? null : $form['status'],
            'purchaseDate' => $this->dateValue('dlcPurchaseDate', (string) $form['purchaseDate']),
            'purchasePrice' => $form['purchasePrice'],
            'note' => $form['note'],
        ];
        $adding = $form['mode'] === self::DLC_ADD;
        $dlc = $adding ? null : $this->dlc((int) $form['id']);
        if (! $adding && $dlc === null) {
            $this->closeSheet();

            return;
        }
        if ($adding || $dlc['igdbId'] === null) {
            $patch['title'] = $form['title'];
            $patch['releaseDate'] = $this->dateValue('dlcReleaseDate', (string) $form['releaseDate']);
        }
        $saved = $this->attempt(fn () => $adding
            ? Dashboard::dlcs()->add($this->gameId, $patch)
            : Dashboard::dlcs()->update($dlc['id'], $patch));
        if ($saved) {
            $this->closeSheet();
        }
    }

    public function startSequelPick(): void
    {
        $this->pickingSequel = true;
        $this->sequelQuery = '';
    }

    public function cancelSequelPick(): void
    {
        $this->pickingSequel = false;
        $this->sequelQuery = '';
    }

    public function setSequel(int $previousId): void
    {
        if ($this->patch(['sequelOf' => $previousId])) {
            $this->cancelSequelPick();
            $this->sequelSuggestion = null;
        }
    }

    public function unlinkSequel(): void
    {
        $this->patch(['sequelOf' => null]);
    }

    public function toggleSequelAlwaysShow(): void
    {
        $this->patch(['sequelAlwaysShow' => ! $this->game['sequelAlwaysShow']]);
    }

    /**
     * Asks the game database's series for the previous part of this game.
     */
    public function suggestSequel(): void
    {
        $this->sequelSuggestion = null;
        $this->sequelSuggestionMissing = false;
        $this->attempt(function (): void {
            foreach (Dashboard::sequels()->list() as $suggestion) {
                $previous = $this->library[$suggestion['previousId']] ?? null;
                if ($suggestion['gameId'] === $this->gameId && $previous !== null) {
                    $this->sequelSuggestion = [
                        'previousId' => $suggestion['previousId'],
                        'title' => $previous['title'],
                        'series' => $suggestion['series'],
                    ];

                    return;
                }
            }
            $this->sequelSuggestionMissing = true;
        });
    }

    public function acceptSequelSuggestion(): void
    {
        if ($this->sequelSuggestion !== null) {
            $this->setSequel($this->sequelSuggestion['previousId']);
        }
    }

    public function rejectSequelSuggestion(): void
    {
        if ($this->sequelSuggestion !== null) {
            Dashboard::sequels()->reject($this->gameId, $this->sequelSuggestion['previousId']);
            $this->sequelSuggestion = null;
        }
    }

    public function confirmDelete(): void
    {
        $this->error = null;
        $this->sheet = self::SHEET_DELETE;
    }

    public function deleteGame(): void
    {
        Dashboard::games()->delete($this->gameId);
        $this->redirectRoute('games.index', navigate: true);
    }

    /**
     * Runs a change; a refused value or an unreachable outside service becomes a message on the screen.
     */
    private function attempt(Closure $action): bool
    {
        $this->error = null;
        try {
            $action();

            return true;
        } catch (ValidationError|IgdbUnavailable $e) {
            $this->error = $e->getMessage();

            return false;
        } finally {
            unset($this->game, $this->library, $this->previousPart, $this->nextParts, $this->sequelResults);
        }
    }

    /** @param array<string, mixed> $patch */
    private function patch(array $patch): bool
    {
        $saved = $this->attempt(fn () => Dashboard::games()->update($this->gameId, $patch));
        if ($saved) {
            $this->syncTexts();
        }

        return $saved;
    }

    /**
     * Scores and playthrough times do not come from the form: once the game is linked to the game
     * database they are fetched at once, with the DLC list. A failure here does not undo the save.
     */
    private function afterLinked(): void
    {
        try {
            $game = Dashboard::games()->get($this->gameId);
            Dashboard::dlcs()->syncFromIgdb($this->gameId, $game['title'], Dashboard::igdb()->dlcs($game['igdbId']));
            Dashboard::refresh()->run([$this->gameId]);
        } catch (IgdbUnavailable $e) {
            Log::warning('Game database refresh after linking failed: '.$e->getMessage());
        } finally {
            unset($this->game);
        }
    }

    private function storeUpload(string $kind, mixed $file): void
    {
        if (! $file instanceof TemporaryUploadedFile) {
            return;
        }
        $this->attempt(fn () => Dashboard::games()->setImage($this->gameId, $kind, $file->getRealPath()));
        $file->delete();
    }

    /** @return array<string, mixed>|null a DLC of this game */
    private function dlc(int $dlcId): ?array
    {
        foreach ($this->game['dlcs'] as $dlc) {
            if ($dlc['id'] === $dlcId) {
                return $dlc;
            }
        }

        return null;
    }

    /** @param array<string, mixed> $patch */
    private function updateDlc(int $dlcId, array $patch): void
    {
        if ($this->dlc($dlcId) !== null) {
            $this->attempt(fn () => Dashboard::dlcs()->update($dlcId, $patch));
        }
    }

    /** @param array<string, mixed>|null $dlc */
    private function showDlcForm(string $mode, ?array $dlc, string $heading): void
    {
        $this->dlcForm = [
            'mode' => $mode,
            'id' => $dlc['id'] ?? null,
            'manual' => $dlc === null || $dlc['igdbId'] === null,
            'heading' => $heading,
            'title' => $dlc['title'] ?? '',
            'releaseDate' => CardFormat::dateInput($dlc['releaseDate'] ?? null),
            'status' => $dlc['status'] ?? '',
            'purchaseDate' => CardFormat::dateInput($dlc['purchaseDate'] ?? null),
            'purchasePrice' => CardFormat::moneyInput($dlc['purchasePrice'] ?? null),
            'note' => $dlc['note'] ?? '',
        ];
        $this->partial = $this->partialDates([
            'dlcReleaseDate' => $dlc['releaseDate'] ?? null,
            'dlcPurchaseDate' => $dlc['purchaseDate'] ?? null,
        ]);
        $this->error = null;
        $this->sheet = self::SHEET_DLC;
    }

    private function syncTexts(): void
    {
        $this->note = (string) $this->game['note'];
        $this->badgeNote = (string) $this->game['badgeNote'];
    }

    /**
     * @param  array<string, ?string>  $dates
     * @return array<string, string>
     */
    private function partialDates(array $dates): array
    {
        return array_filter($dates, fn (?string $date): bool => CardFormat::isPartialDate($date));
    }

    /**
     * The date to save: the picked one, or the partial date the picker could not show.
     */
    private function dateValue(string $field, string $picked): string
    {
        return $picked !== '' ? $picked : ($this->partial[$field] ?? '');
    }

    private function todayUnlessPartial(string $field): string
    {
        return isset($this->partial[$field]) ? '' : Dashboard::today();
    }

    /** @param array{id: int, sequelOf: ?int} $entry */
    private function comesAfterThisGame(array $entry): bool
    {
        $current = $entry;
        for ($step = 0; $current !== null && $step < self::SEQUEL_CHAIN_LIMIT; $step++) {
            if ($current['id'] === $this->gameId) {
                return true;
            }
            $current = $current['sequelOf'] === null ? null : ($this->library[$current['sequelOf']] ?? null);
        }

        return false;
    }
};
?>

@php
    $game = $this->game;
    $status = Status::from($game['status']);
    $today = Dashboard::today();
    $cover = $game['coverUrl'] ? basename($game['coverUrl']) : null;
    $hero = $game['heroUrl'] ? basename($game['heroUrl']) : null;
    $meta = array_filter([$game['developer'], $game['publisher'], CardFormat::year($game['releaseDate']), $game['country']]);
    $priorities = CardLabels::priorities();
    $priority = $game['priority'];
    $tags = CardLabels::tags();
    $missing = CardFacts::missing($game, $today);
    $reviews = CardFacts::reviewLinks($game, $today);
    $dlcCount = CardFacts::dlcCount($game);
    $visibleDlcs = array_values(array_filter($game['dlcs'], fn (array $dlc) => ! $dlc['hidden']));
    $hiddenDlcs = array_values(array_filter($game['dlcs'], fn (array $dlc) => $dlc['hidden']));
    $previous = $this->previousPart;
    $previousQueued = $previous !== null && Status::from($previous['status'])->isQueued();
    $linked = $game['igdbId'] !== null;
    $menuItem = 'flex min-h-11 w-full cursor-pointer items-center rounded-[10px] px-3 text-left text-[14px] font-medium hover:bg-sand';
    $cancelButton = 'h-11 rounded-full border border-field bg-surface px-4 text-[14px] font-semibold text-ink';
    $saveButton = 'h-11 rounded-full bg-terracotta px-5 text-[14px] font-semibold text-white disabled:opacity-45';
@endphp

<div class="space-y-4 lg:max-w-[1120px]">
    <div class="flex items-center justify-between gap-3">
        <x-ui.back-button :href="route('games.index')" :label="__('Library')" />
        <div x-data="{ open: false }" x-on:click.outside="open = false" x-on:keydown.escape.window="open = false" class="relative">
            <button type="button" x-on:click="open = ! open" x-bind:aria-expanded="open" aria-label="{{ __('More options') }}" class="flex size-10 items-center justify-center rounded-full border border-field bg-surface text-ink">
                <x-icon.dots class="size-5" />
            </button>
            <div x-show="open" style="display: none" role="menu" class="absolute right-0 z-20 mt-1 w-56 rounded-[14px] border border-line bg-surface p-1 shadow-[0_12px_30px_rgba(31,27,22,0.18)]">
                <button type="button" role="menuitem" wire:click="openData" x-on:click="open = false" class="{{ $menuItem }} text-ink">{{ __('Edit game data') }}</button>
                @if ($status->isOwned())
                <button type="button" role="menuitem" wire:click="openHistory" x-on:click="open = false" class="{{ $menuItem }} text-ink">{{ __('Edit my history') }}</button>
                @endif
                @unless ($hero)
                <label role="menuitem" class="{{ $menuItem }} text-ink">
                    {{ __('Add artwork') }}
                    <input type="file" accept="image/jpeg,image/png,image/webp,image/gif" class="sr-only" wire:model="heroUpload" x-on:change="open = false" />
                </label>
                @endunless
                <button type="button" role="menuitem" wire:click="confirmDelete" x-on:click="open = false" class="{{ $menuItem }} text-terracotta">{{ __('Delete game') }}</button>
            </div>
        </div>
    </div>

    @if ($sheet === null)
    <x-games.card.error :message="$error" />
    @endif

    @if ($hero)
    <div class="relative aspect-[16/9] overflow-hidden rounded-[20px] bg-sand lg:aspect-[3/1]">
        <img src="{{ route('games.image', $hero) }}" alt="" class="absolute inset-0 size-full object-cover">
        <x-games.card.image-menu :kind="$this::KIND_HERO" model="heroUpload" has :add-label="__('Add artwork')" :change-label="__('Change artwork')" />
    </div>
    @endif

    <div class="grid grid-cols-[116px_minmax(0,1fr)] items-center gap-x-4 gap-y-3 lg:grid-cols-[220px_minmax(0,1fr)] lg:gap-x-8">
        <div class="relative self-start lg:row-span-2">
            <x-games.cover :image="$cover" :title="$game['title']" :class="$game['badge'] === Badge::Gold->value ? 'ring-2 ring-gold' : ''" />
            <x-games.card.image-menu :kind="$this::KIND_COVER" model="coverUpload" :has="$cover !== null" :add-label="__('Add cover')" :change-label="__('Change cover')" />
        </div>
        <div class="flex min-w-0 flex-col gap-2.5 lg:self-end">
            <h1 data-large-title class="font-fraunces text-[24px] font-semibold leading-[1.15] tracking-[-0.01em] text-ink lg:text-[36px]">{{ $game['title'] }}</h1>
            <p class="text-[14px] text-muted lg:text-[15px]">{{ $meta ? implode(' · ', $meta) : __('No data about the game') }}</p>
            <div class="flex flex-wrap gap-1.5">
                <x-ui.badge :tone="CardLabels::statusTone($game['status'])">{{ CardLabels::status($game['status']) }}</x-ui.badge>
                @if ($priority !== null && $priority !== Priority::Normal->value)
                <x-ui.badge :tone="$priority === Priority::OnRadar->value ? 'watch' : 'plain'">{{ $priorities[$priority] }}</x-ui.badge>
                @endif
                @if ($game['badge'])
                <x-ui.badge :tone="$game['badge'] === Badge::Gold->value ? 'watch' : 'plain'">★ {{ CardLabels::badge($game['badge']) }}</x-ui.badge>
                @endif
                @if ($game['completion'])
                <x-ui.badge tone="done"><x-icon.trophy class="-ml-0.5 mr-1 size-3.5" />{{ CardLabels::completion($game['completion']) }}</x-ui.badge>
                @endif
                @if ($visibleDlcs !== [])
                <x-ui.badge>DLC {{ $dlcCount['done'] }}/{{ $dlcCount['total'] }}</x-ui.badge>
                @endif
                @foreach ($tags as $tag => $label)
                @if ($game[$tag])
                <x-ui.badge>{{ $label }}</x-ui.badge>
                @endif
                @endforeach
            </div>
        </div>
        <div class="col-span-2 flex flex-wrap items-center gap-1.5 lg:col-span-1 lg:col-start-2 lg:self-start">
            <x-games.card.genres :genres="$game['genres']" />
        </div>
    </div>

    <div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
        <x-ui.stat :label="__('My playtime')" :value="CardFacts::playtime($game) ?: '—'" :hint="$game['playtimeHours'] !== null ? ($game['playtimeApprox'] ? __('approximate') : __('exact')) : null" tone="terracotta" />
        <x-ui.stat :label="__('Critics')" :value="$game['criticScore'] ?? '—'" :hint="$game['criticScore'] === null ? __('no data') : __('reviewers’ average')" />
        <x-ui.stat label="Steam" :value="$game['steamScore'] !== null ? $game['steamScore'] . '%' : '—'" :hint="$game['steamLabel'] ?? ($game['steamScore'] === null ? __('no data') : null)" />
        <x-ui.stat :label="__('Story time')" :value="$game['hltbMain'] !== null ? '~' . CardFormat::hours($game['hltbMain']) : '—'" :hint="$game['hltbComplete'] !== null ? __('100%: ~:hours', ['hours' => CardFormat::hours($game['hltbComplete'])]) : null" tone="forest" />
    </div>

    <div class="flex flex-wrap items-center gap-x-4 gap-y-2 text-[14px]">
        @if ($status === Status::ToPlay)
        <button type="button" wire:click="markFinished" class="inline-flex h-11 items-center gap-2 rounded-[14px] bg-terracotta px-4 text-[15px] font-semibold text-white hover:bg-terracotta-dark">
            <x-icon.check class="size-[18px]" />{{ __('Mark as finished') }}
        </button>
        @elseif ($status === Status::ToBuy)
        <button type="button" wire:click="markBought" class="inline-flex h-11 items-center gap-2 rounded-[14px] bg-terracotta px-4 text-[15px] font-semibold text-white hover:bg-terracotta-dark">
            <x-icon.bag class="size-[18px]" />{{ __('Bought') }}
        </button>
        @endif
        <x-games.card.review-links :reviews="$reviews" />
        <x-games.card.missing-link :missing="$missing" />
        @if ($linked && $this->igdbConfigured)
        <span class="flex flex-wrap items-center gap-x-3">
            <x-games.card.link-button wire:click="refreshFromIgdb" wire:loading.attr="disabled" wire:target="refreshFromIgdb">
                <span wire:loading.remove wire:target="refreshFromIgdb">{{ __('Fetch again from the game database') }}</span>
                <span wire:loading wire:target="refreshFromIgdb">{{ __('Fetching…') }}</span>
            </x-games.card.link-button>
            @if ($refreshMessage)
            <span role="status" class="text-[13px] text-muted">
                @if ($refreshHasChanges)
                <a href="{{ route('data-review.index') }}" wire:navigate class="font-semibold text-terracotta">{{ $refreshMessage }}</a>
                @else
                {{ $refreshMessage }}
                @endif
            </span>
            @endif
        </span>
        @endif
    </div>

    <div class="space-y-4 lg:grid lg:grid-cols-[minmax(0,3fr)_minmax(0,2fr)] lg:items-start lg:gap-5 lg:space-y-0">
        <div class="space-y-4">
            <x-games.card.section :title="__('Status')">
                <x-games.card.status-picker :status="$status" />
                @if ($status->hasPriority())
                <div class="space-y-2 border-t border-divider pt-3">
                    <x-ui.section-label>{{ __('Priority') }}</x-ui.section-label>
                    <x-games.card.priority-picker :priority="$priority" class="lg:max-w-[420px]" />
                </div>
                @endif
                <div class="space-y-2 border-t border-divider pt-3">
                    <x-ui.section-label>{{ __('Tags') }}</x-ui.section-label>
                    <x-games.card.tags :game="$game" />
                </div>
            </x-games.card.section>

            <x-games.card.section :title="__('Series')">
                @if ($previous && ! $pickingSequel)
                <div class="space-y-2.5">
                    <div class="flex flex-wrap items-center gap-x-2.5 gap-y-1">
                        <span class="text-[14px] text-muted">{{ __('Sequel to') }}</span>
                        <a href="{{ route('games.show', $previous['id']) }}" wire:navigate class="text-[15px] font-semibold text-ink underline decoration-field underline-offset-4">{{ $previous['title'] }}</a>
                        <x-ui.badge :tone="CardLabels::statusTone($previous['status'])">{{ CardLabels::status($previous['status']) }}</x-ui.badge>
                        <span class="ml-auto flex items-center gap-4">
                            <x-games.card.link-button wire:click="startSequelPick">{{ __('Change') }}</x-games.card.link-button>
                            <x-games.card.link-button muted wire:click="unlinkSequel">{{ __('Remove the link') }}</x-games.card.link-button>
                        </span>
                    </div>
                    @if ($previousQueued)
                    <p class="text-[13px] text-muted">
                        {{ $game['sequelAlwaysShow']
                            ? __('The previous part is still waiting, but this game is visible in the library anyway.')
                            : __('The previous part is still waiting, so this game is hidden in To play, To buy and To check (the “Without waiting sequels” filter).') }}
                    </p>
                    @endif
                    <x-ui.toggle :label="__('Show anyway, even when the previous part is waiting')" wire:change="toggleSequelAlwaysShow" :checked="$game['sequelAlwaysShow']" />
                </div>
                @endif

                @if (! $previous && ! $pickingSequel)
                <div class="flex flex-wrap items-center gap-x-4 gap-y-2">
                    <button type="button" wire:click="startSequelPick" class="inline-flex h-9 items-center gap-1.5 rounded-full border border-dashed border-field px-3.5 text-[14px] font-medium text-ink">
                        <x-icon.plus class="size-3.5" />{{ __('Sequel to…') }}
                    </button>
                    @if ($linked && $this->igdbConfigured && $status->isQueued())
                    <x-games.card.link-button wire:click="suggestSequel" wire:loading.attr="disabled" wire:target="suggestSequel">
                        <span wire:loading.remove wire:target="suggestSequel">{{ __('Suggest from the game database') }}</span>
                        <span wire:loading wire:target="suggestSequel">{{ __('Fetching…') }}</span>
                    </x-games.card.link-button>
                    @endif
                </div>
                @if ($sequelSuggestion)
                <div class="flex flex-wrap items-center gap-x-4 gap-y-1 rounded-[14px] bg-gold-light px-3.5 py-2 text-[14px] text-ink">
                    <span class="min-w-0 flex-1 basis-48">
                        {{ __('Suggestion: sequel to “:title”', ['title' => $sequelSuggestion['title']]) }}
                        @if ($sequelSuggestion['series'])
                        <span class="text-muted">· {{ __('series: :name', ['name' => $sequelSuggestion['series']]) }}</span>
                        @endif
                    </span>
                    <x-games.card.link-button wire:click="acceptSequelSuggestion">{{ __('Link') }}</x-games.card.link-button>
                    <x-games.card.link-button muted wire:click="rejectSequelSuggestion">{{ __('Reject') }}</x-games.card.link-button>
                </div>
                @elseif ($sequelSuggestionMissing)
                <p class="text-[13px] text-muted">{{ __('The game database suggests no previous part waiting in the library.') }}</p>
                @endif
                @endif

                @if ($pickingSequel)
                <div class="space-y-2">
                    <div class="flex items-center gap-3">
                        <x-ui.text-input wire:model.live.debounce.250ms="sequelQuery" wire:keydown.escape="cancelSequelPick" autofocus autocomplete="off" aria-label="{{ __('Previous part') }}" placeholder="{{ __('Title of the previous part from the library') }}" class="min-w-0 flex-1" />
                        <x-games.card.link-button wire:click="cancelSequelPick">{{ __('Cancel') }}</x-games.card.link-button>
                    </div>
                    @foreach ($this->sequelResults as $result)
                    <button type="button" wire:key="sequel-{{ $result['id'] }}" wire:click="setSequel({{ $result['id'] }})" class="flex w-full items-center gap-3 rounded-[14px] border border-line bg-surface px-2.5 py-2 text-left">
                        <x-games.cover :image="$result['cover']" title="" class="w-8 shrink-0 rounded-[6px]!" />
                        <span class="min-w-0 flex-1 text-[15px] font-semibold text-ink">{{ $result['title'] }}</span>
                        <x-ui.badge :tone="CardLabels::statusTone($result['status'])">{{ CardLabels::status($result['status']) }}</x-ui.badge>
                    </button>
                    @endforeach
                    @if (mb_strlen(trim($sequelQuery)) >= 2 && $this->sequelResults === [])
                    <p class="text-[13px] text-muted">{{ __('No such game in the library.') }}</p>
                    @endif
                </div>
                @endif

                @if ($this->nextParts !== [])
                <p class="flex flex-wrap gap-x-1.5 text-[14px]">
                    <span class="text-muted">{{ __('Next part:') }}</span>
                    @foreach ($this->nextParts as $next)
                    <span><a href="{{ route('games.show', $next['id']) }}" wire:navigate class="font-semibold text-ink underline decoration-field underline-offset-4">{{ $next['title'] }}</a>@if (! $loop->last),@endif</span>
                    @endforeach
                </p>
                @endif
            </x-games.card.section>

            <x-games.card.section :title="__('Distinctions')">
                <div class="space-y-2">
                    <x-ui.section-label>{{ __('My set') }} · <span class="normal-case tracking-normal">{{ $status === Status::Finished ? __('you award it yourself') : __('available once the game is finished') }}</span></x-ui.section-label>
                    @if ($status === Status::Finished)
                    <x-games.card.completion-picker :game="$game" />
                    @endif
                </div>
                <div class="space-y-2 border-t border-divider pt-3">
                    <x-ui.section-label>{{ __('Game badge') }}@unless ($status->isOwned()) · <span class="normal-case tracking-normal">{{ __('available for games you have') }}</span>@endunless</x-ui.section-label>
                    @if ($status->isOwned())
                    <x-games.card.badge-picker :badge="$game['badge']" class="lg:max-w-[420px]" />
                    @if ($game['badge'])
                    <label for="badge-note" class="block pt-1 text-[13px] font-medium text-ink-soft">{{ __('Why?') }} <span class="font-normal text-muted">· {{ __('optional, shows up in Trophies') }}</span></label>
                    <x-ui.textarea id="badge-note" rows="2" wire:model.blur="badgeNote" />
                    @endif
                    @endif
                </div>
            </x-games.card.section>

            <x-games.card.section title="DLC" :hint="$game['dlcs'] !== [] ? CardFacts::dlcSummary($game) : null" class="overflow-hidden">
                <x-slot:action>
                    @if ($linked && $this->igdbConfigured)
                    <x-games.card.link-button wire:click="syncDlcs" wire:loading.attr="disabled" wire:target="syncDlcs">
                        <span wire:loading.remove wire:target="syncDlcs">{{ __('Fetch from the game database') }}</span>
                        <span wire:loading wire:target="syncDlcs">{{ __('Fetching…') }}</span>
                    </x-games.card.link-button>
                    @endif
                    <x-games.card.link-button wire:click="openDlcAdd">+ {{ __('Add DLC by hand') }}</x-games.card.link-button>
                </x-slot:action>

                @if ($visibleDlcs === [])
                <p class="text-[14px] text-muted">{{ $game['dlcs'] !== [] ? __('All DLCs are hidden.') : __('No DLCs.') }}</p>
                @else
                <div class="-mx-4">
                    @foreach ($visibleDlcs as $dlc)
                    <x-games.card.dlc wire:key="dlc-{{ $dlc['id'] }}" :dlc="$dlc" />
                    @endforeach
                </div>
                @endif

                @if ($hiddenDlcs !== [])
                <div x-data="{ shown: false }" class="space-y-1 border-t border-divider pt-3 text-[13px] text-muted">
                    <div class="flex flex-wrap items-center gap-x-3">
                        <span class="min-w-0 flex-1">
                            {{ __('Hidden (:count)', ['count' => count($hiddenDlcs)]) }}<span x-show="! shown">: {{ implode(', ', array_column($hiddenDlcs, 'title')) }}</span>
                        </span>
                        <x-games.card.link-button x-on:click="shown = ! shown" x-bind:aria-expanded="shown">
                            <span x-show="! shown">{{ __('Show hidden') }}</span>
                            <span x-show="shown" style="display: none">{{ __('Collapse hidden') }}</span>
                        </x-games.card.link-button>
                    </div>
                    <div x-show="shown" style="display: none">
                        @foreach ($hiddenDlcs as $dlc)
                        <div wire:key="hidden-dlc-{{ $dlc['id'] }}" class="flex items-center gap-3">
                            <span class="min-w-0 flex-1 text-[14px] text-ink">{{ $dlc['title'] }}</span>
                            <x-games.card.link-button wire:click="restoreDlc({{ $dlc['id'] }})">{{ __('Restore') }}</x-games.card.link-button>
                        </div>
                        @endforeach
                    </div>
                </div>
                @endif
            </x-games.card.section>

            <x-games.card.section :title="__('Note')">
                <x-ui.textarea rows="3" wire:model.blur="note" aria-label="{{ __('Note') }}" placeholder="{{ __('Saved when you leave the field') }}" />
            </x-games.card.section>
        </div>

        <div class="space-y-4">
            <x-games.card.section :title="__('Playthrough time')" :hint="__('from the game database')">
                <x-games.card.times :rows="CardFacts::times($game)" />
            </x-games.card.section>

            <x-games.card.section :title="__('Game data')">
                <x-slot:action>
                    <x-games.card.link-button wire:click="openData">{{ __('Edit') }}</x-games.card.link-button>
                </x-slot:action>
                <x-games.card.facts :items="CardFacts::gameFacts($game)" />
            </x-games.card.section>

            @if ($status->isOwned())
            <x-games.card.section :title="__('My history')">
                <x-slot:action>
                    <x-games.card.link-button wire:click="openHistory">{{ __('Edit') }}</x-games.card.link-button>
                </x-slot:action>
                <x-games.card.facts :items="CardFacts::historyFacts($game)" />
            </x-games.card.section>
            @endif

            <section>
                <x-ui.eyebrow>{{ __('Related') }}</x-ui.eyebrow>
                <x-ui.card>
                    <a href="{{ route('prices.index') }}" wire:navigate class="flex min-h-[52px] items-center gap-3 px-3.5">
                        <x-icon.tag class="size-5 text-ink-soft" />
                        <span class="min-w-0 flex-1 text-[15px] font-medium text-ink">{{ __('Prices in shops') }}</span>
                        <x-icon.chevron-right class="size-[18px] text-faint" />
                    </a>
                    <a href="{{ route('trophies.index') }}" wire:navigate class="flex min-h-[52px] items-center gap-3 border-t border-divider px-3.5">
                        <x-icon.trophy class="size-5 text-ink-soft" />
                        <span class="min-w-0 flex-1 text-[15px] font-medium text-ink">{{ __('Trophies') }}</span>
                        <x-icon.chevron-right class="size-[18px] text-faint" />
                    </a>
                </x-ui.card>
            </section>
        </div>
    </div>

    @if ($sheet === $this::SHEET_DATA)
    <x-ui.sheet :title="__('Game data')" close="closeSheet" wide>
        <div class="space-y-4">
            <x-games.card.error :message="$error" />

            @if ($this->igdbConfigured)
            @php $formIgdbId = $igdb['igdbId'] ?? $game['igdbId']; @endphp
            <div class="space-y-3 rounded-[14px] bg-sand px-3.5 py-3">
                <div class="flex flex-wrap items-center gap-x-4 gap-y-1">
                    <span class="min-w-0 flex-1 basis-48 text-[13px] text-ink-soft">
                        {{ $igdb ? __('The form is filled with data from the game database – check it and save.') : ($formIgdbId ? __('The game is linked to the game database.') : __('The game is not linked to the game database.')) }}
                    </span>
                    @if ($formIgdbId && ! $igdbSearching)
                    <x-games.card.link-button wire:click="loadFromIgdb" wire:loading.attr="disabled" wire:target="loadFromIgdb">
                        <span wire:loading.remove wire:target="loadFromIgdb">{{ __('Fetch from the game database') }}</span>
                        <span wire:loading wire:target="loadFromIgdb">{{ __('Fetching…') }}</span>
                    </x-games.card.link-button>
                    @endif
                    <x-games.card.link-button wire:click="toggleIgdbSearch">
                        {{ $igdbSearching ? __('Close the search') : ($formIgdbId ? __('Link to another game') : __('Find in the game database')) }}
                    </x-games.card.link-button>
                </div>
                @if ($igdbSearching)
                <div class="space-y-2">
                    <x-ui.search-input id="igdb-query" wire:model.live.debounce.400ms="igdbQuery" :label="__('Search the game database')" placeholder="{{ __('Game title') }}" autocomplete="off" />
                    <p aria-live="polite" class="text-[13px] text-muted">
                        <span wire:loading wire:target="igdbQuery, toggleIgdbSearch">{{ __('Searching…') }}</span>
                        <span wire:loading.remove wire:target="igdbQuery, toggleIgdbSearch">@if (mb_strlen(trim($igdbQuery)) >= 2){{ trans_choice(':count result from the game database|:count results from the game database', count($igdbResults), ['count' => count($igdbResults)]) }}@endif</span>
                    </p>
                    @foreach ($igdbResults as $result)
                    <button type="button" wire:key="igdb-{{ $result['igdbId'] }}" wire:click="loadFromIgdb({{ $result['igdbId'] }})" class="flex w-full items-center gap-3 rounded-[14px] border border-line bg-surface px-2.5 py-2 text-left">
                        <span class="relative block h-12 w-9 shrink-0 overflow-hidden rounded-[6px] bg-sand">
                            @if ($result['coverThumb'])
                            <img src="{{ $result['coverThumb'] }}" alt="" loading="lazy" class="absolute inset-0 size-full object-cover">
                            @endif
                        </span>
                        <span class="min-w-0 flex-1">
                            <span class="block text-[15px] font-semibold text-ink">{{ $result['title'] }}</span>
                            <span class="block text-[13px] text-muted">{{ implode(' · ', array_filter([$result['developer'], $result['year'], $result['kind']])) }}</span>
                        </span>
                        @if ($result['gameId'] !== null)
                        <span class="shrink-0 text-[13px] font-semibold text-terracotta">{{ __('Already in the library') }}</span>
                        @endif
                    </button>
                    @endforeach
                </div>
                @endif
                @if ($igdb && ($igdb['coverSource'] || $igdb['heroSource']))
                <label class="flex cursor-pointer items-center gap-2.5 text-[14px] text-ink">
                    <input type="checkbox" wire:model="takeImages" class="size-[18px] accent-terracotta" />
                    <span>{{ __('Take the cover and the artwork from the game database too') }}@if ($cover || $hero) {{ __('(replaces the current ones)') }}@endif</span>
                </label>
                @endif
            </div>
            @endif

            @php $missingInDatabase = fn (string $field) => $igdb !== null && trim((string) $data[$field]) === '' && ! isset($partial[$field]); @endphp
            <div class="grid gap-3 sm:grid-cols-2">
                <x-games.card.field :label="__('Title')" required class="sm:col-span-2">
                    <x-ui.text-input wire:model="data.title" required class="w-full" />
                </x-games.card.field>
                <x-games.card.field :label="__('Developer')" :missing="$missingInDatabase('developer')">
                    <x-ui.text-input wire:model="data.developer" class="w-full" />
                </x-games.card.field>
                <x-games.card.field :label="__('Publisher')" :missing="$missingInDatabase('publisher')">
                    <x-ui.text-input wire:model="data.publisher" class="w-full" />
                </x-games.card.field>
                <x-games.card.date-field :label="__('PC release date')" model="data.releaseDate" :partial="isset($partial['releaseDate']) ? CardFormat::date($partial['releaseDate']) : null" :missing="$missingInDatabase('releaseDate')" />
                <x-games.card.field :label="__('Developer’s country')" :missing="$missingInDatabase('country')">
                    <x-ui.text-input wire:model="data.country" class="w-full" />
                </x-games.card.field>
            </div>
            <div class="space-y-2">
                <span class="block text-[13px] font-medium text-ink-soft">{{ __('Genres') }} <span class="font-normal text-muted">· {{ __('from the list, they feed the statistics') }}</span></span>
                <div role="group" aria-label="{{ __('Genres') }}" class="flex flex-wrap gap-2">
                    @foreach ($this->genreOptions as $genre)
                    <x-ui.pill-checkbox wire:key="genre-{{ $genre }}" :value="$genre" color="ink" wire:model="data.genres">{{ $genre }}</x-ui.pill-checkbox>
                    @endforeach
                </div>
                <div class="flex items-center gap-3">
                    <x-ui.text-input wire:model="newDataGenre" wire:keydown.enter.prevent="addDataGenre" maxlength="40" aria-label="{{ __('Genre name') }}" placeholder="{{ __('New genre') }}" class="h-10! w-48 text-[14px]!" />
                    <x-games.card.link-button wire:click="addDataGenre">{{ __('Add') }}</x-games.card.link-button>
                </div>
            </div>
        </div>
        <x-slot:footer>
            <div class="flex items-center justify-end gap-2">
                <button type="button" wire:click="closeSheet" class="{{ $cancelButton }}">{{ __('Cancel') }}</button>
                <button type="button" wire:click="saveData" wire:loading.attr="disabled" wire:target="saveData" class="{{ $saveButton }}">{{ __('Save') }}</button>
            </div>
        </x-slot:footer>
    </x-ui.sheet>
    @endif

    @if ($sheet === $this::SHEET_HISTORY)
    <x-ui.sheet :title="__('My history')" close="closeSheet" wide>
        <div class="space-y-4">
            <x-games.card.error :message="$error" />
            <div class="space-y-2">
                <span class="block text-[13px] font-medium text-ink-soft">{{ __('Owned on') }}</span>
                <div role="group" aria-label="{{ __('Owned on') }}" class="flex flex-wrap gap-2">
                    @foreach (CardLabels::ownedOn() as $value => $label)
                    <x-ui.pill-checkbox :value="$value" color="ink" wire:model="history.ownedOn">{{ $label }}</x-ui.pill-checkbox>
                    @endforeach
                </div>
            </div>
            <div class="grid gap-3 sm:grid-cols-2">
                <x-games.card.date-field :label="__('Purchase date')" model="history.purchaseDate" :partial="isset($partial['purchaseDate']) ? CardFormat::date($partial['purchaseDate']) : null" />
                <x-games.card.money-field :label="__('Purchase price')" model="history.purchasePrice" />
                <x-games.card.date-field :label="__('Started')" model="history.startedAt" :partial="isset($partial['startedAt']) ? CardFormat::date($partial['startedAt']) : null" />
                <x-games.card.date-field :label="__('Finished on')" model="history.finishedAt" :partial="isset($partial['finishedAt']) ? CardFormat::date($partial['finishedAt']) : null" />
                <div class="space-y-2">
                    <x-games.card.field :label="__('My playtime')">
                        <x-ui.text-input inputmode="decimal" wire:model="history.playtimeHours" placeholder="{{ __('hours') }}" class="w-full" />
                    </x-games.card.field>
                    <label class="flex cursor-pointer items-center gap-2.5 text-[14px] text-ink">
                        <input type="checkbox" wire:model="history.playtimeApprox" class="size-[18px] accent-terracotta" />
                        {{ __('approximate') }}
                    </label>
                </div>
            </div>
        </div>
        <x-slot:footer>
            <div class="flex items-center justify-end gap-2">
                <button type="button" wire:click="closeSheet" class="{{ $cancelButton }}">{{ __('Cancel') }}</button>
                <button type="button" wire:click="saveHistory" class="{{ $saveButton }}">{{ __('Save') }}</button>
            </div>
        </x-slot:footer>
    </x-ui.sheet>
    @endif

    @if ($sheet === $this::SHEET_DLC)
    <x-ui.sheet :title="$dlcForm['heading']" close="closeSheet">
        <div class="space-y-4">
            <x-games.card.error :message="$error" />
            @if ($dlcForm['manual'])
            <div class="grid gap-3">
                <x-games.card.field :label="__('DLC name')" required>
                    <x-ui.text-input wire:model="dlcForm.title" required class="w-full" />
                </x-games.card.field>
                <x-games.card.date-field :label="__('Release date')" model="dlcForm.releaseDate" :partial="isset($partial['dlcReleaseDate']) ? CardFormat::date($partial['dlcReleaseDate']) : null" />
            </div>
            @endif
            <div class="space-y-2">
                <span class="block text-[13px] font-medium text-ink-soft">{{ __('Status') }}</span>
                <div role="group" aria-label="{{ __('DLC status') }}" class="flex flex-wrap gap-1.5">
                    @foreach (CardLabels::dlcStatuses() as $value => $label)
                    <x-ui.chip :active="$dlcForm['status'] === $value" wire:click="setDlcFormStatus('{{ $value }}')">{{ $label }}</x-ui.chip>
                    @endforeach
                </div>
            </div>
            <div class="grid gap-3 sm:grid-cols-2">
                <x-games.card.date-field :label="__('Purchase date')" model="dlcForm.purchaseDate" :partial="isset($partial['dlcPurchaseDate']) ? CardFormat::date($partial['dlcPurchaseDate']) : null" />
                <x-games.card.money-field :label="__('Purchase price')" model="dlcForm.purchasePrice" />
                <x-games.card.field :label="__('Note')" class="sm:col-span-2">
                    <x-ui.text-input wire:model="dlcForm.note" class="w-full" />
                </x-games.card.field>
            </div>
        </div>
        <x-slot:footer>
            <div class="flex items-center justify-end gap-2">
                <button type="button" wire:click="closeSheet" class="{{ $cancelButton }}">{{ __('Cancel') }}</button>
                <button type="button" wire:click="saveDlc" class="{{ $saveButton }}">
                    {{ match ($dlcForm['mode']) { $this::DLC_ADD => __('Add DLC'), $this::DLC_BOUGHT => __('Bought'), default => __('Save') } }}
                </button>
            </div>
        </x-slot:footer>
    </x-ui.sheet>
    @endif

    @if ($sheet === $this::SHEET_DELETE)
    <x-ui.sheet :title="__('Delete game')" close="closeSheet">
        <p class="text-[15px] text-ink">{{ __('Delete “:name”?', ['name' => $game['title']]) }}</p>
        <p class="mt-1 text-[14px] text-muted">{{ __('The game disappears from the library together with its DLCs, cover and history.') }}</p>
        <x-slot:footer>
            <div class="flex items-center justify-end gap-2">
                <button type="button" wire:click="closeSheet" class="{{ $cancelButton }}">{{ __('Cancel') }}</button>
                <button type="button" wire:click="deleteGame" class="{{ $saveButton }}">{{ __('Delete') }}</button>
            </div>
        </x-slot:footer>
    </x-ui.sheet>
    @endif
</div>
