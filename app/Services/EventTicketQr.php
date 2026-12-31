<?php

namespace App\Services;

use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;

/** QR images for event tickets — the code itself is just the attendee/ticket token. */
class EventTicketQr
{
    /** PNG as a data: URI, for <img> in pages, PDFs and emails. */
    public static function dataUri(string $payload, int $scale = 6): string
    {
        $options = new QROptions([
            'outputType' => QRCode::OUTPUT_IMAGE_PNG,
            'outputBase64' => true,
            'scale' => $scale,
            'quietzoneSize' => 2,
            'eccLevel' => QRCode::ECC_M,
        ]);

        return (new QRCode($options))->render($payload);
    }
}
