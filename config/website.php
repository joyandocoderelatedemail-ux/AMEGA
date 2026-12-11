<?php

return [
    /*
     * Online booking of the website's packages (tours and cruises). While off, "Book / Inquire" on the package cards and
     * "Book This Tour" on a package page read "Coming soon" and cannot be used, and the booking form posts nothing.
     * Turn it on with ONLINE_BOOKING=true in .env (then php artisan config:clear).
     */
    'online_booking' => (bool) env('ONLINE_BOOKING', false),

    /* Shown where online booking is closed, so clients can still book by phone or email. */
    'booking_contact' => '0949 999 0063 / 0992 922 5733 / 0961 645 9703 · ticketing@amegatravelandtour.com',
];
