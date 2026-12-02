<?php

namespace App\Services;

use App\Models\BookingAgreement;
use App\Models\TicketBooking;
use App\Support\BookingAgreementSheet;
use App\Support\DataPrivacyConsent;
use App\Support\VisaWaiver;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Renders a ticket's paperwork as PDFs, for attaching to the client's emails.
 */
class TicketDocumentPdf
{
    /**
     * Attach the ticket's paperwork to an email: the Data Privacy Consent Form
     * always, the Booking Agreement once one has been drawn up. A document that
     * fails to render is logged and left off, so the email itself still sends.
     *
     * @return list<string> What was attached, for the email body.
     */
    public static function attachTo(MailMessage $message, TicketBooking $ticket): array
    {
        $documents = [
            'your Data Privacy Consent Form' => [
                "Data-Privacy-Consent-{$ticket->booking_reference}.pdf",
                fn (): string => self::dataPrivacyConsent($ticket),
            ],
        ];

        if ($agreement = $ticket->bookingAgreement) {
            $documents['your Booking Agreement'] = [
                "Booking-Agreement-{$agreement->agreement_number}.pdf",
                fn (): string => self::bookingAgreement($agreement),
            ];
        }

        // Bookings made before the visa is approved also carry the waiver the client signs.
        if (! $ticket->hasSignedVisaWaiver() && $waiver = VisaWaiver::forTicket($ticket)) {
            $documents['your Visa Waiver'] = [
                $waiver->filename(),
                fn (): string => self::visaWaiver($waiver),
            ];
        }

        $attached = [];

        foreach ($documents as $description => [$filename, $render]) {
            try {
                $message->attachData($render(), $filename, ['mime' => 'application/pdf']);
                $attached[] = $description;
            } catch (Throwable $e) {
                Log::warning('Could not attach a ticket document to a client email', [
                    'ticket' => $ticket->booking_reference,
                    'document' => $filename,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return $attached;
    }

    public static function bookingAgreement(BookingAgreement $agreement): string
    {
        return Pdf::loadView('ticketing.agreements.pdf', [
            'agreement' => $agreement,
        ] + BookingAgreementSheet::data($agreement))
            ->setPaper('a4')
            ->setOption('isFontSubsettingEnabled', true)
            ->output();
    }

    public static function visaWaiver(VisaWaiver $waiver): string
    {
        return Pdf::loadView('ticketing.waivers.visa-waiver-pdf', [
            'waiver' => $waiver,
        ])
            ->setPaper('a4')
            ->setOption('isFontSubsettingEnabled', true)
            ->output();
    }

    public static function dataPrivacyConsent(TicketBooking $ticket): string
    {
        return Pdf::loadView('consent.data-privacy-pdf', [
            'consent' => DataPrivacyConsent::forTicket($ticket),
            // Resent before issue, the officer who took the booking is the agent.
            'handlingAgent' => $ticket->issuedBy?->name ?? $ticket->createdBy?->name,
        ])
            ->setPaper('a4')
            ->setOption('isFontSubsettingEnabled', true)
            ->output();
    }
}
