<?php

namespace App\Http\Controllers;

use App\Models\Improvement;
use App\Models\ImprovementFile;
use App\Models\Project;
use App\Services\Pdf\AttachmentPrinter;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;

/**
 * Printable Improvement form (FR.IMP.001.00): PDF and Word, same approach as
 * the Check Tooling form (Word opens an HTML document saved as .doc).
 */
class ImprovementReportController extends Controller
{
    /** The paper form is in Indonesian for every user. */
    private const FORM_LOCALE = 'id';

    public function pdf(int $improvement, AttachmentPrinter $printer): HttpResponse
    {
        $model = $this->find($improvement);
        Gate::authorize('view', $model);

        $data = $this->formData($model);

        return $printer->print('pdf.improvement', $data, $this->attachments($data), $this->filename($model, 'pdf'), 'Improvement '.$model->title, self::FORM_LOCALE);
    }

    public function word(int $improvement, AttachmentPrinter $printer): HttpResponse
    {
        $model = $this->find($improvement);
        Gate::authorize('view', $model);

        $data = $this->formData($model);
        $data['prints'] = $printer->listed($this->attachments($data), self::FORM_LOCALE);

        return response(view('pdf.improvement', $data)->render(), 200, [
            'Content-Type' => 'application/msword; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.$this->filename($model, 'doc').'"',
        ]);
    }

    private function find(int $id): Improvement
    {
        return Improvement::whereNull('deleted_at')->findOrFail($id);
    }

    private function filename(Improvement $i, string $ext): string
    {
        $base = 'FR-IMP-001-00-'.($i->title !== '' ? mb_substr($i->title, 0, 60) : $i->id);

        return trim((string) preg_replace('/[^A-Za-z0-9._-]+/', '-', $base), '-').'.'.$ext;
    }

    /**
     * @param  array{files: Collection<int, ImprovementFile>, afterFiles: Collection<int, ImprovementFile>, ...}  $data
     * @return array<int, array{name: string, disk: string, path: string}>
     */
    private function attachments(array $data): array
    {
        return $data['files']->concat($data['afterFiles'])
            ->mapWithKeys(fn (ImprovementFile $f) => [$f->id => ['name' => $f->file_name, 'disk' => 'project_files', 'path' => basename($f->stored_name)]])
            ->all();
    }

    /**
     * @return array{title: string, imp: Improvement, project: Project|null, files: Collection<int, ImprovementFile>, afterFiles: Collection<int, ImprovementFile>}
     */
    private function formData(Improvement $i): array
    {
        $files = ImprovementFile::where('improvement_id', $i->id)->orderBy('id')->get();
        $project = $i->project_id ? Project::whereNull('deleted_at')->find($i->project_id) : null;

        return [
            'title' => 'FR.IMP.001.00 '.$i->title,
            'imp' => $i,
            'project' => $project,
            'files' => $files->where('phase', '!=', 'after')->values(),
            'afterFiles' => $files->where('phase', 'after')->values(),
        ];
    }
}
