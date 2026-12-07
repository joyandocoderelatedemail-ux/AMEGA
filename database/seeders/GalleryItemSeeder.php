<?php

namespace Database\Seeders;

use App\Models\GalleryItem;
use Illuminate\Database\Seeder;

class GalleryItemSeeder extends Seeder
{
    public function run(): void
    {
        $gallery = [
            ['title' => 'Chongqing by night', 'category' => 'china', 'image' => 'images/gallery/chongqing-1.jpg', 'order' => 1],
            ['title' => 'Hanbok in South Korea', 'category' => 'south_korea', 'image' => 'images/gallery/south-korea-1.jpg', 'order' => 2],
            ['title' => 'Temple visit in Thailand', 'category' => 'thailand', 'image' => 'images/gallery/thailand-1.jpg', 'order' => 3],
            ['title' => 'Chongqing riverside', 'category' => 'china', 'image' => 'images/gallery/chongqing-2.jpg', 'order' => 4],
            ['title' => 'Family in hanbok', 'category' => 'south_korea', 'image' => 'images/gallery/south-korea-2.jpg', 'order' => 5],
            ['title' => 'Golden spires in Thailand', 'category' => 'thailand', 'image' => 'images/gallery/thailand-2.jpg', 'order' => 6],
            ['title' => 'Chongqing city square', 'category' => 'china', 'image' => 'images/gallery/chongqing-3.jpg', 'order' => 7],
            ['title' => 'Group at Everland', 'category' => 'south_korea', 'image' => 'images/gallery/south-korea-3.jpg', 'order' => 8],
            ['title' => 'Traditional dress in Chongqing', 'category' => 'china', 'image' => 'images/gallery/chongqing-4.jpg', 'order' => 9],
            ['title' => 'Dinner in South Korea', 'category' => 'south_korea', 'image' => 'images/gallery/south-korea-4.jpg', 'order' => 10],
            ['title' => 'Chongqing city lights', 'category' => 'china', 'image' => 'images/gallery/chongqing-5.jpg', 'order' => 11],
            ['title' => 'Group in hanbok', 'category' => 'south_korea', 'image' => 'images/gallery/south-korea-5.jpg', 'order' => 12],
            ['title' => 'Group tour in Chongqing', 'category' => 'china', 'image' => 'images/gallery/chongqing-6.jpg', 'order' => 13],
        ];

        foreach ($gallery as $g) {
            GalleryItem::updateOrCreate(
                ['title' => $g['title'], 'image' => $g['image']],
                $g
            );
        }
    }
}
