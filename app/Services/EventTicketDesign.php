<?php

namespace App\Services;

use App\Models\Event;
use App\Models\EventTicketBook;
use App\Models\EventTicketOrder;
use App\Models\EventTicketPass;
use App\Models\EventTicketSetting;
use App\Models\EventTicketType;
use Illuminate\Http\UploadedFile;

/**
 * How an event's tickets look: a template shaped like a printed ticket (with a tear-off
 * stub), the event's colours, an optional logo and background picture, and which details
 * each ticket shows. The same design is used on the buyer's ticket page, the emailed PDF,
 * counter prints and paper ticket books (see partials/ticket-card).
 *
 * Stored as JSON in event_ticket_settings.ticket_design; the accent colour and the note
 * printed on each ticket stay in their own columns (ticket_color, ticket_note).
 * Pictures live in public/uploads/event-tickets/{event_id}/ (not in git).
 */
class EventTicketDesign
{
    public const TEMPLATES = [
        'classic' => ['label' => 'Classic stub', 'hint' => 'Coloured ticket with a tear-off stub holding the QR code'],
        'banner' => ['label' => 'Banner', 'hint' => 'Picture banner on top, details and QR code below'],
        'minimal' => ['label' => 'Minimal', 'hint' => 'White ticket with a colour edge, uses little ink'],
    ];

    public const PRINT_FORMATS = [
        'thermal' => 'Receipt printer (80 mm)',
        'ticket' => 'Designed tickets (4 per A4 sheet)',
    ];

    public const SHOW_FIELDS = [
        'show_date' => 'Date and time',
        'show_venue' => 'Venue',
        'show_price' => 'Price',
        'show_name' => 'Attendee name',
        'show_temple' => 'Temple name',
        'show_reference' => 'Booking reference',
    ];

    public const DEFAULT_FINE_PRINT = 'One person per QR code. Not a tax receipt.';

    private const UPLOAD_DIR = 'uploads/event-tickets';

    /** The saved design with every default filled in. */
    public static function for(EventTicketSetting $settings, ?Event $event = null, array $overrides = []): array
    {
        $event ??= $settings->event;
        $saved = is_array($settings->ticket_design) ? $settings->ticket_design : [];
        $d = array_merge(self::defaults(), $saved);
        $d['accent'] = self::color($settings->ticket_color) ?: (self::color($event?->theme_primary_color) ?: '#6B0F1A');
        $d['note'] = (string) ($settings->ticket_note ?? '');

        foreach ($overrides as $key => $value) {
            if (array_key_exists($key, self::defaults()) || in_array($key, ['accent', 'note', 'background_src'], true)) {
                $d[$key] = $value;
            }
        }

        return self::clean($d);
    }

    public static function defaults(): array
    {
        return [
            'template' => 'classic',
            'text_tone' => 'auto',
            'title' => '',
            'subtitle' => '',
            'logo_mode' => 'temple',
            'logo_path' => null,
            'background_path' => null,
            'background_render' => null,
            'background_dim' => 45,
            'show_date' => true,
            'show_venue' => true,
            'show_price' => true,
            'show_name' => true,
            'show_temple' => true,
            'show_reference' => true,
            'fine_print' => self::DEFAULT_FINE_PRINT,
            'counter_print' => 'thermal',
        ];
    }

    private static function clean(array $d): array
    {
        $d['template'] = isset(self::TEMPLATES[$d['template']]) ? $d['template'] : 'classic';
        $d['text_tone'] = in_array($d['text_tone'], ['auto', 'light', 'dark'], true) ? $d['text_tone'] : 'auto';
        $d['logo_mode'] = in_array($d['logo_mode'], ['temple', 'custom', 'none'], true) ? $d['logo_mode'] : 'temple';
        $d['counter_print'] = isset(self::PRINT_FORMATS[$d['counter_print']]) ? $d['counter_print'] : 'thermal';
        $d['background_dim'] = max(0, min(85, (int) $d['background_dim']));
        foreach (array_keys(self::SHOW_FIELDS) as $flag) {
            $d[$flag] = filter_var($d[$flag], FILTER_VALIDATE_BOOLEAN);
        }
        foreach (['title' => 120, 'subtitle' => 160, 'fine_print' => 255, 'note' => 255] as $key => $max) {
            $d[$key] = mb_substr(trim((string) $d[$key]), 0, $max);
        }
        $d['accent'] = self::color($d['accent']) ?: '#6B0F1A';
        $d['accent_dark'] = self::shade($d['accent'], -0.35);
        $d['accent_soft'] = self::mix($d['accent'], '#FFFFFF', 0.88);
        $d['has_background'] = !empty($d['background_src']) || ($d['background_render'] && is_file(public_path($d['background_render'])));
        // Text on the coloured part of the ticket: white on dark colours and on pictures.
        $light = $d['text_tone'] === 'light' || ($d['text_tone'] === 'auto' && ($d['has_background'] || self::luminance($d['accent']) < 0.55));
        $d['on_accent'] = $light ? '#FFFFFF' : '#1A1A1A';
        $d['on_accent_muted'] = $light ? 'rgba(255,255,255,0.78)' : 'rgba(0,0,0,0.62)';

        return $d;
    }

