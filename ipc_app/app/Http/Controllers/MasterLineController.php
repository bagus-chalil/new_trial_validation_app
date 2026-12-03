<?php

namespace App\Http\Controllers;

use App\Models\MasterLine;
use App\Services\LineStatus\QrSvg;
use App\Services\MachineMaster\MachineLineDirectory;
use App\Services\MachineMaster\SyncMasterLines;
use App\Support\SearchTerm;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Master Line is maintained in the Machine Master of new_trial_validation_app
 * (Trial Validation v2.0 Tahap 7a). Here: read-only list + QR, a manual sync
 * and linking a line the sync can't match on its own (e.g. the mascara lines).
 */
class MasterLineController extends Controller
{
    public function index(Request $request): Response
    {
        $lines = MasterLine::query()
            ->when($request->string('q')->toString(), fn ($query, $q) => SearchTerm::apply($query, $q, ['name', 'code', 'category', 'area', 'machine_line_code']))
            ->orderByRaw('machine_line_code is null desc')
            ->orderBy('category')
            ->orderBy('area')
            ->orderBy('name')
            ->paginate(20)
            ->withQueryString();

        // Share info (public status link + QR) only for active lines: an inactive line's public page is a 404.
        $lines->getCollection()->transform(function (MasterLine $line) {
            if ($line->is_active) {
                $url = $line->publicUrl();
                $line->setAttribute('share', [
                    'url' => $url,
                    'qr_svg' => QrSvg::make($url, 220),
                    'poster_url' => route('master-lines.qr', $line),
                ]);
            }

            return $line;
        });

        $machineLines = MachineLineDirectory::options();

        return Inertia::render('masters/lines/index', [
            'lines' => $lines,
            'machineLines' => $machineLines,
            'masterAvailable' => $machineLines !== [],
            'unlinkedCount' => MasterLine::query()->whereNull('machine_line_code')->count(),
            'machineMasterUrl' => config('services.trial_app.public_url') ? rtrim((string) config('services.trial_app.public_url'), '/').'/admin/machines' : null,
            'filters' => $request->only('q'),
        ]);
    }

    public function sync(SyncMasterLines $sync): RedirectResponse
    {
        $r = $sync->apply();
        if (! $r['available']) {
            return back()->with('error', 'Master Mesin tidak dapat dibaca. Tidak ada yang diubah.');
        }

        return back()->with('success', "Sinkron selesai: {$r['created']} line baru, {$r['linked']} terhubung, {$r['updated']} diperbarui, {$r['deactivated']} dinonaktifkan.");
    }

    /** Links an unlinked line to a Machine Master line, then syncs so name/area/category follow the master. */
    public function link(Request $request, MasterLine $masterLine, SyncMasterLines $sync): RedirectResponse
    {
        $data = $request->validate(['machine_line_code' => ['required', 'string', 'max:30']]);
        $code = $data['machine_line_code'];

        if ($masterLine->machine_line_code !== null) {
            throw ValidationException::withMessages(['machine_line_code' => 'Line ini sudah terhubung ke Master Mesin.']);
        }
        if (! MachineLineDirectory::exists($code)) {
            throw ValidationException::withMessages(['machine_line_code' => 'Kode line tidak ditemukan di Master Mesin (atau Master Mesin tidak dapat dibaca).']);
        }
        if (MasterLine::withTrashed()->where('machine_line_code', $code)->exists()) {
            throw ValidationException::withMessages(['machine_line_code' => 'Line Master Mesin ini sudah dipakai line IPC lain.']);
        }

        $masterLine->machine_line_code = $code;
        $masterLine->save();
        $sync->apply();

        return back()->with('success', "Line {$masterLine->code} terhubung ke {$code}.");
    }
}
