<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Step 3 of 3: drop the old text columns and give the JSON ones their names.
 * Each column is checked on its own, so a half-finished run can be repeated.
 */
return new class extends Migration
{
    private const COLUMNS = [
        'categories' => ['name' => 'string', 'description' => 'text'],
        'products' => ['name' => 'string', 'script_eyebrow' => 'string', 'tagline' => 'string', 'description' => 'text'],
        'product_variants' => [
            'name' => null, 'description' => null, // new on variants
            'option_label' => 'string', 'tags' => 'json', 'highlights' => 'json', 'usage_items' => 'json',
            'storage_instructions' => 'json', 'lather' => 'string', 'skin_type' => 'string',
            'moisturizing_strength' => 'string', 'ingredients' => 'text',
        ],
    ];

    public function up(): void
    {
        foreach (self::COLUMNS as $table => $columns) {
            foreach (array_keys($columns) as $column) {
                if (! Schema::hasColumn($table, "{$column}_i18n")) {
                    continue;
                }
                if (Schema::hasColumn($table, $column)) {
                    Schema::table($table, fn (Blueprint $blueprint) => $blueprint->dropColumn($column));
                }
                Schema::table($table, fn (Blueprint $blueprint) => $blueprint->renameColumn("{$column}_i18n", $column));
            }
        }

        foreach (['products', 'product_variants'] as $table) {
            foreach (['name_th', 'description_th'] as $column) {
                if (Schema::hasColumn($table, $column)) {
                    Schema::table($table, fn (Blueprint $blueprint) => $blueprint->dropColumn($column));
                }
            }
        }
    }

    /** Back to plain English columns, with the Thai text in name_th/description_th. */
    public function down(): void
    {
        foreach (['products', 'product_variants'] as $table) {
            Schema::table($table, function (Blueprint $blueprint) {
                $blueprint->string('name_th')->nullable();
                $blueprint->text('description_th')->nullable();
            });
            $this->extract($table, ['name' => 'name_th', 'description' => 'description_th'], 'th');
        }

        foreach (self::COLUMNS as $table => $columns) {
            foreach ($columns as $column => $type) {
                if ($type !== null) {
                    Schema::table($table, fn (Blueprint $blueprint) => $blueprint->{$type}("{$column}_old")->nullable());
                    $this->extract($table, [$column => "{$column}_old"], 'en');
                }
                Schema::table($table, fn (Blueprint $blueprint) => $blueprint->dropColumn($column));
                if ($type !== null) {
                    Schema::table($table, fn (Blueprint $blueprint) => $blueprint->renameColumn("{$column}_old", $column));
                }
            }
        }
    }

    private function extract(string $table, array $map, string $locale): void
    {
        foreach (DB::table($table)->get() as $row) {
            $values = [];
            foreach ($map as $from => $to) {
                $text = json_decode($row->{$from} ?? 'null', true)[$locale] ?? null;
                $values[$to] = is_array($text) ? json_encode($text, JSON_UNESCAPED_UNICODE) : $text;
            }
            DB::table($table)->where('id', $row->id)->update($values);
        }
    }
};
