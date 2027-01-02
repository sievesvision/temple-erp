<?php

namespace App\Mail;

use App\Models\EventTicketOrder;
use App\Models\Setting;
use App\Services\EventTicketCalendar;
use App\Services\EventTicketWallet;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * The buyer's confirmation: order summary, add-to-calendar and wallet links, with the tickets
 * PDF (one QR per person, then the organiser's terms) and the invoice PDF attached.
 */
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

        $files = [
            Attachment::fromData(fn () => self::pdf($order)->output(), 'Tickets-' . $order->reference . '.pdf')->withMime('application/pdf'),
        ];
        if (self::hasInvoice($order)) {
            $files[] = Attachment::fromData(fn () => self::invoicePdf($order)->output(), self::invoiceFilename($order))->withMime('application/pdf');
        }

        return $files;
    }

    public static function viewData(EventTicketOrder $order): array
    {
        $order->loadMissing(['items', 'passes.attendees', 'passes.type', 'event', 'session']);
        $keys = ['reference' => $order->reference, 'token' => $order->access_token];
        $wallet = $order->status === 'Paid' && EventTicketWallet::eligible($order);

        return [
            'order' => $order,
            'event' => $order->event,
            'settings' => \App\Models\EventTicketSetting::forEvent($order->event),
            'temple' => Setting::templeBranding(),
            'viewUrl' => route('event-tickets.view', $keys),
            'pdfUrl' => route('event-tickets.pdf', $keys),
            'invoiceUrl' => self::hasInvoice($order) ? route('event-tickets.invoice', $keys) : null,
            'calendar' => EventTicketCalendar::times($order) ? [
                'google' => EventTicketCalendar::googleUrl($order),
                'outlook' => EventTicketCalendar::outlookUrl($order),
                'apple' => route('event-tickets.calendar', $keys),
            ] : null,
            'appleWalletUrl' => $wallet && EventTicketWallet::appleReady() ? route('event-tickets.wallet.apple', $keys) : null,
            'googleWalletUrl' => $wallet && EventTicketWallet::googleReady() ? route('event-tickets.wallet.google', $keys) : null,
            'invoice' => self::invoiceFigures($order),
        ];
    }

    public static function pdf(EventTicketOrder $order)
    {
        return Pdf::loadView('event-tickets.pdf', self::viewData($order))->setPaper('a4', 'portrait')->setOption('isFontSubsettingEnabled', true);
    }

    // ------------------------------------------------------------------ invoice

    public static function gstRegistered(): bool
    {
        return (bool) Setting::get('gst_registered', false);
    }

    /** Paid bookings with money taken get an invoice; free and complimentary ones do not. */
    public static function hasInvoice(EventTicketOrder $order): bool
    {
        return $order->status === 'Paid' && self::invoiceFigures($order)['total'] > 0;
    }

    public static function invoiceFilename(EventTicketOrder $order): string
    {
        return (self::gstRegistered() ? 'Tax-invoice-' : 'Invoice-') . $order->reference . '.pdf';
    }

    /**
     * Invoice amounts. A donation added to the booking is not a sale, so it is left out of the
     * invoice total (it gets its own donation receipt). With GST, prices are GST-inclusive.
     */
    public static function invoiceFigures(EventTicketOrder $order): array
    {
        $donation = (float) $order->donation_amount;
        $total = round(max(0, (float) $order->total_amount - $donation), 2);
        $gst = self::gstRegistered();

        return [
            'gst_registered' => $gst,
            'title' => $gst ? 'Tax invoice' : 'Invoice',
            'total' => $total,
            'gst' => $gst ? round($total / 11, 2) : 0.0,
            'donation' => $donation,
            'refunded' => (float) $order->refunded_amount,
        ];
    }

    /** The temple logo shrunk to a small PNG, so it does not bloat the invoice PDF. */
    public static function logoThumb(array $temple, int $height = 120): ?string
    {
        $src = \App\Services\EventTicketDesign::dataUri((string) ($temple['logo'] ?? ''));
        if (!$src || !function_exists('imagecreatefromstring')) {
            return $src;
        }
        $img = @imagecreatefromstring(base64_decode(substr($src, strpos($src, ',') + 1)));
        if (!$img || imagesy($img) <= $height) {
            return $src;
        }
        $w = (int) round(imagesx($img) * $height / imagesy($img));
        $out = imagecreatetruecolor($w, $height);
        imagealphablending($out, false);
        imagesavealpha($out, true);
        imagefill($out, 0, 0, imagecolorallocatealpha($out, 255, 255, 255, 127));
        imagecopyresampled($out, $img, 0, 0, 0, 0, $w, $height, imagesx($img), imagesy($img));
        ob_start();
        imagepng($out, null, 9);

        return 'data:image/png;base64,' . base64_encode((string) ob_get_clean());
    }

    public static function invoicePdf(EventTicketOrder $order)
    {
        return Pdf::loadView('event-tickets.invoice-pdf', self::viewData($order))->setPaper('a4', 'portrait')->setOption('isFontSubsettingEnabled', true);
    }
}
