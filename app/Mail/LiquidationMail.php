<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class LiquidationMail extends Mailable
{
    use Queueable, SerializesModels;

    public string $ownerName;

    public string $subjectStr;

    public string $pdfPath;

    public string $agencyName;

    public ?string $agencyEmail;

    /**
     * Create a new message instance.
     */
    public function __construct(
        string $ownerName,
        string $subjectStr,
        string $pdfPath,
        string $agencyName = 'InmoApp',
        ?string $agencyEmail = null
    ) {
        $this->ownerName = $ownerName;
        $this->subjectStr = $subjectStr;
        $this->pdfPath = $pdfPath;
        $this->agencyName = $agencyName;
        $this->agencyEmail = $agencyEmail;
    }

    /**
     * Get the message envelope.
     */
    public function envelope(): Envelope
    {
        return new Envelope(
            subject: $this->subjectStr,
            replyTo: $this->agencyEmail ? [new Address($this->agencyEmail, $this->agencyName)] : [],
        );
    }

    /**
     * Get the message content definition.
     */
    public function content(): Content
    {
        return new Content(
            html: 'emails.liquidation',
        );
    }

    /**
     * Get the attachments for the message.
     *
     * @return array<int, Attachment>
     */
    public function attachments(): array
    {
        return [
            Attachment::fromPath($this->pdfPath)
                ->as('Liquidacion.pdf')
                ->withMime('application/pdf'),
        ];
    }
}
