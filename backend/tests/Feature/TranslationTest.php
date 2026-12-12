<?php

namespace Tests\Feature;

use App\Filament\Resources\CategoryResource\Pages\EditCategory;
use App\Filament\Resources\ProductResource\Pages\CreateProduct;
use App\Filament\Resources\ProductResource\Pages\EditProduct;
use App\Filament\Resources\ProductResource\Pages\ListProducts;
use App\Filament\Resources\ProductResource\RelationManagers\VariantsRelationManager;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

/** Catalog text per language: fallback, the data migration and the admin forms. */
class TranslationTest extends TestCase
{
    use RefreshDatabase;

    protected function catalog(): ProductVariant
    {
        $category = Category::create(['name' => 'Food', 'slug' => 'food']);
        $product = Product::create(['category_id' => $category->id, 'name' => 'Coconut Oil', 'slug' => 'oil', 'tagline' => 'Cold pressed']);

        return $this->createVariant([
            'product_id' => $product->id, 'sku' => 'OIL', 'option_label' => '450ml', 'price' => 390,
            'tags' => ['Vegan'], 'usage_items' => [['icon' => 'ti-flame', 'label' => 'Cooking']],
        ]);
    }

    public function test_a_missing_translation_falls_back_to_english_and_missing_english_is_empty(): void
    {
        $product = $this->catalog()->product;
        $product->setTranslation('name', 'th', 'น้ำมันมะพร้าว')->save();

        $this->assertSame('น้ำมันมะพร้าว', $product->getTranslation('name', 'th'));
        $this->assertSame('Cold pressed', $product->getTranslation('tagline', 'zh-Hant'));
        $this->assertNull($product->fresh()->description);
    }

    public function test_clearing_a_list_in_one_language_keeps_the_others(): void
    {
        $variant = $this->catalog();
        $variant->setTranslation('tags', 'th', ['วีแกน'])->save();

        $variant->setTranslation('tags', 'th', [])->save();
        $variant->setTranslation('highlights', 'th', [])->save();

        $variant = $variant->fresh();
        $this->assertSame(['Vegan'], $variant->tags);
        $this->assertSame(['Vegan'], $variant->getTranslation('tags', 'th'), 'An emptied list falls back to English.');
    }

    public function test_the_migration_moves_existing_text_into_english_and_thai(): void
    {
        $swap = require database_path('migrations/2026_12_12_000007_swap_in_translation_columns.php');
        $swap->down();

        $categoryId = DB::table('categories')->insertGetId(['name' => 'Food', 'slug' => 'food']);
        $productId = DB::table('products')->insertGetId([
            'category_id' => $categoryId, 'slug' => 'oil', 'name' => 'Coconut Oil', 'name_th' => 'น้ำมันมะพร้าว',
            'tagline' => 'Cold pressed', 'description_th' => "ไทย\nสองบรรทัด",
        ]);
        $variantId = DB::table('product_variants')->insertGetId([
            'product_id' => $productId, 'sku' => 'OIL', 'option_label' => '450ml', 'price' => 390, 'name_th' => 'ชื่อ',
            'tags' => '["Vegan"]', 'highlights' => '[]', 'usage_items' => '[{"icon":"ti-flame","label":"Cooking"}]', 'ingredients' => 'Coconut',
        ]);

        (require database_path('migrations/2026_12_12_000005_add_translation_columns.php'))->up();
        $copy = require database_path('migrations/2026_12_12_000006_copy_text_into_translations.php');
        $copy->up();
        $copy->up(); // a retried deploy must give the same result
        $swap->up();
        $swap->up();

        $product = Product::find($productId);
        $this->assertSame(['en' => 'Coconut Oil', 'th' => 'น้ำมันมะพร้าว'], $product->getTranslations('name'));
        $this->assertSame(['th' => "ไทย\nสองบรรทัด"], $product->getTranslations('description'));
        $this->assertSame('Cold pressed', $product->tagline);
        $variant = ProductVariant::find($variantId);
        $this->assertSame(['th' => 'ชื่อ'], $variant->getTranslations('name'));
        $this->assertSame('450ml', $variant->option_label);
        $this->assertSame(['Vegan'], $variant->tags);
        $this->assertNull($variant->highlights);
        $this->assertSame([['icon' => 'ti-flame', 'label' => 'Cooking']], $variant->usage_items);
        $this->assertSame('Coconut', $variant->ingredients);
        $this->assertSame('Food', Category::find($categoryId)->name);
    }

