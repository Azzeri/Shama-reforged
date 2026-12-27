<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Quests\Field;
use App\Quests\QuestRepository;
use App\Quests\QuestSource;
use App\Quests\QuestState;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use JsonException;

/**
 * Copies the data folder of the old Quest Journal app into this app's database:
 * `<dir>/<project>/quests.json` and `<dir>/<project>/progress.json` for every
 * project that has a folder. The list and progress of those projects are replaced.
 *
 * `<dir>/legacy-progress.json` (progress keyed by list position) only has a
 * meaning to the old app, which turns it into `tr/progress.json` on its first
 * start; it is not read here.
 *
 * @author Mariusz Waloszczyk
 */
#[Signature('quests:import {dir : Data folder of the old app} {--force : Replace the current data without asking}')]
#[Description('Import quest lists and progress from the data folder of the old Quest Journal app')]
final class ImportQuestJournal extends Command
{
    private const QUESTS_FILE = 'quests.json';

    private const PROGRESS_FILE = 'progress.json';

    private const LEGACY_FILE = 'legacy-progress.json';

    public function handle(QuestRepository $repository): int
    {
        $dir = rtrim((string) $this->argument('dir'), '/');

        if (! is_dir($dir)) {
            $this->error('No such folder: '.$dir);

            return self::FAILURE;
        }

        $found = array_values(array_filter(
            QuestSource::cases(),
            fn (QuestSource $source) => is_file($this->path($dir, $source, self::QUESTS_FILE))
                || is_file($this->path($dir, $source, self::PROGRESS_FILE)),
        ));

        if ($found === []) {
            $this->error('No project folders with '.self::QUESTS_FILE.' or '.self::PROGRESS_FILE.' in '.$dir);

            return self::FAILURE;
        }

        $names = implode(', ', array_map(fn (QuestSource $source) => $source->title(), $found));

        if (! $this->option('force') && ! $this->confirm('Replace the quest lists and progress of: '.$names.'?')) {
            return self::FAILURE;
        }

        try {
            DB::transaction(function () use ($dir, $found, $repository) {
                foreach ($found as $source) {
                    $this->import($repository, $source, $dir);
                }
            });
        } catch (JsonException $e) {
            $this->error('Unreadable JSON, nothing imported: '.$e->getMessage());

            return self::FAILURE;
        }

        $legacyOnly = is_file($dir.'/'.self::LEGACY_FILE)
            && ! is_file($this->path($dir, QuestSource::TamrielRebuilt, self::PROGRESS_FILE));

        if ($legacyOnly) {
            $this->warn(self::LEGACY_FILE.' was not imported: start the old app once so it migrates the file.');
        }

        return self::SUCCESS;
    }

    /**
     * @throws JsonException
     */
    private function import(QuestRepository $repository, QuestSource $source, string $dir): void
    {
        $list = $this->read($this->path($dir, $source, self::QUESTS_FILE));
        $progress = $this->read($this->path($dir, $source, self::PROGRESS_FILE));

        $quests = array_values(array_filter($list[Field::QUESTS] ?? [], is_array(...)));
        $progress = array_filter(
            $progress,
            fn (mixed $entry) => is_array($entry) && QuestState::isStored($entry[Field::STATE] ?? null),
        );
        $summary = $list[Field::LAST_UPDATE] ?? null;
        $listRev = $list[Field::LIST_REV] ?? null;

        $repository->clear($source);
        $repository->saveList(
            $source,
            $quests,
            isset($list[Field::UPDATED_AT]) ? Field::text($list[Field::UPDATED_AT]) : null,
            is_numeric($listRev) ? (int) $listRev : null,
            is_array($summary) ? $summary : null,
        );
        $repository->saveProgress($source, $progress);

        $states = array_count_values(array_column($progress, Field::STATE));

        $this->line(sprintf(
            '%-26s %d quests, %d done, %d skipped',
            $source->title(),
            count($quests),
            $states[QuestState::Done->value] ?? 0,
            $states[QuestState::Skipped->value] ?? 0,
        ));
    }

    /**
     * @return array<array-key, mixed>
     *
     * @throws JsonException
     */
    private function read(string $file): array
    {
        if (! is_file($file)) {
            return [];
        }

        $data = json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);

        return is_array($data) ? $data : [];
    }

    private function path(string $dir, QuestSource $source, string $file): string
    {
        return $dir.'/'.$source->value.'/'.$file;
    }
}