    // ------------------------------------------------------------------ pictures

    /** The logo as a data: URI (works in pages, PDFs and print), or null for none. */
    public static function logoSrc(array $d, array $temple): ?string
    {
        if ($d['logo_mode'] === 'none') {
            return null;
        }
        if ($d['logo_mode'] === 'custom' && $d['logo_path']) {
            return self::dataUri($d['logo_path']);
        }

        return self::dataUri((string) ($temple['logo'] ?? ''));
    }

    public static function backgroundSrc(array $d): ?string
    {
        if (!empty($d['background_src'])) {
            return $d['background_src'];
        }

        return $d['has_background'] ? self::dataUri($d['background_render']) : null;
    }

    /** The background darkened for a preview, in memory (nothing saved). */
    public static function previewBackground(array $d): ?string
    {
        $file = $d['background_path'] ? public_path($d['background_path']) : null;
        if (!$file || !is_file($file) || !function_exists('imagecreatefromstring')) {
            return null;
        }
        $img = @imagecreatefromstring((string) file_get_contents($file));
        if (!$img) {
            return null;
        }
        $img = self::fit($img, 1200);
        self::darken($img, $d['accent'], (int) $d['background_dim']);
        ob_start();
        imagejpeg($img, null, 80);
        imagedestroy($img);

        return 'data:image/jpeg;base64,' . base64_encode((string) ob_get_clean());
    }

    /** A true-colour copy no wider than $maxW (keeps ticket PDFs and emails small). */
    private static function fit($img, int $maxW)
    {
        $w = imagesx($img);
        $h = imagesy($img);
        $scale = min(1, $maxW / max(1, $w));
        $out = imagecreatetruecolor(max(1, (int) round($w * $scale)), max(1, (int) round($h * $scale)));
        imagecopyresampled($out, $img, 0, 0, 0, 0, imagesx($out), imagesy($out), $w, $h);
        imagedestroy($img);

        return $out;
    }

    private static function darken($img, string $accent, int $dim): void
    {
        [$r, $g, $b] = self::rgb(self::shade($accent, -0.45));
        $alpha = (int) round(127 - 127 * max(0, min(85, $dim)) / 100);
        imagealphablending($img, true);
        imagefilledrectangle($img, 0, 0, imagesx($img), imagesy($img), imagecolorallocatealpha($img, $r, $g, $b, $alpha));
    }

    /** A public file (relative path, site path or this site's URL) as a data: URI. */
    public static function dataUri(string $pathOrUrl): ?string
    {
        static $cache = [];
        if ($pathOrUrl === '') {
            return null;
        }
        $path = $pathOrUrl;
        if (preg_match('#^https?://#i', $path)) {
            $base = rtrim(url('/'), '/');
            if (!str_starts_with($path, $base . '/')) {
                return null;
            }
            $path = substr($path, strlen($base));
        }
        $path = ltrim(parse_url($path, PHP_URL_PATH) ?: '', '/');
        if ($path === '' || str_contains($path, '..')) {
            return null;
        }
        $file = public_path($path);
        if (isset($cache[$file])) {
            return $cache[$file];
        }
        if (!is_file($file) || filesize($file) > 5 * 1024 * 1024) {
            return $cache[$file] = null;
        }
        $mime = match (strtolower(pathinfo($file, PATHINFO_EXTENSION))) {
            'png' => 'image/png',
            'gif' => 'image/gif',
            'webp' => 'image/webp',
            'svg' => 'image/svg+xml',
            default => 'image/jpeg',
        };

        return $cache[$file] = 'data:' . $mime . ';base64,' . base64_encode((string) file_get_contents($file));
    }

