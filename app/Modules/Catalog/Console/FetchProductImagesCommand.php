<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Console;

use App\Modules\Catalog\Application\Images\FreeImageFinder;
use App\Modules\Catalog\Infrastructure\Models\Product;
use App\Modules\Catalog\Infrastructure\Models\ProductImage;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Attaches up to --count freely licensed HD photos (Wikimedia Commons, Openverse) to each product that
 * lacks them. Author, licence and source are stored with each photo. Products with no reliable match
 * are left alone and listed at the end, so staff can upload their own photos.
 */
final class FetchProductImagesCommand extends Command
{
    protected $signature = 'catalog:fetch-product-images
        {--count=3 : Photos wanted per product}
        {--min-width=1000 : Minimum width in pixels}
        {--limit=0 : Only process this many products (0 = all)}
        {--product= : Only this product id}
        {--dry-run : Search but do not download or save anything}';

    protected $description = 'Find freely licensed HD photos for products and attach them (author and licence are kept)';

    public function handle(FreeImageFinder $finder): int
    {
        if (! Schema::hasColumns('product_images', ['license', 'author', 'source_url'])) {
            $this->error('The product_images table lacks the attribution columns. Run "php artisan migrate" first.');

            return self::FAILURE;
        }

        $count = max(1, (int) $this->option('count'));
        $minWidth = max(300, (int) $this->option('min-width'));
        $dry = (bool) $this->option('dry-run');

        $query = Product::query()->withCount('images')->orderBy('id');

        if ($this->option('product')) {
            $query->whereKey((int) $this->option('product'));
        }

        $products = $query->get()->filter(fn (Product $p) => $p->images_count < $count)->values();

        if ((int) $this->option('limit') > 0) {
            $products = $products->take((int) $this->option('limit'));
        }

        $this->info($products->count().' product(s) to process.');

        $stats = ['full' => 0, 'partial' => 0, 'none' => 0];
        $missing = [];

        $this->output->progressStart($products->count());

        foreach ($products as $product) {
            $need = $count - $product->images_count;
            $saved = 0;

            foreach ($finder->find($product->name, $need, $minWidth) as $candidate) {
                if ($dry) {
                    $saved++;

                    continue;
                }

                $saved += $this->store($product, $candidate, $minWidth) ? 1 : 0;
            }

            $stats[$saved >= $need ? 'full' : ($saved > 0 ? 'partial' : 'none')]++;

            if ($saved === 0) {
                $missing[] = $product->name;
            }

            $this->output->progressAdvance();
            usleep(400_000); // stay polite with the public APIs
        }

        $this->output->progressFinish();
        $this->table(['Result', 'Products'], [
            ['All photos found', $stats['full']],
            ['Some photos found', $stats['partial']],
            ['No reliable free photo', $stats['none']],
        ]);

        if ($missing !== []) {
            $file = storage_path('app/products_without_images.txt');
            file_put_contents($file, implode(PHP_EOL, $missing));
            $this->warn(count($missing)." product(s) without photo, listed in {$file}");
        }

        return self::SUCCESS;
    }

    /**
     * @param  array{url: string, width: int, license: string, author: string, source: string}  $c
     */
    private function store(Product $product, array $c, int $minWidth): bool
    {
        try {
            $res = Http::withUserAgent('TechLiumCatalogImporter/1.0 (product photo import)')->timeout(40)->get($c['url']);
        } catch (Throwable) {
            return false;
        }

        $body = $res->body();
        $info = $res->successful() && strlen($body) <= 12_000_000 ? @getimagesizefromstring($body) : false;
        $ext = match ($info['mime'] ?? '') {
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp',
            default => null,
        };

        if ($info === false || $ext === null || $info[0] < $minWidth) {
            return false;
        }

        $hash = substr(sha1($body), 0, 10);
        $path = 'products/'.Str::slug($product->name).'-'.$hash.'.'.$ext;

        if ($product->images()->where('path', $path)->exists()) {
            return false;
        }

        Storage::disk('public')->put($path, $body);

        try {
            $product->images()->create([
                'path' => $path,
                'position' => $product->images()->exists() ? (int) $product->images()->max('position') + 1 : 0,
                'license' => Str::limit($c['license'], 250, ''),
                'author' => Str::limit($c['author'], 250, ''),
                'source_url' => Str::limit($c['source'], 500, ''),
            ]);
        } catch (Throwable $e) {
            // Never leave a file on disk that no row points to.
            ProductImage::deleteUnusedFiles([$path]);

            throw $e;
        }

        return true;
    }
}
