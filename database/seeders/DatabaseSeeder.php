<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\Item;
use App\Models\PaymentAccount;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        User::create([
            'name' => 'Admin',
            'email' => 'admin@santapku.id',
            'password' => 'password',
            'phone' => '081200000001',
            'role' => 'admin',
        ]);

        User::create([
            'name' => 'Rina Putri',
            'email' => 'rina@gmail.com',
            'password' => 'password',
            'phone' => '081234567890',
            'role' => 'user',
        ]);

        $cats = [
            ['Nasi & Lauk', 'makanan'],
            ['Mie & Bakso', 'makanan'],
            ['Minuman Dingin', 'minuman'],
            ['Minuman Panas', 'minuman'],
            ['Snack', 'makanan'],
        ];

        foreach ($cats as [$name, $type]) {
            Category::create(['name' => $name, 'type' => $type]);
        }

        $id = fn (string $name) => Category::where('name', $name)->value('id');

        $items = [
            ['Nasi & Lauk', 'Nasi Goreng Spesial', 15000, 24, 'Nasi goreng dengan telur mata sapi, ayam suwir, kerupuk, dan acar segar.'],
            ['Nasi & Lauk', 'Ayam Geprek', 14000, 15, 'Ayam crispy dengan sambal geprek, level pedas bisa diatur.'],
            ['Nasi & Lauk', 'Soto Ayam', 12000, 12, 'Soto ayam kuah bening dengan koya.'],
            ['Mie & Bakso', 'Mie Ayam Bakso', 13000, 18, 'Mie ayam dengan bakso dan pangsit.'],
            ['Minuman Dingin', 'Es Teh Manis', 4000, 40, 'Teh manis dingin.'],
            ['Minuman Dingin', 'Jus Alpukat', 10000, 3, 'Jus alpukat dengan susu cokelat.'],
            ['Minuman Panas', 'Kopi Hitam', 5000, 30, 'Kopi tubruk panas.'],
            ['Snack', 'Kentang Goreng', 8000, 20, 'Kentang goreng renyah.'],
        ];

        foreach ($items as [$cat, $name, $price, $stock, $desc]) {
            Item::create([
                'category_id' => $id($cat), 'name' => $name, 'price' => $price,
                'stock' => $stock, 'description' => $desc, 'is_available' => true,
            ]);
        }

        PaymentAccount::create([
            'type' => 'transfer',
            'name' => 'BCA',
            'account_number' => '1234567890',
            'account_holder' => 'Kantin SantapKu',
            'is_active' => true,
        ]);
    }
}
