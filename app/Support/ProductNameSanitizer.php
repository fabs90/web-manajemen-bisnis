<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class ProductNameSanitizer
{
    /**
     * Tables and columns that store product names.
     *
     * @var array<string, string>
     */
    public const TARGET_TABLES = [
        'barang' => 'nama',
        'surat_pesanan_pembelian_detail' => 'nama_barang',
        'surat_pesanan_penjualan_detail' => 'nama_barang',
        'memo_kredit_detail' => 'nama_barang',
        'retur_pembelian_detail' => 'nama_barang',
    ];

    public static function hasMarkup(?string $value): bool
    {
        if ($value === null || $value === '') {
            return false;
        }

        return preg_match('/<\s*\/?\s*[a-zA-Z][^>]*>/', $value) === 1
            || str_contains($value, '<!--');
    }

    public static function sanitize(string $value, string $fallback = 'Barang'): string
    {
        if (! self::hasMarkup($value)) {
            return $value;
        }

        $withoutExecutableBlocks = preg_replace(
            '/<(script|style)\b[^>]*>.*?<\/\1>/is',
            '',
            $value
        ) ?? $value;

        $stripped = strip_tags($withoutExecutableBlocks);
        $normalized = trim(preg_replace('/\s+/u', ' ', $stripped) ?? $stripped);

        if ($normalized === '') {
            return $fallback;
        }

        return $normalized;
    }

    /**
     * Clean legacy product names containing HTML markup across all target tables.
     *
     * @return array<string, int>
     */
    public static function cleanAllTables(): array
    {
        $summary = [];

        foreach (self::TARGET_TABLES as $table => $column) {
            if (! Schema::hasTable($table) || ! Schema::hasColumn($table, $column)) {
                $summary[$table] = 0;

                continue;
            }

            $updatedCount = 0;

            DB::table($table)
                ->select(['id', $column])
                ->where($column, 'like', '%<%')
                ->orderBy('id')
                ->chunkById(200, function ($rows) use ($table, $column, &$updatedCount): void {
                    foreach ($rows as $row) {
                        $original = (string) ($row->{$column} ?? '');

                        if (! self::hasMarkup($original)) {
                            continue;
                        }

                        $cleaned = self::sanitize($original, 'Barang #'.$row->id);

                        if ($cleaned !== $original) {
                            DB::table($table)
                                ->where('id', $row->id)
                                ->update([$column => $cleaned]);

                            $updatedCount++;
                        }
                    }
                });

            $summary[$table] = $updatedCount;
        }

        return $summary;
    }
}
