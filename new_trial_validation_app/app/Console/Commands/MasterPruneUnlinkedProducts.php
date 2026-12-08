<?php

namespace App\Console\Commands;

use App\Models\Product;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

#[Signature('master:prune-unlinked-products {--apply : Soft delete the unlinked products (default is a dry run)}')]
#[Description('Master Produk take-down: soft delete legacy products that have no real FG code AND no link to any other record (trial, Assessment, Case, Project, IM, QCO, ...). Linked ones are kept and listed.')]
class MasterPruneUnlinkedProducts extends Command
{
    private const PLACEHOLDERS = ['', 'n/a', 'na', '-'];

    public function handle(): int
    {
        $refs = $this->referencingColumns();
        $this->line('Checked tables: '.implode(', ', array_map(fn ($r) => $r[0].'.'.$r[1], $refs)));

        $noCode = Product::query()->whereNull('deleted_at')->orderBy('id')->get()
            ->filter(fn (Product $p) => in_array(mb_strtolower(trim((string) $p->finish_good_code)), self::PLACEHOLDERS, true));

        $free = [];
        $kept = [];
        foreach ($noCode as $p) {
            $links = [];
            foreach ($refs as [$table, $column]) {
                $n = DB::table($table)->where($column, $p->id)->count();
                if ($n > 0) {
                    $links[] = $table.' x'.$n;
                }
            }
            if ($links === []) {
                $free[] = $p;
            } else {
                $kept[] = [$p, $links];
            }
        }

        $this->info(sprintf('%d product(s) without FG code and without any link%s:', count($free), $this->option('apply') ? ' (soft deleted)' : ''));
        foreach ($free as $p) {
            $this->line(sprintf('  #%d %s', $p->id, mb_substr((string) $p->product_name, 0, 80)));
        }
        $this->warn(sprintf('%d product(s) without FG code but linked, kept (PIE must fill the FG code):', count($kept)));
        foreach ($kept as [$p, $links]) {
            $this->line(sprintf('  #%d %s  <- %s', $p->id, mb_substr((string) $p->product_name, 0, 60), implode(', ', $links)));
        }

        if ($this->option('apply')) {
            foreach ($free as $p) {
                $p->forceFill(['deleted_at' => Carbon::now(), 'deleted_by' => null, 'is_active' => 0])->save();
            }
            $this->info('Applied (soft delete only, rows stay in the table).');
        } else {
            $this->info('Dry run: nothing written. Use --apply to soft delete the first list.');
        }

        return self::SUCCESS;
    }

    /** @return list<array{0: string, 1: string}> */
    private function referencingColumns(): array
    {
        $out = [];
        foreach (array_unique(array_column(Schema::getTables(), 'name')) as $name) {
            if ($name === 'products') {
                continue;
            }
            foreach (Schema::getColumnListing($name) as $col) {
                if ($col === 'product_id') {
                    $out[] = [$name, $col];
                }
            }
        }

        return $out;
    }
}
