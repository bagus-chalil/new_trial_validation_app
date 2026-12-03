<?php

namespace App\Actions\Batches;

use App\Models\FgBatch;
use App\Models\IpcBatch;
use InvalidArgumentException;

/**
 * Imports FG Batch Numbers from an iERP CSV export. The real iERP column names
 * are not known yet (no sample file), so headers are matched through a list of
 * aliases and the import fails loudly when FG code or batch number is missing.
 * Idempotent: (fg_code, fg_batch_no) is the key. The same batch number on a
 * different FG is a different row. Never touches existing IPC batches except to
 * link unlinked new ones with the same FG code + batch number.
 */
class ImportFgBatches
{
    private const ALIASES = [
        'fg_code' => ['fg_code', 'fg code', 'fgcode', 'item_code', 'item code', 'kode_fg', 'kode fg', 'product_code', 'kode produk'],
        'fg_batch_no' => ['fg_batch_no', 'fg batch no', 'fg_batch', 'fg batch', 'fg batch number', 'fg_batch_number', 'batch_number', 'batch number', 'batch_no', 'batch no', 'no_batch', 'no batch', 'lot', 'lot_no'],
        'qty' => ['qty', 'quantity', 'jumlah'],
        'batch_date' => ['batch_date', 'batch date', 'date', 'tanggal', 'production_date', 'tanggal produksi'],
    ];

    /**
     * @return array{created: int, updated: int, skipped: int, linked: int, errors: list<string>}
     */
    public function handle(string $path, ?int $userId = null, bool $dryRun = false): array
    {
        if (! is_readable($path)) {
            throw new InvalidArgumentException("File tidak dapat dibaca: {$path}");
        }

        $handle = fopen($path, 'rb');
        $firstLine = (string) fgets($handle);
        rewind($handle);
        // Excel "CSV (Comma delimited)" in some locales uses ';'.
        $delimiter = substr_count($firstLine, ';') > substr_count($firstLine, ',') ? ';' : ',';

        $header = fgetcsv($handle, 0, $delimiter);
        if (! $header) {
            throw new InvalidArgumentException('File kosong.');
        }
        $header[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) $header[0]);
        $columns = $this->mapColumns($header);
        foreach (['fg_code', 'fg_batch_no'] as $required) {
            if (! isset($columns[$required])) {
                throw new InvalidArgumentException("Kolom '{$required}' tidak ditemukan. Header file: ".implode(', ', $header));
            }
        }

        $result = ['created' => 0, 'updated' => 0, 'skipped' => 0, 'linked' => 0, 'errors' => []];
        $line = 1;
        while (($row = fgetcsv($handle, 0, $delimiter)) !== false) {
            $line++;
            if ($row === [null] || count(array_filter($row, fn ($v) => trim((string) $v) !== '')) === 0) {
                continue;
            }

            $fgCode = mb_strtoupper(trim((string) ($row[$columns['fg_code']] ?? '')));
            $batchNo = mb_strtoupper(trim((string) ($row[$columns['fg_batch_no']] ?? '')));
            if ($fgCode === '' || $batchNo === '') {
                $result['skipped']++;
                $result['errors'][] = "Baris {$line}: FG code atau FG batch kosong.";

                continue;
            }

            $qty = isset($columns['qty']) ? $this->number($row[$columns['qty']] ?? null) : null;
            $date = isset($columns['batch_date']) ? $this->date($row[$columns['batch_date']] ?? null) : null;

            $existing = FgBatch::query()->where('fg_code', $fgCode)->where('fg_batch_no', $batchNo)->first();
            if ($dryRun) {
                $existing ? $result['updated']++ : $result['created']++;

                continue;
            }

            $values = ['qty' => $qty, 'batch_date' => $date, 'source_file' => basename($path), 'imported_by' => $userId];
            if ($existing) {
                $existing->fill($values)->save();
                $result['updated']++;
                $fg = $existing;
            } else {
                $fg = FgBatch::create(['fg_code' => $fgCode, 'fg_batch_no' => $batchNo] + $values);
                $result['created']++;
            }

            // New IPC batches created before this import: link them by FG code + batch number.
            $result['linked'] += IpcBatch::query()
                ->whereNull('fg_batch_id')
                ->where('no_batch', $batchNo)
                ->whereNotNull('run_id')
                ->whereHas('masterProduct', fn ($q) => $q->where('fg_code', $fgCode))
                ->update(['fg_batch_id' => $fg->id]);
        }
        fclose($handle);

        return $result;
    }

    /** @param list<string|null> $header @return array<string, int> */
    private function mapColumns(array $header): array
    {
        $normalized = array_map(fn ($h) => mb_strtolower(trim((string) $h)), $header);
        $map = [];
        foreach (self::ALIASES as $field => $aliases) {
            foreach ($aliases as $alias) {
                $index = array_search($alias, $normalized, true);
                if ($index !== false) {
                    $map[$field] = $index;
                    break;
                }
            }
        }

        return $map;
    }

    private function number(mixed $value): ?string
    {
        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }
        $value = str_replace(' ', '', $value);
        // 1.234,56 (id) vs 1,234.56 (en): the last separator is the decimal one.
        if (str_contains($value, ',') && str_contains($value, '.')) {
            $value = strrpos($value, ',') > strrpos($value, '.') ? str_replace(['.', ','], ['', '.'], $value) : str_replace(',', '', $value);
        } elseif (str_contains($value, ',')) {
            $value = str_replace(',', '.', $value);
        }

        return is_numeric($value) ? $value : null;
    }

    private function date(mixed $value): ?string
    {
        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }
        foreach (['Y-m-d', 'd/m/Y', 'd-m-Y', 'd.m.Y', 'Y/m/d'] as $format) {
            $parsed = \DateTimeImmutable::createFromFormat('!'.$format, $value);
            if ($parsed && $parsed->format($format) === $value) {
                return $parsed->format('Y-m-d');
            }
        }

        return null;
    }
}
