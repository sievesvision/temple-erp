<?php

namespace App\Services;

use App\Models\EventTicketOrder;
use App\Models\Setting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use ZipArchive;

/**
 * "Add to Apple Wallet" and "Add to Google Wallet" for a paid ticket booking: one wallet pass
 * per QR code, carrying the same token the door scanner reads. Each wallet is only offered
 * once its keys are set in config/services.php (from the server .env).
 */
class EventTicketWallet
{
    // ------------------------------------------------------------------ availability

    public static function appleReady(): bool
    {
        $c = config('services.apple_wallet');

        return !empty($c['pass_type_id']) && !empty($c['team_id'])
            && !empty($c['certificate']) && is_file(self::path($c['certificate']))
            && !empty($c['wwdr']) && is_file(self::path($c['wwdr']))
            && class_exists(ZipArchive::class) && function_exists('openssl_pkcs7_sign');
    }

    public static function googleReady(): bool
    {
        $c = config('services.google_wallet');

        return !empty($c['issuer_id']) && !empty($c['service_account']) && is_file(self::path($c['service_account']));
    }

    /** Paid bookings with at least one live ticket get wallet passes. */
    public static function eligible(EventTicketOrder $order): bool
    {
        return $order->status === 'Paid' && count(EventTicketDesign::ticketsForOrder($order)) > 0;
    }

    private static function path(string $p): string
    {
        return str_starts_with($p, '/') || preg_match('#^[A-Za-z]:[\\\\/]#', $p) ? $p : base_path($p);
    }

    // ------------------------------------------------------------------ shared ticket facts

    private static function context(EventTicketOrder $order): array
    {
        $order->loadMissing(['event', 'session']);
        $event = $order->event;
        $settings = \App\Models\EventTicketSetting::forEvent($event);
        $design = EventTicketDesign::for($settings, $event);
        $temple = Setting::templeBranding();
        $when = EventTicketDesign::when($event, $order->session);
        $times = EventTicketCalendar::times($order);

        return compact('event', 'settings', 'design', 'temple', 'when', 'times');
    }

    // ------------------------------------------------------------------ Apple Wallet

    /**
     * The booking's passes: a single .pkpass for one ticket, or a .pkpasses bundle (iOS 15+)
     * holding one pass per QR code. Returns [bytes, mime, filename].
     */
    public static function applePasses(EventTicketOrder $order): array
    {
        if (!self::appleReady()) {
            throw new RuntimeException('Apple Wallet is not set up.');
        }
        $ctx = self::context($order);
        $images = self::appleImages($ctx);
        $passes = [];
        foreach (EventTicketDesign::ticketsForOrder($order) as $t) {
            $passes[] = [$t, self::buildPkpass($order, $t, $ctx, $images)];
        }
        if (count($passes) === 1) {
            return [$passes[0][1], 'application/vnd.apple.pkpass', 'Ticket-' . $passes[0][0]['number'] . '.pkpass'];
        }

        $zipFile = tempnam(sys_get_temp_dir(), 'pkb');
        $zip = new ZipArchive();
        $zip->open($zipFile, ZipArchive::OVERWRITE);
        foreach ($passes as $i => [$t, $bytes]) {
            $zip->addFromString(sprintf('%02d-%s.pkpass', $i + 1, $t['number']), $bytes);
        }
        $zip->close();
        $bytes = file_get_contents($zipFile);
        @unlink($zipFile);

        return [$bytes, 'application/vnd.apple.pkpasses', 'Tickets-' . $order->reference . '.pkpasses'];
    }

    private static function rgb(string $hex): string
    {
        $hex = ltrim($hex, '#');

        return sprintf('rgb(%d, %d, %d)', hexdec(substr($hex, 0, 2)), hexdec(substr($hex, 2, 2)), hexdec(substr($hex, 4, 2)));
    }

