<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\MessagingReadiness;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ProductionPreflight extends Command
{
    protected $signature = 'shop:preflight {--strict : Exit non-zero when any error-level check fails}';

    protected $description = 'Production go-live checklist: env, debug, mail, queue, database, demo-account guard, Sentry, messaging.';

    public function handle(MessagingReadiness $readiness): int
    {
        $isProduction = config('app.env') === 'production';
        $errors = 0;

        $check = function (string $status, string $label, string $detail) use (&$errors) {
            $marker = match ($status) {
                'ok' => '✓',
                'error' => '✗',
                default => '!',
            };
            $line = "[{$marker}] {$label} — {$detail}";
            match ($status) {
                'ok' => $this->info($line),
                'error' => $this->error($line),
                default => $this->warn($line),
            };
            if ($status === 'error') {
                $errors++;
            }
        };

        $this->info('AldidsBuy production preflight (env: '.config('app.env').')');
        $this->newLine();

        $check(
            $isProduction ? 'ok' : 'warn',
            'APP_ENV',
            $isProduction ? 'production' : 'not production — set APP_ENV=production on the server.',
        );

        $debug = (bool) config('app.debug');
        $check(
            ! $debug ? 'ok' : ($isProduction ? 'error' : 'warn'),
            'APP_DEBUG',
            $debug ? 'APP_DEBUG=true — must be OFF in production (error pages leak internals).' : 'off.',
        );

        $check(
            config('app.key') ? 'ok' : 'error',
            'APP_KEY',
            config('app.key') ? 'set.' : 'missing — run php artisan key:generate.',
        );

        $url = (string) config('app.url');
        $check(
            str_starts_with($url, 'https://') ? 'ok' : 'warn',
            'APP_URL',
            "{$url} — serve over HTTPS in production (secure cookies, WebUSB printing, passkeys).",
        );

        $mailer = (string) config('mail.default');
        $from = (string) config('mail.from.address');
        $check(
            in_array($mailer, ['log', 'array', ''], true) ? 'error' : 'ok',
            'Mail delivery',
            in_array($mailer, ['log', 'array', ''], true)
                ? "MAIL_MAILER={$mailer} — email verification OTPs, password resets, and invitations would NOT be delivered. Configure real SMTP."
                : "mailer={$mailer}, from={$from}.",
        );
        if ($mailer === 'smtp' && str_contains($from, 'example.com')) {
            $check('warn', 'MAIL_FROM_ADDRESS', "{$from} looks like the placeholder — set a real sending address/domain (SPF/DKIM).");
        }

        $queue = (string) config('queue.default');
        $check(
            $queue === 'sync' ? 'error' : 'ok',
            'Queue connection',
            $queue === 'sync'
                ? 'QUEUE_CONNECTION=sync — queued imports/messages would run inline and block requests. Use database/redis plus a queue:work daemon.'
                : "{$queue} — a queue:work process must be running on the server (see DEPLOYMENT.md).",
        );

        try {
            DB::connection()->getPdo();
            $check('ok', 'Database', 'connection OK ('.config('database.default').').');
        } catch (\Throwable $e) {
            $check('error', 'Database', 'connection failed: '.$e->getMessage());
        }

        $check(
            is_writable(storage_path()) ? 'ok' : 'error',
            'Storage',
            is_writable(storage_path()) ? 'storage/ is writable.' : 'storage/ is NOT writable — fix ownership/permissions (web user + queue user).',
        );

        $demoExists = User::query()->where('email', 'demo@aldidsbuy.test')->exists();
        $check(
            ! $demoExists ? 'ok' : ($isProduction ? 'error' : 'warn'),
            'Demo account',
            $demoExists
                ? 'demo@aldidsbuy.test exists — seeded demo data. Delete it (and its shops) before go-live; never seed DemoSeeder in production.'
                : 'no demo account present.',
        );

        $check(
            config('sentry.dsn') ? 'ok' : 'warn',
            'Error monitoring (Sentry)',
            config('sentry.dsn') ? 'SENTRY_DSN set.' : 'SENTRY_DSN not set — exceptions will only be in logs. Recommended before go-live.',
        );

        $check(
            $readiness->ready() ? 'ok' : 'warn',
            'Messaging provider',
            $readiness->ready()
                ? 'active provider credentials present (manual approvals may still apply).'
                : 'active provider not fully configured — run: php artisan shop:check-messaging',
        );

        $check(
            'ok',
            'Backups',
            'daily shop:backup scheduled at 02:30 to disk "'.config('shop.backup.disk', 'local').'" (path '.config('shop.backup.path', 'backups').', retention '.config('shop.backup.retention_days', 14).' days). Ensure the scheduler runs and copy backups off-server.',
        );

        $this->newLine();
        if ($errors > 0) {
            $this->error("{$errors} error-level check(s) failed — fix before go-live.");
        } else {
            $this->info('No error-level problems. Warnings above should be reviewed before launch.');
        }

        return $this->option('strict') && $errors > 0 ? self::FAILURE : self::SUCCESS;
    }
}
