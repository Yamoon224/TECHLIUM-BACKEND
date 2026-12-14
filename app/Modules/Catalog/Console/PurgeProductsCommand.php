<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Console;

use Illuminate\Console\Command;
use Illuminate\Console\ConfirmableTrait;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/**
 * Empties the product catalogue: products and everything that hangs off them (variants, offers,
 * photos and their files, reviews, stock movements). Categories, orders, invoices, payouts and the
 * accounting entries are left alone: orders keep their own copy of what was sold.
 *
 * Meant for a clean start on a development or demo database, never for routine use.
 */
final class PurgeProductsCommand extends Command
{
    use ConfirmableTrait;

    protected $signature = 'catalog:purge-products
        {--dry-run : Only show what would be deleted}
        {--force : Do not ask for confirmation (required in production, in addition to the question)}';

    protected $description = 'Delete every product with its variants, offers, photos, reviews and stock movements (categories are kept)';

    public function handle(): int
    {
        $counts = $this->counts();

        $this->table(['Table', 'Rows'], collect($counts)->map(fn (int $rows, string $table) => [$table, $rows])->values()->all());

        if ($this->option('dry-run')) {
            $this->info('Dry run: nothing was deleted.');

            return self::SUCCESS;
        }

        if (array_sum($counts) === 0) {
            $this->info('The catalogue is already empty.');

            return self::SUCCESS;
        }

        if (! $this->confirmToProceed('The whole product catalogue is about to be deleted.', fn () => app()->environment('production'))) {
            return self::FAILURE;
        }

        if (! $this->option('force') && ! $this->confirm('This cannot be undone. Delete these rows?', false)) {
            $this->warn('Cancelled: nothing was deleted.');

            return self::FAILURE;
        }

        $paths = Schema::hasTable('product_images') ? DB::table('product_images')->pluck('path')->filter()->all() : [];

        DB::transaction(function (): void {
            if (Schema::hasTable('stock_movements')) {
                DB::table('stock_movements')->whereIn('offer_id', DB::table('offers')->select('id'))->delete();
            }

            if (Schema::hasTable('reviews')) {
                DB::table('reviews')->whereIn('product_id', DB::table('products')->select('id'))->delete();
            }

            DB::table('offers')->delete();
            DB::table('product_variants')->delete();

            if (Schema::hasTable('product_images')) {
                DB::table('product_images')->delete();
            }

            DB::table('products')->delete();
        });

        // The files go once the rows are gone, so a failed delete never leaves rows pointing at nothing.
        foreach (array_chunk($paths, 200) as $chunk) {
            Storage::disk('public')->delete($chunk);
        }

        $this->info('Catalogue emptied ('.count($paths).' photo file(s) removed). Categories were kept.');

        return self::SUCCESS;
    }

    /**
     * @return array<string, int>
     */
    private function counts(): array
    {
        $tables = ['products', 'product_variants', 'offers', 'product_images', 'reviews', 'stock_movements'];
        $counts = [];

        foreach ($tables as $table) {
            if (Schema::hasTable($table)) {
                $counts[$table] = DB::table($table)->count();
            }
        }

        return $counts;
    }
}
