<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** New page title. A title that was changed in the admin panel is left alone. */
return new class extends Migration
{
    private const OLD = 'Hedaaya — সোরিয়াসিস নিয়ে আর লজ্জা নয়।';

    private const NEW = 'Natural Scalp Care';

    public function up(): void
    {
        DB::table('products')->where('meta_title', self::OLD)->update(['meta_title' => self::NEW]);
    }

    public function down(): void
    {
        DB::table('products')->where('meta_title', self::NEW)->update(['meta_title' => self::OLD]);
    }
};
