<?php

declare(strict_types=1);

namespace App\Quests;

use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * Quest lists and progress in the database, read and written as the arrays the
 * old app kept in `quests.json` and `progress.json`.
 *
 * @author Mariusz Waloszczyk
 */
final readonly class QuestRepository
{
    public const SOURCES = 'quest_sources';

    public const QUESTS = 'quest_quests';

    public const PROGRESS = 'quest_progress';

    public const BACKUPS = 'quest_backups';

    private const KEEP_BACKUPS = 60;

    private const CHUNK = 200;

    private const SOURCE = 'source';

    private const QUEST_KEY = 'quest_key';

    private const GROUP_NAME = 'group_name';

    private const MARKED_AT = 'marked_at';

    private const POSITION = 'position';

    private const LIST_UPDATED_AT = 'list_updated_at';

    private const ID = 'id';

    /**
     * The quest list of a project with the facts about its last update.
     *
     * @return array{updated_at: string|null, list_rev: int|null, last_update: array<string, mixed>|null,
     *     quests: list<array<string, mixed>>}
     */
    public function list(QuestSource $source): array
    {
        $meta = DB::table(self::SOURCES)->where(self::SOURCE, $source->value)->first();
        $summary = $meta?->last_update === null ? null : json_decode((string) $meta->last_update, true);

        $quests = DB::table(self::QUESTS)
            ->where(self::SOURCE, $source->value)
            ->orderBy(self::POSITION)
            ->get()
            ->map(self::quest(...))
            ->all();

        return [
            Field::UPDATED_AT => $meta?->list_updated_at,
            Field::LIST_REV => $meta?->list_rev === null ? null : (int) $meta->list_rev,
            Field::LAST_UPDATE => is_array($summary) ? $summary : null,
            Field::QUESTS => array_values($quests),
        ];
    }

    /**
     * Progress of a project: quest key => entry, in the order the entries were made.
     *
     * @param  list<string>|null  $keys  only these keys; null = all
     * @return array<string, array<string, mixed>>
     */
    public function progress(QuestSource $source, ?array $keys = null): array
    {
        $progress = [];

        foreach ($keys === null ? [null] : array_chunk($keys, self::CHUNK) as $chunk) {
            $rows = DB::table(self::PROGRESS)
                ->where(self::SOURCE, $source->value)
                ->when($chunk !== null, fn ($query) => $query->whereIn(self::QUEST_KEY, $chunk))
                ->orderBy(self::ID)
                ->get();

            foreach ($rows as $row) {
                $progress[(string) $row->quest_key] = [
                    Field::STATE => $row->state,
                    Field::AT => $row->marked_at,
                    Field::REV => $row->rev === null ? null : (int) $row->rev,
                    Field::PAGE => $row->page,
                    Field::NAME => $row->name,
                    Field::URL => $row->url,
                    Field::SECTION => $row->section,
                    Field::GROUP => $row->group_name,
                    Field::HEADER => $row->header,
                    Field::DESCRIPTION => $row->description,
                ];
            }
        }

        return $progress;
    }

    /**
     * Keys of all quests on the list of a project.
     *
     * @return list<string>
     */
    public function questKeys(QuestSource $source): array
    {
        return array_values(array_map(
            strval(...),
            DB::table(self::QUESTS)->where(self::SOURCE, $source->value)->pluck(self::QUEST_KEY)->all(),
        ));
    }

    /**
     * Quests of a project with the given keys, by key.
     *
     * @param  list<string>  $keys
     * @return array<string, array<string, mixed>>
     */
    public function quests(QuestSource $source, array $keys): array
    {
        $quests = [];

        foreach (array_chunk($keys, self::CHUNK) as $chunk) {
            $rows = DB::table(self::QUESTS)
                ->where(self::SOURCE, $source->value)
                ->whereIn(self::QUEST_KEY, $chunk)
                ->get();

            foreach ($rows as $row) {
                $quests[(string) $row->quest_key] = self::quest($row);
            }
        }

        return $quests;
    }

    /**
     * Replaces the quest list of a project.
     *
     * @param  list<array<string, mixed>>  $quests
     * @param  array<string, mixed>|null  $summary
     */
    public function saveList(
        QuestSource $source,
        array $quests,
        ?string $updatedAt,
        ?int $listRev,
        ?array $summary,
    ): void {
        DB::table(self::SOURCES)->updateOrInsert([self::SOURCE => $source->value], [
            self::LIST_UPDATED_AT => $updatedAt,
            Field::LIST_REV => $listRev,
            Field::LAST_UPDATE => $summary === null ? null : json_encode($summary, JSON_UNESCAPED_UNICODE),
        ]);

        DB::table(self::QUESTS)->where(self::SOURCE, $source->value)->delete();

        $rows = [];

        foreach ($quests as $position => $quest) {
            $rows[] = [
                self::SOURCE => $source->value,
                self::POSITION => $position,
                self::QUEST_KEY => Field::text($quest[Field::KEY] ?? null),
                Field::PAGE => Field::text($quest[Field::PAGE] ?? null),
                Field::SECTION => Field::text($quest[Field::SECTION] ?? null),
                self::GROUP_NAME => Field::text($quest[Field::GROUP] ?? null),
                Field::HEADER => Field::text($quest[Field::HEADER] ?? null),
                Field::GIVER => Field::text($quest[Field::GIVER] ?? null),
                Field::PLACE => Field::text($quest[Field::PLACE] ?? null),
                Field::NAME => Field::text($quest[Field::NAME] ?? null),
                Field::DESCRIPTION => Field::text($quest[Field::DESCRIPTION] ?? null),
                Field::URL => Field::text($quest[Field::URL] ?? null),
                Field::REV => self::revision($quest[Field::REV] ?? null),
                Field::FIRST_SEEN => isset($quest[Field::FIRST_SEEN]) ? Field::text($quest[Field::FIRST_SEEN]) : null,
            ];
        }

        foreach (array_chunk($rows, self::CHUNK) as $chunk) {
            DB::table(self::QUESTS)->insert($chunk);
        }
    }

    /**
     * Replaces all progress of a project.
     *
     * @param  array<array-key, array<string, mixed>>  $progress
     */
    public function saveProgress(QuestSource $source, array $progress): void
    {
        DB::table(self::PROGRESS)->where(self::SOURCE, $source->value)->delete();

        $rows = [];

        foreach ($progress as $key => $entry) {
            $rows[] = $this->progressRow($source, (string) $key, $entry);
        }

        foreach (array_chunk($rows, self::CHUNK) as $chunk) {
            DB::table(self::PROGRESS)->insert($chunk);
        }
    }

    /**
     * Writes the given entries; an entry already there keeps its place, a new one goes to the end.
     *
     * @param  array<array-key, array<string, mixed>>  $entries
     */
    public function putProgress(QuestSource $source, array $entries): void
    {
        $rows = [];

        foreach ($entries as $key => $entry) {
            $rows[] = $this->progressRow($source, (string) $key, $entry);
        }

        foreach (array_chunk($rows, self::CHUNK) as $chunk) {
            DB::table(self::PROGRESS)->upsert($chunk, [self::SOURCE, self::QUEST_KEY], [
                Field::STATE, self::MARKED_AT, Field::REV, Field::PAGE, Field::NAME, Field::URL, Field::SECTION,
                self::GROUP_NAME, Field::HEADER, Field::DESCRIPTION,
            ]);
        }
    }

    /**
     * @param  list<string>  $keys
     */
    public function forgetProgress(QuestSource $source, array $keys): void
    {
        foreach (array_chunk($keys, self::CHUNK) as $chunk) {
            DB::table(self::PROGRESS)
                ->where(self::SOURCE, $source->value)
                ->whereIn(self::QUEST_KEY, $chunk)
                ->delete();
        }
    }

    /** Keeps a copy of the list and progress of a project as they are now; old copies are thrown away. */
    public function backup(QuestSource $source, string $reason, string $madeAt): void
    {
        $list = $this->list($source);
        $progress = $this->progress($source);

        if ($list[Field::QUESTS] === [] && $progress === []) {
            return;
        }

        DB::table(self::BACKUPS)->insert([
            self::SOURCE => $source->value,
            'reason' => $reason,
            'made_at' => $madeAt,
            'list' => json_encode($list, JSON_UNESCAPED_UNICODE),
            'progress' => json_encode((object) $progress, JSON_UNESCAPED_UNICODE),
        ]);

        $kept = DB::table(self::BACKUPS)->orderByDesc(self::ID)->limit(self::KEEP_BACKUPS)->pluck(self::ID);
        DB::table(self::BACKUPS)->whereNotIn(self::ID, $kept)->delete();
    }

    /** Removes everything kept for a project (list, progress), leaving the backups. */
    public function clear(QuestSource $source): void
    {
        DB::table(self::PROGRESS)->where(self::SOURCE, $source->value)->delete();
        DB::table(self::QUESTS)->where(self::SOURCE, $source->value)->delete();
        DB::table(self::SOURCES)->where(self::SOURCE, $source->value)->delete();
    }

    /**
     * @param  array<string, mixed>  $entry
     * @return array<string, int|string|null>
     */
    private function progressRow(QuestSource $source, string $key, array $entry): array
    {
        return [
            self::SOURCE => $source->value,
            self::QUEST_KEY => $key,
            Field::STATE => Field::text($entry[Field::STATE] ?? null),
            self::MARKED_AT => Field::text($entry[Field::AT] ?? null),
            Field::REV => self::revision($entry[Field::REV] ?? null),
            Field::PAGE => Field::text($entry[Field::PAGE] ?? null),
            Field::NAME => Field::text($entry[Field::NAME] ?? null),
            Field::URL => Field::text($entry[Field::URL] ?? null),
            Field::SECTION => Field::text($entry[Field::SECTION] ?? null),
            self::GROUP_NAME => Field::text($entry[Field::GROUP] ?? null),
            Field::HEADER => Field::text($entry[Field::HEADER] ?? null),
            Field::DESCRIPTION => Field::text($entry[Field::DESCRIPTION] ?? null),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function quest(stdClass $row): array
    {
        return [
            Field::SECTION => $row->section,
            Field::GROUP => $row->group_name,
            Field::HEADER => $row->header,
            Field::GIVER => $row->giver,
            Field::PLACE => $row->place,
            Field::NAME => $row->name,
            Field::DESCRIPTION => $row->description,
            Field::URL => $row->url,
            Field::PAGE => $row->page,
            Field::KEY => $row->quest_key,
            Field::REV => $row->rev === null ? null : (int) $row->rev,
            Field::FIRST_SEEN => $row->first_seen,
        ];
    }

    private static function revision(mixed $value): ?int
    {
        return is_numeric($value) ? (int) $value : null;
    }
}
