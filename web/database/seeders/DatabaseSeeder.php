<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database (`php artisan db:seed`).
     * Loads Nycah Clothing's real stock (the migrations already do this once on a new server).
     * Staff accounts are not seeded: create the first admin with `php artisan pos:admin`.
     * The sample demo collection is separate: `php artisan pos:demo-data`.
     */
    public function run(): void
    {
        $this->call(NycahInventorySeeder::class);
    }
}
