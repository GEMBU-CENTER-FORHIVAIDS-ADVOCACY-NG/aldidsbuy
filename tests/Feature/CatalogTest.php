<?php

namespace Tests\Feature;

use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CatalogTest extends TestCase
{
    use RefreshDatabase;

    public function test_product_crud_and_barcode_search(): void
    {
        [$user, $team] = $this->makeShopUser();

        $this->actingAs($user)->post('/catalog/categories', ['name' => 'Groceries'])->assertRedirect();
        $this->actingAs($user)->post('/catalog/brands', ['name' => 'FreshCo'])->assertRedirect();
        $this->actingAs($user)->post('/catalog/units', ['name' => 'carton', 'conversion_factor' => 24])->assertRedirect();

        $this->actingAs($user)->post('/products', [
            'name' => 'Rice 5kg', 'sku' => 'RICE-5', 'barcode' => '1234567890128',
            'cost_price' => 3500_00, 'selling_price' => 4200_00, 'tax_rate_bps' => 750,
            'reorder_level' => 10, 'is_active' => true, 'track_stock' => true,
            'barcodes' => ['9876543210987'],
        ])->assertRedirect('/products');

        $product = Product::query()->where('sku', 'RICE-5')->first();
        $this->assertNotNull($product);
        $this->assertSame(['9876543210987'], $product->barcodes->pluck('barcode')->all());

        $this->actingAs($user)->getJson('/products/search?q=1234567890128')
            ->assertOk()->assertJsonPath('data.0.id', $product->id);
        $this->actingAs($user)->getJson('/products/search?q=9876543210987')
            ->assertOk()->assertJsonPath('data.0.id', $product->id);

        $this->actingAs($user)->put("/products/{$product->id}", [
            'name' => 'Rice 5kg (new)', 'sku' => 'RICE-5', 'barcode' => '1234567890128',
            'cost_price' => 3600_00, 'selling_price' => 4300_00, 'tax_rate_bps' => 750,
            'reorder_level' => 12, 'is_active' => true, 'track_stock' => true,
        ])->assertRedirect('/products');
        $this->assertSame('Rice 5kg (new)', $product->fresh()->name);

        $this->actingAs($user)->delete("/products/{$product->id}")->assertRedirect('/products');
        $this->assertSoftDeleted($product);
    }

    public function test_csv_import_reports_imported_and_duplicate_rows(): void
    {
        [$user, $team] = $this->makeShopUser();
        $csv = "name,sku,barcode,category,brand,unit,cost_price,selling_price,tax_rate,reorder_level\n"
            ."Beans 1kg,BEAN-1,111,Groceries,FreshCo,piece,500.00,650.00,7.5,5\n"
            ."Beans dupe,BEAN-1,111,Groceries,FreshCo,piece,500.00,650.00,7.5,5\n"
            ."Oil 1L,OIL-1,222,Groceries,FreshCo,piece,900.00,1100.00,7.5,5\n";

        $this->actingAs($user)->post('/products/import', [
            'file' => UploadedFile::fake()->createWithContent('products.csv', $csv),
        ])->assertRedirect('/products/import');

        $report = session('import_report');
        $this->assertSame(2, $report['imported']);
        $this->assertCount(1, $report['errors']);
        $bean = Product::query()->where('sku', 'BEAN-1')->first();
        $this->assertSame(500_00, $bean->cost_price);
        $this->assertSame(750, $bean->tax_rate_bps);
        $this->assertSame('Groceries', $bean->category->name);
    }

    public function test_product_index_grand_totals_cover_filtered_set(): void
    {
        [$user, $team] = $this->makeShopUser();
        $this->makeProduct($team, ['cost_price' => 100_00, 'selling_price' => 150_00], 10);
        $this->makeProduct($team, ['cost_price' => 200_00, 'selling_price' => 300_00], 5);
        $this->makeProduct($team, ['cost_price' => 50_00, 'selling_price' => 75_00, 'track_stock' => false], 99);

        $response = $this->actingAs($user)->get('/products')->assertOk();
        $totals = $response->viewData('page')['props']['totals'];
        $this->assertSame(3, $totals['product_count']);
        $this->assertSame(15.0, (float) $totals['total_quantity']);
        // tracked only: 10×₦100 + 5×₦200 = ₦2,000.00 at cost; ₦3,000.00 at selling price
        $this->assertSame(2000_00, $totals['cost_value']);
        $this->assertSame(3000_00, $totals['selling_value']);
    }

    public function test_product_image_upload_is_stored_and_exposed_in_listings(): void
    {
        Storage::fake('public');
        [$user, $team] = $this->makeShopUser();

        $this->actingAs($user)->post('/products', [
            'name' => 'Photographed Widget', 'sku' => 'PHOTO-1',
            'cost_price' => 100_00, 'selling_price' => 150_00, 'tax_rate_bps' => 750,
            'is_active' => true, 'track_stock' => true,
            'image' => UploadedFile::fake()->image('widget.jpg', 2000, 1500),
        ])->assertRedirect('/products');

        $product = Product::query()->where('sku', 'PHOTO-1')->first();
        $this->assertNotNull($product->image_path);
        Storage::disk('public')->assertExists($product->image_path);
        // Stored optimized: WebP, max dimension 800px (from 2000×1500 upload).
        $this->assertStringEndsWith('.webp', $product->image_path);
        $size = getimagesizefromstring(Storage::disk('public')->get($product->image_path));
        $this->assertSame('image/webp', $size['mime']);
        $this->assertSame(800, $size[0]);
        $this->assertSame(600, $size[1]);

        $this->actingAs($user)->getJson('/products/search?q=PHOTO-1')
            ->assertOk()->assertJsonPath('data.0.image_path', $product->image_path);

        $pos = $this->actingAs($user)->get('/pos')->assertOk()->viewData('page');
        $this->assertSame($product->image_path, $pos['props']['products']['data'][0]['image_path']);
    }

    public function test_product_export_and_generated_barcode_are_ean13_shaped(): void
    {
        [$user, $team] = $this->makeShopUser();
        $this->makeProduct($team, ['name' => 'Exportable']);

        $this->actingAs($user)->get('/products/export')->assertOk()->assertHeader('content-type', 'text/csv; charset=UTF-8');
        $generated = $this->actingAs($user)->getJson('/products/generate')->assertOk()->json();
        $this->assertMatchesRegularExpression('/^\d{13}$/', $generated['barcode']);
    }
}
