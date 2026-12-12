<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Go-live checklist for SMS/WhatsApp. Everything here is detectable in code
 * except the two manual approvals (Termii sender ID, Meta template), which
 * are reported as explicit action items with where to do them.
 */
class MessagingReadiness
{
    /**
     * @return array<int, array{key: string, label: string, status: string, detail: string}>
     *                                                                                       status: ok | missing | action | info
     */
    public function checks(): array
    {
        $provider = (string) config('shop.messaging.provider', 'log');
        $termiiKey = (string) config('shop.messaging.termii.api_key', '');
        $senderId = (string) config('shop.messaging.termii.sender_id', '');
        $phoneId = (string) config('shop.messaging.whatsapp.phone_number_id', '');
        $token = (string) config('shop.messaging.whatsapp.access_token', '');
        $template = (string) config('shop.messaging.whatsapp.template_name', '');

        return [
            [
                'key' => 'provider',
                'label' => 'Live messaging provider selected',
                'status' => $provider === 'log' ? 'missing' : 'ok',
                'detail' => $provider === 'log'
                    ? 'MESSAGE_PROVIDER=log — messages are only written to the log. Set termii or whatsapp to go live.'
                    : "MESSAGE_PROVIDER={$provider}",
            ],
            [
                'key' => 'termii_api_key',
                'label' => 'Termii API key',
                'status' => $provider === 'termii'
                    ? ($termiiKey !== '' ? 'ok' : 'missing')
                    : ($termiiKey !== '' ? 'ok' : 'info'),
                'detail' => $termiiKey !== ''
                    ? 'TERMII_API_KEY is set.'
                    : 'Set TERMII_API_KEY in .env (Termii dashboard → API).',
            ],
            [
                'key' => 'termii_sender_id',
                'label' => 'Termii sender ID approved',
                'status' => $provider === 'termii' ? 'action' : 'info',
                'detail' => "Sender ID '{$senderId}' must be approved in the Termii dashboard before sends succeed (SENDER_ID_NOT_APPROVED otherwise). There is no API to check this.",
            ],
            [
                'key' => 'whatsapp_credentials',
                'label' => 'WhatsApp Cloud credentials',
                'status' => $provider === 'whatsapp'
                    ? ($phoneId !== '' && $token !== '' ? 'ok' : 'missing')
                    : ($phoneId !== '' && $token !== '' ? 'ok' : 'info'),
                'detail' => $phoneId !== '' && $token !== ''
                    ? 'WHATSAPP_PHONE_NUMBER_ID and WHATSAPP_ACCESS_TOKEN are set.'
                    : 'Set WHATSAPP_PHONE_NUMBER_ID and WHATSAPP_ACCESS_TOKEN in .env (Meta app → WhatsApp → API setup).',
            ],
            [
                'key' => 'whatsapp_template',
                'label' => 'WhatsApp template approved',
                'status' => $template !== '' ? 'ok' : 'action',
                'detail' => $template !== ''
                    ? "Business-initiated sends use template '{$template}' — it must be approved in the Meta dashboard."
                    : 'No WHATSAPP_TEMPLATE_NAME set. Business-initiated messages outside the 24h window need a template approved in Meta Business Settings → WhatsApp → Message templates (single {{1}} body parameter).',
            ],
            [
                'key' => 'webhooks',
                'label' => 'Delivery-status webhooks',
                'status' => 'ok',
                'detail' => 'Register '.route('webhooks.termii').' (Termii) and '.route('webhooks.whatsapp').' with hub.verify_token = WHATSAPP_VERIFY_TOKEN (Meta). Set WHATSAPP_APP_SECRET to verify signatures.',
            ],
            [
                'key' => 'queue',
                'label' => 'Queue worker',
                'status' => $this->pendingCount() > 0 ? 'action' : 'ok',
                'detail' => 'Connection: '.config('queue.default').', pending jobs: '.$this->pendingCount().'. Queued messages/imports need a running worker (queue:work).',
            ],
        ];
    }

    public function ready(): bool
    {
        $provider = (string) config('shop.messaging.provider', 'log');
        if ($provider === 'termii') {
            return (string) config('shop.messaging.termii.api_key', '') !== '';
        }
        if ($provider === 'whatsapp') {
            return (string) config('shop.messaging.whatsapp.phone_number_id', '') !== ''
                && (string) config('shop.messaging.whatsapp.access_token', '') !== '';
        }

        return false;
    }

    private function pendingCount(): int
    {
        if (config('queue.default') !== 'database' || ! Schema::hasTable('jobs')) {
            return 0;
        }

        return DB::table('jobs')->count();
    }
}