    /** Saves an uploaded logo (kept as PNG/JPEG, at most 600 px). Returns the public path. */
    public static function saveLogo(Event $event, UploadedFile $file): string
    {
        return self::saveImage($event, $file, 'logo', 600, 600);
    }

    /** Saves an uploaded background (JPEG, at most 1600 px wide). Returns the public path. */
    public static function saveBackground(Event $event, UploadedFile $file): string
    {
        return self::saveImage($event, $file, 'background', 1600, 1000);
    }

    private static function saveImage(Event $event, UploadedFile $file, string $kind, int $maxW, int $maxH): string
    {
        $dir = self::UPLOAD_DIR . '/' . (int) $event->event_id;
        if (!is_dir(public_path($dir))) {
            mkdir(public_path($dir), 0775, true);
        }
        $ext = strtolower($file->getClientOriginalExtension() ?: 'jpg');
        $ext = in_array($ext, ['png', 'jpg', 'jpeg', 'gif', 'webp'], true) ? $ext : 'jpg';
        $name = $kind . '_' . now()->format('YmdHis') . '_' . bin2hex(random_bytes(3));

        $src = function_exists('imagecreatefromstring') ? @imagecreatefromstring((string) file_get_contents($file->getRealPath())) : false;
        if (!$src) {
            $file->move(public_path($dir), $name . '.' . $ext);

            return $dir . '/' . $name . '.' . $ext;
        }
        $w = imagesx($src);
        $h = imagesy($src);
        $scale = min(1, $maxW / max(1, $w), $maxH / max(1, $h));
        $nw = max(1, (int) round($w * $scale));
        $nh = max(1, (int) round($h * $scale));
        $out = imagecreatetruecolor($nw, $nh);
        $keepAlpha = $kind === 'logo';
        if ($keepAlpha) {
            imagealphablending($out, false);
            imagesavealpha($out, true);
            imagefill($out, 0, 0, imagecolorallocatealpha($out, 0, 0, 0, 127));
        }
        imagecopyresampled($out, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);
        $target = $dir . '/' . $name . ($keepAlpha ? '.png' : '.jpg');
        $keepAlpha ? imagepng($out, public_path($target), 6) : imagejpeg($out, public_path($target), 84);
        imagedestroy($src);
        imagedestroy($out);

        return $target;
    }

    /**
     * Bakes the darkening into a copy of the background, so the same picture reads well
     * behind white text everywhere (the PDF renderer has no overlays). Returns its path.
     */
    public static function renderBackground(Event $event, string $source, string $accent, int $dim): ?string
    {
        $file = public_path($source);
        if (!is_file($file)) {
            return null;
        }
        if (!function_exists('imagecreatefromstring')) {
            return $source;
        }
        $img = @imagecreatefromstring((string) file_get_contents($file));
        if (!$img) {
            return $source;
        }
        $img = self::fit($img, 1200);
        self::darken($img, $accent, $dim);
        $dir = self::UPLOAD_DIR . '/' . (int) $event->event_id;
        if (!is_dir(public_path($dir))) {
            mkdir(public_path($dir), 0775, true);
        }
        $target = $dir . '/background_render_' . now()->format('YmdHis') . '_' . bin2hex(random_bytes(3)) . '.jpg';
        imagejpeg($img, public_path($target), 80);
        imagedestroy($img);

        return $target;
    }

    /** Removes an earlier upload of this event (only files inside its own folder). */
    public static function deleteFile(Event $event, ?string $path): void
    {
        $dir = self::UPLOAD_DIR . '/' . (int) $event->event_id . '/';
        if ($path && str_starts_with($path, $dir) && !str_contains($path, '..') && is_file(public_path($path))) {
            @unlink(public_path($path));
        }
    }

    // ------------------------------------------------------------------ ticket data

    /** When the event (or the booking's session) happens, for printing on a ticket. */
    public static function when(Event $event, $session = null): array
    {
        if ($session && $session->starts_at) {
            return ['date' => $session->starts_at->format('D j M Y'), 'time' => $session->starts_at->format('g:i A'), 'session' => $session->name];
        }
        if ($event->date_tbc || !$event->event_date) {
            return ['date' => 'Date to be confirmed', 'time' => null, 'session' => $session?->name];
        }

        return [
            'date' => date('D j M Y', strtotime($event->event_date)),
            'time' => $event->start_time ? date('g:i A', strtotime($event->start_time)) : null,
            'session' => $session?->name,
        ];
    }

