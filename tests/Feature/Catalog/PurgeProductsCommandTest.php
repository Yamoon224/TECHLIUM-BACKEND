<?php

declare(strict_types=1);

use App\Modules\Catalog\Infrastructure\Models\Category;
use App\Modules\Catalog\Infrastructure\Models\Offer;
use App\Modules\Catalog\Infrastructure\Models\Product;
use App\Modules\Catalog\Infrastructure\Models\ProductVariant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

function seedCatalogue(): void
{
    $category = Category::factory()->create();
    $product = Product::factory()->create(['category_id' => $category->id]);
    $variant = ProductVariant::factory()->create(['product_id' => $product->id]);
    Offer::factory()->create(['product_variant_id' => $variant->id]);
}

it('shows what it would delete and deletes nothing on a dry run', function () {
    seedCatalogue();

    $this->artisan('catalog:purge-products', ['--dry-run' => true])->assertSuccessful();

    expect(DB::table('products')->count())->toBe(1)->and(DB::table('offers')->count())->toBe(1);
});

it('does nothing when the confirmation is refused', function () {
    seedCatalogue();

    $this->artisan('catalog:purge-products')
        ->expectsConfirmation('This cannot be undone. Delete these rows?', 'no')
        ->assertFailed();

    expect(DB::table('products')->count())->toBe(1);
});

it('empties products, variants, offers and photo files but keeps the categories', function () {
    Storage::fake('public');
    seedCatalogue();
    $product = Product::query()->firstOrFail();
    Storage::disk('public')->put('products/a.jpg', 'x');
    DB::table('product_images')->insert(['product_id' => $product->id, 'path' => 'products/a.jpg', 'position' => 0, 'created_at' => now(), 'updated_at' => now()]);

    $this->artisan('catalog:purge-products', ['--force' => true])->assertSuccessful();

    expect(DB::table('products')->count())->toBe(0)
        ->and(DB::table('product_variants')->count())->toBe(0)
        ->and(DB::table('offers')->count())->toBe(0)
        ->and(DB::table('product_images')->count())->toBe(0)
        ->and(DB::table('categories')->count())->toBe(1);
    Storage::disk('public')->assertMissing('products/a.jpg');
});

it('says so when the catalogue is already empty', function () {
    $this->artisan('catalog:purge-products', ['--force' => true])->expectsOutputToContain('already empty')->assertSuccessful();
});
