<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Console;

use App\Modules\Catalog\Domain\ConditionState;
use App\Modules\Catalog\Domain\InventoryBrandResolver;
use App\Modules\Catalog\Domain\InventoryCategorizer;
use App\Modules\Catalog\Domain\OfferStatus;
use App\Modules\Catalog\Domain\ProductStatus;
use App\Modules\Catalog\Infrastructure\Models\Category;
use App\Modules\Catalog\Infrastructure\Models\Offer;
use App\Modules\Catalog\Infrastructure\Models\Product;
use App\Modules\Catalog\Infrastructure\Models\ProductVariant;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Imports a physical inventory (CSV extracted from the inventory PDF) as products, with one
 * variant and one TechLium offer each. Columns: barcode,name,unit,qty,price,value.
 *
 * The PDF only carries the PURCHASE price. It is kept in the variant attributes and the offer
 * price is purchase price + --markup %. Products and offers are created as drafts so nothing goes
 * live at a wrong price. Re-running is safe: rows whose barcode (or generated SKU) exist are skipped.
 */
final class ImportInventoryCommand extends Command
{
    protected $signature = 'catalog:import-inventory
        {file=database/data/inventaire_2026-12-14.csv : CSV file, absolute or relative to the project root}
        {--markup=0 : Margin in percent added on the purchase price to get the selling price}
        {--publish : Create products and offers as published instead of draft}
        {--dry-run : Only show what would be imported}';

    protected $description = 'Import products and stock from the inventory CSV (draft by default, idempotent)';

    public function handle(): int
    {
        $path = $this->resolvePath((string) $this->argument('file'));

        if (! is_file($path)) {
            $this->error("File not found: {$path}");

            return self::FAILURE;
        }

        $rows = $this->readRows($path);
        $markup = (float) $this->option('markup');
        $publish = (bool) $this->option('publish');
        $dry = (bool) $this->option('dry-run');

        $this->info(count($rows).' row(s) read from '.$path);

        if ($dry) {
            $perCategory = [];
            foreach ($rows as $r) {
                $name = InventoryCategorizer::categorize($r['name']);
                $perCategory[$name] = ($perCategory[$name] ?? 0) + 1;
            }
            arsort($perCategory);
            $this->table(['Category', 'Products'], array_map(fn ($n, $c) => [$n, $c], array_keys($perCategory), $perCategory));
            $this->info('Dry run: nothing was written.');

            return self::SUCCESS;
        }

        $created = 0;
        $skipped = 0;
        $rebranded = 0;

        DB::transaction(function () use ($rows, $markup, $publish, &$created, &$skipped, &$rebranded): void {
            /** @var array<string, Category> $categories */
            $categories = [];

            foreach ($rows as $r) {
                $sku = $r['barcode'] !== '' ? $r['barcode'] : 'INV-'.strtoupper(substr(md5($r['name']), 0, 10));

                $existing = ProductVariant::where('sku', $sku)->first();

                if ($existing !== null) {
                    // Already imported (possibly with the old "first word" brand): only fix the brand.
                    $brand = InventoryBrandResolver::resolve($r['name']);
                    $rebranded += Product::whereKey($existing->product_id)->where('brand', '!=', $brand)->update(['brand' => $brand]);
                    $skipped++;

                    continue;
                }

                $categoryName = InventoryCategorizer::categorize($r['name']);
                // Reuses the existing storefront category (same slug), creates it only if missing.
                $category = $categories[$categoryName] ??= Category::firstOrCreate(
                    ['slug' => Str::slug($categoryName)],
                    ['name' => $categoryName, 'position' => 0, 'is_active' => true],
                );

                $product = Product::create([
                    'category_id' => $category->id,
                    'brand' => InventoryBrandResolver::resolve($r['name']),
                    'name' => $r['name'],
                    'slug' => $this->uniqueSlug($r['name']),
                    'condition_state' => ConditionState::Neuf,
                    'status' => $publish ? ProductStatus::Published : ProductStatus::Draft,
                ]);

                $variant = ProductVariant::create([
                    'product_id' => $product->id,
                    'sku' => $sku,
                    'ean' => $r['barcode'] !== '' ? $r['barcode'] : null,
                    'attributes' => ['purchase_price' => $r['price'], 'unit' => $r['unit']],
                ]);

                $offer = Offer::create([
                    'product_variant_id' => $variant->id,
                    'vendor_id' => null,
                    'price_amount' => $this->salePrice($r['price'], $markup),
                    'currency' => 'XOF',
                    'warranty_months' => 0,
                    'stock_quantity' => $r['qty'],
                    'status' => $publish ? OfferStatus::Published : OfferStatus::Draft,
                    'published_at' => $publish ? now() : null,
                ]);

                if (Schema::hasTable('stock_movements') && $r['qty'] > 0) {
                    DB::table('stock_movements')->insert([
                        'offer_id' => $offer->id,
                        'created_by' => null,
                        'quantity_delta' => $r['qty'],
                        'quantity_after' => $r['qty'],
                        'reason' => 'Inventaire physique 2026-12-14',
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }

                $created++;
            }
        });

        $this->info("Done: {$created} product(s) created, {$skipped} skipped (already present), {$rebranded} brand(s) corrected.");

        return self::SUCCESS;
    }

    private function resolvePath(string $file): string
    {
        return preg_match('~^([A-Za-z]:[\\\\/]|/)~', $file) === 1 ? $file : base_path($file);
    }

    private function salePrice(int $purchase, float $markup): int
    {
        return (int) round($purchase * (1 + $markup / 100));
    }

    /**
     * @return list<array{barcode: string, name: string, unit: string, qty: int, price: int}>
     */
    private function readRows(string $path): array
    {
        $handle = fopen($path, 'rb');
        fgetcsv($handle, escape: '');
        $rows = [];

        while (($c = fgetcsv($handle, escape: '')) !== false) {
            if (count($c) < 5 || trim($c[1]) === '') {
                continue;
            }

            $rows[] = [
                'barcode' => trim($c[0]),
                'name' => trim($c[1]),
                'unit' => trim($c[2]),
                'qty' => (int) round((float) $c[3]),
                'price' => (int) round((float) $c[4]),
            ];
        }

        fclose($handle);

        return $rows;
    }

    private function uniqueSlug(string $name): string
    {
        $base = Str::slug($name) ?: 'produit';
        $slug = $base;

        for ($i = 2; Product::where('slug', $slug)->exists(); $i++) {
            $slug = "{$base}-{$i}";
        }

        return $slug;
    }
}
