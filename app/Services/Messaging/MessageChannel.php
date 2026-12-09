<?php

namespace App\Services\Messaging;

interface MessageChannel
{
    /**
     * @return array{provider_id: ?string, error: ?string}
     */
    public function send(string $channel, string $to, string $body): array;
}