    public function test_product_text_edited_in_several_languages_is_all_saved_together(): void
    {
        $product = $this->catalog()->product;
        $this->actingAs(User::factory()->create());

        // Thai has no name yet: its description must still be saved.
        Livewire::test(EditProduct::class, ['record' => $product->getRouteKey()])
            ->set('activeLocale', 'th')
            ->fillForm(['description' => 'คำอธิบาย'])
            ->set('activeLocale', 'zh-Hant')
            ->fillForm(['name' => '椰子油'])
            ->set('activeLocale', 'en')
            ->fillForm(['tagline' => 'Edited'])
            ->call('save')
            ->assertHasNoFormErrors();

        $product->refresh();
        $this->assertSame('คำอธิบาย', $product->getTranslation('description', 'th', false));
        $this->assertSame('椰子油', $product->getTranslation('name', 'zh-Hant', false));
        $this->assertSame('Edited', $product->tagline);
        $this->assertSame('Coconut Oil', $product->name);
    }

    public function test_the_english_name_cannot_be_emptied(): void
    {
        $product = $this->catalog()->product;
        $this->actingAs(User::factory()->create());

        Livewire::test(EditProduct::class, ['record' => $product->getRouteKey()])
            ->fillForm(['name' => ''])
            ->set('activeLocale', 'th')
            ->call('save')
            ->assertHasErrors(['data.name']);

        $this->assertSame('Coconut Oil', $product->fresh()->name);
    }

    public function test_products_and_categories_can_be_created_and_translated_in_the_admin(): void
    {
        $category = $this->catalog()->product->category;
        $this->actingAs(User::factory()->create());

        Livewire::test(CreateProduct::class)
            ->fillForm(['category_id' => $category->id, 'name' => 'Coconut Syrup', 'sort_order' => 2])
            ->call('create')
            ->assertHasNoFormErrors();
        $this->assertSame('coconut-syrup', Product::orderByDesc('id')->first()->slug);

        Livewire::test(EditCategory::class, ['record' => $category->getRouteKey()])
            ->set('activeLocale', 'th')
            ->fillForm(['name' => 'อาหาร'])
            ->call('save')
            ->assertHasNoFormErrors();
        $this->assertSame(['en' => 'Food', 'th' => 'อาหาร'], $category->fresh()->getTranslations('name'));
    }

    public function test_the_variant_form_edits_the_language_picked_above_the_table(): void
    {
        $variant = $this->catalog();
        $this->actingAs(User::factory()->create());

        Livewire::test(VariantsRelationManager::class, ['ownerRecord' => $variant->product, 'pageClass' => EditProduct::class])
            ->set('activeLocale', 'th')
            ->mountTableAction('edit', $variant)
            ->setTableActionData(['option_label' => '450 มล.'])
            ->callMountedTableAction()
            ->assertHasNoTableActionErrors();

        $variant->refresh();
        $this->assertSame('450 มล.', $variant->getTranslation('option_label', 'th', false));
        $this->assertSame('450ml', $variant->option_label);
        $this->assertSame(['Vegan'], $variant->tags, 'Saving an untranslated language must not wipe English lists.');
        $this->assertSame([['icon' => 'ti-flame', 'label' => 'Cooking']], $variant->usage_items);
        $this->assertSame(['Vegan'], $variant->getTranslation('tags', 'th'));
    }

    public function test_search_matches_the_english_name_whatever_the_case(): void
    {
        $variant = $this->catalog();
        $this->actingAs(User::factory()->create());

        $this->getJson('/api/products?search=COCONUT')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/products?search=cold')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/products?search=syrup')->assertOk()->assertJsonCount(0, 'data');
        Livewire::test(ListProducts::class)->searchTable('coconut')->assertCanSeeTableRecords([$variant->product]);
    }
}
