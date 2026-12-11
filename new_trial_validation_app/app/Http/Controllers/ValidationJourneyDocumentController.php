<?php

namespace App\Http\Controllers;

use App\Actions\Validation\JourneyCommentWorkflow;
use App\Models\ActivityLog;
use App\Models\JourneyDocument;
use App\Models\ValidationCase;
use App\Support\ProjectUploadGuard;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Formula Confirmation / NPD Confirmation PDFs on a Product Journey. Files sit
 * on the private `project_files` disk and are only served through `show()`.
 */
class ValidationJourneyDocumentController extends Controller
{
    private const EXTENSIONS = ['pdf', 'png', 'jpg', 'jpeg'];

    public function store(Request $request, int $case): RedirectResponse
    {
        $case = ValidationCase::query()->whereNull('deleted_at')->findOrFail($case);
        Gate::authorize('view', $case);
        abort_unless(JourneyCommentWorkflow::canComment($request->user()), 403);

        $data = $request->validate([
            'kind' => ['required', Rule::in(array_keys(JourneyDocument::KINDS))],
            'file' => ['required', 'file'],
            'doc_date' => ['nullable', 'date'],
            'lab_numbers' => ['nullable', 'string', 'max:500'],
            'cosmax_pic' => ['nullable', 'string', 'max:150'],
            'client_pic' => ['nullable', 'string', 'max:150'],
            'cosmax_signed_at' => ['nullable', 'date'],
            'client_signed_at' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $upload = $request->file('file');

        try {
            $checked = ProjectUploadGuard::check($upload);
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['file' => $e->getMessage()]);
        }

        if (! in_array($checked['extension'], self::EXTENSIONS, true)) {
            return back()->withErrors(['file' => __('journey.docs.errors.type')]);
        }

        $stored = 'jd-'.bin2hex(random_bytes(16)).'.'.$checked['extension'];
        Storage::disk('project_files')->putFileAs('', $upload, $stored);

        $labs = collect(preg_split('/[\s,;]+/', (string) ($data['lab_numbers'] ?? '')) ?: [])
            ->map(fn ($v) => strtoupper(trim((string) $v)))->filter()->unique()->values()->all();

        $doc = JourneyDocument::create([
            'case_id' => $case->id,
            'kind' => $data['kind'],
            'doc_date' => $data['doc_date'] ?? null,
            'lab_numbers' => $labs,
            'cosmax_pic' => (string) ($data['cosmax_pic'] ?? ''),
            'client_pic' => (string) ($data['client_pic'] ?? ''),
            'cosmax_signed_at' => $data['cosmax_signed_at'] ?? null,
            'client_signed_at' => $data['client_signed_at'] ?? null,
            'notes' => $data['notes'] ?? null,
            'file_name' => Str::limit($upload->getClientOriginalName(), 250, ''),
            'stored_name' => $stored,
            'mime' => $checked['mime'],
            'size' => (int) $upload->getSize(),
            'uploaded_by_user_id' => $request->user()->id,
            'uploaded_by_name' => $request->user()->name,
        ]);

        $this->log($request, $case, 'UPLOAD', $doc);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('journey.docs.toast.uploaded')]);

        return back();
    }

    public function show(Request $request, int $case, int $document): StreamedResponse
    {
        $case = ValidationCase::query()->whereNull('deleted_at')->findOrFail($case);
        Gate::authorize('view', $case);

        $doc = JourneyDocument::query()->whereNull('deleted_at')->where('case_id', $case->id)->findOrFail($document);
        $stored = basename($doc->stored_name);
        $disk = Storage::disk('project_files');
        abort_unless($disk->exists($stored), 404);

        return $disk->response($stored, $doc->file_name, [
            'Content-Type' => $doc->mime,
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
        ], 'inline');
    }

    public function destroy(Request $request, int $case, int $document): RedirectResponse
    {
        $case = ValidationCase::query()->whereNull('deleted_at')->findOrFail($case);
        Gate::authorize('view', $case);
        abort_unless(JourneyCommentWorkflow::canComment($request->user()), 403);

        $doc = JourneyDocument::query()->whereNull('deleted_at')->where('case_id', $case->id)->findOrFail($document);
        // Soft delete only: the signed file stays on disk as evidence.
        $doc->deleted_at = Carbon::now();
        $doc->save();

        $this->log($request, $case, 'DELETE', $doc);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('journey.docs.toast.removed')]);

        return back();
    }

    private function log(Request $request, ValidationCase $case, string $action, JourneyDocument $doc): void
    {
        $user = $request->user();
        ActivityLog::create([
            'user_id' => $user->id,
            'user_name' => $user->name,
            'user_role' => $user->role,
            'action' => $action,
            'module' => 'JOURNEY',
            'record_id' => (string) $case->id,
            'record_label' => $case->displayNo(),
            'old_data' => null,
            'new_data' => json_encode(['document' => $doc->kind, 'file' => $doc->file_name]),
        ]);
    }
}
