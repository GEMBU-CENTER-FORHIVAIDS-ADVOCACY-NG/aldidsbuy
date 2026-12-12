<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class ShopInvitation extends Mailable
{
    public function __construct(
        public string $shopName,
        public string $role,
        public ?string $inviterName,
        public string $url,
        public string $expiresAtLabel,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: "You've been invited to {$this->shopName} on AldidsBuy",
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.shop-invitation',
        );
    }
}
