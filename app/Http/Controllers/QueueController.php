<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ShopAccess;
use App\Jobs\ImportProducts;
use App\Models\MessageLog;
use App\Support\Audit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;
use Inertia\Response;

class QueueController extends Controller
{
    use ShopAccess;

    /** Back-office queue monitor (shop.settings: owners & managers). */
    public function index(Request $request): Response
    {
        $this->ensureShopPermission($request, 'shop.settings');

        return Inertia::render('queues/index', [
            'initialStatus' => $this->statusPayload($request),
        ]);
    }

    /** JSON feed polled by the React monitor every few seconds. */
    public function status(Request $request): JsonResponse
    {
        $this->ensureShopPermission($request, 'shop.settings');

        return response()->json($this->statusPayload($request));
    }

    public function retryFailed(Request $request, string $uuid): JsonResponse
    {
        $this->ensureShopPermission($request, 'shop.settings');
        $failed = $this->failedRowForShop($uuid, $this->shop($request)->id);
        abort_if(! $failed, 404);

        $exitCode = Artisan::call('queue:retry', ['id' => $uuid]);
        Audit::log('queue.failed.retried', $this->shop($request), $this->user($request), $this->shop($request), [
            'failed_job' => $uuid, 'exit_code' => $exitCode,
        ]);

        return response()->json([
            'ok' => $exitCode === 0,
            'message' => $exitCode === 0 ? 'Failed job re-queued.' : 'queue:retry did not succeed — see server logs.',
            'status' => $this->statusPayload($request),
        ]);
    }

    public function forgetFailed(Request $request, string $uuid): JsonResponse
    {
        $this->ensureShopPermission($request, 'shop.settings');
        $failed = $this->failedRowForShop($uuid, $this->shop($request)->id);
        abort_if(! $failed, 404);

        DB::table('failed_jobs')->where('uuid', $uuid)->delete();
        Audit::log('queue.failed.forgotten', $this->shop($request), $this->user($request), $this->shop($request), [
            'failed_job' => $uuid,
        ]);

        return response()->json([
            'ok' => true,
            'message' => 'Failed job discarded.',
            'status' => $this->statusPayload($request),
        ]);
    }

    private function statusPayload(Request $request): array
    {
        $shopId = $this->shop($request)->id;

        return [
            'connection' => config('queue.default'),
            'checked_at' => now()->toIso8601String(),
            'counts' => [
                'pending' => $this->pendingJobs($shopId)->count(),
                'failed' => $this->failedJobs($shopId)->count(),
                'messages_queued' => MessageLog::withoutGlobalScope('shop')->where('shop_id', $shopId)->where('status', 'queued')->count(),
                'messages_failed' => MessageLog::withoutGlobalScope('shop')->where('shop_id', $shopId)->where('status', 'failed')->count(),
            ],
            'jobs' => $this->pendingJobs($shopId)->take(50)->values()->all(),
            'failed_jobs' => $this->failedJobs($shopId)->take(50)->values()->all(),
            'messages' => MessageLog::withoutGlobalScope('shop')->with('customer:id,name,phone')
                ->where('shop_id', $shopId)->latest()->limit(15)->get()
                ->map(fn ($l) => [
                    'id' => $l->id, 'channel' => $l->channel, 'to' => $l->to,
                    'customer' => $l->customer?->name, 'status' => $l->status,
                    'attempts' => (int) $l->attempts, 'error' => $l->error,
                    'reference_type' => $l->reference_type, 'reference_id' => $l->reference_id,
                    'created_at' => $l->created_at?->toIso8601String(), 'sent_at' => $l->sent_at?->toIso8601String(),
                ])->values()->all(),
            'import' => Cache::get(ImportProducts::cacheKeyFor($this->user($request)->id, $shopId)),
        ];
    }

    /** Pending rows from the database queue driver, filtered to this shop where identifiable. */
    private function pendingJobs(int $shopId): Collection
    {
        if (config('queue.default') !== 'database' || ! Schema::hasTable('jobs')) {
            return collect();
        }

        return DB::table('jobs')->orderBy('id')->limit(200)->get()
            ->map(fn ($row) => $this->summarize($row, $shopId, failed: false))
            ->filter(fn ($job) => $job !== null)
            ->collect();
    }

    private function failedJobs(int $shopId): Collection
    {
        if (! Schema::hasTable('failed_jobs')) {
            return collect();
        }

        return DB::table('failed_jobs')->latest('failed_at')->limit(200)->get()
            ->map(fn ($row) => $this->summarize($row, $shopId, failed: true))
            ->filter(fn ($job) => $job !== null)
            ->collect();
    }

    private function summarize(object $row, int $shopId, bool $failed): ?array
    {
        $payload = json_decode((string) ($row->payload ?? ''), true) ?: [];
        $type = $this->shortType((string) ($payload['displayName'] ?? $payload['data']['commandName'] ?? 'Unknown job'));
        $jobShopId = $this->extractShopId((string) ($row->payload ?? ''));

        // Serialized app jobs carry shopId; foreign/unparseable rows are hidden.
        if ($jobShopId !== null && $jobShopId !== $shopId) {
            return null;
        }

        $summary = [
            'type' => $type,
            'queue' => $row->queue ?? 'default',
            'shop_id' => $jobShopId,
            'attempts' => isset($row->attempts) ? (int) $row->attempts : null,
        ];

        if ($failed) {
            $summary += [
                'uuid' => $row->uuid,
                'exception' => str((string) ($row->exception ?? ''))->before("\n")->limit(300)->value(),
                'failed_at' => isset($row->failed_at) ? Carbon::parse($row->failed_at)->toIso8601String() : null,
            ];
        } else {
            $summary += [
                'id' => $row->id,
                'available_at' => isset($row->available_at) ? Carbon::parse($row->available_at)->toIso8601String() : null,
                'created_at' => isset($row->created_at) ? Carbon::parse($row->created_at)->toIso8601String() : null,
            ];
        }

        return $summary;
    }

    private function failedRowForShop(string $uuid, int $shopId): ?object
    {
        if (! Schema::hasTable('failed_jobs')) {
            return null;
        }
        $row = DB::table('failed_jobs')->where('uuid', $uuid)->first();
        if (! $row) {
            return null;
        }
        $jobShopId = $this->extractShopId((string) $row->payload);
        if ($jobShopId !== null && $jobShopId !== $shopId) {
            return null;
        }

        return $row;
    }

    private function extractShopId(string $payload): ?int
    {
        // Our queued jobs serialize a public int $shopId property. The
        // payload is JSON, so quotes inside the serialized command are escaped.
        $normalized = str_replace('\\"', '"', $payload);
        if (preg_match('/s:6:"shopId";i:(\d+);/', $normalized, $m)) {
            return (int) $m[1];
        }

        return null;
    }

    private function shortType(string $type): string
    {
        $type = ltrim($type, '\\');

        return str_contains($type, '\\') ? collect(explode('\\', $type))->last() : $type;
    }
}
