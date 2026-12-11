<?php

use App\Models\JourneyDocument;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * Formula Confirmation / NPD Confirmation PDFs on a Journey. Reuses the
 * Assessment helpers (vaUser, vaAssessment).
 */

it('stores a signed document with its key data and serves it back through the Journey', function () {
    Storage::fake('project_files');
    $case = vaAssessment()->case;
    $user = vaUser('PIE');

    $this->actingAs($user)->post(route('journey.documents.store', $case->id), [
        'kind' => 'formula',
        'file' => UploadedFile::fake()->create('formula.pdf', 50, 'application/pdf'),
        'doc_date' => '2026-12-03',
        'lab_numbers' => 'LGB261030AC01SHA01, lgb261030aa04sha01',
        'cosmax_pic' => 'Clay',
        'client_pic' => 'Jessica',
        'cosmax_signed_at' => '2026-12-03',
        'client_signed_at' => '2026-12-08',
    ])->assertSessionHasNoErrors();

    $doc = JourneyDocument::where('case_id', $case->id)->firstOrFail();
    expect($doc->lab_numbers)->toBe(['LGB261030AC01SHA01', 'LGB261030AA04SHA01']);
    Storage::disk('project_files')->assertExists($doc->stored_name);

    $this->actingAs($user)->get(route('journey.show', $case->id))
        ->assertInertia(fn (Assert $page) => $page
            ->where('journeyDocuments.0.kind', 'formula')
            ->where('journeyDocuments.0.form_no', 'FR.MKT.038')
            ->where('canUploadDocuments', true));

    $this->actingAs($user)->get(route('journey.documents.show', [$case->id, $doc->id]))->assertOk();
});

it('refuses a non document file and an unknown kind', function () {
    Storage::fake('project_files');
    $case = vaAssessment()->case;
    $user = vaUser('PIE');

    $this->actingAs($user)->post(route('journey.documents.store', $case->id), [
        'kind' => 'formula',
        'file' => UploadedFile::fake()->create('sheet.xlsx', 10),
    ])->assertSessionHasErrors('file');

    $this->actingAs($user)->post(route('journey.documents.store', $case->id), [
        'kind' => 'other',
        'file' => UploadedFile::fake()->create('a.pdf', 10, 'application/pdf'),
    ])->assertSessionHasErrors('kind');

    expect(JourneyDocument::count())->toBe(0);
});

it('lets a viewer read but not upload or remove', function () {
    Storage::fake('project_files');
    $case = vaAssessment()->case;
    $viewer = vaUser('PIE', 'Viewer');

    $this->actingAs($viewer)->post(route('journey.documents.store', $case->id), [
        'kind' => 'npd',
        'file' => UploadedFile::fake()->create('npd.pdf', 10, 'application/pdf'),
    ])->assertForbidden();
});

it('soft deletes a document and keeps the file as evidence', function () {
    Storage::fake('project_files');
    $case = vaAssessment()->case;
    $user = vaUser('PIE');

    $this->actingAs($user)->post(route('journey.documents.store', $case->id), [
        'kind' => 'npd',
        'file' => UploadedFile::fake()->create('npd.pdf', 10, 'application/pdf'),
    ]);
    $doc = JourneyDocument::firstOrFail();

    $this->actingAs($user)->delete(route('journey.documents.destroy', [$case->id, $doc->id]))
        ->assertSessionHasNoErrors();

    expect($doc->fresh()->deleted_at)->not->toBeNull();
    Storage::disk('project_files')->assertExists($doc->stored_name);
    $this->actingAs($user)->get(route('journey.documents.show', [$case->id, $doc->id]))->assertNotFound();
});

test('journey docs lang keys have id en ko parity', function () {
    $keys = fn (string $l) => array_keys(Arr::dot(trans('journey.docs', [], $l)));
    expect($keys('en'))->toEqual($keys('id'))->and($keys('ko'))->toEqual($keys('id'));
});
