<?php

namespace App\Http\Controllers\Webhooks;

use App\Http\Controllers\Controller;
use App\Models\MessageLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class WhatsAppWebhookController extends Controller
{
    /** Meta webhook verification handshake (WHATSAPP_VERIFY_TOKEN must match the app dashboard). */
    public function verify(Request $request): Response
    {
        $token = config('shop.messaging.whatsapp.verify_token');
        // PHP converts dots in query-string keys to underscores (hub.mode -> hub_mode).
        $mode = $request->query('hub_mode') ?? $request->query('hub.mode');
        $provided = $request->query('hub_verify_token') ?? $request->query('hub.verify_token');
        $challenge = $request->query('hub_challenge') ?? $request->query('hub.challenge');
        if ($mode === 'subscribe'
            && $token
            && hash_equals((string) $token, (string) $provided)) {
            return response((string) $challenge, 200);
        }

        return response('Forbidden', 403);
    }

    /** Incoming status updates (sent / delivered / read / failed) from Meta. */
    public function handle(Request $request): JsonResponse
    {
        $secret = config('shop.messaging.whatsapp.app_secret');
        if ($secret) {
            $expected = 'sha256='.hash_hmac('sha256', $request->getContent(), (string) $secret);
            if (! hash_equals($expected, (string) $request->header('X-Hub-Signature-256'))) {
                return response()->json(['error' => 'Invalid signature'], 403);
            }
        }

        foreach ($request->input('entry', []) as $entry) {
            foreach ($entry['changes'] ?? [] as $change) {
                foreach ($change['value']['statuses'] ?? [] as $status) {
                    $providerId = $status['id'] ?? null;
                    if (! $providerId) {
                        continue;
                    }
                    $log = MessageLog::withoutGlobalScope('shop')
                        ->where('provider_id', $providerId)->latest()->first();
                    if (! $log) {
                        continue;
                    }
                    match ($status['status'] ?? '') {
                        'delivered', 'read' => $log->forceFill(['status' => 'sent', 'error' => null, 'sent_at' => $log->sent_at ?? now()])->save(),
                        'failed' => $log->forceFill([
                            'status' => 'failed',
                            'error' => (string) ($status['errors'][0]['title'] ?? 'Delivery failed (WhatsApp webhook)'),
                        ])->save(),
                        default => null,
                    };
                }
            }
        }

        return response()->json(['received' => true]);
    }
}
