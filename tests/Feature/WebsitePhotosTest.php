<?php

use App\Models\Destination;
use App\Models\GalleryItem;
use App\Models\Service;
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
