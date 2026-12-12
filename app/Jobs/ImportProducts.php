<?php

namespace App\Jobs;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\Team;
use App\Models\Unit;
use App\Models\User;
use App\Support\Audit;
use App\Support\Money;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class ImportProducts implements ShouldQueue
{
    use Queueable;

    /** Row-level imports are not safely retryable (duplicate SKU/barcode). */
    public int $tries = 1;

    public function __construct(
        public int $shopId,
        public int $userId,
        public string $path,
        public ?string $token = null,
    ) {}

    public static function cacheKeyFor(int $userId, int $shopId): string
    {
        return "product-import:{$userId}:{$shopId}";
    }

    public function handle(): void
    {
        $disk = Storage::disk('local');
        $handle = @fopen($disk->path($this->path), 'r');
        if ($handle === false) {
            $this->writeStatus('failed', 0, [['row' => 0, 'error' => 'Import file could not be opened.']], 0);

            return;
        }

        $imported = 0;
        $processed = 0;
        $errors = [];
        $this->writeStatus('processing', 0, [], 0);

        try {
            $header = array_map(fn ($h) => strtolower(trim((string) $h)), fgetcsv($handle) ?: []);
            $rowNo = 1;

            while (($row = fgetcsv($handle)) !== false) {
                $rowNo++;
                if (count(array_filter($row)) === 0) {
                    continue;
                }
                $processed++;
                $data = array_combine($header, array_pad($row, count($header), null)) ?: [];
                try {
                    DB::transaction(function () use ($data, &$imported) {
                        $name = trim((string) ($data['name'] ?? ''));
                        if ($name === '') {
                            throw new \DomainException('name is required');
                        }
                        $sku = trim((string) ($data['sku'] ?? '')) ?: Product::generateSku($this->shopId);
                        if (Product::withoutGlobalScope('shop')->where('shop_id', $this->shopId)->where('sku', $sku)->exists()) {
                            throw new \DomainException("duplicate SKU {$sku}");
                        }
                        $barcode = trim((string) ($data['barcode'] ?? '')) ?: null;
                        if ($barcode && Product::withoutGlobalScope('shop')->where('shop_id', $this->shopId)->where('barcode', $barcode)->exists()) {
                            throw new \DomainException("duplicate barcode {$barcode}");
                        }
                        if ($barcode && ! Product::hasValidBarcodeChecksum($barcode)) {
                            throw new \DomainException("barcode {$barcode} has an invalid check digit");
                        }
                        Product::withoutGlobalScope('shop')->create([
                            'shop_id' => $this->shopId, 'name' => $name, 'sku' => $sku, 'barcode' => $barcode,
                            'category_id' => $this->lookupId(Category::class, $data['category'] ?? null),
                            'brand_id' => $this->lookupId(Brand::class, $data['brand'] ?? null),
                            'unit_id' => $this->lookupId(Unit::class, $data['unit'] ?? null),
                            'cost_price' => isset($data['cost_price']) ? Money::parse((string) $data['cost_price']) : 0,
                            'selling_price' => isset($data['selling_price']) ? Money::parse((string) $data['selling_price']) : 0,
                            'tax_rate_bps' => isset($data['tax_rate']) ? (int) round(((float) $data['tax_rate']) * 100) : 750,
                            'reorder_level' => (float) ($data['reorder_level'] ?? 0),
                            'is_active' => true, 'track_stock' => true,
                        ]);
                        $imported++;
                    });
                } catch (\Throwable $e) {
                    $errors[] = ['row' => $rowNo, 'error' => $e->getMessage()];
                }

                // Publish progress for the React poll (throttled to every 10 rows).
                if ($processed % 10 === 0) {
                    $this->writeStatus('processing', $imported, $errors, $processed);
                }
            }
        } catch (\Throwable $e) {
            fclose($handle);
            $disk->delete($this->path);
            $this->writeStatus('failed', $imported, [...$errors, ['row' => 0, 'error' => $e->getMessage()]], $processed);

            throw $e;
        }

        fclose($handle);
        $disk->delete($this->path);

        $this->writeStatus('done', $imported, $errors, $processed);

        Audit::log('product.imported', Team::find($this->shopId), User::find($this->userId), Team::find($this->shopId), [
            'imported' => $imported, 'error_count' => count($errors),
        ]);
    }

    private function writeStatus(string $status, int $imported, array $errors, int $processed): void
    {
        Cache::put(self::cacheKeyFor($this->userId, $this->shopId), [
            'status' => $status,
            'token' => $this->token,
            'imported' => $imported,
            'errors' => $errors,
            'processed' => $processed,
            'updated_at' => now()->toIso8601String(),
        ], now()->addHour());
    }

    private function lookupId(string $model, mixed $name): ?int
    {
        $name = trim((string) ($name ?? ''));
        if ($name === '') {
            return null;
        }

        return $model::withoutGlobalScope('shop')->firstOrCreate([
            'shop_id' => $this->shopId, 'name' => $name,
        ])->id;
    }
}
