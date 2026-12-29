<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Vendor offers that were uploaded as ordinary stage / project files. The
     * portfolio is now readable by every account, so they move to the
     * quotation files (PIE and Admin only). Named one by one on purpose, by
     * the id they had in the old tracker (each PDF was read first); nothing is
     * deleted. Seven are byte-identical copies of a file already on a
     * quotation, the others are earlier or later versions without a quotation
     * row of their own, and the Vigojet proforma is attached below.
     */
    private const FILES = [
        '8e7c3863-6f0c-0c3b-eff9-72274bcc991c', // PRJ-065 1017 Quotation LGD02 (copy)
        'a580052b-a4bf-a1f0-f93d-c769e1d3f7bd', // PRJ-047 Support Nozzle Loose Powder 2 (copy)
        'd81ac8d2-6345-9a13-20aa-9e7758a683cb', // PRJ-047 Support Nozzle Loose Powder (copy)
        'c80f473d-264b-3997-7018-58df0886bf52', // PRJ-042 PI-UV single pass printer (copy)
        'b7fcb285-7441-cb94-dd23-d011d8efbfd5', // PRJ-075 QT-471-rev (copy)
        'ddcbfaa1-6301-a4f8-f7db-3be471fd16c6', // PRJ-037 Quotation unit only
        'f2b28aff-3319-e1da-854b-2e36483c2053', // PRJ-037 Quotation, first version
        '855e4631-d1df-47b4-a268-64dc753d4169', // PRJ-067 Quotation tapered heating belt
        '3562cd8f-4272-0ca0-9d38-fa606f08066c', // PRJ-033 COSMAX INDONESIA 25, 5 set (copy)
        'd578f63d-50f6-d618-49ea-cafad0e201aa', // PRJ-050 845-B-2026 Omega TTP Feeder (copy)
        '302b7fc9-3823-d3bf-c718-0e40172a1a59', // PRJ-066 Tool mesin press manual, first version
        '7f7f7483-ea02-e7e0-0fe8-b98e4b10fb5b', // PRJ-066 Set tooling Leidex, first version
        'b7f9321d-77bf-1ec5-e0a3-13860bed3143', // PRJ-066 Set tooling Leidex, revision
        'd02e3bed-1681-72b7-224c-37784791af77', // PRJ-066 Tool mesin press auto 3, first version
        self::VIGOJET,
    ];

    /** Uploaded in this app, so it has no old id: PRJ-003 SQ0056202610 Rev001, revision of an offer on file. */
    private const STORED = ['0eeb88dd5d516253f0042c63337ef7ce.pdf'];

    private const VIGOJET = '0f979249-c17b-fe4a-8113-d6ca40bfe071'; // PRJ-042 PI-rotary printer, USD 21,000

    public function up(): void
    {
        if (! Schema::hasTable('pm_files') || ! Schema::hasTable('pm_quotations')) {
            return;
        }

        DB::transaction(function (): void {
            $files = DB::table('pm_files')
                ->where(fn ($q) => $q->whereIn('legacy_id', self::FILES)->orWhereIn('stored_name', self::STORED))
                ->where('context', '!=', 'quotation')
                ->lockForUpdate()
                ->get(['id', 'legacy_id', 'project_id', 'stage_id', 'context', 'file_name']);

            foreach ($files as $file) {
                DB::table('pm_files')->where('id', $file->id)->update(['context' => 'quotation', 'stage_id' => null]);

                if ($file->legacy_id === self::VIGOJET) {
                    $this->attachVigojet((int) $file->id, (int) $file->project_id);
                }

                if (Schema::hasTable('activity_logs')) {
                    DB::table('activity_logs')->insert([
                        'user_name' => 'System',
                        'action' => 'UPDATE_FILE',
                        'module' => 'PROJECT',
                        'record_id' => (string) $file->project_id,
                        'record_label' => mb_substr((string) DB::table('pm_projects')->where('id', $file->project_id)->value('name'), 0, 190),
                        'old_data' => json_encode(['file' => $file->file_name, 'context' => $file->context, 'stage_id' => $file->stage_id]),
                        'new_data' => json_encode(['file' => $file->file_name, 'context' => 'quotation']),
                        'created_at' => now(),
                    ]);
                }
            }
        });
    }

    /** The proforma's amount matches exactly one Vigojet quotation, which has no file yet. */
    private function attachVigojet(int $fileId, int $projectId): void
    {
        $matches = DB::table('pm_quotations')
            ->where('project_id', $projectId)
            ->where('vendor_name', 'Vigojet')
            ->where('currency', 'USD')
            ->where('amount', 21000)
            ->whereNull('file_id')
            ->whereNull('deleted_at')
            ->pluck('id');

        if ($matches->count() === 1) {
            DB::table('pm_quotations')->where('id', $matches->first())->update(['file_id' => $fileId]);
        }
    }

    public function down(): void
    {
        // Not reversed: the old place of every file is kept in activity_logs.
    }
};
