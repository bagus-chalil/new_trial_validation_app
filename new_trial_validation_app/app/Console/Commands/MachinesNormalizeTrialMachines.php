<?php

namespace App\Console\Commands;

use App\Models\Equipment;
use App\Models\MachineOptionMap;
use App\Models\Trial;
use App\Services\Machines\TrialMachineChoices;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('machines:normalize-trial-machines {--apply : Rewrite trials_header.machine_used (default is a dry run)} {--include-suggested : Also use "suggested" map rows, not only auto/manual}')]
#[Description('Rewrite legacy Trial machine_used names to Machine Master values ("name (line code)") through mc_option_maps. Names without an equipment mapping are only reported, never changed.')]
class MachinesNormalizeTrialMachines extends Command
{
    public function handle(): int
    {
        $statuses = [MachineOptionMap::AUTO, MachineOptionMap::MANUAL];
        if ($this->option('include-suggested')) {
            $statuses[] = MachineOptionMap::SUGGESTED;
        }

        $equipment = Equipment::query()->with('line:id,line_code')->get()->keyBy('id');
        $map = [];
        foreach (MachineOptionMap::query()->whereIn('status', $statuses)->whereNotNull('equipment_id')->get() as $row) {
            $e = $equipment->get($row->equipment_id);
            if ($e && $e->line) {
                $map[$row->option_name] = TrialMachineChoices::value($e->name, (string) $e->line->line_code);
            }
        }

        // Mixer equipment is not offered in the Trial picker, but a trial that already used one is clean.
        $valid = [];
        foreach ($equipment as $e) {
            if ($e->line && $e->is_active) {
                $valid[TrialMachineChoices::value($e->name, (string) $e->line->line_code)] = true;
            }
        }
        $unmapped = [];
        $changed = 0;
        $untouched = 0;

        foreach (Trial::query()->whereNotNull('machine_used')->get(['id', 'machine_used']) as $trial) {
            $old = array_values(array_filter((array) $trial->machine_used, 'is_string'));
            $new = [];
            foreach ($old as $name) {
                if (isset($valid[$name])) {
                    $new[] = $name;
                } elseif (isset($map[$name])) {
                    $new[] = $map[$name];
                } else {
                    $new[] = $name;
                    $unmapped[$name] = ($unmapped[$name] ?? 0) + 1;
                }
            }
            $new = array_values(array_unique($new));
            if ($new === $old) {
                $untouched++;

                continue;
            }
            $changed++;
            if ($this->option('apply')) {
                Trial::query()->whereKey($trial->id)->update(['machine_used' => json_encode($new, JSON_UNESCAPED_UNICODE)]);
            }
        }

        arsort($unmapped);
        $this->table(['Still not in the Machine Master', 'Trials'], collect($unmapped)->map(fn ($n, $k) => [$k, $n])->values()->all());
        $this->line(sprintf('%d trial(s) %s, %d already clean or without a mapping, %d distinct name(s) need a mapping decision.', $changed, $this->option('apply') ? 'rewritten' : 'would be rewritten', $untouched, count($unmapped)));
        $this->line('Decide the rest in Master Mesin > Pemetaan Opsi Trial, then run this command again.');
        $this->info($this->option('apply') ? 'Applied.' : 'Dry run: nothing written. Use --apply to save.');

        return self::SUCCESS;
    }
}
