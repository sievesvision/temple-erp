<?php

namespace App\Mail;

use App\Models\EventTicketOrder;
use App\Models\Setting;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** The buyer's tickets: a summary email with a PDF of every ticket (one QR per person). */
class EventTicketsMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public EventTicketOrder $order)
    {
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Your tickets - ' . ($this->order->event->event_name ?? 'Event') . ' (' . $this->order->reference . ')');
    }

    public function content(): Content
    {
        return new Content(view: 'emails.event_tickets', with: self::viewData($this->order));
    }

    public function attachments(): array
    {
        $order = $this->order;

        return [
            Attachment::fromData(fn () => self::pdf($order)->output(), 'Tickets-' . $order->reference . '.pdf')->withMime('application/pdf'),
        ];
    }

    public static function viewData(EventTicketOrder $order): array
    {
        $order->loadMissing(['items', 'passes.attendees', 'passes.type', 'event', 'session']);

        return [
            'order' => $order,
            'event' => $order->event,
            'settings' => \App\Models\EventTicketSetting::forEvent($order->event),
            'temple' => Setting::templeBranding(),
            'viewUrl' => route('event-tickets.view', ['reference' => $order->reference, 'token' => $order->access_token]),
        ];
    }

    public static function pdf(EventTicketOrder $order)
    {
        return Pdf::loadView('event-tickets.pdf', self::viewData($order))->setPaper('a4', 'portrait');
    }
}
