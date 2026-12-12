<?php

namespace Tests\Feature;

use App\Models\Currency;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProductionPreflightTest extends TestCase
{
    use RefreshDatabase;

    public function test_preflight_strict_fails_on_production_errors(): void
    {
        User::factory()->create(['email' => 'demo@aldidsbuy.test']);
        config([
            'app.env' => 'production',
            'app.debug' => true,
            'mail.default' => 'log',
            'queue.default' => 'sync',
        ]);

        $this->artisan('shop:preflight', ['--strict' => true])
            ->assertFailed()
            ->expectsOutputToContain('APP_DEBUG')
            ->expectsOutputToContain('Mail delivery')
            ->expectsOutputToContain('Queue connection')
            ->expectsOutputToContain('Demo account');
    }

    public function test_preflight_strict_passes_when_clean(): void
    {
        config([
            'app.env' => 'production',
            'app.debug' => false,
            'mail.default' => 'smtp',
            'mail.from.address' => 'hello@aldidsbuy.test',
            'queue.default' => 'database',
        ]);

        $this->artisan('shop:preflight', ['--strict' => true])
            ->assertSuccessful()
            ->expectsOutputToContain('no demo account present');
    }

    public function test_database_seeder_in_production_seeds_currencies_without_demo_data(): void
    {
        config(['app.env' => 'production']);

        (new DatabaseSeeder)->run();

        $this->assertNotNull(Currency::query()->where('code', 'NGN')->first());
        $this->assertNull(User::query()->where('email', 'demo@aldidsbuy.test')->first());
    }
}
