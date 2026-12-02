<?php

namespace App\Support;

/** AMEGA's A4 letterhead (public/images/letterhead/amega-a4.jpg), for the PDFs DomPDF draws. */
class Letterhead
{
    public const PATH = 'images/letterhead/amega-a4.jpg';

    private static ?string $dataUri = null;

    /** The letterhead as a data URI, so DomPDF needs no file or network access to draw it; null when it is missing. */
    public static function dataUri(): ?string
    {
        $path = public_path(self::PATH);

        if (! is_file($path)) {
            return null;
        }

        return self::$dataUri ??= 'data:image/jpeg;base64,'.base64_encode((string) file_get_contents($path));
    }
}