    private static function buildPkpass(EventTicketOrder $order, array $t, array $ctx, array $images): string
    {
        $c = config('services.apple_wallet');
        ['event' => $event, 'design' => $d, 'temple' => $temple, 'when' => $when, 'times' => $times, 'settings' => $settings] = $ctx;

        $back = [
            ['key' => 'booking', 'label' => 'Booking', 'value' => $order->reference],
            ['key' => 'number', 'label' => 'Ticket number', 'value' => $t['number']],
        ];
        if ($event->location) {
            $back[] = ['key' => 'venue', 'label' => 'Venue', 'value' => $event->location];
        }
        $back[] = ['key' => 'view', 'label' => 'Your tickets', 'value' => route('event-tickets.view', ['reference' => $order->reference, 'token' => $order->access_token])];
        if ($settings->refund_policy) {
            $back[] = ['key' => 'refunds', 'label' => 'Refunds', 'value' => trim($settings->refund_policy)];
        }
        if ($settings->terms) {
            $back[] = ['key' => 'terms', 'label' => 'Terms and conditions', 'value' => trim($settings->terms)];
        }
        $back[] = ['key' => 'organiser', 'label' => 'Organiser', 'value' => trim(($temple['legal_name'] ?? $temple['name'] ?? '') . "\n" . ($temple['email'] ?? '') . "\n" . ($temple['phone'] ?? ''))];

        $pass = [
            'formatVersion' => 1,
            'passTypeIdentifier' => $c['pass_type_id'],
            'teamIdentifier' => $c['team_id'],
            'serialNumber' => $t['token'],
            'organizationName' => (string) ($temple['name'] ?? 'Temple'),
            'description' => 'Ticket · ' . $event->event_name,
            'logoText' => (string) ($temple['brand_title'] ?? ''),
            'backgroundColor' => self::rgb($d['accent']),
            'foregroundColor' => self::rgb($d['on_accent']),
            'labelColor' => self::rgb($d['on_accent'] === '#FFFFFF' ? '#E8E2D8' : '#4A4A4A'),
            'barcodes' => [['format' => 'PKBarcodeFormatQR', 'message' => $t['token'], 'messageEncoding' => 'iso-8859-1', 'altText' => $t['number']]],
            'barcode' => ['format' => 'PKBarcodeFormatQR', 'message' => $t['token'], 'messageEncoding' => 'iso-8859-1', 'altText' => $t['number']],
            'eventTicket' => [
                'primaryFields' => [['key' => 'event', 'label' => strtoupper($t['admit']), 'value' => $event->event_name]],
                'secondaryFields' => array_values(array_filter([
                    ['key' => 'date', 'label' => 'Date', 'value' => $when['date']],
                    $when['time'] ? ['key' => 'time', 'label' => 'Time', 'value' => $when['time']] : null,
                ])),
                'auxiliaryFields' => array_values(array_filter([
                    ['key' => 'type', 'label' => 'Ticket', 'value' => $t['type'] . ($t['seat'] ? ' · ' . $t['seat'] : '')],
                    $t['name'] ? ['key' => 'name', 'label' => 'Name', 'value' => $t['name']] : null,
                ])),
                'backFields' => $back,
            ],
        ];
        if ($times && !$times['all_day']) {
            $pass['relevantDate'] = $times['start']->toIso8601String();
            $pass['expirationDate'] = $times['end']->copy()->addDay()->toIso8601String();
        }

        $files = ['pass.json' => json_encode($pass, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)] + $images;
        $manifest = [];
        foreach ($files as $name => $bytes) {
            $manifest[$name] = sha1($bytes);
        }
        $files['manifest.json'] = json_encode($manifest, JSON_UNESCAPED_SLASHES);
        $files['signature'] = self::sign($files['manifest.json']);

        $zipFile = tempnam(sys_get_temp_dir(), 'pkp');
        $zip = new ZipArchive();
        $zip->open($zipFile, ZipArchive::OVERWRITE);
        foreach ($files as $name => $bytes) {
            $zip->addFromString($name, $bytes);
        }
        $zip->close();
        $bytes = file_get_contents($zipFile);
        @unlink($zipFile);

        return $bytes;
    }

    /** Detached PKCS#7 signature of manifest.json with the pass certificate (DER). */
    private static function sign(string $manifest): string
    {
        $c = config('services.apple_wallet');
        $certs = [];
        if (!openssl_pkcs12_read((string) file_get_contents(self::path($c['certificate'])), $certs, (string) $c['certificate_password'])) {
            throw new RuntimeException('Apple Wallet certificate could not be read (check the file and password).');
        }
        $in = tempnam(sys_get_temp_dir(), 'pkm');
        $out = tempnam(sys_get_temp_dir(), 'pks');
        file_put_contents($in, $manifest);
        try {
            $ok = openssl_pkcs7_sign($in, $out, $certs['cert'], $certs['pkey'], [], PKCS7_BINARY | PKCS7_DETACHED, self::path($c['wwdr']));
            if (!$ok) {
                throw new RuntimeException('Apple Wallet pass could not be signed.');
            }
            $smime = (string) file_get_contents($out);
        } finally {
            @unlink($in);
            @unlink($out);
        }
        $part = explode('filename="smime.p7s"', $smime)[1] ?? '';
        $part = explode('------', $part)[0];

        return base64_decode(trim($part));
    }

