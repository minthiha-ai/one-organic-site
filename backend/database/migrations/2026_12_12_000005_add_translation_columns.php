<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Step 1 of 3 (add, copy, drop) that turns text columns into JSON translations.
 * Split and guarded because MySQL can't roll back schema changes.
 */
return new class extends Migration
{
    private const COLUMNS = [
        'categories' => ['name', 'description'],
        'products' => ['name', 'script_eyebrow', 'tagline', 'description'],
        'product_variants' => [
            'name', 'description', 'option_label', 'tags', 'highlights', 'usage_items', 'storage_instructions',
            'lather', 'skin_type', 'moisturizing_strength', 'ingredients',
        ],
    ];

    public function up(): void
    {
        foreach (self::COLUMNS as $table => $columns) {
            foreach ($columns as $column) {
                if (! Schema::hasColumn($table, "{$column}_i18n")) {
                    Schema::table($table, fn (Blueprint $blueprint) => $blueprint->json("{$column}_i18n")->nullable());
                }
            }
        }
    }

    public function down(): void {}
};