    /** One entry per person (QR code) on a paid booking. */
    public static function ticketsForOrder(EventTicketOrder $order): array
    {
        $order->loadMissing(['items', 'passes.attendees', 'passes.type', 'session']);
        $tickets = [];
        foreach ($order->passes->where('status', 'valid') as $pass) {
            $price = $pass->order_item_id ? (float) optional($order->items->firstWhere('id', $pass->order_item_id))->unit_price : null;
            foreach ($pass->attendees as $a) {
                $tickets[] = [
                    'number' => $pass->pass_number,
                    'type' => $pass->type->name ?? 'Ticket',
                    'seat' => $pass->seats > 1 ? ($a->seat_label ?: 'Seat ' . $a->seat_no) . ' · ' . $a->seat_no . ' of ' . $pass->seats : null,
                    'admit' => self::admitText($pass, $a),
                    'name' => $a->attendee_name ?: ($order->customer_name ?: null),
                    'reference' => $order->reference,
                    'price' => $price,
                    'token' => $a->token,
                    'addon' => (int) $pass->seats === 0,
                    'checked_in_at' => $a->checked_in_at,
                    'session' => $order->session,
                ];
            }
        }

        return $tickets;
    }

    /** One entry per ticket in a paper book (the QR admits everyone on it). */
    public static function ticketsForBook(EventTicketBook $book): array
    {
        $book->loadMissing(['passes', 'type', 'session']);

        return $book->passes->map(fn (EventTicketPass $pass) => [
            'number' => $pass->pass_number,
            'type' => $book->type->name ?? 'Ticket',
            'seat' => null,
            'admit' => $pass->seats > 1 ? 'Admits ' . $pass->seats : ((int) $pass->seats === 0 ? 'Add-on' : 'Admit one'),
            'name' => null,
            'reference' => $book->label,
            'price' => (float) ($book->type->price ?? 0),
            'token' => $pass->token,
            'addon' => (int) $pass->seats === 0,
            'checked_in_at' => null,
            'session' => $book->session,
        ])->all();
    }

    /** A made-up ticket for the design preview. */
    public static function sampleTicket(Event $event, EventTicketSetting $settings): array
    {
        $type = EventTicketType::where('event_id', $event->event_id)->where('status', 'Active')->orderBy('sort_order')->orderBy('id')->first();

        return [
            'number' => $settings->prefix() . '-00042',
            'type' => $type->name ?? 'Adult',
            'seat' => null,
            'admit' => $type && $type->seats() > 1 ? 'Admits ' . $type->seats() : 'Admit one',
            'name' => 'Guest name',
            'reference' => $settings->prefix() . '-SAMPLE',
            'price' => $type ? (float) $type->currentPrice() : 25.0,
            'token' => 'sampleticketqrcode000000',
            'addon' => false,
            'checked_in_at' => null,
            'session' => null,
        ];
    }

    private static function admitText(EventTicketPass $pass, $attendee): string
    {
        if ((int) $pass->seats === 0) {
            return 'Add-on';
        }

        return $pass->seats > 1 ? 'Person ' . $attendee->seat_no . ' of ' . $pass->seats : 'Admit one';
    }

    // ------------------------------------------------------------------ colours

    public static function color(?string $value): ?string
    {
        return $value && preg_match('/^#[0-9A-Fa-f]{6}$/', $value) ? strtoupper($value) : null;
    }

    private static function rgb(string $hex): array
    {
        return [hexdec(substr($hex, 1, 2)), hexdec(substr($hex, 3, 2)), hexdec(substr($hex, 5, 2))];
    }

    private static function hex(array $rgb): string
    {
        return '#' . implode('', array_map(fn ($c) => str_pad(dechex(max(0, min(255, (int) round($c)))), 2, '0', STR_PAD_LEFT), $rgb));
    }

    /** Darker (negative) or lighter (positive) by a fraction. */
    public static function shade(string $hex, float $by): string
    {
        return $by < 0 ? self::mix($hex, '#000000', -$by) : self::mix($hex, '#FFFFFF', $by);
    }

    public static function mix(string $a, string $b, float $t): string
    {
        $x = self::rgb($a);
        $y = self::rgb($b);

        return strtoupper(self::hex([$x[0] + ($y[0] - $x[0]) * $t, $x[1] + ($y[1] - $x[1]) * $t, $x[2] + ($y[2] - $x[2]) * $t]));
    }

    public static function luminance(string $hex): float
    {
        [$r, $g, $b] = self::rgb($hex);

        return (0.299 * $r + 0.587 * $g + 0.114 * $b) / 255;
    }
}
