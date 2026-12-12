<?php

namespace App\Console\Commands;

use App\Support\ProductNameSanitizer;
use Illuminate\Console\Command;

class CleanProductMarkupCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'barang:clean-markup';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Bersihkan markup HTML dari data nama produk lama di database';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $summary = ProductNameSanitizer::cleanAllTables();
        $total = array_sum($summary);

        foreach ($summary as $table => $count) {
            $this->line("{$table}: {$count} data dibersihkan.");
        }

        $this->info("Selesai. Total {$total} data produk dibersihkan.");

        return self::SUCCESS;
    }
}
