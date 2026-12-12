<?php

namespace App\Http\Controllers\Webhooks;

use App\Http\Controllers\Controller;
use App\Models\MessageLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TermiiWebhookController extends Controller
{
    /** Delivery status callbacks from Termii (configure the URL in the Termii dashboard). */
    public function __invoke(Request $request): JsonResponse
    {
        $data = $request->all();
        $providerId = $data['message_id'] ?? $data['messageId'] ?? $data['id'] ?? null;
        $status = strtolower((string) ($data['status'] ?? $data['delivery_status'] ?? $data['state'] ?? ''));

        if ($providerId) {
            $log = MessageLog::withoutGlobalScope('shop')
                ->where('provider_id', $providerId)->latest()->first();

            if ($log) {
                if (in_array($status, ['delivered', 'read', 'sent', 'success'], true)) {
                    $log->forceFill(['status' => 'sent', 'error' => null, 'sent_at' => $log->sent_at ?? now()])->save();
                } elseif (in_array($status, ['failed', 'undelivered', 'rejected', 'error'], true)) {
                    $log->forceFill([
                        'status' => 'failed',
                        'error' => (string) ($data['message'] ?? $data['reason'] ?? 'Delivery failed (Termii webhook)'),
                    ])->save();
                }
            }
        }

        return response()->json(['received' => true]);
    }
}
