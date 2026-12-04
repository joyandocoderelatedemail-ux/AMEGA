<?php

namespace Database\Seeders;

use App\Models\TravelPackage;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;

/**
 * The 2026-2027 AMEGA short-haul tour packages, from the marketing flyers in newassets/2026-2027 SHORT HAUL.
 * Safe to run again and on the live site: it only creates the packages that are missing and never changes one
 * that exists. Departures on or before the day it runs are left out.
 *
 * Slots are a placeholder (10 a date): set the real allotment under Admin > Travel Packages.
 */
class ShortHaulPackageSeeder extends Seeder
{
    private const IMG = 'newassets/2026-2027 SHORT HAUL/JPG/';

    private const CONTACT = "\nFor inquiries: 0949 999 0063 / 0992 922 5733 / 0961 645 9703, ticketing@amegatravelandtour.com";

    public function run(): void
    {
        $today = CarbonImmutable::today()->toDateString();

        foreach ($this->packages() as $row) {
            if (TravelPackage::where('title', $row['title'])->exists()) {
                continue;
            }

            $departures = array_values(array_filter($row['departures'], fn (array $d) => $d[0] > $today));
            unset($row['departures']);

            $package = TravelPackage::create(
                $row + [
                    'available_dates' => self::datesLabel($departures),
                    'category' => 'short_haul',
                    'package_type' => 'ready_made',
                    'status' => 'active',
                    'price_currency' => 'PHP',
                    'rating' => 5,
                    'is_featured' => false,
                ],
            );

            $package->syncDepartures(array_map(
                fn (array $d) => ['departure_date' => $d[0], 'return_date' => $d[1], 'slots' => 10],
                $departures,
            ));
        }
    }

    /** "Dec 05-09, 2026; Jan 12-16, 2027" from the departures still open. */
    private static function datesLabel(array $departures): ?string
    {
        if ($departures === []) {
            return null;
        }

        $label = implode('; ', array_map(function (array $d) {
            $from = CarbonImmutable::parse($d[0]);
            $to = CarbonImmutable::parse($d[1]);

            return $from->format('M') === $to->format('M') && $from->year === $to->year
                ? $from->format('M d').'-'.$to->format('d, Y')
                : $from->format('M d').'-'.$to->format('M d, Y');
        }, $departures));

        // The column holds 255 characters; a long list becomes a range (every date is still on the departures).
        if (mb_strlen($label) > 255) {
            $label = count($departures).' departures, '
                .CarbonImmutable::parse($departures[0][0])->format('M d, Y').' to '
                .CarbonImmutable::parse(end($departures)[0])->format('M d, Y');
        }

        return $label;
    }

