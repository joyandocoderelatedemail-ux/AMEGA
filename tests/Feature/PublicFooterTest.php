<?php

use App\Models\Service;
use App\Support\WebImage;

test('the About section names the associations AMEGA is a member of, after the accreditations', function () {
    $html = $this->get('/')->assertOk()->assertSee('Member of')
        ->assertSeeInOrder(['Fully Licensed &amp; Regulatory Compliant', 'Department of Tourism', 'Bureau of Immigration', 'Philippine Retirement Authority', 'Clark Development Corporation', 'Member of', 'Alliance of Travel and Tour Agencies of Pampanga', 'Philippine Travel Agencies Association', 'Hotels &amp; Restaurants Association in Pampanga Inc.', 'Tourism Promotions Board Philippines'], false)
        ->getContent();

    foreach (['accreditation/dot.png', 'accreditation/bi.jpg', 'accreditation/pra.jpg', 'accreditation/attap.jpg', 'accreditation/ptaa.jpg', 'logoapproved/harp.jpg', 'accreditation/tpb.jpg'] as $logo) {
        // Shown as a small web copy of the logo.
        expect($html)->toContain(e(WebImage::url('images/'.$logo, WebImage::LOGO)))
            ->and(file_exists(public_path('images/'.$logo)))->toBeTrue();
    }
});

test('the general inquiry card carries the info email, the mobiles, the website and Facebook', function () {
    $this->get('/')->assertOk()
        ->assertSee('(+63) 991 103 2928')->assertDontSee('949 990 0663')
        ->assertSee('tel:+639929225733', false)->assertSee('Ms. Maita Nuqui')
        ->assertSee('mailto:info@amegatravelandtours.com', false)
        ->assertDontSee('mailto:marketing@amegatravelandtour.com', false)
        ->assertSee('https://www.amegatravelandtour.com', false)
        ->assertSee('www.facebook.com/amegatravel')
        ->assertDontSee('aurora.amega@gmail.com');
});

test('the immigration services list drops exit clearances, 9G working visa and application for correction', function () {
    $service = Service::create([
        'title' => 'Immigration Services', 'short_description' => 'BI processing', 'icon' => 'shield-check', 'order' => 3,
        'full_description' => "Visa Extensions\nExit Clearances\n9G Working Visa\nMissionary Visa\nApplication for Correction\nVisa Downgrading",
    ]);

    (require database_path('migrations/2026_10_20_100000_trim_immigration_services_list.php'))->up();

    expect($service->fresh()->full_description)->toBe("Visa Extensions\nMissionary Visa\nVisa Downgrading");
    $this->get('/')->assertOk()->assertSee('Visa Downgrading')->assertDontSee('Exit Clearances')->assertDontSee('9G Working Visa')->assertDontSee('Application for Correction');
});
