<?php

namespace Database\Seeders;

use App\Enums\TeamRole;
use App\Models\Booking;
use App\Models\Guest;
use App\Models\MenuCategory;
use App\Models\MenuItem;
use App\Models\Order;
use App\Models\PaymentGateway;
use App\Models\RestaurantTable;
use App\Models\Room;
use App\Models\RoomType;
use App\Models\Team;
use App\Models\User;
use App\Models\Wallet;
use Illuminate\Database\Seeder;

/**
 * Seeds two independent hotels with their own staff, rooms, guests, menu,
 * orders and wallets so tenancy isolation can be exercised immediately.
 */
class HotelSeeder extends Seeder
{
    public function run(): void
    {
        $owner = User::factory()->create([
            'name' => 'Hotel Owner',
            'email' => 'owner@example.com',
        ]);

        $manager = User::factory()->create([
            'name' => 'Hotel Manager',
            'email' => 'manager@example.com',
        ]);

        $hotels = [
            [
                'name' => 'Lagos Grand Hotel',
                'slug' => 'lagos-grand',
                'description' => 'A contemporary hotel in the heart of Lagos.',
                'address' => '12 Victoria Island',
                'city' => 'Lagos',
                'state' => 'Lagos',
                'country' => 'Nigeria',
                'phone' => '+234 801 000 0001',
                'email' => 'hello@lagosgrand.test',
                'star_rating' => 4,
                'tax_percent' => 5,
                'service_charge_percent' => 10,
                'is_public' => true,
            ],
            [
                'name' => 'Abuja Serenity Suites',
                'slug' => 'abuja-serenity',
                'description' => 'Quiet suites and a garden restaurant in Abuja.',
                'address' => '8 Wuse II',
                'city' => 'Abuja',
                'state' => 'FCT',
                'country' => 'Nigeria',
                'phone' => '+234 801 000 0002',
                'email' => 'hello@abujaserenity.test',
                'star_rating' => 5,
                'tax_percent' => 5,
                'service_charge_percent' => 10,
                'is_public' => true,
            ],
        ];

        $firstHotel = null;

        foreach ($hotels as $attributes) {
            $hotel = Team::factory()->create($attributes);

            $hotel->members()->attach($owner, ['role' => TeamRole::Owner->value]);
            $hotel->members()->attach($manager, ['role' => TeamRole::Manager->value]);

            // Every tenant write happens with this hotel in context, so the
            // factory's team_id and all related records stay consistent.
            hotelContext()->set($hotel);

            // Lagos Grand gets curated, presentation-ready content from
            // HotelContentSeeder; Abuja keeps the factory's random volume.
            if ($hotel->slug !== 'lagos-grand') {
                RoomType::factory()->count(3)->create()->each(function (RoomType $type): void {
                    Room::factory()->count(4)->create(['room_type_id' => $type->id]);
                });

                Guest::factory()->count(6)->create();
                Booking::factory()->count(8)->create();

                MenuCategory::factory()->count(4)->create()->each(function (MenuCategory $category): void {
                    MenuItem::factory()->count(5)->create(['category_id' => $category->id]);
                });

                RestaurantTable::factory()->count(8)->create();
                Order::factory()->count(5)->create();
                Wallet::factory()->count(6)->create();
                PaymentGateway::factory()->create();
            }

            $firstHotel ??= $hotel;
        }

        hotelContext()->clear();

        $owner->switchTeam($firstHotel);
        $manager->switchTeam($firstHotel);

        $this->call(HotelContentSeeder::class);
    }
}
