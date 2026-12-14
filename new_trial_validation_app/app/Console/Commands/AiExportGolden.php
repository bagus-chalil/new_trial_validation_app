<?php

namespace App\Console\Commands;

use App\Models\AiDraftFeedback;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

#[Signature('ai:export-golden {--kind=feedback_loop_draft : Draft kind} {--department=* : Only drafts rated by these departments (repeatable; default all)} {--fixes : Export thumbs-down drafts that carry a correction instead of thumbs-up}')]
#[Description('Exports AI drafts people rated as JSONL: thumbs-up = golden set (few-shot examples / eval set), --fixes = thumbs-down with their correction. Read-only on the database.')]
class AiExportGolden extends Command
{
    public function handle(): int
    {
        if (! Schema::hasTable('ai_draft_feedback')) {
            $this->error('ai_draft_feedback is missing; run migrations.');

            return self::FAILURE;
        }

        $fixes = (bool) $this->option('fixes');
        $departments = array_filter((array) $this->option('department'));

        $query = AiDraftFeedback::query()
            ->where('kind', (string) $this->option('kind'))
            ->where('rating', $fixes ? -1 : 1)
            ->when($fixes, fn ($q) => $q->whereNotNull('correction'))
            ->when($departments !== [], fn ($q) => $q->whereIn('rater_department', $departments))
            ->orderBy('id');

        $lines = [];
        foreach ($query->get() as $row) {
            $lines[] = json_encode([
                'id' => $row->id,
                'kind' => $row->kind,
                'locale' => $row->locale,
                'facts' => $row->facts,
                'draft' => $row->draft_text,
                'rating' => $row->rating,
                'correction' => $row->correction,
                'rater_department' => $row->rater_department,
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }

        $path = 'ai-golden/'.$this->option('kind').($fixes ? '-fixes-' : '-golden-').now()->format('Ymd-His').'.jsonl';
        Storage::disk('local')->put($path, implode("\n", $lines).($lines === [] ? '' : "\n"));

        $this->line(count($lines).' draft(s) exported to storage/app/private/'.$path.'.');

        return self::SUCCESS;
    }
}