    /** @return list<array<string, mixed>> */
    private function packages(): array
    {
        return [
            [
                'title' => 'Japan Tokyo All-In',
                'duration' => '5 Days / 4 Nights',
                'price_amount' => 74888,
                'image' => self::IMG.'2026-2027 AMEGA JAPAN TOKYO NEW.jpg',
                'airfare_inclusion' => 'included',
                'hotel_name' => 'The Qube Hotel Chiba or similar (4-star)',
                'description' => 'All-in 5 days in Tokyo with Mt. Fuji\'s Oshino Hakkai, Gotemba Outlet, Shibuya and the Odaiba Gundam statue. From P74,888 per pax. Guaranteed Japan e-group visa application slots (terms and conditions apply).',
                'inclusions' => "Roundtrip airfare via Cebu Pacific with 7kg carry-on baggage\n4 nights hotel accommodation (The Qube Hotel Chiba or similar)\nPrivate bus transfer with English-speaking tour guide\nSightseeing tours as specified, all entrance fees needed\n1 bottle of water per pax a day\n4 breakfasts, 2 lunches and 3 dinners",
                'exclusions' => "Personal expenses\nTravel insurance\nGuide tip USD5/pax/day\nJapan visa fee (individual PHP3,000, group e-visa/multiple entry PHP3,500)\nCheck-in baggage 20kg roundtrip: PHP3,200\nPH travel tax PHP1,620 (at the airport)",
                'itinerary' => "Day 1 (dinner): Arrival at Narita Airport, transfer to Tokyo. Asakusa (Sensoji Temple and Nakamise Street), Sumida Park and Tokyo Sky Tree (photostop), dinner, hotel check-in\nDay 2 (breakfast, lunch, dinner): Oshino Hakkai, lunch, Gotemba Outlet (shopping) for 1 hour, check-in hotel, dinner at hotel\nDay 3 (breakfast, lunch, dinner): Check out, Shibuya (junction, Hachiko statue), lunch, Shinjuku, Odaiba Seaside Park (Gundam statue only), dinner, return to hotel\nDay 4 (breakfast): Free day, meals on your own. Optional tour: Disneyland or DisneySea\nDay 5 (breakfast): Free time, check out, transfer to Narita International Airport\n\nRates per pax: Mar 25-29, 2027 P80,888 (Holy Week); Apr 07-11, 2027 P74,888 (Day of Valor).\nChild without bed (6 and below): Apr 07-11, 2027 P59,888. Single supplement P20,000. Infant (23 months and below) P10,000.\nFlights: 5J5054 MNL-NRT 06:40-12:25 / 5J5057 NRT-MNL 19:15-23:35 (Apr 07-11, 2027).\nItinerary may change due to traffic or weather.",
                'remarks' => 'Reservation fee P15,000, non-refundable and non-reroutable. Balance payable in installments.'.self::CONTACT,
                'departures' => [
                    ['2026-11-26', '2026-11-30'],
                    ['2027-03-25', '2027-03-29'],
                    ['2027-04-07', '2027-04-11'],
                ],
            ],
            [
                'title' => 'Hong Kong Series',
                'duration' => '4 Days / 3 Nights',
                'price_amount' => 23088,
                'image' => self::IMG.'2026 AMEGA HK SERIES.jpg',
                'airfare_inclusion' => 'included',
                'hotel_name' => 'Silka Far East Hotel',
                'has_breakfast' => true,
                'description' => '4 days in Hong Kong with a half-day city tour and a choice of free afternoon, Ocean Park or Hong Kong Disneyland. From P23,088 per pax, twin/triple sharing.',
                'inclusions' => "Roundtrip airfare via Cebu Pacific, 7kg hand carry\nAirport terminal fee\nAir-conditioned transfers\n3 nights hotel accommodation\nDaily buffet breakfast\nCompulsory half-day city tour\nAfternoon Ocean Park or Disneyland tour, if availed",
                'exclusions' => "Philippine travel tax PHP1,620 (paid in full)\nCompulsory tipping P400/pax (paid in full)\nBaggage 20kg: PHP1,500/way\nInflight meals\nTravel insurance\nOther meals and expenses\nHotel security deposit, if any",
                'itinerary' => "Day 1: 5J110 Manila-Hong Kong 07:15-09:45. Arrival, transfer to hotel (check-in 3:00pm)\nDay 2 (breakfast): Compulsory morning city tour: Tin Hau and The School of Yaumatei Museum, West Kowloon Art Park, 1881 Heritage, jewelry/souvenir shop. Afternoon: Free & Easy (tour ends in Tsim Sha Tsui), Ocean Park with ticket and transfers, or Hong Kong Disneyland with ticket and transfers\nDay 3 (breakfast): Free day\nDay 4 (breakfast): Check out by 11am, free time, transfer to airport. 5J113 Hong Kong-Manila 19:25-21:55\n\nRates per pax, twin/triple (Free & Easy / with Ocean Park / with Disneyland):\nDec 28-31, 2026: P29,088 / P32,888 / P33,188\nJan 15-18, 2027: P24,088 / P27,888 / P30,388\nJan 22-25, 2027: P23,088 / P26,888 / P29,388\nJan 29-Feb 01, 2027: P24,088 / P27,888 / P30,388\nFeb 05-08, 2027: P29,088 / P32,888 / P36,188\nFeb 19-22, 2027: P26,088 / P29,888 / P32,388\nFeb 26-Mar 01, 2027: P24,088 / P27,888 / P30,388\nSneak-in: P16,888. Single room supplement P4,900.",
                'remarks' => 'A non-refundable deposit of P5,000 per person secures your slot. Cancellation: more than 15 days before departure, deposits are non-refundable; 1-15 days before departure or no-show, 100% of full payment is non-refundable. Rates may change due to currency fluctuations, airfare adjustments or hotel availability.'.self::CONTACT,
                'departures' => [
                    ['2026-12-04', '2026-12-07'],
                    ['2026-12-28', '2026-12-31'],
                    ['2027-01-15', '2027-01-18'],
                    ['2027-01-22', '2027-01-25'],
                    ['2027-01-29', '2027-02-01'],
                    ['2027-02-05', '2027-02-08'],
                    ['2027-02-19', '2027-02-22'],
                    ['2027-02-26', '2027-03-01'],
                ],
            ],
            [
                'title' => 'Golden Thailand Pattaya and Bangkok',
                'duration' => '5 Days / 4 Nights',
                'price_amount' => 32888,
                'image' => self::IMG.'2026-2027 AMEGA GOLDEN THAILAND NEW.jpg',
                'airfare_inclusion' => 'included',
                'hotel_name' => 'Brighton Grand Hotel Pattaya (5-star) and Pure Eleven Hotel Bangkok (4-star) or similar',
                'description' => '5 days in Pattaya and Bangkok: Nong Nooch Village, the Sanctuary of Truth, Wat Arun, ICONSIAM and a dinner cruise. From P32,888 per pax, with a Filipino tour escort.',
                'inclusions' => "Roundtrip airfare via Cebu Pacific, 7kg hand carry\n1 night in Pattaya (5-star)\n2 nights in Bangkok (4-star)\nMeals: 3 breakfasts, 2 lunches, 2 dinners\nPrivate coach\nFully loaded tours\nEnglish-speaking guide\nFilipino tour escort",
                'exclusions' => "PH travel tax\nTipping\nTravel insurance\nCheck-in baggage",
                'itinerary' => "Day 1 (lunch, dinner): Departure from Manila, arrival in Bangkok, transfer to Pattaya. Nong Nooch Village with tram ride, Thai cultural show and elephant show, chocolate factory\nDay 2 (breakfast, lunch, dinner): Gems Gallery with light and sound show, Sanctuary of Truth, transfer to Bangkok, Wat Arun Temple, ICONSIAM, dinner cruise\nDay 3 (breakfast): Free day. Explore the Pratunam area and nearby stores\nDay 4 (breakfast): Free morning, Siam Premium Outlet, Wat Saket Temple, Asiatique The Riverfront night market, transfer to airport\nDay 5: Arrival in Manila",
                'remarks' => 'Updated 2026.'.self::CONTACT,
                'departures' => [
                    ['2026-10-31', '2026-11-04'],
                    ['2026-11-29', '2026-12-03'],
                    ['2026-12-05', '2026-12-09'],
                    ['2026-12-22', '2026-12-26'],
                    ['2026-12-29', '2027-01-04'],
                    ['2027-01-12', '2027-01-16'],
                    ['2027-02-10', '2027-02-14'],
                    ['2027-02-11', '2027-02-15'],
                    ['2027-02-24', '2027-02-28'],
                    ['2027-03-23', '2027-03-27'],
                    ['2027-03-24', '2027-03-28'],
                    ['2027-04-01', '2027-04-05'],
                    ['2027-04-07', '2027-04-11'],
                    ['2027-04-09', '2027-04-13'],
                    ['2027-04-11', '2027-04-15'],
                    ['2027-04-14', '2027-04-18'],
                    ['2027-04-21', '2027-04-25'],
                    ['2027-04-22', '2027-04-26'],
                    ['2027-04-28', '2027-05-02'],
                    ['2027-04-29', '2027-05-03'],
                    ['2027-05-05', '2027-05-09'],
                    ['2027-05-06', '2027-05-10'],
                    ['2027-05-11', '2027-05-15'],
                    ['2027-05-12', '2027-05-16'],
                    ['2027-06-02', '2027-06-06'],
                    ['2027-06-10', '2027-06-14'],
                ],
            ],
            [
                'title' => 'Singapore City Tour and Free & Easy',
                'duration' => '5 Days / 4 Nights',
                'price_amount' => 32888,
                'image' => self::IMG.'2026-2027 AMEGA SG.jpg',
                'airfare_inclusion' => 'included',
                'description' => 'Singapore with a city tour of the Merlion, Kampong Glam, Gardens by the Bay and Marina Bay, plus free-and-easy days. From P32,888 per pax, with a Filipino tour escort.',
                'inclusions' => "Roundtrip airfare via Cebu Pacific, 7kg hand carry\n3 nights hotel accommodation\nMeals: 3 breakfasts, 3 lunches, 3 dinners\nPrivate coach\nFully loaded tours\nEnglish-speaking guide\nFilipino tour escort",
                'exclusions' => "PH travel tax\nTipping\nTravel insurance\nCheck-in baggage\nTourism tax",
                'itinerary' => "Day 1: Departure from Manila, arrival at Singapore Changi Airport, transfer to hotel. Free & easy\nDay 2 (breakfast): City tour with photo stops: Merlion, Kampong Glam, Tian Hock Keng Temple, Gardens by the Bay, pass by Marina Bay Sands, Singapore Flyer, Parliament House, Cricket, National Gallery. Free & easy\nDay 3 (breakfast): Free & easy. Suggested: scenic views, walking around nearby spots, shopping at nearby markets\nDay 4 (breakfast): Transfer to airport. 4D3N departure: 5J806 SIN-MNL 18:25-22:30\nDay 5: 5D3N departure: 5J804 SIN-MNL 01:50-05:45, arrival in Manila\n\nAdd-on to the base rate per date: Dec 31-Jan 04 +P2,000; Jan 13-17 none; Feb 11-15 and Feb 24-28 +P1,000; Mar 23-27 +P3,000; Mar 26-30, Apr 1-5, Apr 8-12 and Jul 15-19 +P5,000; Apr 14-18 to Jun 02-06 +P7,000.",
                'remarks' => 'Rates updated 2026-2027.'.self::CONTACT,
                'departures' => [
                    ['2026-10-23', '2026-10-27'], ['2026-12-31', '2027-01-04'], ['2027-01-13', '2027-01-17'],
                    ['2027-02-11', '2027-02-15'], ['2027-02-24', '2027-02-28'], ['2027-03-23', '2027-03-27'],
                    ['2027-03-26', '2027-03-30'], ['2027-04-01', '2027-04-05'], ['2027-04-08', '2027-04-12'],
                    ['2027-04-14', '2027-04-18'], ['2027-04-21', '2027-04-25'], ['2027-04-29', '2027-05-03'],
                    ['2027-05-06', '2027-05-10'], ['2027-05-13', '2027-05-17'], ['2027-06-02', '2027-06-06'],
                    ['2027-07-15', '2027-07-19'],
                ],
            ],
            [
                'title' => 'Taiwan Golden Route (Visa Free)',
                'duration' => '5 Days / 4 Nights',
                'price_amount' => 32888,
                'image' => self::IMG.'2026-2027 AMEGA TAIWAN GOLDEN ROUTE.jpg',
                'airfare_inclusion' => 'included',
                'description' => 'Visa-free Taiwan from north to south: Taoyuan, Taipei, Taichung, Chiayi, Alishan and Kaohsiung. From P32,888 per pax, with a Filipino tour escort.',
                'inclusions' => "Roundtrip airfare via Cebu Pacific, 7kg hand carry\nPrivate coach\nMeals as specified\n3 nights hotel accommodation\nFully loaded tours\nEnglish-speaking guide\nFilipino tour escort",
                'exclusions' => "PH travel tax\nTipping\nCheck-in baggage\nTravel insurance",
                'itinerary' => "Day 1 (lunch): Manila to Taoyuan, Taipei and Taichung. Pineapple cake factory (DIY), Taipei 101 photostop (no observatory), Jade Handicraft Center, Ximending shopping area\nDay 2 (breakfast, lunch): Taichung and Chiayi. DIY square cookies, National Chung Cheng University (Meteor Garden location), Hinoki Village\nDay 3 (breakfast, lunch): Chiayi and Kaohsiung. Alishan National Park, Fenqihu Old Street\nDay 4 (breakfast, lunch): Kaohsiung and Taoyuan. Foguang Shan Buddha Museum, DIY grain grinding, Pier-2 Art Center and Great Harbor Bridge, Ruifeng Night Market, transfer to airport\nDay 5: Departure from Taoyuan, arrival in Manila\n\nAdd-on to the base rate per date: Jan 05-09, Feb 10-14, Feb 24-28, Apr 7-11 and Apr 8-12 +P2,000; Mar 23-27, Apr 28-May 02 and Apr 29-May 03 +P4,000; Apr 15-19, Apr 20-24, May 07-11, May 08-12 and May 26-30 +P3,000; June to August dates at the base rate.",
                'remarks' => 'Rates updated 2026-2027.'.self::CONTACT,
                'departures' => [
                    ['2027-01-05', '2027-01-09'], ['2027-02-10', '2027-02-14'], ['2027-02-24', '2027-02-28'],
                    ['2027-03-23', '2027-03-27'], ['2027-04-07', '2027-04-11'], ['2027-04-08', '2027-04-12'],
                    ['2027-04-15', '2027-04-19'], ['2027-04-20', '2027-04-24'], ['2027-04-28', '2027-05-02'],
                    ['2027-04-29', '2027-05-03'], ['2027-05-07', '2027-05-11'], ['2027-05-08', '2027-05-12'],
                    ['2027-05-26', '2027-05-30'], ['2027-06-02', '2027-06-06'], ['2027-06-09', '2027-06-13'],
                    ['2027-06-10', '2027-06-14'], ['2027-07-14', '2027-07-18'], ['2027-08-27', '2027-08-31'],
                ],
            ],
            [
                'title' => 'Korea Busan Holiday Christmas and New Year (out of Clark)',
                'duration' => '4 Days / 3 Nights',
                'price_amount' => 65888,
                'image' => self::IMG.'2026 AMEGA BUSAN XMAS.jpg',
                'airfare_inclusion' => 'included',
                'description' => 'Christmas or New Year in Busan, South Korea, flying out of Clark: Songdo cable car, Elden Valley ski resort, Gamcheon Culture Village and Haeundae Sky Capsule. From P65,888 per pax, with free e-visa processing.',
                'inclusions' => "Roundtrip airfare\nRoundtrip airport transfer\n20kg check-in baggage and 10kg hand carry\nHotel accommodation\nTours and meals as per itinerary\nTravel insurance\nDaily tour guide\nFree e-visa processing",
                'exclusions' => "PH travel tax P1,800\nAirline taxes P2,000\nTipping fee P1,500\nSki experience P3,600\nFuel surcharge P3,300",
                'itinerary' => "Day 1 (breakfast, lunch, dinner): Arrival at Gimhae International Airport, breakfast box, Arte Museum Busan, Songdo Marine Cable Car (Air Cruise one way), Songdo Yonggung Suspension Bridge, Yongdusan Park (Busan Tower outview), Jagalchi Fish Market and BIFF Street\nDay 2 (breakfast, lunch, dinner): Elden Valley Ski Resort, ski experience (optional, +P3,700/pax with ski suit and equipment; excludes goggles, gloves, lift pass and ski walkway access), Korean Cultural Experience Center (kimchi DIY and hanbok), Gamcheon Culture Village\nDay 3 (breakfast, lunch, dinner): Cosmetic center and ginseng center, Haedong Yonggungsa Temple, Haeundae Blue Line Park Sky Capsule (one-way ticket included), Seomyeon Street\nDay 4 (breakfast, lunch): Red pine shop, Huinnyeoul Culture Village, Gwangbokdong Street, local product shop, transfer to airport\n\nFlights: LJ642 CRK-PUS 01:45-06:25 / LJ641 PUS-CRK 22:05-01:00+1.",
                'remarks' => 'Updated Oct. 2026.'.self::CONTACT,
                'departures' => [['2026-12-24', '2026-12-27'], ['2026-12-31', '2027-01-03']],
            ],
            [
                'title' => 'Korea Busan Winter (out of Clark)',
                'duration' => '4 Days / 3 Nights',
                'price_amount' => 39000,
                'image' => self::IMG.'2026 AMEGA BUSAN WINTER CLARK.jpg',
                'airfare_inclusion' => 'included',
                'hotel_name' => 'Ocean To You or similar class; L\'Art Hotel Gimpo or similar class',
                'description' => 'Winter in Busan, South Korea, flying out of Clark: Songdo cable car, Elden Valley ski resort, Gamcheon Culture Village and Haeundae Sky Capsule. From P39,000 per pax, with free e-visa processing.',
                'inclusions' => "Roundtrip airfare\n20kg check-in baggage and 10kg hand carry\nHotel accommodation\nTours and meals as per itinerary\nFree e-visa processing\nEnglish-speaking guide\nEntrance fees\nTravel insurance",
                'exclusions' => "PH travel tax P1,800\nAirline taxes P2,000\nTipping fee P1,500\nSki experience P3,600\nFuel surcharge P3,300",
                'itinerary' => "Day 1 (breakfast, lunch, dinner): Arrival at Gimhae International Airport, breakfast box, Arte Museum Busan, Songdo Marine Cable Car (Air Cruise one way), Songdo Yonggung Suspension Bridge, Yongdusan Park (Busan Tower outview), Jagalchi Fish Market and BIFF Street\nDay 2 (breakfast, lunch, dinner): Elden Valley Ski Resort, ski experience (optional, +USD55/pax with ski suit and equipment; excludes goggles, gloves, lift pass and ski walkway access), Korean Cultural Experience Center (kimchi DIY and hanbok), Gamcheon Culture Village\nDay 3 (breakfast, lunch, dinner): Cosmetic center and ginseng center, Haedong Yonggungsa Temple, Haeundae Blue Line Park Sky Capsule (one-way ticket included), Seomyeon Street\nDay 4 (breakfast, lunch): Red pine shop, ginseng center, N Seoul Tower (shuttle bus, no cable car), Insadong Street, Cheonggyecheon Stream, Gwanghwamun Square, Myeongdong Street\n\nFlights: LJ642 CRK-PUS 01:45-06:25 / LJ641 PUS-CRK 22:05-01:00+1.\nJanuary and February dates are +P6,000.",
                'remarks' => 'Rates updated 2026-2027.'.self::CONTACT,
                'departures' => [
                    ['2026-12-03', '2026-12-06'], ['2026-12-10', '2026-12-13'], ['2026-12-17', '2026-12-20'],
                    ['2027-01-07', '2027-01-10'], ['2027-01-14', '2027-01-17'], ['2027-01-21', '2027-01-24'],
                    ['2027-01-28', '2027-01-31'], ['2027-02-18', '2027-02-21'], ['2027-02-25', '2027-02-28'],
                ],
            ],
            [
                'title' => 'Korea Winter Heartfelt Experience (out of Clark)',
                'duration' => '6 Days / 4 Nights',
                'price_amount' => 788,
                'price_currency' => 'USD',
                'image' => self::IMG.'2026 AMEGA HEARTFELT WINTER OUT CLARK AERO K.jpg',
                'airfare_inclusion' => 'included',
                'description' => 'Seoul in winter, flying out of Clark on Aero K: N Seoul Tower, Gyeongbokgung Palace, Nami Island, a ski resort, Lotte World and the Painter\'s Hero show. From USD788 per pax. Guaranteed group e-visa.',
                'inclusions' => "Roundtrip airfare via Aero K Airlines, 20kg check-in baggage and 10kg hand carry\n4 nights hotel accommodation\nMeals as specified\nPrivate coach\nFully loaded tours\nEnglish-speaking tour guide\nFilipino tour escort\nHeartfelt Korea experience",
                'exclusions' => "Airline taxes\nKorean visa\nTravel insurance\nTipping\nPH travel tax (pay at the airport)",
                'itinerary' => "Day 1 (lunch): Departure from Clark, arrival at Cheongju International Airport. N Seoul Tower with Love Padlock Wall (no lift), Gyeongbokgung Royal Palace, transfer to hotel\nDay 2 (breakfast, lunch, dinner): Korea Seaweed Museum with hanbok wearing, Dumulmeori Park, Nami Island\nDay 3 (breakfast, lunch, dinner): Ski resort (optional ski experience), COEX Mall with Starfield Library, Lotte World\nDay 4 (breakfast, lunch, dinner): National Ginseng Gallery, cosmetic shop, Ikseondong Hanok Village, Hongdae Picasso Street, Painter's Hero show\nDay 5 (breakfast, lunch): Red Pine Gallery and amethyst factory, free time at Myeongdong Street and duty-free shop, transfer to airport, departure from Cheongju\nDay 6: Arrival in Clark",
                'remarks' => 'Updated Sep. 2026.'.self::CONTACT,
                'departures' => [
                    ['2026-12-21', '2026-12-26'], ['2026-12-22', '2026-12-27'], ['2026-12-23', '2026-12-28'],
                    ['2026-12-24', '2026-12-29'], ['2026-12-26', '2026-12-31'],
                ],
            ],
            [
                'title' => 'Korea All-In Pilgrimage Tour',
                'duration' => '6 Days / 4 Nights',
                'price_amount' => 46888,
                'image' => self::IMG.'2026 AMEGA SOKOR PILGRIMAGE.jpg',
                'airfare_inclusion' => 'included',
                'hotel_name' => 'Air Sky Hotel or Smart Hotel or similar',
                'description' => 'An all-in Catholic pilgrimage in Korea with a Filipino chaplain: the Kim Daegon shrines in Ansung, Haemi and Solmoe, Jeoldusan Martyrs\' Shrine, Seoul\'s Myeongdong Cathedral and Gyeongbokgung Palace. From P46,888 per pax.',
                'inclusions' => "Roundtrip airfare\nRoundtrip airport transfers\n4 nights hotel accommodation\nFilipino pilgrimage chaplain\nFilipino tour escort\nFull board meals\nEnglish-speaking guide\nEntrance fees",
                'exclusions' => "Personal expenses\nPH travel tax\nVisa processing fee\nCheck-in baggage\nTipping fee\nTravel insurance\nAll items and services not mentioned",
                'itinerary' => "Day 1 (snack): 5J188 19:35-00:55. Arrival at Incheon Airport, meet and greet with English-speaking guide, transfer to hotel\nDay 2 (breakfast, lunch, dinner): Ansung (Kim Daegon Church, Tomb of Kim Daegon), Mirinae Shrine, Haemi Martyr Shrine, Solmoe Shrine (stations of the cross, birthplace of Kim Daegon), Selmyeong Pilgrimage Site, move to Seoul\nDay 3 (breakfast, lunch, dinner): Jeoldusan Martyrs' Shrine, Saenamteo Catholic Church Martyrium, Eunpyeong Hanok Village\nDay 4 (breakfast, lunch, dinner): Ginseng museum, cosmetic duty-free shop, Gyeongbokgung Palace (hanbok wearing optional, USD15), Jongno Cathedral (Podocheong pilgrimage route), free shopping at Myeongdong\nDay 5 (breakfast, lunch, dinner): Myeongdong Cathedral, red pine store, Korea produce, jewel amethyst shop, Gimpo Hyundai Outlet, gimbap making, transfer to Incheon Airport\nDay 6: 5J187 02:15-05:40, departure from Incheon\n\nRates per pax: Jan 13-18, Feb 17-22 and Mar 17-22, 2027 P46,888; Apr 16-21, 2027 P51,888; May 14-19, 2027 P49,888.",
                'remarks' => 'Reservation fee P5,000, non-refundable, non-rebookable and non-reroutable. Balance payable in installments. Updated Sep. 2026.'.self::CONTACT,
                'departures' => [
                    ['2027-01-13', '2027-01-18'], ['2027-02-17', '2027-02-22'], ['2027-03-17', '2027-03-22'],
                    ['2027-04-16', '2027-04-21'], ['2027-05-14', '2027-05-19'],
                ],
            ],
            [
                'title' => 'Japan Osaka, Kyoto and Nara',
                'duration' => '5 Days / 4 Nights',
                'price_amount' => 1088,
                'price_currency' => 'USD',
                'image' => self::IMG.'2026-2027 AMEGA JAPAN OSAKA JW.jpg',
                'airfare_inclusion' => 'included',
                'description' => 'Osaka with day trips to Kyoto (Fushimi Inari, Kiyomizu, Arashiyama with a matcha and kimono experience) and Nara, plus a free day for Universal Studios Japan. From USD1,088 per pax, with a Filipino tour escort.',
                'inclusions' => "Roundtrip airfare via Cebu Pacific, 7kg hand carry\n4 nights hotel accommodation\nFully loaded tours\nPrivate coach\nMeals as specified: 4 breakfasts, 2 lunches, 2 dinners\nEnglish-speaking tour guide\nFilipino tour escort",
                'exclusions' => "Check-in baggage\nPH travel tax\nTipping\nTravel insurance\nJapan visa",
                'itinerary' => "Day 1: Departure from Manila, arrival in Osaka or Nagoya, transfer to hotel\nDay 2 (breakfast, lunch, dinner): Osaka to Kyoto. Fushimi Inari Shrine, Kiyomizu shopping street, Arashiyama Bamboo Grove with matcha and kimono experience\nDay 3 (breakfast, lunch, dinner): Osaka Castle photo stop, Nara Deer Park, Todai-ji Temple, Dotonbori and Shinsaibashi\nDay 4 (breakfast): Free time. Optional tour: Universal Studios Japan\nDay 5 (breakfast): Transfer to airport, departure from Osaka, arrival in Manila\n\nNovember and December 2026 dates are +USD100.",
                'remarks' => 'Rates updated 2026-2027.'.self::CONTACT,
                'departures' => [
                    ['2026-11-02', '2026-11-06'], ['2026-11-26', '2026-11-30'], ['2026-12-08', '2026-12-12'],
                    ['2026-12-17', '2026-12-21'], ['2026-12-25', '2026-12-29'], ['2027-02-11', '2027-02-15'],
                    ['2027-03-31', '2027-04-04'], ['2027-04-06', '2027-04-10'], ['2027-05-16', '2027-05-20'],
                    ['2027-06-08', '2027-06-12'], ['2027-07-14', '2027-07-18'],
                ],
            ],
            [
                'title' => 'Hong Kong Shop & Play',
                'duration' => '4 Days / 3 Nights',
                'price_amount' => 488,
                'price_currency' => 'USD',
                'image' => self::IMG.'2026 2027 AMEGA HK SHOP & PLAY NEW.jpg',
                'airfare_inclusion' => 'included',
                'hotel_name' => 'Nina Hotel Tsuen Wan West (5-star)',
                'has_breakfast' => true,
                'description' => 'Hong Kong at a 5-star hotel with a guided street-food walk, two free days for Disneyland, Lantau, Ocean Park or Macau, and a city tour up Victoria Peak. From USD488 per pax, quad sharing.',
                'inclusions' => "Roundtrip airfare via Cebu Pacific, 7kg hand carry\n3 nights hotel accommodation\nPrivate coach\nHotel breakfast\nGuided walking tour",
                'exclusions' => "PH travel tax\nTipping\nTravel insurance\nCheck-in baggage",
                'itinerary' => "Day 1: Departure from Manila, arrival in Hong Kong, hotel check-in, 1.5-hour English-guided walking tour with street food tasting\nDay 2 (breakfast): Free time, or optional Hong Kong Disneyland or Lantau tour\nDay 3 (breakfast): Free time, or optional Ocean Park or Macau day tour\nDay 4 (breakfast): Hong Kong city tour: Victoria Peak, Nan Lian Garden, Chi Lin Nunnery, souvenir shop, Wan Chai Harbourfront. Transfer to airport, departure for Manila\n\nRates per pax (twin / triple / quad):\nDec 22-25, 23-26, 25-28, 26-29 and 27-30, 2026: USD648 / 608 / 568\nFeb 12-15 and Feb 24-27, 2027: USD548 / 518 / 488\nMar 26-29, 2027: USD628 / 598 / 568\nApr 7-10, 2027: USD578 / 548 / 518\nApr 22-25 and Apr 28-May 01, 2027: USD608 / 578 / 548\nMay 20-23 and Jun 09-12, 2027: rates to be announced",
                'remarks' => 'Twin room 2 persons, triple 3, quad 4. Rates updated 2026-2027.'.self::CONTACT,
                'departures' => [
                    ['2026-11-27', '2026-11-30'], ['2026-12-22', '2026-12-25'], ['2026-12-23', '2026-12-26'],
                    ['2026-12-25', '2026-12-28'], ['2026-12-26', '2026-12-29'], ['2026-12-27', '2026-12-30'],
                    ['2027-02-12', '2027-02-15'], ['2027-02-24', '2027-02-27'], ['2027-03-26', '2027-03-29'],
                    ['2027-04-07', '2027-04-10'], ['2027-04-22', '2027-04-25'], ['2027-04-28', '2027-05-01'],
                    ['2027-05-20', '2027-05-23'], ['2027-06-09', '2027-06-12'],
                ],
            ],
            [
                'title' => 'Vietnam Da Nang, Hoi An and Hue',
                'duration' => '4 Days / 3 Nights',
                'price_amount' => 43888,
                'image' => self::IMG.'2026 AMEGA DANANG JW NEW.jpg',
                'airfare_inclusion' => 'included',
                'hotel_name' => 'Da Nang: 4-star deluxe beachfront hotel; Hoi An: #1-rated 5-star deluxe resort',
                'description' => 'A premium Vietnam tour with no compulsory buying and no detours: Ba Na Hills and the Golden Bridge, Hoi An\'s lantern boats and Hue\'s Imperial Citadel. From P43,888 per pax, with a Filipino tour escort.',
                'inclusions' => "Roundtrip airfare via Cebu Pacific, 7kg hand carry\n2 nights in Da Nang (4-star deluxe beachfront hotel)\n1 night in Hoi An (#1-rated 5-star hotel)\nFull board meals: 3 breakfasts, 3 lunches, 3 dinners\nPrivate coach\nFully loaded tours\nEnglish-speaking guide\nFilipino tour escort",
                'exclusions' => "PH travel tax\nTipping\nTravel insurance\nCheck-in baggage",
                'itinerary' => "Day 1: Departure from Manila, arrival in Da Nang, meet and greet at the airport, proceed to Da Nang city center\nDay 2 (breakfast, lunch, dinner): Linh Ung Pagoda and Lady Buddha statue, Ba Na Hills by cable car: Debay Wine Cellar, Loc Uyen Garden, Golden Bridge, Quan Am Pavilion, Monkey Garden, French Village, Fantasy Park. Back to Da Nang, Han Market, Dragon Bridge fire show\nDay 3 (breakfast, lunch, dinner): Hoi An Ancient Town, Cam Thanh ecological village, Bay Mau Coconut Forest basket boat race, Japanese Covered Bridge, Phuc Kien Assembly Hall, Hoi An lantern boat on the Thu Bon River\nDay 4 (breakfast, lunch, dinner): Transfer to Hue over the Hai Van Pass, Hue Imperial Citadel, Noon Gate, Thai Hoa Palace, dragon boat to Thien Mu, Emperor Minh Mang's Tomb, transfer to airport\n\nAdd-on to the P38,888 base rate per date: Dec 25-28 +P10,000; Jan 02-05, Feb 11-14 and Feb 23-27 +P5,000.",
                'remarks' => 'No compulsory buying. Rates updated 2026-2027.'.self::CONTACT,
                'departures' => [
                    ['2026-07-23', '2026-07-26'], ['2026-08-19', '2026-08-22'], ['2026-10-29', '2026-11-01'],
                    ['2026-11-27', '2026-11-30'], ['2026-12-25', '2026-12-28'], ['2027-01-02', '2027-01-05'],
                    ['2027-02-11', '2027-02-14'], ['2027-02-23', '2027-02-27'],
                ],
            ],
            [
                'title' => 'Vietnam Ha Long Bay and Hanoi with Luxury Cruise',
                'duration' => '4 Days / 3 Nights',
                'price_amount' => 38888,
                'image' => self::IMG.'2026 AMEGA HA LONG BAY NEW.jpg',
                'airfare_inclusion' => 'included',
                'hotel_name' => 'Overnight on the 5-star Ambassador Signature cruise, plus 2 nights hotel in Hanoi',
                'description' => 'Hanoi\'s Old Quarter and Train Street with an overnight on a 5-star luxury cruise in Ha Long Bay. No compulsory buying, no detours. From P38,888 per pax, with a Filipino tour escort.',
                'inclusions' => "Roundtrip airfare via Cebu Pacific, 7kg hand carry\n2 nights hotel accommodation\nOvernight on the Ambassador cruise (luxury cruise)\nMeals: 4 breakfasts, 3 lunches, 2 dinners\nPrivate coach\nFully loaded tours\nEnglish-speaking guide\nFilipino tour escort",
                'exclusions' => "PH travel tax\nTipping\nTravel insurance\nCheck-in baggage",
                'itinerary' => "Day 1 (breakfast, lunch, dinner): Departure from Manila. Tran Quoc Pagoda, Ho Chi Minh Complex, St. Joseph Cathedral, Old Quarter by electric cart, shopping at the Old Quarter and Dong Xuan Market\nDay 2 (breakfast, lunch, dinner): Ha Long Bay, embark the Ambassador Signature, excursion to Viet Hai Fishing Village, cooking demonstration with canapes, party on board\nDay 3 (breakfast, lunch): Tai chi on the sundeck or piano lounge, Dark and Bright Cave, back to Hanoi, Hanoi Train Street, egg coffee\nDay 4 (breakfast): Check out, transfer to airport, departure for Manila\n\nAdd-on to the base rate per date: Jan 08-12 +P2,000; Apr 6-10 +P3,000; other 2027 dates at the base rate.",
                'remarks' => 'No compulsory buying. Rates updated 2026-2027.'.self::CONTACT,
                'departures' => [
                    ['2026-11-27', '2026-11-30'], ['2027-01-08', '2027-01-12'], ['2027-02-10', '2027-02-14'],
                    ['2027-02-24', '2027-02-28'], ['2027-03-10', '2027-03-14'], ['2027-03-31', '2027-04-04'],
                    ['2027-04-06', '2027-04-10'], ['2027-04-07', '2027-04-11'], ['2027-04-21', '2027-04-25'],
                ],
            ],
            [
                'title' => 'Hong Kong via Clark',
                'duration' => '4 Days / 3 Nights',
                'price_amount' => 26088,
                'image' => self::IMG.'2026 AMEGA HK CLARK NEW.jpg',
                'airfare_inclusion' => 'included',
                'hotel_name' => 'Silka Far East Hotel',
                'has_breakfast' => true,
                'description' => '4 days in Hong Kong flying out of Clark, with a half-day city tour and a choice of free afternoon, Ocean Park or Hong Kong Disneyland. Guaranteed departure. From P26,088 per pax, twin/triple sharing.',
                'inclusions' => "Roundtrip airfare via Cebu Pacific, 7kg hand carry\nAirport terminal fee\nAir-conditioned transfers\n3 nights hotel accommodation\nDaily buffet breakfast\nCompulsory half-day city tour\nAfternoon Ocean Park or Disneyland tour, if availed",
                'exclusions' => "Philippine travel tax PHP1,620 (paid in full)\nCompulsory tipping P400/pax (paid in full)\nBaggage 20kg: PHP1,500/way\nInflight meals\nTravel insurance\nOther meals and expenses\nHotel security deposit, if any",
                'itinerary' => "Day 1: 5J150 Clark-Hong Kong 07:00-09:15. Arrival, transfer to hotel (check-in 3:00pm)\nDay 2 (breakfast): Compulsory morning city tour: Tin Hau and The School of Yaumatei Museum, West Kowloon Art Park, 1881 Heritage, jewelry/souvenir shop. Afternoon: Free & Easy (tour ends in Tsim Sha Tsui), Ocean Park with ticket and transfers, or Hong Kong Disneyland with ticket and transfers\nDay 3 (breakfast): Free day\nDay 4 (breakfast): Check out by 11am, free time, transfer to airport. 5J121 Hong Kong-Clark 22:35-00:35\n\nRates per pax, twin/triple (Free & Easy / with Ocean Park / with Disneyland):\nDec 28-31, 2026: P27,088 / P29,388 / P34,188\nJan 15-18, Jan 22-25 and Jan 29-Feb 01, 2027: P26,588 / P28,888 / P33,688\nFeb 05-08, 2027: P29,088 / P31,388 / P36,188\nFeb 19-22, 2027: P28,588 / P30,888 / P35,688\nFeb 26-Mar 01, 2027: P26,088 / P28,388 / P33,188\nSneak-in: P18,088 / P20,388 / P25,188. Single room supplement P4,900.",
                'remarks' => 'Guaranteed departure. A non-refundable deposit of P5,000 per person secures your slot. Cancellation: more than 15 days before departure, deposits are non-refundable; 1-15 days before departure or no-show, 100% of full payment is non-refundable. Rates may change due to currency fluctuations, airfare adjustments or hotel availability.'.self::CONTACT,
                'departures' => [
                    ['2026-12-04', '2026-12-07'], ['2026-12-28', '2026-12-31'], ['2027-01-15', '2027-01-18'],
                    ['2027-01-22', '2027-01-25'], ['2027-01-29', '2027-02-01'], ['2027-02-05', '2027-02-08'],
                    ['2027-02-19', '2027-02-22'], ['2027-02-26', '2027-03-01'],
                ],
            ],
            [
                'title' => 'Hong Kong Buy 1 Get 1 Free with Disneyland (December 2026)',
                'duration' => '3 Days / 2 Nights',
                'price_amount' => 619,
                'price_currency' => 'USD',
                'image' => self::IMG.'2026 AMEGA HK B1T1.jpg',
                'airfare_inclusion' => 'included',
                'hotel_name' => 'Rambler Oasis or similar class',
                'description' => 'Buy 1, get 1 free: 3 days in Hong Kong with a free Hong Kong Disneyland ticket, a half-day city tour and a Victoria Harbour water taxi. USD619 for 2 pax.',
                'inclusions' => "Roundtrip airfare via Greater Bay Airlines\n1pc 20kg check-in luggage\n2 nights hotel accommodation in Rambler Oasis or similar class\nOutside breakfast\nCompulsory half-day Hong Kong city tour\nFree Disney ticket with roundtrip SIC transfer\nRoundtrip SIC airport transfer",
                'exclusions' => "Airline taxes, PH tax, LI: USD130/pax (subject to change, collected in Manila)\nCompulsory tipping USD7 or HKD50/pax (pay in Hong Kong)\nOptional tours\nOther costs not stated in the inclusions",
                'itinerary' => "Day 1: HB MNL-HKG 03:15-06:00. Pick-up at 08:00 at Arrival Hall A, pole no. 1 and 2, transfer to hotel (check-in 15:00), free time\nDay 2 (breakfast): Compulsory Hong Kong city tour: Avenue of Stars, jewelry and souvenir shop, 12:30 water taxi for a 45-minute trip around Victoria Harbour (if suspended, West Kowloon Cultural District instead: Hong Kong Palace Museum and M+ outside photos, Art Park). Afternoon at Disneyland until the fireworks, transfer back to hotel\nDay 3 (breakfast): Free time, check out at 12:00, evening transfer to airport. HB HKG-MNL 23:30-01:40\n\nDec 23-25, 26-28, 27-29, 29-31 and Dec 30-Jan 01 are +USD50/pax.",
                'remarks' => 'Rates updated 2026.'.self::CONTACT,
                'departures' => [
                    ['2026-12-05', '2026-12-07'], ['2026-12-06', '2026-12-08'], ['2026-12-08', '2026-12-10'],
                    ['2026-12-09', '2026-12-11'], ['2026-12-12', '2026-12-14'], ['2026-12-13', '2026-12-15'],
                    ['2026-12-15', '2026-12-17'], ['2026-12-16', '2026-12-18'], ['2026-12-19', '2026-12-21'],
                    ['2026-12-20', '2026-12-22'], ['2026-12-22', '2026-12-24'], ['2026-12-23', '2026-12-25'],
                    ['2026-12-26', '2026-12-28'], ['2026-12-27', '2026-12-29'], ['2026-12-29', '2026-12-31'],
                    ['2026-12-30', '2027-01-01'],
                ],
            ],
            [
                'title' => 'Hong Kong Buy 1 Get 1 Free with Disneyland (January to March 2027)',
                'duration' => '3 Days / 2 Nights',
                'price_amount' => 619,
                'price_currency' => 'USD',
                'image' => self::IMG.'2027 AMEGA HK B1T1.jpg',
                'airfare_inclusion' => 'included',
                'hotel_name' => 'Rambler Oasis or similar class',
                'description' => 'Buy 1, get 1 free: 3 days in Hong Kong with a free Hong Kong Disneyland ticket, a half-day city tour and a Victoria Harbour water taxi. USD619 for 2 pax.',
                'inclusions' => "Roundtrip airfare via Greater Bay Airlines\n1pc 20kg check-in luggage\n2 nights hotel accommodation in Rambler Oasis or similar class\nOutside breakfast\nCompulsory half-day Hong Kong city tour\nFree Disney ticket with roundtrip SIC transfer\nRoundtrip SIC airport transfer",
                'exclusions' => "Airline taxes, PH tax, LI: USD130/pax (subject to change, collected in Manila)\nCompulsory tipping USD7 or HKD50/pax (pay in Hong Kong)\nOptional tours\nOther costs not stated in the inclusions",
                'itinerary' => "Day 1: HB MNL-HKG 03:15-06:00. Pick-up at 08:00 at Arrival Hall A, pole no. 1 and 2, transfer to hotel (check-in 15:00), free time\nDay 2 (breakfast): Compulsory Hong Kong city tour: Avenue of Stars, jewelry and souvenir shop, 12:30 water taxi for a 45-minute trip around Victoria Harbour (if suspended, West Kowloon Cultural District instead: Hong Kong Palace Museum and M+ outside photos, Art Park). Afternoon at Disneyland until the fireworks, transfer back to hotel\nDay 3 (breakfast): Free time, check out at 12:00, evening transfer to airport. HB HKG-MNL 23:30-01:40\n\nFeb 03-05, 06-08 and 07-09 are +USD50/pax.",
                'remarks' => 'Rates updated 2027.'.self::CONTACT,
                'departures' => array_map(fn (string $d) => [$d, CarbonImmutable::parse($d)->addDays(2)->toDateString()], [
                    '2027-01-02', '2027-01-03', '2027-01-05', '2027-01-06', '2027-01-09', '2027-01-10', '2027-01-12', '2027-01-13',
                    '2027-01-16', '2027-01-17', '2027-01-19', '2027-01-20', '2027-01-23', '2027-01-24', '2027-01-26', '2027-01-27',
                    '2027-01-30', '2027-01-31', '2027-02-02', '2027-02-03', '2027-02-06', '2027-02-07', '2027-02-09', '2027-02-10',
                    '2027-02-13', '2027-02-14', '2027-02-16', '2027-02-17', '2027-02-20', '2027-02-21', '2027-02-23', '2027-02-24',
                    '2027-02-27', '2027-02-28', '2027-03-02', '2027-03-03', '2027-03-06', '2027-03-07', '2027-03-09', '2027-03-10',
                    '2027-03-13', '2027-03-14', '2027-03-16', '2027-03-17', '2027-03-20', '2027-03-21', '2027-03-23', '2027-03-24',
                ]),
            ],
            [
                'title' => 'China Beijing and Shanghai via Philippine Airlines',
                'duration' => '6 Days / 5 Nights',
                'price_amount' => 799,
                'price_currency' => 'USD',
                'image' => self::IMG.'2026 AMEGA NIHAO BEIJING CHINA NEW.jpg',
                'airfare_inclusion' => 'included',
                'hotel_name' => '5-star hotel in Beijing; Holiday Inn or similar 4-star in Shanghai',
                'description' => 'China\'s top two cities: the Great Wall, Forbidden City and Temple of Heaven in Beijing, then the bullet train to Shanghai for the Bund. Guaranteed departure. From USD799 per pax.',
                'inclusions' => "International roundtrip air ticket on China Eastern or Philippine Airlines\n23kg roundtrip check-in baggage and 7kg baggage allowance\nEnglish-speaking tour guide\nMeals as listed\n5 nights hotel accommodation with breakfast\nPrivate transfers with English-speaking tour guide\nBeijing-Shanghai bullet train one-way ticket",
                'exclusions' => "PH travel tax PHP1,620/pax (pay at the airport)\nTips for driver and tour guide USD5/pax/day (collected in advance)\nSingle supplement USD189/pax\nTravel insurance\nPersonal expenses (telephone calls, mini bar, etc.)\nAdditional fuel surcharge USD22/pax roundtrip (subject to change)\nGroup visa fee USD40/pax",
                'itinerary' => "Day 1 (lunch, dinner): PR358 MNL-PEK 06:55-11:55. Temple of Heaven, free shopping and night market at Wangfujing Street, tea shop. 5-star hotel in Beijing\nDay 2 (breakfast, lunch, dinner): Great Wall, China traditional clothes wearing, Bird's Nest and Water Cube outlook, jewelry shop and jade shop (at least 2 hours each). Optional: Chinese acrobatic show USD50/pax\nDay 3 (breakfast, lunch, dinner): Forbidden City, Tiananmen Square, medicine shop (at least 2 hours), free shopping at Qianmen Street\nDay 4 (breakfast, dinner): High-speed rail to Shanghai, the Bund and Oriental Pearl outlook, the world's largest Starbucks flagship store, Nanjing Road. 4-star Holiday Inn or similar\nDay 5 (breakfast): Free and easy. Optional: Shanghai Disney with fireworks USD120/pax (ticket, 2-way transfer, tour guide assistance)\nDay 6 (breakfast): Florentia Village shopping (earlier batches), fly back to Manila (PR337 PVG-MNL 16:00-19:50 or PR339 PVG-MNL 10:50-14:45)\n\nRates per pax: Dec 08-13 and Dec 15-20 USD799; Dec 25-30 USD1,099; Dec 27-Jan 01 USD999.\nChild with bed same as adult; child (0-12) without bed less USD50/pax. Group visa: passport bio page with signature page and a 1.5\" x 2\" photo with a white background. Not for incentive tours or student groups.",
                'remarks' => 'Guaranteed departure.'.self::CONTACT,
                'departures' => [
                    ['2026-12-01', '2026-12-06'], ['2026-12-08', '2026-12-13'], ['2026-12-15', '2026-12-20'],
                    ['2026-12-25', '2026-12-30'], ['2026-12-27', '2027-01-01'],
                ],
            ],
            [
                'title' => 'Japan Tokyo Christmas All-In (out of Clark)',
                'duration' => '5 Days / 4 Nights',
                'price_amount' => 78888,
                'image' => self::IMG.'2026 AMEGA TOKYO 5D4N XMAS NEW.jpg',
                'airfare_inclusion' => 'included',
                'hotel_name' => 'The Qube Hotel Chiba or similar (4-star)',
                'description' => 'All-in 5 days in Tokyo flying out of Clark, over Christmas or Holy Week: Asakusa, Odaiba, Shibuya, Oshino Hakkai and Gotemba Outlet. From P78,888 per pax. Guaranteed Japan e-group visa application slots (terms and conditions apply).',
                'inclusions' => "Roundtrip airfare via Cebu Pacific with 7kg carry-on baggage\n4 nights hotel accommodation (The Qube Hotel Chiba or similar)\nPrivate bus transfer with English-speaking tour guide\nSightseeing tours as specified, all entrance fees needed\n1 bottle of water per pax a day\n4 breakfasts, 2 lunches and 3 dinners",
                'exclusions' => "Personal expenses\nTravel insurance\nGuide tip USD5/pax/day\nJapan visa fee (individual PHP3,000, group e-visa/multiple entry PHP3,500)\nCheck-in baggage 20kg roundtrip: PHP3,200\nPH travel tax PHP1,620 (at the airport)\nSingle supplement PHP20,000",
                'itinerary' => "Day 1 (dinner): 5J5068 CRK-NRT 04:55-10:25. Arrival at Narita Airport, transfer to Tokyo, Asakusa (Sensoji Temple and Nakamise Street), Sumida Park and Tokyo Sky Tree (photostop), dinner, hotel check-in\nDay 2 (breakfast, lunch, dinner): Odaiba Seaside Park (Gundam statue only), Shibuya Junction, Hachiko statue, lunch, Shinjuku, dinner\nDay 3 (breakfast, lunch, dinner): Oshino Hakkai until 12:30, lunch, Gotemba Outlet (shopping), dinner\nDay 4 (breakfast): Free day, meals on your own. Optional tour: Disneyland or DisneySea\nDay 5 (breakfast): Transfer to Narita International Airport. 5J5069 NRT-CRK 11:15-03:15\n\nRates per pax: Dec 23-27, 2026 P80,888 (Christmas); Mar 25-29, 2027 P78,888 (Holy Week).\nInfant (23 months and below) P10,000. Child without bed (6 and below) P65,888.\nItinerary may change due to traffic or weather.",
                'remarks' => 'Reservation fee P15,000, non-refundable and non-reroutable. Balance payable in installments.'.self::CONTACT,
                'departures' => [['2026-12-23', '2026-12-27'], ['2027-03-25', '2027-03-29']],
            ],
            [
                'title' => 'Japan Tokyo and Mt. Fuji',
                'duration' => '5 Days / 4 Nights',
                'price_amount' => 1088,
                'price_currency' => 'USD',
                'image' => self::IMG.'2026 AMEGA TOKYO OSAKA.jpg',
                'airfare_inclusion' => 'included',
                'description' => 'Tokyo\'s Asakusa, Sky Tree, Imperial Palace and Shibuya, a day at the Mt. Fuji viewing area and Oshino Hakkai, and a free day for Tokyo Disneyland or DisneySea. From USD1,088 per pax. Japan e-group visa guaranteed (terms and conditions apply).',
                'inclusions' => "Roundtrip airfare via Cebu Pacific, 7kg hand carry\n4 nights hotel accommodation\nFully loaded tours\nPrivate coach\nMeals as specified: 4 breakfasts, 2 lunches, 2 dinners\nEnglish-speaking tour guide\nFilipino tour escort",
                'exclusions' => "PH travel tax\nTipping\nTravel insurance\nCheck-in baggage",
                'itinerary' => "Day 1: Departure from Manila, arrival in Tokyo, transfer to hotel\nDay 2 (breakfast, lunch, dinner): Asakusa Senso-ji, Nakamise Street, Sky Tree and Imperial Palace photostops, duty-free shop, Shibuya Crossing, Hachiko statue\nDay 3 (breakfast, lunch, dinner): Mt. Fuji viewing area, Oshino Hakkai villages, earthquake museum shop, Gotemba Factory Outlet\nDay 4 (breakfast): Free time, or optional Disneyland or DisneySea\nDay 5 (breakfast): Transfer to airport, arrival in Manila\n\nDec 21-25 +USD300; Dec 24-28 and Dec 25-29 +USD500. The same flyer's Osaka option is listed as Japan Osaka, Kyoto and Nara.",
                'remarks' => 'Rates updated 2026-2027.'.self::CONTACT,
                'departures' => [
                    ['2026-12-21', '2026-12-25'], ['2026-12-24', '2026-12-28'], ['2026-12-25', '2026-12-29'],
                    ['2027-02-11', '2027-02-15'], ['2027-03-23', '2027-03-27'], ['2027-03-27', '2027-03-31'],
                    ['2027-03-30', '2027-04-03'], ['2027-03-31', '2027-04-04'], ['2027-04-08', '2027-04-12'],
                    ['2027-04-22', '2027-04-26'], ['2027-05-27', '2027-05-31'], ['2027-06-10', '2027-06-14'],
                ],
            ],
            [
                'title' => 'Japan Tokyo to Osaka with Disney and Universal Studios',
                'duration' => '6 Days / 5 Nights',
                'price_amount' => 1888,
                'price_currency' => 'USD',
                'image' => self::IMG.'2026 AMEGA TOKYO TO OSAKA.jpg',
                'airfare_inclusion' => 'included',
                'description' => 'Tokyo to Osaka by way of Mt. Fuji, Gifu and Kyoto, with entrance to Tokyo Disneyland or DisneySea and Universal Studios Japan included. From USD1,888 per pax. Japan e-group visa guaranteed (terms and conditions apply).',
                'inclusions' => "Roundtrip airfare via Cebu Pacific, 7kg hand carry\n5 nights hotel accommodation\nPrivate coach\nFull board meals\nFully loaded tours\nUniversal Studios Japan entrance\nTokyo Disneyland or DisneySea entrance\nEnglish-speaking tour guide\nFilipino tour escort",
                'exclusions' => "PH travel tax\nTipping\nTravel insurance\nCheck-in baggage\nJapan visa",
                'itinerary' => "Day 1 (dinner): Departure from Manila, arrival in Tokyo. Shibuya Crossing and Hachiko statue, Odaiba Tokyo Bay and Statue of Liberty (if time permits)\nDay 2 (breakfast): Tokyo Disneyland or DisneySea\nDay 3 (breakfast, lunch, dinner): Asakusa and Nakamise Shopping Street, Tokyo Skytree photostop, proceed to the Mt. Fuji area\nDay 4 (breakfast, lunch, dinner): Gotemba Factory Outlet, Oshino Hakkai photostop, proceed to Gifu\nDay 5 (breakfast, lunch, dinner): Kyoto: Arashiyama Bamboo Forest and Fushimi Inari Shrine. Osaka: Shinsaibashi and Dotonbori\nDay 6 (breakfast): Osaka Castle, Universal Studios Japan, transfer to airport\n\nDec 23-28 and Dec 24-29, 2026 are +USD500. 2027 dates fly via Cebu Pacific (5J).",
                'remarks' => 'Rates updated 2026-2027.'.self::CONTACT,
                'departures' => [
                    ['2026-11-25', '2026-12-02'], ['2026-12-23', '2026-12-28'], ['2026-12-24', '2026-12-29'],
                    ['2027-02-09', '2027-02-14'], ['2027-02-24', '2027-03-01'], ['2027-03-31', '2027-04-05'],
                    ['2027-04-01', '2027-04-06'], ['2027-04-09', '2027-04-14'], ['2027-04-15', '2027-04-20'],
                    ['2027-05-06', '2027-05-11'], ['2027-06-10', '2027-06-15'],
                ],
            ],
            [
                'title' => 'Vietnam Da Nang, Hoi An, Hue and Incense Village',
                'duration' => '4 Days / 3 Nights',
                'price_amount' => 43888,
                'image' => self::IMG.'2026 AMEGA VIETNAM DANANG INCENSE VILLAGE FRONT.jpg',
                'airfare_inclusion' => 'included',
                'hotel_name' => 'Da Nang: 4-star deluxe beachfront hotel; Hoi An: #1-rated 5-star deluxe resort',
                'description' => 'A premium Vietnam tour with no compulsory buying and no detours: Hue\'s Imperial Citadel and the Thuy Xuan Incense Village, Ba Na Hills and the Golden Bridge, and Hoi An\'s lantern boats. From P43,888 per pax, with a Filipino tour escort.',
                'inclusions' => "Roundtrip airfare via Cebu Pacific, 7kg hand carry\n2 nights in Da Nang (4-star deluxe beachfront hotel)\n1 night in Hoi An (#1-rated 5-star hotel)\nFull board meals: 3 breakfasts, 3 lunches, 3 dinners\nPrivate coach\nFully loaded tours\nEnglish-speaking guide\nFilipino tour escort",
                'exclusions' => "PH travel tax\nTipping\nTravel insurance\nCheck-in baggage",
                'itinerary' => "Day 1: Departure from Manila, arrival in Da Nang, meet and greet at the airport, proceed to Da Nang city center\nDay 2 (breakfast, lunch, dinner): Han Market, Hai Van Pass, Thuy Xuan Incense Village, Hue Imperial Citadel, Noon Gate and Thai Hoa Palace, back to Da Nang\nDay 3 (breakfast, lunch, dinner): Linh Ung Pagoda and Lady Buddha statue, Ba Na Hills by cable car: Debay Wine Cellar, Loc Uyen Garden, Golden Bridge, Quan Am Pavilion, Monkey Garden, French Village, Fantasy Park. Drive to Hoi An, lantern boat on the Thu Bon River\nDay 4 (breakfast, lunch, dinner): Hoi An Ancient Town, Cam Thanh ecological village, Bay Mau Coconut Forest basket boat race, Japanese Covered Bridge, Phuc Kien Assembly Hall, last-minute shopping, transfer to airport\n\nAdd-on to the P38,888 base rate per date: Dec 25-28 +P10,000; Jan 02-05, Feb 11-14 and Feb 23-27 +P5,000.",
                'remarks' => 'No compulsory buying. Rates updated 2026-2027.'.self::CONTACT,
                'departures' => [
                    ['2026-12-25', '2026-12-28'], ['2027-01-02', '2027-01-05'], ['2027-02-11', '2027-02-14'],
                    ['2027-02-23', '2027-02-27'],
                ],
            ],
            [
                'title' => 'Korea Winter Season (Seoul, Nami Island and Everland)',
                'duration' => '5 Days / 4 Nights',
                'price_amount' => 36800,
                'image' => self::IMG.'2026 AMEGA WINTER NEW NEW.jpg',
                'airfare_inclusion' => 'included',
                'hotel_name' => 'Smart Hotel or Marina Bay Hotel or similar',
                'description' => 'Winter in Korea with a group e-visa: Petite France, a ski tour at Elysian, Nami Island by ferry, N Seoul Tower, Everland\'s seasonal parade and Gyeongbokgung Palace. From P36,800 per pax, full board.',
                'inclusions' => "Roundtrip airfare\nRoundtrip airport transfers\n4 nights hotel accommodation\nDaily guided tours with English-speaking guide\nFull board meals\nAdmission tickets as stated",
                'exclusions' => "PH travel tax\nVisa processing\nCheck-in baggage\nTipping to guide USD5/day\nTravel insurance",
                'itinerary' => "Day 1 (snack): 5J188 MNL-ICN 19:35-00:45. Arrival at Incheon Airport, meet and greet with English-speaking guide, transfer to hotel\nDay 2 (breakfast, lunch, dinner): Petite France culture village, ski tour at Elysian Ski Resort (optional USD45 with ski clothes, shoes and equipment), Nami Island by ferry\nDay 3 (breakfast, lunch, dinner): N Seoul Tower with love locks (cable car optional, USD25), COEX Starfield Library and Star Garden, Everland Theme Park with seasonal parade (all-day pass included)\nDay 4 (breakfast): Ginseng museum, cosmetic duty-free shop, Gyeongbokgung Palace (hanbok wearing optional, USD15), Shilla duty-free shop, free shopping at Myeongdong\nDay 5 (breakfast, lunch, dinner): Red pine store, Korea produce jewel amethyst shop, gimbap making, Gimpo Hyundai Outlet, transfer to Incheon Airport. 5J187 ICN-MNL 02:15-05:40\n\nRates per pax: Dec 05-10, 09-14, 11-16, 17-22 and 25-30 P38,300; Dec 10-15 P38,800; Dec 12-17 and 22-27 P37,800; Dec 16-21, 18-23 and 26-31 P36,800; Dec 21-26 P39,800; Dec 23-28 P37,300; Dec 24-29 P39,300; Dec 27-Jan 01 P42,800; Dec 28-Jan 02 P41,800; Dec 29-Jan 03 P42,300; Dec 30-Jan 04 P43,800; Dec 31-Jan 05 P41,300.\nChild (2-6) less P5,000. Infant (23 months and below) P9,000. Single supplement +P10,000.",
                'remarks' => 'Reservation fee P5,000, non-refundable, non-rebookable and non-reroutable. Balance payable in installments. Groups run with 10-40 pax; if fewer than 10, payments are refundable or can move to another date.'.self::CONTACT,
                'departures' => [
                    ['2026-12-02', '2026-12-07'], ['2026-12-04', '2026-12-09'], ['2026-12-05', '2026-12-10'],
                    ['2026-12-09', '2026-12-14'], ['2026-12-10', '2026-12-15'], ['2026-12-11', '2026-12-16'],
                    ['2026-12-12', '2026-12-17'], ['2026-12-16', '2026-12-21'], ['2026-12-17', '2026-12-22'],
                    ['2026-12-18', '2026-12-23'], ['2026-12-21', '2026-12-26'], ['2026-12-22', '2026-12-27'],
                    ['2026-12-23', '2026-12-28'], ['2026-12-24', '2026-12-29'], ['2026-12-25', '2026-12-30'],
                    ['2026-12-26', '2026-12-31'], ['2026-12-27', '2027-01-01'], ['2026-12-28', '2027-01-02'],
                    ['2026-12-29', '2027-01-03'], ['2026-12-30', '2027-01-04'], ['2026-12-31', '2027-01-05'],
                ],
            ],
            [
                'title' => 'China Avatar Zhangjiajie via China Southern',
                'duration' => '5 Days / 4 Nights',
                'price_amount' => 938,
                'price_currency' => 'USD',
                'image' => self::IMG.'2026 AMEGA WO AI NI CHINA NEW.jpg',
                'airfare_inclusion' => 'included',
                'description' => 'Zhangjiajie\'s "Avatar" mountains with no compulsory shopping and no forced optional tours: Tianzi Mountain, Yuanjiajie, the Grand Canyon Glass Bridge and Tianmen Mountain. From USD938 per pax (Dec 06-10, 20+ pax). Guaranteed group visa (terms and conditions apply).',
                'inclusions' => "Roundtrip airfare via China Southern Airlines\n23kg check-in baggage with 5kg hand carry\n4 nights in a local 4-star hotel (twin sharing)\nMeals as specified\nFully loaded tours\nPrivate coach\nDaily bottled water\nEnglish-speaking tour guide\nEntrance fees as per itinerary",
                'exclusions' => "PH travel tax\nTipping\nTravel insurance\nChina group visa",
                'itinerary' => "Day 1 (meals on board): Departure from Manila, arrival at Guangzhou International Airport, connecting flight to Changsha, transfer to Changde\nDay 2 (breakfast, lunch, dinner): Zhangjiajie city tour, Zhangjiajie National Forest Park, Tianzi Mountain with cable car, Imperial Brush Peak, Fairy Scattering Flowers, Helong Park, West Sea viewing platform, Yuanjiajie Scenic Area, Enchanting Terrace, First Bridge Under Heaven, Hallelujah Mountain\nDay 3 (breakfast, lunch, dinner): Grand Canyon Glass Bridge, photo stop at 72 Wonder Towers\nDay 4 (breakfast, lunch, dinner): Tusi City, Tianmen Mountain with cable car and Tianmen Cave, Guigu Plank Road and Glass Plank Road\nDay 5 (breakfast, meals on board): Departure from Changsha, connecting flight in Guangzhou, arrival in Manila\n\nRates per pax: 20+ pax USD888; 15+ pax USD938; 10+ pax USD988. Dec 06-10 is +USD50. Minimum 10 pax to run the tour.",
                'remarks' => 'No compulsory shopping. Minimum 10 pax.'.self::CONTACT,
                'departures' => [['2026-12-06', '2026-12-10']],
            ],
            [
                'title' => 'Japan Fukuoka All-In',
                'duration' => '5 Days / 4 Nights',
                'price_amount' => 75888,
                'image' => self::IMG.'2026-2027 AMEGA FUKUOKA NEW.jpg',
                'airfare_inclusion' => 'included',
                'hotel_name' => 'THE358 Umi Hotel or similar (4-star)',
                'description' => 'All-in 5 days in Fukuoka and Kyushu: Dazaifu Temple, Yufuin Floral Village, Beppu\'s Umi Jigoku, the frog temple, Tosu Premium Outlet and the Couple Stones. From P75,888 per pax. Guaranteed Japan e-group visa application slots (terms and conditions apply).',
                'inclusions' => "Roundtrip airfare via Cebu Pacific with 7kg carry-on baggage\n4 nights hotel accommodation (THE358 Umi Hotel or similar)\nPrivate bus transfer with English-speaking tour guide\nSightseeing tours as specified, all entrance fees needed\n1 bottle of water per pax a day\n4 breakfasts, 2 lunches and 3 dinners",
                'exclusions' => "Personal expenses\nTravel insurance\nGuide tip USD5/pax/day\nJapan visa fee (individual PHP3,000, group e-visa/multiple entry PHP3,500)\nCheck-in baggage 20kg roundtrip: PHP3,200\nPH travel tax PHP1,620 (at the airport)",
                'itinerary' => "Day 1: 5J922 MNL-FUK 14:05-19:00. Arrival at Fukuoka Airport, transfer to hotel\nDay 2 (breakfast, lunch, dinner): Dazaifu Temple, lunch, Yufuin Floral Village, Beppu Umi Jigoku, dinner\nDay 3 (breakfast, lunch, dinner): Nyorinji Temple (frog temple), lunch, Tosu Premium Outlet, dinner\nDay 4 (breakfast): Free day, meals on your own\nDay 5 (breakfast, lunch): Ichiran no Mori Otoshima / inbound cooperation shops, lunch, Sakurai Futamigaura Couple Stones, Canal City Hakata, depart to Fukuoka Airport\n\nRates per pax: Dec 19-23, 2026 P75,888; Dec 26-30, 2026 P82,888 (Rizal Day); Mar 24-28, 2027 P80,888 (Holy Week).\nChild without bed (6 and below): P60,888 / P65,888 / P62,888. Single supplement: P15,000 / P20,000 / P20,000. Infant (23 months and below) P10,000.\nItinerary may change due to traffic or weather.",
                'remarks' => 'Reservation fee P15,000, non-refundable and non-reroutable. Balance payable in installments.'.self::CONTACT,
                'departures' => [['2026-12-19', '2026-12-23'], ['2026-12-26', '2026-12-30'], ['2027-03-24', '2027-03-28']],
            ],
            [
                'title' => 'Japan Osaka All-In',
                'duration' => '5 Days / 4 Nights',
                'price_amount' => 75888,
                'image' => self::IMG.'2026-2027 AMEGA OSAKA NEW.jpg',
                'airfare_inclusion' => 'included',
                'hotel_name' => 'Crystal EXE Hotel or similar (4-star)',
                'description' => 'All-in 5 days in Osaka with Kobe Port, Osaka Castle, Nara Park, Arashiyama and Fushimi Inari, and a free day for Universal Studios Japan. From P75,888 per pax. Guaranteed Japan e-group visa application slots (terms and conditions apply).',
                'inclusions' => "Roundtrip airfare via Cebu Pacific with 7kg carry-on baggage\n4 nights hotel accommodation (Crystal EXE Hotel or similar)\nPrivate bus transfer with English-speaking tour guide\nSightseeing tours as specified, all entrance fees needed\n1 bottle of water per pax a day\n4 breakfasts, 2 lunches and 3 dinners",
                'exclusions' => "Personal expenses\nTravel insurance\nGuide tip USD5/pax/day\nJapan visa fee (individual PHP3,000, group e-visa/multiple entry PHP3,500)\nCheck-in baggage 20kg roundtrip: PHP3,200\nPH travel tax PHP1,620 (at the airport)",
                'itinerary' => "Day 1: 5J828 MNL-KIX 13:10-18:20. Arrival at Kansai Airport, transfer to hotel\nDay 2 (breakfast, lunch, dinner): Kobe Port, Katsuo-ji, lunch, Osaka Castle, Shinsaibashi, dinner\nDay 3 (breakfast, lunch, dinner): Nara Park, lunch, Arashiyama Bamboo Street, Fushimi Inari Shrine\nDay 4 (breakfast): Free day, meals on your own. Optional tour: Universal Studios Japan\nDay 5 (breakfast, lunch): Rinku Premium Outlet, lunch, Kansai International Airport. 5J827 KIX-MNL 19:35-23:10\n\nRate per pax: Apr 07-11, 2027 P75,888 (Day of Valor). Child without bed (6 and below) P60,000. Single supplement P20,000. Infant (23 months and below) P10,000.\nItinerary may change due to traffic or weather.",
                'remarks' => 'Reservation fee P15,000, non-refundable and non-reroutable. Balance payable in installments.'.self::CONTACT,
                'departures' => [['2026-11-26', '2026-11-30'], ['2027-04-07', '2027-04-11']],
            ],
            [
                'title' => 'Japan Golden Route Tokyo to Osaka All-In (Holy Week 2027)',
                'duration' => '6 Days / 5 Nights',
                'price_amount' => 95888,
                'image' => self::IMG.'2027 AMEGA JAPAN GOLDEN ROUTE.jpg',
                'airfare_inclusion' => 'included',
                'hotel_name' => 'Qube Hotel Chiba, Spring Sunny Hotel Nagoya Tokoname Ekimae, Shin Osaka Washington Hotel Plaza, Dotonbori Crystal EXE or similar (4-star)',
                'description' => 'All-in Golden Route over Holy Week 2027: Tokyo, Mt. Fuji\'s 5th station, Kyoto, Nara and Osaka. P95,888 per pax. Guaranteed Japan e-group visa application slots (terms and conditions apply).',
                'inclusions' => "Roundtrip airfare via Cebu Pacific with 7kg carry-on baggage\n5 nights hotel accommodation (4-star)\nPrivate bus transfer with English-speaking tour guide\nSightseeing tours as specified, all entrance fees needed\n1 bottle of water per pax a day\n5 breakfasts, 4 lunches and 3 dinners",
                'exclusions' => "Personal expenses\nTravel insurance\nGuide tip USD5/pax/day\nJapan visa fee (individual PHP3,000, group e-visa/multiple entry PHP3,500)\nCheck-in baggage 20kg roundtrip: PHP3,200\nPH travel tax PHP1,620 (at the airport)\nSingle supplement PHP24,000",
                'itinerary' => "Day 1: 5J5056 MNL-NRT 12:15-18:00. Arrival at Narita Airport, transfer to hotel\nDay 2 (breakfast, lunch, dinner): Asakusa Temple and Nakamise Street, Sumida River, Ueno Park, lunch, Shinjuku/Shibuya, dinner at hotel\nDay 3 (breakfast, lunch, dinner): Mt. Fuji 5th station / Oshino Hakkai, lunch, Gotemba Outlet (1 hour), dinner at hotel\nDay 4 (breakfast, lunch, dinner): Kiyomizu, lunch, Fushimi Inari Shrine, Nara Park, dinner\nDay 5 (breakfast): Free day, meals on your own. Optional tour: Universal Studios Japan\nDay 6 (breakfast, lunch): Kobe Port, lunch, Osaka Castle photo stop, Dotonbori/Shinsaibashi, transfer to Kansai Airport. 5J827 KIX-MNL 19:35-23:10\n\nInfant (23 months and below) P10,000. Child without bed (6 and below) P75,888.\nItinerary may change due to traffic or weather.",
                'remarks' => 'Reservation fee P15,000, non-refundable and non-reroutable. Balance payable in installments.'.self::CONTACT,
                'departures' => [['2027-03-24', '2027-03-29']],
            ],
        ];
    }
}