    /** icon and logo PNGs (1x/2x/3x) from the ticket logo, or a plain colour tile. */
    private static function appleImages(array $ctx): array
    {
        $src = EventTicketDesign::logoSrc(array_merge($ctx['design'], ['logo_mode' => $ctx['design']['logo_mode'] === 'none' ? 'temple' : $ctx['design']['logo_mode']]), $ctx['temple']);
        $img = null;
        if ($src && function_exists('imagecreatefromstring')) {
            $raw = base64_decode(substr($src, strpos($src, ',') + 1));
            $img = @imagecreatefromstring($raw) ?: null;
        }
        $out = [];
        foreach ([1 => '', 2 => '@2x', 3 => '@3x'] as $scale => $suffix) {
            $out['icon' . $suffix . '.png'] = self::png($img, 29 * $scale, 29 * $scale, '#FFFFFF');
            if ($img) {
                $h = 50 * $scale;
                $w = (int) min(160 * $scale, round(imagesx($img) * $h / max(1, imagesy($img))));
                $out['logo' . $suffix . '.png'] = self::png($img, $w, $h, null);
            }
        }

        return $out;
    }

    private static function png($img, int $w, int $h, ?string $bg): string
    {
        $canvas = imagecreatetruecolor($w, $h);
        imagesavealpha($canvas, true);
        if ($bg) {
            [$r, $g, $b] = sscanf($bg, '#%02x%02x%02x');
            imagefill($canvas, 0, 0, imagecolorallocate($canvas, $r, $g, $b));
        } else {
            imagealphablending($canvas, false);
            imagefill($canvas, 0, 0, imagecolorallocatealpha($canvas, 0, 0, 0, 127));
            imagealphablending($canvas, true);
        }
        if ($img) {
            $sw = imagesx($img);
            $sh = imagesy($img);
            $scale = min($w / $sw, $h / $sh);
            $dw = (int) round($sw * $scale);
            $dh = (int) round($sh * $scale);
            imagecopyresampled($canvas, $img, (int) (($w - $dw) / 2), (int) (($h - $dh) / 2), 0, 0, $dw, $dh, $sw, $sh);
        }
        ob_start();
        imagepng($canvas);
        imagedestroy($canvas);

        return (string) ob_get_clean();
    }

    // ------------------------------------------------------------------ Google Wallet

    /** Creates (or refreshes) the booking's passes with Google and returns the save link. */
    public static function googleSaveUrl(EventTicketOrder $order): string
    {
        if (!self::googleReady()) {
            throw new RuntimeException('Google Wallet is not set up.');
        }
        $sa = json_decode((string) file_get_contents(self::path(config('services.google_wallet.service_account'))), true) ?: [];
        if (empty($sa['client_email']) || empty($sa['private_key'])) {
            throw new RuntimeException('Google Wallet service account file is not valid.');
        }
        $issuer = (string) config('services.google_wallet.issuer_id');
        $ctx = self::context($order);
        $token = self::googleAccessToken($sa);
        $api = 'https://walletobjects.googleapis.com/walletobjects/v1';
        $prefix = preg_replace('/[^a-z0-9]/', '', strtolower((string) parse_url((string) config('app.url'), PHP_URL_HOST))) ?: 'tickets';
        $classId = $issuer . '.' . $prefix . '-event-' . $order->event_id . ($order->session_id ? '-s' . $order->session_id : '');

        $class = self::googleClass($classId, $ctx, $order);
        $res = Http::withToken($token)->get($api . '/eventTicketClass/' . $classId);
        if ($res->status() === 404) {
            $res = Http::withToken($token)->post($api . '/eventTicketClass', $class);
        } elseif ($res->successful()) {
            $res = Http::withToken($token)->patch($api . '/eventTicketClass/' . $classId, $class);
        }
        if (!$res->successful()) {
            throw new RuntimeException('Google Wallet class: ' . $res->status() . ' ' . mb_substr($res->body(), 0, 300));
        }

        $ids = [];
        foreach (EventTicketDesign::ticketsForOrder($order) as $t) {
            $id = $issuer . '.' . $prefix . '-' . preg_replace('/[^A-Za-z0-9_-]/', '', $t['token']);
            $object = [
                'id' => $id,
                'classId' => $classId,
                'state' => 'ACTIVE',
                'barcode' => ['type' => 'QR_CODE', 'value' => $t['token'], 'alternateText' => $t['number']],
                'ticketNumber' => $t['number'],
                'ticketType' => ['defaultValue' => ['language' => 'en-AU', 'value' => $t['type'] . ($t['seat'] ? ' · ' . $t['seat'] : '')]],
                'reservationInfo' => ['confirmationCode' => $order->reference],
                'hexBackgroundColor' => $ctx['design']['accent'],
            ];
            if ($t['name']) {
                $object['ticketHolderName'] = $t['name'];
            }
            $res = Http::withToken($token)->post($api . '/eventTicketObject', $object);
            if ($res->status() === 409) {
                $res = Http::withToken($token)->put($api . '/eventTicketObject/' . $id, $object);
            }
            if (!$res->successful()) {
                throw new RuntimeException('Google Wallet ticket: ' . $res->status() . ' ' . mb_substr($res->body(), 0, 300));
            }
            $ids[] = ['id' => $id];
        }

        $jwt = self::jwt([
            'iss' => $sa['client_email'],
            'aud' => 'google',
            'typ' => 'savetowallet',
            'iat' => time(),
            'origins' => [rtrim((string) config('app.url'), '/')],
            'payload' => ['eventTicketObjects' => $ids],
        ], $sa['private_key']);

        return 'https://pay.google.com/gp/v/save/' . $jwt;
    }

