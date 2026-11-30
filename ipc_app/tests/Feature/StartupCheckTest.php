<?php

namespace Tests\Feature;

use App\Models\IpcAttachment;
use App\Models\IpcBatch;
use App\Models\MasterLine;
use App\Models\MasterProduct;
use App\Models\StartupCheck;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class StartupCheckTest extends TestCase
{
    use RefreshDatabase;

    private MasterLine $line;

    // Defaults to the currently-acted-as user so every pre-existing test keeps meaning "owner
    // edits their own batch"; pass an explicit id to build a not-the-owner (403) case instead.
    private function makeBatch(?int $createdBy = null, string $flowType = IpcBatch::FLOW_FULL, bool $withLabelBulk = true): IpcBatch
    {
        $product = MasterProduct::create(['fg_code' => 'FG-1', 'product_name' => 'Product 1', 'is_active' => true]);
        $this->line = MasterLine::create(['category' => 'Packing', 'area' => 'Make Up', 'code' => 'MU 01', 'name' => 'Make Up 01', 'is_active' => true]);

        // Line and Mixing Date are no longer set at batch creation — they're chosen on this
        // very form, so a freshly-created batch starts with both null (see IpcBatchController).
        $batch = IpcBatch::create([
            'master_product_id' => $product->id,
            'no_batch' => 'BATCH-001',
            'created_by' => $createdBy ?? auth()->id() ?? User::factory()->create()->id,
            'current_stage' => IpcBatch::STAGE_STARTUP,
            'flow_type' => $flowType,
        ]);

        // Label Bulk photo is required on Startup Check (moved from Filling Check): present by default.
        if ($withLabelBulk) {
            IpcAttachment::create([
                'ipc_batch_id' => $batch->id,
                'stage' => 'startup',
                'field_label' => 'date_bulk',
                'file_path' => "ipc-attachments/{$batch->id}/startup/date_bulk.jpg",
                'uploaded_by' => $batch->created_by,
            ]);
        }

        return $batch;
    }

    private function validPayload(): array
    {
        $checklist = [];
        foreach (StartupCheck::checklistGroups() as $group) {
            $checklist = [...$checklist, ...array_fill_keys(array_keys($group['fields']), $group['options'][0])];
        }

        return [
            ...$checklist,
            'mixing_date' => '2026-09-20',
            'im_document_number' => 'IM-KKI-TEST PRODUCT 4.8G - V4',
            'shelf_life_months' => 24,
            'exp_date' => '2028-09-20',
            'primary_packaging_type' => 'non_tube',
            'master_line_id' => $this->line->id,
            'validation_report_status' => StartupCheck::VALIDATION_REPORT_READY,
            'filling_range_min' => 10,
            'filling_range_max' => 12,
            'density' => 1.05,
            'average_of_empty_bottle_weight' => 21.5,
            'heating' => 'Yes',
            'product_appearance_status' => StartupCheck::STATUS_CONFORM,
            'product_leakage_test_status' => StartupCheck::STATUS_CONFORM,
            'line_leader_name' => 'Budi',
            'operator_name' => 'Sari',
            'remarks' => 'OK',
            'coding_format_primary' => 'N/A',
            'coding_format_secondary' => 'N/A',
            'coding_format_tersier' => 'N/A',
            'coding_operator_na_primary' => '1',
            'coding_operator_na_secondary' => '1',
            'coding_operator_na_tersier' => '1',
        ];
    }

    public function test_coding_format_and_photo_are_required_unless_marked_na(): void
    {
        $this->actingAs(User::factory()->create());
        $batch = $this->makeBatch();

        $payload = [
            ...$this->validPayload(),
            'coding_format_primary' => '',
            'coding_operator_na_primary' => '0',
            'coding_format_secondary' => '',
        ];

        $this->put("/batches/{$batch->id}/startup-check", $payload)
            ->assertSessionHasErrors(['coding_format_primary', 'coding_format_secondary', 'photo_coding_primary']);

        $this->assertNull(StartupCheck::query()->where('ipc_batch_id', $batch->id)->first());
    }

    public function test_im_number_is_required_and_saved_in_the_db(): void
    {
        $this->actingAs(User::factory()->create());
        $batch = $this->makeBatch();

        $this->put("/batches/{$batch->id}/startup-check", [...$this->validPayload(), 'im_document_number' => '   '])
            ->assertSessionHasErrors('im_document_number');
        $this->assertNull(StartupCheck::query()->where('ipc_batch_id', $batch->id)->first());

        // Extra spaces are tidied and the number is stored upper case.
        $this->put("/batches/{$batch->id}/startup-check", [...$this->validPayload(), 'im_document_number' => '  im-abc   v2 '])
            ->assertSessionHasNoErrors();
        $this->assertSame('IM-ABC V2', StartupCheck::query()->where('ipc_batch_id', $batch->id)->value('im_document_number'));
    }

    public function test_exp_date_is_calculated_from_mixing_date_and_shelf_life(): void
    {
        $this->actingAs(User::factory()->create());
        $batch = $this->makeBatch();

        // The submitted exp_date is ignored when the system can derive it.
        $this->put("/batches/{$batch->id}/startup-check", [...$this->validPayload(), 'mixing_date' => '2026-10-23', 'shelf_life_months' => 36, 'exp_date' => '2020-01-01'])
            ->assertSessionHasNoErrors();

        $fresh = $batch->fresh();
        $this->assertSame('2029-10-23', $fresh->exp_date->format('Y-m-d'));
        $this->assertSame(36, $fresh->shelf_life_months);
        $this->assertSame('non_tube', $fresh->primary_packaging_type);
    }

    public function test_shelf_life_is_required_on_startup_check(): void
    {
        $this->actingAs(User::factory()->create());
        $batch = $this->makeBatch();

        $this->put("/batches/{$batch->id}/startup-check", [...$this->validPayload(), 'shelf_life_months' => ''])
            ->assertSessionHasErrors(['shelf_life_months']);
    }

    public function test_packaging_type_is_required_and_must_be_tube_or_non_tube(): void
    {
        $this->actingAs(User::factory()->create());
        $batch = $this->makeBatch();

        $this->put("/batches/{$batch->id}/startup-check", [...$this->validPayload(), 'primary_packaging_type' => ''])
            ->assertSessionHasErrors(['primary_packaging_type']);
        $this->put("/batches/{$batch->id}/startup-check", [...$this->validPayload(), 'primary_packaging_type' => 'bottle'])
            ->assertSessionHasErrors(['primary_packaging_type']);

        $this->put("/batches/{$batch->id}/startup-check", [...$this->validPayload(), 'primary_packaging_type' => 'tube'])
            ->assertSessionHasNoErrors();
        $this->assertSame('tube', $batch->fresh()->primary_packaging_type);
    }

    public function test_exp_date_is_clamped_to_the_end_of_the_month_when_the_day_does_not_exist(): void
    {
        $this->actingAs(User::factory()->create());
        $batch = $this->makeBatch();

        // 31 Jan + 1 month has no 31st in Feb: the system uses the last day of Feb, never rolls into March.
        $this->put("/batches/{$batch->id}/startup-check", [...$this->validPayload(), 'mixing_date' => '2026-01-31', 'shelf_life_months' => 1, 'exp_date' => ''])
            ->assertSessionHasNoErrors();
        $this->assertSame('2026-02-28', $batch->fresh()->exp_date->format('Y-m-d'));
    }

    public function test_leap_day_mixing_plus_whole_years_lands_on_28_feb(): void
    {
        $this->actingAs(User::factory()->create());
        $batch = $this->makeBatch();

        $this->put("/batches/{$batch->id}/startup-check", [...$this->validPayload(), 'mixing_date' => '2028-02-29', 'shelf_life_months' => 36])
            ->assertSessionHasNoErrors();
        $this->assertSame('2031-02-28', $batch->fresh()->exp_date->format('Y-m-d'));
    }

    public function test_shelf_life_fills_an_empty_master_product_but_never_overwrites_it(): void
    {
        $this->actingAs(User::factory()->create());
        $batch = $this->makeBatch();

        $this->put("/batches/{$batch->id}/startup-check", [...$this->validPayload(), 'shelf_life_months' => 24])->assertSessionHasNoErrors();
        $this->assertSame(24, $batch->masterProduct->fresh()->shelf_life_months);

        $batch->startupCheck()->delete();
        $this->put("/batches/{$batch->id}/startup-check", [...$this->validPayload(), 'shelf_life_months' => 36])->assertSessionHasNoErrors();
        $this->assertSame(24, $batch->masterProduct->fresh()->shelf_life_months, 'Master Produk value must not be overwritten from a batch');
    }

    public function test_label_bulk_photo_is_required(): void
    {
        $this->actingAs(User::factory()->create());
        $batch = $this->makeBatch(withLabelBulk: false);

        $this->put("/batches/{$batch->id}/startup-check", $this->validPayload())
            ->assertSessionHasErrors(['photo_date_bulk']);

        $this->assertNull(StartupCheck::query()->where('ipc_batch_id', $batch->id)->first());
    }

    public function test_label_bulk_photo_can_be_uploaded_on_startup_check(): void
    {
        Storage::fake('public');
        $this->actingAs(User::factory()->create());
        $batch = $this->makeBatch(withLabelBulk: false);

        $this->post("/batches/{$batch->id}/startup-check/photo/date_bulk", ['photo' => UploadedFile::fake()->image('d.jpg')])
            ->assertRedirect("/batches/{$batch->id}/startup-check");

        $this->assertSame(1, IpcAttachment::where('ipc_batch_id', $batch->id)->where('stage', 'startup')->where('field_label', 'date_bulk')->count());
    }

    public function test_coding_photo_satisfies_requirement_without_na(): void
    {
        $this->actingAs(User::factory()->create());
        $batch = $this->makeBatch();

        $this->post("/batches/{$batch->id}/startup-check/photo/coding_primary", ['photo' => UploadedFile::fake()->image('c.jpg')]);

        $this->put("/batches/{$batch->id}/startup-check", [
            ...$this->validPayload(),
            'coding_format_primary' => 'DKB EXP 231028',
            'coding_operator_na_primary' => '0',
        ])->assertSessionHasNoErrors();
    }

    public function test_product_appearance_and_leakage_are_required_and_saved(): void
    {
        $this->actingAs(User::factory()->create());
        $batch = $this->makeBatch();

        $payload = $this->validPayload();
        unset($payload['product_appearance_status'], $payload['product_leakage_test_status']);
        $this->put("/batches/{$batch->id}/startup-check", $payload)
            ->assertSessionHasErrors(['product_appearance_status', 'product_leakage_test_status']);

        $this->put("/batches/{$batch->id}/startup-check", [
            ...$this->validPayload(),
            'product_appearance_status' => StartupCheck::STATUS_NOT_CONFORM,
            'product_leakage_test_status' => StartupCheck::STATUS_NA,
        ])->assertSessionHasNoErrors();

        $startupCheck = $batch->fresh()->startupCheck;
        $this->assertSame(StartupCheck::STATUS_NOT_CONFORM, $startupCheck->product_appearance_status);
        $this->assertSame(StartupCheck::STATUS_NA, $startupCheck->product_leakage_test_status);
    }

    public function test_scan_bpom_and_vacuum_test_accept_na(): void
    {
        $this->actingAs(User::factory()->create());
        $batch = $this->makeBatch();

        $this->put("/batches/{$batch->id}/startup-check", [
            ...$this->validPayload(),
            'scan_bpom_status' => StartupCheck::STATUS_NA,
            'sample_30pcs_vacuum_status' => StartupCheck::STATUS_NA,
        ])->assertSessionHasNoErrors();

        $startupCheck = $batch->fresh()->startupCheck;
        $this->assertSame(StartupCheck::STATUS_NA, $startupCheck->scan_bpom_status);
        $this->assertSame(StartupCheck::STATUS_NA, $startupCheck->sample_30pcs_vacuum_status);
    }

    public function test_guests_are_redirected_to_the_login_page(): void
    {
        $batch = $this->makeBatch();

        $this->get("/batches/{$batch->id}/startup-check")->assertRedirect('/login');
    }

    public function test_authenticated_user_can_view_the_form(): void
    {
        $this->actingAs(User::factory()->create());
        $batch = $this->makeBatch();

        $this->get("/batches/{$batch->id}/startup-check")->assertOk();
    }

    public function test_soft_deleted_batch_is_not_found(): void
    {
        $this->actingAs(User::factory()->create());
        $batch = $this->makeBatch();
        $batch->delete();

        $this->get("/batches/{$batch->id}/startup-check")->assertNotFound();
    }

    /** Decimal commas typed by the user are saved as dots (user, 2026-11-18). */
    public function test_decimal_commas_are_accepted_and_stored_as_dots(): void
    {
        $this->actingAs(User::factory()->create());
        $batch = $this->makeBatch();

        $payload = $this->validPayload();
        $payload['density'] = '1,05';
        $payload['average_of_empty_bottle_weight'] = '21,5';
        $payload['filling_range_min'] = '10,5';

        $this->put("/batches/{$batch->id}/startup-check", $payload)->assertSessionHasNoErrors();

        $startupCheck = $batch->startupCheck()->first();
        $this->assertEquals(1.05, (float) $startupCheck->density);
        $this->assertEquals(21.5, (float) $startupCheck->average_of_empty_bottle_weight);
        $this->assertEquals(10.5, (float) $startupCheck->filling_range_min);
    }

    public function test_valid_submission_persists_check_and_advances_stage(): void
    {
        $this->actingAs(User::factory()->create());
        $batch = $this->makeBatch();

        $this->put("/batches/{$batch->id}/startup-check", $this->validPayload())
            ->assertRedirect("/batches/{$batch->id}");

        $batch->refresh();
        $this->assertSame(IpcBatch::STAGE_FILLING, $batch->current_stage);
        $this->assertSame('2026-09-20', $batch->mixing_date->toDateString());
        $this->assertSame('2028-09-20', $batch->exp_date->toDateString());
        $this->assertSame($this->line->id, $batch->master_line_id);

        $startupCheck = $batch->startupCheck()->first();
        $this->assertNotNull($startupCheck->completed_at);
        $this->assertSame(StartupCheck::STATUS_AVAILABLE, $startupCheck->product_standard_status);
        $this->assertEquals(21.5, (float) $startupCheck->average_of_empty_bottle_weight);
    }

    public function test_advances_to_packing_for_the_packing_finished_good_flow(): void
    {
        $this->actingAs(User::factory()->create());
        $batch = $this->makeBatch(flowType: IpcBatch::FLOW_PACKING_FG);

        $this->put("/batches/{$batch->id}/startup-check", $this->validPayload())
            ->assertRedirect("/batches/{$batch->id}");

        $this->assertSame(IpcBatch::STAGE_PACKING, $batch->fresh()->current_stage);
    }

    public function test_advances_to_filling_for_the_filling_only_flow(): void
    {
        $this->actingAs(User::factory()->create());
        $batch = $this->makeBatch(flowType: IpcBatch::FLOW_FILLING);

        $this->put("/batches/{$batch->id}/startup-check", $this->validPayload())
            ->assertRedirect("/batches/{$batch->id}");

        $this->assertSame(IpcBatch::STAGE_FILLING, $batch->fresh()->current_stage);
    }

    public function test_standard_weight_masterbox_is_not_asked_for_the_filling_only_flow(): void
    {
        $this->actingAs(User::factory()->create());
        $batch = $this->makeBatch(flowType: IpcBatch::FLOW_FILLING);

        $this->get("/batches/{$batch->id}/startup-check")
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('checklistGroups', fn ($groups) => ! collect($groups)->contains(
                fn ($group) => array_key_exists('standard_weight_masterbox_status', (array) $group['fields']),
            )));

        $payload = $this->validPayload();
        unset($payload['standard_weight_masterbox_status']);

        $this->put("/batches/{$batch->id}/startup-check", $payload)->assertSessionHasNoErrors();
        $this->assertNull($batch->startupCheck()->first()->standard_weight_masterbox_status);
    }

    public function test_standard_weight_masterbox_is_still_required_for_the_full_flow(): void
    {
        $this->actingAs(User::factory()->create());
        $batch = $this->makeBatch();

        $payload = $this->validPayload();
        unset($payload['standard_weight_masterbox_status']);

        $this->put("/batches/{$batch->id}/startup-check", $payload)->assertSessionHasErrors('standard_weight_masterbox_status');
    }

    public function test_filling_parameters_are_not_asked_or_stored_for_the_packing_fg_flow(): void
    {
        $this->actingAs(User::factory()->create());
        $batch = $this->makeBatch(flowType: IpcBatch::FLOW_PACKING_FG);

        $payload = $this->validPayload();
        unset($payload['average_of_empty_bottle_weight']);

        $this->put("/batches/{$batch->id}/startup-check", [
            ...$payload,
            'filling_range_min' => '1.00',
            'filling_range_max' => '2.00',
            'density' => '0.9',
        ])->assertSessionHasNoErrors();

        $check = $batch->startupCheck()->first();
        $this->assertNull($check->filling_range_min);
        $this->assertNull($check->filling_range_max);
        $this->assertNull($check->density);
        $this->assertNull($check->average_of_empty_bottle_weight);
    }

    public function test_heating_can_be_marked_not_applicable(): void
    {
        $this->actingAs(User::factory()->create());
        $batch = $this->makeBatch();

        $this->put("/batches/{$batch->id}/startup-check", [...$this->validPayload(), 'heating' => 'N/A'])
            ->assertRedirect("/batches/{$batch->id}");

        $this->assertSame('N/A', $batch->startupCheck()->first()->heating);
    }

    public function test_coding_format_is_free_text_per_tier_and_can_be_na(): void
    {
        $this->actingAs(User::factory()->create());
        $batch = $this->makeBatch();

        $this->put("/batches/{$batch->id}/startup-check", [
            ...$this->validPayload(),
            'coding_format_primary' => 'BN: 123 / EXP: 08-2028',
            'coding_format_secondary' => 'N/A',
            'coding_operator_na_primary' => true,
        ])->assertRedirect("/batches/{$batch->id}");

        $check = $batch->startupCheck()->first();
        $this->assertSame('BN: 123 / EXP: 08-2028', $check->coding_format_primary);
        $this->assertSame('N/A', $check->coding_format_secondary);
        $this->assertSame('N/A', $check->coding_format_tersier);
        $this->assertTrue($check->coding_operator_na_primary);
        $this->assertTrue($check->coding_operator_na_secondary);
    }

    public function test_density_can_be_marked_not_applicable(): void
    {
        $this->actingAs(User::factory()->create());
        $batch = $this->makeBatch();

        // A stale number left in the input must not survive alongside N/A.
        $this->put("/batches/{$batch->id}/startup-check", [...$this->validPayload(), 'density_not_applicable' => '1'])
            ->assertRedirect("/batches/{$batch->id}");

        $startupCheck = $batch->startupCheck()->first();
        $this->assertTrue($startupCheck->density_not_applicable);
        $this->assertNull($startupCheck->density);
    }

    public function test_numeric_parameters_decimal_limits(): void
    {
        $this->actingAs(User::factory()->create());
        $batch = $this->makeBatch();

        $this->put("/batches/{$batch->id}/startup-check", [...$this->validPayload(), 'density' => 1.05555, 'average_of_empty_bottle_weight' => 21.5001])
            ->assertSessionHasErrors(['density', 'average_of_empty_bottle_weight']);

        $this->assertNull($batch->fresh()->startupCheck);
    }

    public function test_density_allows_four_decimal_places(): void
    {
        $this->actingAs(User::factory()->create());
        $batch = $this->makeBatch();

        $this->put("/batches/{$batch->id}/startup-check", [...$this->validPayload(), 'density' => 1.0543])
            ->assertSessionHasNoErrors();

        $this->assertSame('1.0543', $batch->fresh()->startupCheck->density);
    }

    public function test_missing_mixing_date_is_rejected(): void
    {
        $this->actingAs(User::factory()->create());
        $batch = $this->makeBatch();

        $payload = $this->validPayload();
        unset($payload['mixing_date']);

        $this->put("/batches/{$batch->id}/startup-check", $payload)
            ->assertSessionHasErrors('mixing_date');

        $this->assertNull($batch->fresh()->startupCheck);
        $this->assertNull($batch->fresh()->mixing_date);
    }

    public function test_exp_date_is_not_needed_in_the_request_but_mixing_date_is(): void
    {
        $this->actingAs(User::factory()->create());
        $batch = $this->makeBatch();

        // exp_date is system-calculated (the input is disabled): the request doesn't carry it...
        $payload = $this->validPayload();
        unset($payload['exp_date']);
        $this->put("/batches/{$batch->id}/startup-check", $payload)->assertSessionHasNoErrors();
        $this->assertSame('2028-09-20', $batch->fresh()->exp_date->format('Y-m-d'));
    }

    public function test_missing_mixing_date_is_rejected_because_exp_cannot_be_calculated(): void
    {
        $this->actingAs(User::factory()->create());
        $batch = $this->makeBatch();

        $payload = $this->validPayload();
        unset($payload['mixing_date'], $payload['exp_date']);

        $this->put("/batches/{$batch->id}/startup-check", $payload)
            ->assertSessionHasErrors(['mixing_date']);

        $this->assertNull($batch->fresh()->startupCheck);
        $this->assertNull($batch->fresh()->exp_date);
    }

    public function test_missing_master_line_id_is_rejected(): void
    {
        $this->actingAs(User::factory()->create());
        $batch = $this->makeBatch();

        $payload = $this->validPayload();
        unset($payload['master_line_id']);

        $this->put("/batches/{$batch->id}/startup-check", $payload)
            ->assertSessionHasErrors('master_line_id');

        $this->assertNull($batch->fresh()->startupCheck);
        $this->assertNull($batch->fresh()->master_line_id);
    }

    public function test_missing_checklist_status_is_rejected(): void
    {
        $this->actingAs(User::factory()->create());
        $batch = $this->makeBatch();

        $payload = $this->validPayload();
        unset($payload['product_standard_status']);

        $this->put("/batches/{$batch->id}/startup-check", $payload)
            ->assertSessionHasErrors('product_standard_status');

        $this->assertNull($batch->fresh()->startupCheck);
    }

    public function test_missing_average_of_empty_bottle_weight_is_rejected(): void
    {
        $this->actingAs(User::factory()->create());
        $batch = $this->makeBatch();

        $payload = $this->validPayload();
        unset($payload['average_of_empty_bottle_weight']);

        $this->put("/batches/{$batch->id}/startup-check", $payload)
            ->assertSessionHasErrors('average_of_empty_bottle_weight');

        $this->assertNull($batch->fresh()->startupCheck);
    }

    public function test_completed_startup_check_is_read_only(): void
    {
        $this->actingAs(User::factory()->create());
        $batch = $this->makeBatch();

        $this->put("/batches/{$batch->id}/startup-check", $this->validPayload())->assertRedirect("/batches/{$batch->id}");

        $this->put("/batches/{$batch->id}/startup-check", $this->validPayload())->assertForbidden();
    }

    public function test_invalid_validation_report_status_is_rejected(): void
    {
        $this->actingAs(User::factory()->create());
        $batch = $this->makeBatch();

        $payload = $this->validPayload();
        $payload['validation_report_status'] = 'Approved';

        $this->put("/batches/{$batch->id}/startup-check", $payload)
            ->assertSessionHasErrors('validation_report_status');

        $this->assertNull($batch->fresh()->startupCheck);
    }

    public function test_photo_can_be_uploaded_and_replaces_the_previous_one(): void
    {
        Storage::fake('public');
        $this->actingAs(User::factory()->create());
        $batch = $this->makeBatch();

        $first = UploadedFile::fake()->image('color1.jpg');
        $this->post("/batches/{$batch->id}/startup-check/photo/color", ['photo' => $first])
            ->assertRedirect("/batches/{$batch->id}/startup-check");

        $this->assertSame(1, IpcAttachment::where('ipc_batch_id', $batch->id)->where('field_label', 'color')->count());
        $firstPath = IpcAttachment::where('ipc_batch_id', $batch->id)->where('field_label', 'color')->first()->file_path;
        Storage::disk('public')->assertExists($firstPath);

        $second = UploadedFile::fake()->image('color2.jpg');
        $this->post("/batches/{$batch->id}/startup-check/photo/color", ['photo' => $second]);

        $this->assertSame(1, IpcAttachment::where('ipc_batch_id', $batch->id)->where('field_label', 'color')->count());
        Storage::disk('public')->assertMissing($firstPath);
    }

    public function test_photo_upload_rejects_unknown_field(): void
    {
        Storage::fake('public');
        $this->actingAs(User::factory()->create());
        $batch = $this->makeBatch();

        $photo = UploadedFile::fake()->image('color.jpg');
        $this->post("/batches/{$batch->id}/startup-check/photo/unknown", ['photo' => $photo])->assertNotFound();
    }

    public function test_photo_upload_forbidden_once_startup_check_is_completed(): void
    {
        Storage::fake('public');
        $this->actingAs(User::factory()->create());
        $batch = $this->makeBatch();
        $this->put("/batches/{$batch->id}/startup-check", $this->validPayload());

        $photo = UploadedFile::fake()->image('color.jpg');
        $this->post("/batches/{$batch->id}/startup-check/photo/color", ['photo' => $photo])->assertForbidden();
    }
}
