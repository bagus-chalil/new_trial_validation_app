<?php

namespace App\Console\Commands;

use App\Models\MdBrand;
use App\Models\MdCustomer;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\IOFactory;

/**
 * Loads the customer master (company) and its brands from the "Client" sheet of the
 * Beauty Sync tracker workbook. Idempotent: a customer is matched by name, a brand by
 * (customer, name); nothing is ever deleted. Brands are split on commas only, so a
 * single brand such as "Grace & Glow" stays whole.
 */
class MasterImportCustomers extends Command
{
    protected $signature = 'master:import-customers
        {file=docs/Beautysycn_issue_tracke.xlsx : Workbook with a "Client" sheet}
        {--sheet=Client}
        {--dry-run : Count what would change; write nothing}';

    protected $description = 'Import customers (companies) and their brands from the Client sheet';

    public function handle(): int
    {
        $path = (string) $this->argument('file');
        if (! is_file($path)) {
            $path = base_path($this->argument('file'));
        }
        if (! is_file($path)) {
            $path = base_path('../'.$this->argument('file'));
        }
        if (! is_file($path)) {
            $this->error('File not found: '.$this->argument('file'));

            return self::FAILURE;
        }

        $sheet = IOFactory::load($path)->getSheetByName((string) $this->option('sheet'));
        if ($sheet === null) {
            $this->error('Sheet not found: '.$this->option('sheet'));

            return self::FAILURE;
        }

        $dry = (bool) $this->option('dry-run');
        $stats = ['customers_new' => 0, 'customers_updated' => 0, 'brands_new' => 0, 'skipped' => 0];

        $apply = function () use ($sheet, $dry, &$stats): void {
            foreach (array_slice($sheet->toArray(null, true, false, false), 1) as $row) {
                $code = strtoupper(trim((string) ($row[1] ?? '')));
                $name = trim((string) ($row[5] ?? ''));
                if ($name === '') {
                    $name = trim((string) preg_replace('/^\s*'.preg_quote($code, '/').'\s*\(?|\)\s*$/i', '', (string) ($row[0] ?? '')));
                }
                if ($code === '' || $name === '') {
                    $stats['skipped']++;

                    continue;
                }

                $iErp = trim((string) ($row[2] ?? ''));
                $category = trim((string) ($row[3] ?? ''));
                $customer = MdCustomer::query()->where('name', $name)->first();

                if ($customer === null) {
                    $stats['customers_new']++;
                    if (! $dry) {
                        $customer = MdCustomer::create([
                            'code' => $code, 'name' => mb_substr($name, 0, 200), 'customer_code' => $iErp !== '' ? $iErp : null,
                            'category' => $category !== '' ? $category : null, 'is_active' => true, 'source' => 'import',
                        ]);
                    }
                } else {
                    $stats['customers_updated']++;
                    if (! $dry) {
                        $customer->fill(array_filter([
                            'customer_code' => $iErp !== '' ? $iErp : null,
                            'category' => $category !== '' ? $category : null,
                        ], fn ($v) => $v !== null))->save();
                    }
                }

                foreach (array_filter(array_map('trim', explode(',', (string) ($row[4] ?? '')))) as $brand) {
                    $brand = mb_substr($brand, 0, 150);
                    if ($customer === null || ! MdBrand::query()->where('customer_id', $customer->id)->where('name', $brand)->exists()) {
                        $stats['brands_new']++;
                        if (! $dry && $customer !== null) {
                            MdBrand::create(['customer_id' => $customer->id, 'name' => $brand, 'is_active' => true]);
                        }
                    }
                }
            }
        };

        $dry ? $apply() : DB::transaction($apply);

        $this->table(array_keys($stats), [array_values($stats)]);
        $this->info($dry ? 'Dry run: nothing written.' : 'Customers and brands imported.');

        return self::SUCCESS;
    }
}
