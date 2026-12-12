<?php

use App\Support\ProductNameSanitizer;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        ProductNameSanitizer::cleanAllTables();
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Data cleanup is intentionally irreversible.
    }
};
