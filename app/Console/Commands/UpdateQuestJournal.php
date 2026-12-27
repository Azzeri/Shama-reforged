<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Quests\QuestSource;
use App\Quests\QuestStore;
use App\Quests\StoreError;
use App\Quests\UespUnavailable;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Refreshes the quest list of a project from UESP, the same way the "Update
 * from UESP" button does (the old app had this as `python app.py update <source>`).
 * Useful for the first update, which looks up a revision for every skipped quest
 * and can take longer than a web request is allowed to.
 *
 * @author Mariusz Waloszczyk
 */
#[Signature('quests:update {source : tr, pc or shotn}')]
#[Description('Update a Quest Journal quest list from UESP')]
final class UpdateQuestJournal extends Command
{
    public function handle(QuestStore $store): int
    {
        $source = QuestSource::tryFrom((string) $this->argument('source'));

        if ($source === null) {
            $this->error('Unknown source '.$this->argument('source'));

            return self::FAILURE;
        }

        try {
            $summary = $store->update($source);
        } catch (StoreError|UespUnavailable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->line((string) json_encode($summary, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

        return self::SUCCESS;
    }
}
