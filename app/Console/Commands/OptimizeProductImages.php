<?php

namespace App\Console\Commands;

use App\Models\Product;
use App\Services\ProductImageOptimizer;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

class OptimizeProductImages extends Command
{
    protected $signature = 'products:optimize-images {--shop= : Limit to one shop id}';

    protected $description = 'Resize + WebP-encode existing product images (max 800px) in place.';

    public function handle(ProductImageOptimizer $optimizer): int
    {
        $products = Product::withoutGlobalScope('shop')->withTrashed()
            ->whereNotNull('image_path')
            ->when($this->option('shop'), fn ($q) => $q->where('shop_id', $this->option('shop')))
            ->get();

        $optimized = 0;
        $skipped = 0;
        $failed = 0;

        foreach ($products as $product) {
            $oldPath = $product->image_path;
            $newPath = $optimizer->optimizeExisting($oldPath);

            if ($newPath === null) {
                $failed++;
                $this->warn("Failed: {$oldPath}");

                continue;
            }

            if ($newPath !== $oldPath) {
                $product->forceFill(['image_path' => $newPath])->save();
                $optimized++;
                $newSize = Storage::disk('public')->size($newPath);
                $this->info("Optimized {$oldPath} -> {$newPath} ({$newSize} bytes)");
            } else {
                $skipped++;
            }
        }

        $this->info("Done: {$optimized} optimized, {$skipped} already optimal, {$failed} failed.");

        return $failed > 0 ? self::FAILURE : self::SUCCESS;
    }
}
