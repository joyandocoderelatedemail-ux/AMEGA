<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /** The photos from the AMEGA WEBSITE MATERIALS folder: title => [new photo, photo it replaces]. */
    private const SERVICES = [
        'Visa Assistance' => ['images/services/visa-assistance.jpg', 'images/public logo/visaaaaaaa.webp'],
        'Immigration Services' => ['images/services/immigration.jpg', 'images/public logo/immigration.jpg'],
        'PRA - Retirement Visa' => ['images/services/srrv.jpg', 'images/public logo/srrv.jpg'],
        'Documentation Services' => ['images/services/documentation.jpg', 'newassets/Amega Services/PASSPORTING/Renew Replace Relax.jpg'],
    ];

    private const DESTINATIONS = [
        'El Nido Paradise' => ['images/destinations/el-nido.jpg', 'newassets/2026-2027 DOMESTIC/2026 AMEGA EL NIDO NEW.jpg'],
        'Boracay White Sand' => ['images/destinations/boracay.jpg', 'newassets/2026-2027 DOMESTIC/2026 AMEGA BORACAY  NEW.jpg'],
        'Siargao Island Escape' => ['images/destinations/siargao.jpg', 'newassets/2026-2027 DOMESTIC/2026 AMEGA SIARGAO NEW.jpg'],
        'Batanes Heritage' => ['images/destinations/batanes.jpg', 'newassets/2026-2027 DOMESTIC/2026 AMEGA BATANES NEW.jpg'],
        'Iloilo & Guimaras' => ['images/destinations/iloilo.jpg', 'newassets/2026-2027 DOMESTIC/2026 AMEGA ILOILO NEW.jpg'],
        'Mt. Pinatubo Adventure' => ['images/destinations/pinatubo.jpg', 'newassets/2026 LOCAL TOURS/AMEGA LOCAL TOURS/2026 AMEGA PINATUBO NEW.jpg'],
        'Tokyo' => ['images/destinations/japan.jpg', 'images/international/pic-176.jpg'],
        'Seoul' => ['images/destinations/south-korea.jpg', 'images/international/pic-180.jpg'],
        'Interlaken' => ['images/destinations/switzerland.jpg', 'images/international/pic-190.jpg'],
        'Paris' => ['images/destinations/paris.jpg', 'images/international/pic-195.jpg'],
        'Bali' => ['images/destinations/bali.jpg', 'images/international/pic-200.jpg'],
        'Dubai' => ['images/destinations/dubai.jpg', 'images/international/pic-205.jpg'],
    ];

    /** Traveller Moments: [title, category, photo], in the order shown. */
    private const GALLERY = [
        ['Chongqing by night', 'china', 'images/gallery/chongqing-1.jpg'],
        ['Hanbok in South Korea', 'south_korea', 'images/gallery/south-korea-1.jpg'],
        ['Temple visit in Thailand', 'thailand', 'images/gallery/thailand-1.jpg'],
        ['Chongqing riverside', 'china', 'images/gallery/chongqing-2.jpg'],
        ['Family in hanbok', 'south_korea', 'images/gallery/south-korea-2.jpg'],
        ['Golden spires in Thailand', 'thailand', 'images/gallery/thailand-2.jpg'],
        ['Chongqing city square', 'china', 'images/gallery/chongqing-3.jpg'],
        ['Group at Everland', 'south_korea', 'images/gallery/south-korea-3.jpg'],
        ['Traditional dress in Chongqing', 'china', 'images/gallery/chongqing-4.jpg'],
        ['Dinner in South Korea', 'south_korea', 'images/gallery/south-korea-4.jpg'],
        ['Chongqing city lights', 'china', 'images/gallery/chongqing-5.jpg'],
        ['Group in hanbok', 'south_korea', 'images/gallery/south-korea-5.jpg'],
        ['Group tour in Chongqing', 'china', 'images/gallery/chongqing-6.jpg'],
    ];

    private const OLD_GALLERY = [
        ['Beach paradise', 'islands', 'images/gallery/beach-1.jpg'],
        ['Coastal sunset', 'islands', 'images/gallery/beach-2.jpg'],
        ['Tropical escape', 'islands', 'images/gallery/beach-3.jpg'],
        ['Mt. Pinatubo crater', 'adventure', 'images/gallery/pinatubo-1.jpg'],
        ['Volcanic landscape', 'adventure', 'images/gallery/pinatubo-2.jpg'],
        ['Crater lake view', 'adventure', 'images/gallery/pinatubo-3.jpg'],
        ['Mountain trek', 'adventure', 'images/gallery/pinatubo-4.jpg'],
        ['Puning Hot Spring', 'wellness', 'images/gallery/hotspring-1.jpg'],
        ['Natural springs', 'wellness', 'images/gallery/hotspring-2.jpg'],
        ['Hot spring resort', 'wellness', 'images/gallery/hotspring-3.jpg'],
        ['Clark tour', 'city', 'images/gallery/clark-1.jpg'],
        ['City exploration', 'city', 'images/gallery/clark-2.jpg'],
        ['AMEGA event', 'events', 'images/gallery/event-1.jpg'],
        ['Celebration', 'events', 'images/gallery/event-2.jpg'],
        ['Mountain adventure', 'adventure', 'images/gallery/mt-1.jpg'],
        ['Scenic trail', 'adventure', 'images/gallery/mt-2.jpg'],
    ];

    public function up(): void
    {
        $this->setPhotos(0);
        $this->swapGallery(self::OLD_GALLERY, self::GALLERY);
    }

    public function down(): void
    {
        $this->setPhotos(1);
        $this->swapGallery(self::GALLERY, self::OLD_GALLERY);
    }

    private function setPhotos(int $which): void
    {
        foreach (self::SERVICES as $title => $photos) {
            DB::table('services')->where('title', $title)->update(['image' => $photos[$which]]);
        }
        foreach (self::DESTINATIONS as $name => $photos) {
            DB::table('destinations')->where('name', $name)->update(['image' => $photos[$which]]);
        }
    }

    /** Photos staff uploaded themselves stay. A new, empty database gets its photos from the seeder. */
    private function swapGallery(array $out, array $in): void
    {
        if (DB::table('gallery_items')->whereIn('image', array_column($out, 2))->delete() === 0) {
            return;
        }

        foreach ($in as $i => [$title, $category, $image]) {
            DB::table('gallery_items')->insert([
                'title' => $title, 'category' => $category, 'image' => $image, 'order' => $i + 1,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }
};
