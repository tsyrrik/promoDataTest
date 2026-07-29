<?php

namespace Database\Seeders;

use App\Models\Manufacturer;
use App\Models\Price;
use App\Models\Product;
use Carbon\CarbonInterface;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $today = today();

        $firstManufacturer = Manufacturer::firstOrCreate([
            'manufacturer_name' => 'Первый производитель',
        ]);
        $secondManufacturer = Manufacturer::firstOrCreate([
            'manufacturer_name' => 'Второй производитель',
        ]);

        $firstProduct = Product::firstOrCreate([
            'product_name' => 'Первый товар',
            'category_id' => 10,
            'manufacturer_id' => $firstManufacturer->manufacturer_id,
        ]);
        $secondProduct = Product::firstOrCreate([
            'product_name' => 'Второй товар',
            'category_id' => 10,
            'manufacturer_id' => $firstManufacturer->manufacturer_id,
        ]);
        $thirdProduct = Product::firstOrCreate([
            'product_name' => 'Третий товар',
            'category_id' => 10,
            'manufacturer_id' => $secondManufacturer->manufacturer_id,
        ]);

        $this->price($firstProduct, '100.1250', $today->copy()->subDays(6));
        $this->price($firstProduct, '80.0000', $today->copy()->subDays(2));
        $this->price($firstProduct, '150.5000', $today);
        $this->price($secondProduct, '45.9900', $today->copy()->subDay());
        $this->price($thirdProduct, '200.0000', $today->copy()->subDays(4));
        $this->price($thirdProduct, '250.7500', $today);
    }

    private function price(Product $product, string $value, CarbonInterface $date): void
    {
        Price::updateOrCreate(
            [
                'product_id' => $product->product_id,
                'price_date' => $date->toDateString(),
            ],
            ['price' => $value],
        );
    }
}
