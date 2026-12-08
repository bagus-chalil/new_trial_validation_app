<?php

namespace App\Console\Commands;

use App\Actions\Machines\GenerateEquipmentCode;
use App\Models\Equipment;
use App\Models\MachineLine;
use App\Models\MachineOptionMap;
use App\Models\MasterOption;
use App\Services\Machines\TrialMachineChoices;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

#[Signature('machines:standardize-trial-machines {--apply : Write the mappings and any missing master rows (default is a dry run)} {--retire-options : With --apply, also soft-delete the machine_used master options that now resolve to the Machine Master}')]
#[Description('Make every machine name used by a Trial resolve to one Machine Master equipment: reuse an existing mapping, else the line\'s main equipment, else an exact equipment name, else create the equipment under the "LEG-01" legacy line. Run machines:normalize-trial-machines --apply afterwards to rewrite the trials.')]
class MachinesStandardizeTrialMachines extends Command
{
    public const LEGACY_LINE = 'LEG-01';

    /** Names that are not a machine at all. */
    private const NOT_A_MACHINE = ['N/A (Manual)'];

    public function handle(GenerateEquipmentCode $code): int
    {
        $apply = (bool) $this->option('apply');

        $known = [];
        $byName = [];
        foreach (Equipment::query()->where('is_active', 1)->with('line:id,line_code')->get() as $e) {
            if ($e->line) {
                $known[TrialMachineChoices::value($e->name, (string) $e->line->line_code)] = true;
            }
            $byName[mb_strtolower(trim($e->name))][] = $e;
        }

        $usage = MachineOptionMap::usageCounts();
        $rows = [];
        $create = [];

        foreach (MachineOptionMap::optionNames($usage) as $name) {
            if (isset($known[$name]) || in_array($name, self::NOT_A_MACHINE, true)) {
                continue;
            }
            $map = MachineOptionMap::query()->where('option_name', $name)->first();
            if ($map && ($map->status === MachineOptionMap::NOT_APPLICABLE || ($map->equipment_id && $map->status !== MachineOptionMap::SUGGESTED))) {
                continue; // decided or already resolved: machines:normalize-trial-machines rewrites the trials
            }

            $equipment = null;
            $how = null;
            if ($map?->equipment_id && ($equipment = Equipment::query()->with('line')->find($map->equipment_id))) {
                $how = 'existing map';
            } elseif ($map?->line_id && ($line = MachineLine::query()->find($map->line_id))) {
                $equipment = Equipment::query()->where('line_id', $line->id)->where('is_active', 1)->orderBy('id')->first();
                $how = $equipment ? 'main equipment of '.$line->line_code : 'new equipment on '.$line->line_code;
                if (! $equipment) {
                    $create[] = [$name, $line];
                }
            } elseif (count($byName[mb_strtolower(trim($name))] ?? []) === 1) {
                $equipment = $byName[mb_strtolower(trim($name))][0];
                $how = 'exact equipment name';
            } else {
                $how = 'new equipment on '.self::LEGACY_LINE;
                $create[] = [$name, null];
            }

            $rows[] = [$name, $usage[$name] ?? 0, $how, $equipment ? $equipment->name.' ('.($equipment->line?->line_code ?? MachineLine::query()->find($equipment->line_id)?->line_code).')' : '(to be created)'];
        }

        $this->table(['Legacy name', 'Trials', 'Resolution', 'Master equipment'], $rows);

        if (! $apply) {
            $this->line(count($rows).' name(s) need a master target, '.count($create).' equipment row(s) would be created.');
            $this->info('Dry run: nothing written. Use --apply to save.');

            return self::SUCCESS;
        }

        DB::transaction(function () use ($rows, $code) {
            $legacy = null;
            foreach ($rows as [$name]) {
                $map = MachineOptionMap::query()->where('option_name', $name)->first();
                $equipment = $map?->equipment_id ? Equipment::query()->find($map->equipment_id) : null;

                if (! $equipment) {
                    $line = $map?->line_id ? MachineLine::query()->find($map->line_id) : null;
                    $line ??= $legacy ??= MachineLine::query()->firstOrCreate(
                        ['line_code' => self::LEGACY_LINE],
                        ['category' => 'Packing Equipment', 'name' => 'Mesin lama (perlu dipetakan oleh PIE)', 'status' => 'To be verified', 'remarks' => 'Dibuat oleh machines:standardize-trial-machines untuk nama mesin lama yang belum punya baris di Master Mesin.', 'is_active' => true],
                    );
                    $equipment = Equipment::query()->where('line_id', $line->id)->where('is_active', 1)->orderBy('id')->first();
                    // A line's main equipment is reused only when the legacy name pointed at the line itself.
                    if (! $equipment || $line->line_code === self::LEGACY_LINE) {
                        $equipment = Equipment::query()->where('line_id', $line->id)->where('name', $name)->first()
                            ?? Equipment::query()->create([
                                'equipment_code' => $code($line),
                                'line_id' => $line->id,
                                'name' => $name,
                                'condition' => 'To be verified',
                                'is_active' => true,
                            ]);
                    }
                }

                MachineOptionMap::query()->updateOrCreate(
                    ['option_name' => $name],
                    ['equipment_id' => $equipment->id, 'line_id' => $equipment->line_id, 'status' => MachineOptionMap::MANUAL],
                );
            }
        });

        if ($this->option('retire-options')) {
            $mapped = MachineOptionMap::query()->whereNotNull('equipment_id')->whereIn('status', [MachineOptionMap::AUTO, MachineOptionMap::MANUAL])->pluck('option_name');
            $n = MasterOption::query()->where('type', 'machine_used')->whereNull('deleted_at')->whereIn('name', $mapped)->count();
            MasterOption::query()->where('type', 'machine_used')->whereNull('deleted_at')->whereIn('name', $mapped)
                ->update(['deleted_at' => now(), 'is_active' => 0]);
            $this->line($n.' machine_used master option(s) retired.');
        }

        $this->info('Applied. Now run: php artisan machines:normalize-trial-machines --apply');

        return self::SUCCESS;
    }
}
