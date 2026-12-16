<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Infrastructure\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

/**
 * One photo of a product. Position 0 is the cover shown on cards.
 *
 * @property int $id
 * @property int $product_id
 * @property string $path
 * @property int $position
 */
class ProductImage extends Model
{
    protected $fillable = ['product_id', 'path', 'position', 'license', 'author', 'source_url'];

    public function url(): string
    {
        return Storage::disk('public')->url($this->path);
    }

    /**
     * Removes photo files from the server, once their rows are gone. A file another row still
     * shows is kept (two products of the same name can share a downloaded photo).
     *
     * @param  list<string>  $paths
     */
    public static function deleteUnusedFiles(array $paths): void
    {
        $unused = array_diff($paths, static::query()->whereIn('path', $paths)->pluck('path')->all());

        if ($unused !== []) {
            Storage::disk('public')->delete(array_values($unused));
        }
    }

    /**
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
