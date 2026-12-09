<?php

namespace Database\Factories;

use App\Models\Category;
use App\Models\Product;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Product>
 */
class ProductFactory extends Factory
{
    protected $model = Product::class;

    public function definition(): array
    {
        $name = $this->faker->words(3, true);

        return [
            'slug' => Str::slug($name).'-'.$this->faker->unique()->numerify('####'),
            'name' => $name,
            'brand' => 'Zontes',
            'sku' => 'SKU-'.$this->faker->unique()->numerify('######'),
            'category_id' => fn () => Category::first()?->id ?? Category::create([
                'slug' => 'general-'.$this->faker->unique()->numerify('###'),
                'name' => 'عام',
                'sort' => 0,
            ])->id,
            'type' => 'part',
            'price' => 500,
            'stock' => 10,
            'is_active' => true,
        ];
    }
}
