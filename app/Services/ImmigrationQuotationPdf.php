<?php

namespace App\Services;

use App\Models\ImmigrationQuotation;
use Barryvdh\DomPDF\Facade\Pdf;

/** The Immigration quotation on AMEGA's letterhead, for printing or emailing to the client. */
class ImmigrationQuotationPdf
{
    public static function render(ImmigrationQuotation $quotation): string
    {
        return Pdf::loadView('admin.immigration.quotations.pdf', [
            'quotation' => $quotation->loadMissing(['items', 'createdBy']),
            'letterhead' => self::letterhead(),
        ])
            ->setPaper('a4')
            ->setOption('isFontSubsettingEnabled', true)
            ->output();
    }

    /** The A4 letterhead as a data URI, so DomPDF needs no file or network access to draw it. */
    public static function letterhead(): ?string
    {
        $path = public_path('images/letterhead/amega-a4.jpg');

        return is_file($path) ? 'data:image/jpeg;base64,'.base64_encode((string) file_get_contents($path)) : null;
    }

    public static function filename(ImmigrationQuotation $quotation): string
    {
        return 'Quotation-'.$quotation->quote_number.'.pdf';
    }
}
