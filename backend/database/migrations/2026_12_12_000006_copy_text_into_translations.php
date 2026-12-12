<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Step 2 of 3: existing text becomes `en`; the Thai Shopee title and
 * description (`name_th`, `description_th`) become the `th` translations.
 * Reads only the old columns, so it can run again.
 */
return new class extends Migration
{
    /** table => [column => [locale => old column]] */
    private const SOURCES = [
        'categories' => [
            'name' => ['en' => 'name'],
            'description' => ['en' => 'description'],
        ],
        'products' => [
            'name' => ['en' => 'name', 'th' => 'name_th'],
            'script_eyebrow' => ['en' => 'script_eyebrow'],
            'tagline' => ['en' => 'tagline'],
            'description' => ['en' => 'description', 'th' => 'description_th'],
        ],
        'product_variants' => [
            // Variants had no name or description, only the Thai listing text.
            'name' => ['th' => 'name_th'],
            'description' => ['th' => 'description_th'],
            'option_label' => ['en' => 'option_label'],
            'tags' => ['en' => 'tags'],
            'highlights' => ['en' => 'highlights'],
            'usage_items' => ['en' => 'usage_items'],
            'storage_instructions' => ['en' => 'storage_instructions'],
            'lather' => ['en' => 'lather'],
            'skin_type' => ['en' => 'skin_type'],
            'moisturizing_strength' => ['en' => 'moisturizing_strength'],
            'ingredients' => ['en' => 'ingredients'],
        ],
    ];

    private const LISTS = ['tags', 'highlights', 'usage_items', 'storage_instructions'];

    public function up(): void
    {
        DB::transaction(function () {
            foreach (self::SOURCES as $table => $columns) {
                foreach (DB::table($table)->orderBy('id')->get() as $row) {
                    $values = [];

                    foreach ($columns as $column => $sources) {
                        $translations = [];

                        foreach ($sources as $locale => $old) {
                            $text = $row->{$old} ?? null;
                            if ($text !== null && in_array($column, self::LISTS, true)) {
                                $text = json_decode($text, true);
                            }
                            if ($text !== null && $text !== '' && $text !== []) {
                                $translations[$locale] = $text;
                            }
                        }

                        $values["{$column}_i18n"] = $translations === [] ? null : json_encode($translations, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                    }

                    DB::table($table)->where('id', $row->id)->update($values);
                }
            }
        });
    }

    public function down(): void {}
};
