<?php

namespace App\Console\Commands;

use App\Models\MdFinishedGood;
use App\Models\Product;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('master:backfill-fg-from-products {--apply : Create the missing FG rows (default is a dry run)}')]
#[Description('Master Produk take-down: make sure every legacy product with a real FG code exists in the central FG master. Additive; never edits or deletes products.')]
class MasterBackfillFgFromProducts extends Command
{
    private const PLACEHOLDERS = ['', 'n/a', 'na', '-'];

    public function handle(): int
    {
        $products = Product::query()->whereNull('deleted_at')->orderBy('id')->get();
        $known = MdFinishedGood::withTrashed()->pluck('fg_code')->flip();

        $create = [];
        $noCode = [];
        foreach ($products as $p) {
            $code = trim((string) $p->finish_good_code);
            if (in_array(mb_strtolower($code), self::PLACEHOLDERS, true)) {
                $noCode[] = $p;

                continue;
            }
            if (isset($known[$code]) || isset($create[$code])) {
                continue;
            }
            $create[$code] = $p;
        }

        $this->table(['FG code', 'Name (from product)'], collect($create)->map(fn ($p, $c) => [$c, mb_substr((string) $p->product_name, 0, 70)])->values()->all());

        if ($this->option('apply')) {
            foreach ($create as $code => $p) {
                $fg = new MdFinishedGood;
                $fg->fg_code = $code;
                $fg->name = (string) $p->product_name;
                $fg->is_active = (bool) $p->is_active;
                $fg->is_verified = false;
                $fg->source = 'legacy_product';
                $fg->save();
            }
        }

        $this->line(sprintf('%d FG row(s) %s.', count($create), $this->option('apply') ? 'created' : 'would be created'));
        $this->warn(sprintf('%d product(s) have no real FG code (N/A, empty): complete them in the FG master by hand:', count($noCode)));
        foreach ($noCode as $p) {
            $this->line(sprintf('  #%d %s', $p->id, mb_substr((string) $p->product_name, 0, 80)));
        }
        $this->info($this->option('apply') ? 'Applied.' : 'Dry run: nothing written. Use --apply to save.');

        return self::SUCCESS;
    }
}
