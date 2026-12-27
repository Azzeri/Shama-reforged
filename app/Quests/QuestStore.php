<?php

declare(strict_types=1);

namespace App\Quests;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Quest Journal operations: marking quests, undo, export and import of the
 * progress and the update of a quest list from UESP.
 *
 * @phpstan-type Entries array<string, array<string, mixed>|null>
 * @phpstan-type Changes array{changed: Entries, before: Entries}
 *
 * @author Mariusz Waloszczyk
 */
final readonly class QuestStore
{
    public const SOURCE = 'source';

    public const TITLE = 'title';

    public const PROGRESS = 'progress';

    public const CHANGED = 'changed';

    public const BEFORE = 'before';

    public const SUMMARY_AT = 'at';

    public const SUMMARY_TOTAL = 'total';

    public const SUMMARY_ADDED = 'added';

    public const SUMMARY_REMOVED = 'removed';

    public const SUMMARY_MOVED = 'moved';

    public const SUMMARY_ORPHANED = 'orphaned';

    public const SUMMARY_BASELINED = 'baselined';

    private const BACKUP_IMPORT = 'import';

    private const BACKUP_UPDATE = 'update';

    private const UPDATE_LOCK = 'quest-journal-update-';

    private const UPDATE_LOCK_SECONDS = 900;

    private const TIME_FORMAT = 'Y-m-d\TH:i:s\Z';

    /**
     * Constructor
     */
    public function __construct(private QuestRepository $repository, private UespClient $uesp) {}

    /** Current time the way entries are stamped: UTC, to the second. */
    public static function now(): string
    {
        return Carbon::now('UTC')->format(self::TIME_FORMAT);
    }

    /**
     * Everything the screen shows for a project.
     *
     * @return array<string, mixed>
     */
    public function state(QuestSource $source): array
    {
        $list = $this->repository->list($source);

        return [
            self::SOURCE => $source->value,
            self::TITLE => $source->title(),
            Field::UPDATED_AT => $list[Field::UPDATED_AT],
            Field::LAST_UPDATE => $list[Field::LAST_UPDATE],
            Field::QUESTS => $list[Field::QUESTS],
            self::PROGRESS => $this->repository->progress($source),
        ];
    }

    /**
     * Progress of a project in the format of the export file.
     *
     * @return array<string, array<string, mixed>>
     */
    public function export(QuestSource $source): array
    {
        return $this->repository->progress($source);
    }

    /**
     * Marks quests as to do, done or skipped.
     *
     * @param  list<string>  $keys
     * @return Changes the new entries of the quests that changed (null = to do) and their entries from before
     */
    public function setState(QuestSource $source, array $keys, string $newState): array
    {
        $state = QuestState::tryFrom($newState);

        if ($state === null) {
            throw new StoreError(__('Unknown state :state', ['state' => $newState]));
        }

        $keys = array_values(array_unique($keys));

        return DB::transaction(function () use ($source, $keys, $state) {
            $quests = $this->repository->quests($source, $keys);
            $current = $this->repository->progress($source, $keys);
            $changed = [];

            foreach ($keys as $key) {
                if (! isset($quests[$key]) && ! isset($current[$key])) {
                    throw new StoreError(__('Unknown quest :quest', ['quest' => $key]));
                }

                if ($state === QuestState::Todo) {
                    $changed[$key] = null;

                    continue;
                }

                $entry = $current[$key] ?? null;

                if ($entry !== null && $entry[Field::STATE] === $state->value) {
                    continue;
                }

                $quest = $quests[$key] ?? null;

                $changed[$key] = [
                    Field::STATE => $state->value,
                    Field::AT => self::now(),
                    Field::REV => $quest[Field::REV] ?? null,
                    ...Field::snapshot($quest ?? $entry ?? []),
                ];
            }

            $this->write($source, $changed);

            return [self::CHANGED => $changed, self::BEFORE => $this->before($changed, $current)];
        });
    }

    /**
     * Keeps a changed quest skipped: its current UESP revision becomes the new reference.
     *
     * @param  list<string>  $keys
     * @return Changes
     */
    public function acknowledge(QuestSource $source, array $keys): array
    {
        $keys = array_values(array_unique($keys));

        return DB::transaction(function () use ($source, $keys) {
            $quests = $this->repository->quests($source, $keys);
            $current = $this->repository->progress($source, $keys);
            $changed = [];

            foreach ($keys as $key) {
                $revision = $quests[$key][Field::REV] ?? null;

                if (isset($current[$key]) && $revision !== null) {
                    $changed[$key] = [...$current[$key], Field::REV => $revision];
                }
            }

            $this->write($source, $changed);

            return [self::CHANGED => $changed, self::BEFORE => $this->before($changed, $current)];
        });
    }

    /**
     * Undo: puts back the exact entries from before a change (null = the quest was to do).
     *
     * @return array<string, array<string, mixed>|null> the entries as they are after the undo
     */
    public function restore(QuestSource $source, mixed $entries): array
    {
        if (! is_array($entries) || ! $this->areEntries($entries, allowNull: true)) {
            throw new StoreError(__('Invalid undo data'));
        }

        return DB::transaction(function () use ($source, $entries) {
            $keys = array_map(strval(...), array_keys($entries));
            $known = array_flip([
                ...$this->repository->questKeys($source),
                ...array_map(strval(...), array_keys($this->repository->progress($source, $keys))),
            ]);

            foreach ($keys as $key) {
                if (! isset($known[$key])) {
                    throw new StoreError(__('Unknown quest :quest', ['quest' => $key]));
                }
            }

            $this->write($source, $entries);
            $restored = $this->repository->progress($source, $keys);

            return array_combine($keys, array_map(fn (string $key) => $restored[$key] ?? null, $keys));
        });
    }

    /**
     * Import: replaces all progress with a previously exported file.
     *
     * @return int number of imported entries
     */
    public function replaceProgress(QuestSource $source, mixed $data): int
    {
        if (! is_array($data) || ! $this->areEntries($data, allowNull: false)) {
            throw new StoreError(__('Not an exported progress file'));
        }

        DB::transaction(function () use ($source, $data) {
            $this->repository->backup($source, self::BACKUP_IMPORT, self::now());
            $this->repository->saveProgress($source, $data);
        });

        return count($data);
    }

    /**
     * Downloads the current list and page revisions from UESP and reconciles the progress with it.
     *
     * @return array<string, mixed> summary of the update
     */
    public function update(QuestSource $source): array
    {
        $lock = Cache::lock(self::UPDATE_LOCK.$source->value, self::UPDATE_LOCK_SECONDS);

        if (! $lock->get()) {
            throw new StoreError(__('Update already running'));
        }

        try {
            return $this->runUpdate($source);
        } finally {
            $lock->release();
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function runUpdate(QuestSource $source): array
    {
        $old = $this->repository->list($source);
        $oldQuests = $old[Field::QUESTS];
        $progress = $this->repository->progress($source);

        [$rows, $listRev] = $this->uesp->fetchList($source);

        if ($rows === [] || ($oldQuests !== [] && count($rows) < count($oldQuests) * 0.5)) {
            throw new StoreError(__(
                'UESP list looks broken (:count quests, had :had); nothing changed',
                ['count' => count($rows), 'had' => count($oldQuests)],
            ));
        }

        $rows = QuestKeys::assign($rows);
        $newKeys = array_flip(array_map(fn (array $row) => (string) $row[Field::KEY], $rows));
        $orphanKeys = array_values(array_filter(
            array_map(strval(...), array_keys($progress)),
            fn (string $key) => ! isset($newKeys[$key]),
        ));

        $revisions = $this->uesp->pageRevisions([
            ...array_map(fn (array $row) => (string) $row[Field::PAGE], $rows),
            ...array_map(fn (array $quest) => (string) $quest[Field::PAGE], $oldQuests),
            ...array_map(fn (string $key) => self::entryPage($progress[$key], $key), $orphanKeys),
        ]);
        $final = fn (string $page): string => $revisions[$page][Field::PAGE] ?? $page;

        $stamp = self::now();
        $oldFirstSeen = array_column($oldQuests, Field::FIRST_SEEN, Field::KEY);
        $oldPages = array_flip(array_map(fn (array $quest) => $final((string) $quest[Field::PAGE]), $oldQuests));

        foreach ($rows as $index => $row) {
            $key = (string) $row[Field::KEY];
            $rows[$index][Field::REV] = $revisions[$row[Field::PAGE]][Field::REV] ?? null;
            $rows[$index][Field::FIRST_SEEN] = array_key_exists($key, $oldFirstSeen) ? $oldFirstSeen[$key] : $stamp;
        }

        $moved = [];
        $orphaned = [];
        sort($orphanKeys, SORT_STRING);

        foreach ($orphanKeys as $key) {
            $target = $final(self::entryPage($progress[$key], $key));
            $free = null;

            foreach ($rows as $row) {
                if ($final((string) $row[Field::PAGE]) === $target && ! isset($progress[$row[Field::KEY]])) {
                    $free = (string) $row[Field::KEY];
                    break;
                }
            }

            if ($free === null) {
                $orphaned[] = $key;

                continue;
            }

            $progress[$free] = $progress[$key];
            unset($progress[$key]);
            $moved[] = [$key, $free];
        }

        $byKey = array_column($rows, null, Field::KEY);
        $baselined = 0;

        foreach ($progress as $key => $entry) {
            $quest = $byKey[$key] ?? null;

            if ($quest === null) {
                continue;
            }

            $entry = [...$entry, ...Field::snapshot($quest)];

            if (($entry[Field::REV] ?? null) === null && $quest[Field::REV] !== null) {
                $revision = null;

                if ($entry[Field::STATE] === QuestState::Skipped->value) {
                    $revision = $this->uesp->revisionAt(
                        $final((string) $quest[Field::PAGE]),
                        (string) $entry[Field::AT],
                    );
                    $baselined++;
                }

                $entry[Field::REV] = $revision ?? $quest[Field::REV];
            }

            $progress[$key] = $entry;
        }

        $newPages = array_flip(array_map(fn (array $row) => $final((string) $row[Field::PAGE]), $rows));
        $added = array_filter(
            $rows,
            fn (array $row) => $oldQuests !== [] && ! isset($oldPages[$final((string) $row[Field::PAGE])]),
        );
        $removed = array_filter(
            $oldQuests,
            fn (array $quest) => ! isset($newPages[$final((string) $quest[Field::PAGE])]),
        );

        $summary = [
            self::SUMMARY_AT => $stamp,
            self::SUMMARY_TOTAL => count($rows),
            self::SUMMARY_ADDED => array_values(array_map(fn (array $row) => (string) $row[Field::KEY], $added)),
            self::SUMMARY_REMOVED => array_column($removed, Field::NAME),
            self::SUMMARY_MOVED => $moved,
            self::SUMMARY_ORPHANED => $orphaned,
            self::SUMMARY_BASELINED => $baselined,
        ];

        DB::transaction(function () use ($source, $rows, $stamp, $listRev, $summary, $progress) {
            $this->repository->backup($source, self::BACKUP_UPDATE, $stamp);
            $this->repository->saveList($source, $rows, $stamp, $listRev, $summary);
            $this->repository->saveProgress($source, $progress);
        });

        return $summary;
    }

    /**
     * Writes changed entries: null removes the entry, anything else replaces it.
     *
     * @param  array<array-key, array<string, mixed>|null>  $entries
     */
    private function write(QuestSource $source, array $entries): void
    {
        $forget = [];
        $put = [];

        foreach ($entries as $key => $entry) {
            if ($entry === null) {
                $forget[] = (string) $key;
            } else {
                $put[(string) $key] = $entry;
            }
        }

        $this->repository->forgetProgress($source, $forget);
        $this->repository->putProgress($source, $put);
    }

    /**
     * @param  array<string, array<string, mixed>|null>  $changed
     * @param  array<string, array<string, mixed>>  $current
     * @return array<string, array<string, mixed>|null>
     */
    private function before(array $changed, array $current): array
    {
        $before = [];

        foreach (array_keys($changed) as $key) {
            $before[(string) $key] = $current[$key] ?? null;
        }

        return $before;
    }

    /**
     * True when every value is a progress entry with a stored state (or null, when allowed).
     *
     * @param  array<array-key, mixed>  $entries
     */
    private function areEntries(array $entries, bool $allowNull): bool
    {
        foreach ($entries as $entry) {
            if ($entry === null && $allowNull) {
                continue;
            }

            if (! is_array($entry) || ! QuestState::isStored($entry[Field::STATE] ?? null)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Wiki page of a progress entry; old entries without it fall back to the page in the key.
     *
     * @param  array<string, mixed>  $entry
     */
    private static function entryPage(array $entry, string $key): string
    {
        $page = Field::text($entry[Field::PAGE] ?? null);

        return $page !== '' ? $page : QuestKeys::page($key);
    }
}
