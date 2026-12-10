<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The other four core services' new photos, from the AMEGA WEBSITE MATERIALS folder (the first four came with
 * 2026_12_07_090000_use_new_website_photos): title => [new photo, photo it replaces].
 */
return new class extends Migration
{
    private const SERVICES = [
        'Travel Services' => ['images/services/travel.jpg', 'images/tours/tour-intl-1.jpg'],
        'Local Tour Services' => ['images/services/local-tours.jpg', 'images/gallery/mtpinatubo-1.jpg'],
        'Cruise Services' => ['images/services/cruise.jpg', 'newassets/2026-2027 CRUISE/cruise-services-card.jpg'],
        'Passport Assistance' => ['images/services/passport.jpg', 'images/public logo/passport.jpeg'],
    ];

    public function up(): void
    {
        $this->setPhotos(0);
    }

    public function down(): void
    {
        $this->setPhotos(1);
    }

    private function setPhotos(int $which): void
    {
        foreach (self::SERVICES as $title => $photos) {
            DB::table('services')->where('title', $title)->update(['image' => $photos[$which]]);
        }
    }
};
