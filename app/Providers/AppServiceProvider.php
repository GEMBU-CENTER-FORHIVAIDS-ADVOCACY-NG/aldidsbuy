<?php

namespace App\Providers;

use App\Services\Messaging\LogMessageChannel;
use App\Services\Messaging\MessageChannel;
use App\Services\Messaging\MetaWhatsAppChannel;
use App\Services\Messaging\TermiiSmsChannel;
use App\ShopContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(ShopContext::class);
        // MESSAGE_PROVIDER selects the channel: whatsapp = Meta Cloud API,
        // termii = Termii SMS, anything else = log channel.
        $this->app->bind(MessageChannel::class, function () {
            return match (config('shop.messaging.provider')) {
                'whatsapp' => new MetaWhatsAppChannel(new LogMessageChannel),
                'termii' => new TermiiSmsChannel(new LogMessageChannel),
                default => new LogMessageChannel,
            };
        });
    }

    public function boot(): void
    {
        $this->configureDefaults();
    }

    /** Starter-kit production defaults (from laravel/react-starter-kit). */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        // Production minimum is 6 characters (starter-kit default was 12 plus
        // complexity/uncompromised checks — too strict for shop team accounts).
        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(6)
            : null,
        );
    }
}
