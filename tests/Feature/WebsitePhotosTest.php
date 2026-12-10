<?php

use App\Models\Destination;
use App\Models\GalleryItem;
use App\Models\Service;
use App\Support\WebImage;
use Database\Seeders\DestinationSeeder;
use Database\Seeders\GalleryItemSeeder;
use Database\Seeders\ServiceSeeder;

test('the new website photos replace the old ones, can be put back, and leave staff uploads alone', function () {
    $this->seed([ServiceSeeder::class, DestinationSeeder::class, GalleryItemSeeder::class]);
    GalleryItem::create(['title' => 'Staff upload', 'category' => 'city', 'image' => 'storage/gallery/own.jpg', 'order' => 99]);
    $migration = require database_path('migrations/2026_12_07_090000_use_new_website_photos.php');

    $migration->down();
    expect(GalleryItem::count())->toBe(17)
        ->and(Destination::firstWhere('name', 'Tokyo')->image)->toBe('images/international/pic-176.jpg');

    $migration->up();
    expect(GalleryItem::count())->toBe(14)
        ->and(GalleryItem::where('title', 'Staff upload')->exists())->toBeTrue()
        ->and(Destination::firstWhere('name', 'Tokyo')->image)->toBe('images/destinations/japan.jpg')
        ->and(Service::firstWhere('title', 'Visa Assistance')->image)->toBe('images/services/visa-assistance.jpg');

    $photos = Destination::pluck('image')->merge(Service::pluck('image'))
        ->merge(GalleryItem::where('title', '!=', 'Staff upload')->pluck('image'));
    foreach ($photos as $photo) {
        expect(is_file(public_path($photo)))->toBeTrue($photo);
    }
});

test('the other four core services get their new photos, and the old ones can be put back', function () {
    $this->seed(ServiceSeeder::class);
    $migration = require database_path('migrations/2026_12_10_090000_use_new_core_service_photos.php');
    $photos = fn () => Service::whereIn('title', ['Travel Services', 'Local Tour Services', 'Cruise Services', 'Passport Assistance'])->pluck('image', 'title')->all();

    $migration->down();
    expect($photos())->toBe([
        'Passport Assistance' => 'images/public logo/passport.jpeg', 'Travel Services' => 'images/tours/tour-intl-1.jpg',
        'Local Tour Services' => 'images/gallery/mtpinatubo-1.jpg', 'Cruise Services' => 'newassets/2026-2027 CRUISE/cruise-services-card.jpg',
    ]);

    $migration->up();
    expect($photos())->toBe([
        'Passport Assistance' => 'images/services/passport.jpg', 'Travel Services' => 'images/services/travel.jpg',
        'Local Tour Services' => 'images/services/local-tours.jpg', 'Cruise Services' => 'images/services/cruise.jpg',
    ]);
    foreach ($photos() as $photo) {
        expect(is_file(public_path($photo)))->toBeTrue($photo);
    }
    // The homepage shows each through its resized copy.
    $this->get('/')->assertOk()->assertSee(WebImage::url('images/services/cruise.jpg'), false)->assertSee(WebImage::url('images/services/travel.jpg'), false);
});