    private static function googleClass(string $classId, array $ctx, EventTicketOrder $order): array
    {
        ['event' => $event, 'temple' => $temple, 'times' => $times, 'design' => $d] = $ctx;
        $loc = fn (string $v) => ['defaultValue' => ['language' => 'en-AU', 'value' => $v]];
        $class = [
            'id' => $classId,
            'issuerName' => mb_substr((string) ($temple['name'] ?? 'Temple'), 0, 60),
            'eventName' => $loc($event->event_name . ($order->session ? ' · ' . $order->session->name : '')),
            'reviewStatus' => 'UNDER_REVIEW',
            'hexBackgroundColor' => $d['accent'],
        ];
        if ($event->location) {
            $parts = array_map('trim', explode(',', $event->location, 2));
            $class['venue'] = ['name' => $loc($parts[0]), 'address' => $loc($event->location)];
        }
        if ($times) {
            $class['dateTime'] = ['start' => $times['start']->toIso8601String(), 'end' => $times['end']->toIso8601String()];
        }
        $logo = (string) ($temple['logo'] ?? '');
        $logoUrl = preg_match('#^https://#i', $logo) ? $logo : (str_starts_with((string) config('app.url'), 'https://') && $logo !== '' ? asset(ltrim($logo, '/')) : null);
        if ($logoUrl) {
            $class['logo'] = ['sourceUri' => ['uri' => $logoUrl]];
        }

        return $class;
    }

    private static function googleAccessToken(array $sa): string
    {
        return Cache::remember('google_wallet_token_' . md5($sa['client_email']), 50 * 60, function () use ($sa) {
            $assertion = self::jwt([
                'iss' => $sa['client_email'],
                'scope' => 'https://www.googleapis.com/auth/wallet_object.issuer',
                'aud' => 'https://oauth2.googleapis.com/token',
                'iat' => time(),
                'exp' => time() + 3600,
            ], $sa['private_key']);
            $res = Http::asForm()->post('https://oauth2.googleapis.com/token', [
                'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                'assertion' => $assertion,
            ]);
            if (!$res->successful() || !$res->json('access_token')) {
                throw new RuntimeException('Google Wallet sign-in failed: ' . $res->status());
            }

            return (string) $res->json('access_token');
        });
    }

    private static function jwt(array $claims, string $privateKey): string
    {
        $b64 = fn (string $v) => rtrim(strtr(base64_encode($v), '+/', '-_'), '=');
        $data = $b64(json_encode(['alg' => 'RS256', 'typ' => 'JWT'])) . '.' . $b64(json_encode($claims, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        $sig = '';
        if (!openssl_sign($data, $sig, $privateKey, OPENSSL_ALGO_SHA256)) {
            throw new RuntimeException('Google Wallet link could not be signed.');
        }

        return $data . '.' . $b64($sig);
    }
}
