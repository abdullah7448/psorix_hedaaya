<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\Product;
use Illuminate\Database\Seeder;

/**
 * The single product sold on the landing page (Hedaaya).
 * Safe to re-run: an existing product is left untouched.
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $category = Category::firstOrCreate(['slug' => 'combo'], ['name' => 'Combo', 'is_active' => true]);

        $product = Product::firstOrCreate(['slug' => 'scalp-care-combo'], [
            'category_id' => $category->id,
            'name' => 'Scalp Care Combo',
            'sku' => 'HSCC',
            'short_description' => 'সোরিয়াসিস নিয়ে আর লজ্জা নয়। আপনার সমস্যায় আপনার পাশে।',
            'regular_price' => 1190,
            'sale_price' => 1190,
            'track_stock' => false,
            'stock' => 0,
            'max_quantity' => 10,
            'main_image' => 'images/hh/combo.webp',
            'bizmation_title' => 'Scalp Care Combo -[HSCC]',
            'meta_title' => 'Hedaaya — সোরিয়াসিস নিয়ে আর লজ্জা নয়।',
            'meta_description' => 'Scalp Care Combo: Infection Cleaner + Infection Healer, ৪৫টির বেশি প্রাকৃতিক উপাদান। BCSIR ল্যাবে পরীক্ষিত, BSTI অনুমোদিত। ক্যাশ অন ডেলিভারি।',
            'is_active' => true,
        ]);

        if (! $product->packages()->exists()) {
            $product->packages()->create([
                'name' => 'Scalp Care Combo', 'units' => 1, 'price' => 1190, 'regular_price' => null,
                'is_default' => true, 'is_active' => true, 'sort_order' => 0,
            ]);
        }
    }
}
