<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Guarded throughout: MySQL can't roll back schema changes, and the
        // server retries a failed deploy, so a second run must be harmless.
        if (! Schema::hasTable('markets')) {
            Schema::create('markets', function (Blueprint $table) {
                $table->id();
                $table->string('code', 8)->unique();
                $table->string('name');
                $table->string('currency', 3);
                $table->string('timezone');
                $table->string('default_locale', 16);
                $table->json('enabled_locales');
                $table->boolean('is_active')->default(false);
                $table->boolean('membership_enabled')->default(false);
                $table->boolean('partners_enabled')->default(false);
                $table->string('seller_name')->nullable();
                $table->text('seller_address')->nullable();
                $table->string('seller_registration_no')->nullable();
                $table->string('contact_email')->nullable();
                $table->string('contact_whatsapp')->nullable();
                $table->timestamps();
            });
        }

        $locales = json_encode(['en', 'th', 'zh-Hant', 'zh-Hans']);
        $markets = [
            ['code' => 'th', 'name' => 'Thailand', 'currency' => 'THB', 'timezone' => 'Asia/Bangkok', 'default_locale' => 'th', 'is_active' => true, 'seller_name' => 'One Organic (Thailand) Co., Ltd.'],
            ['code' => 'hk', 'name' => 'Hong Kong', 'currency' => 'HKD', 'timezone' => 'Asia/Hong_Kong', 'default_locale' => 'zh-Hant', 'is_active' => (bool) config('markets.hk_active', false), 'seller_name' => 'One Organic Hong Kong'],
        ];

        foreach ($markets as $market) {
            if (! DB::table('markets')->where('code', $market['code'])->exists()) {
                DB::table('markets')->insert($market + ['enabled_locales' => $locales, 'created_at' => now(), 'updated_at' => now()]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('markets');
    }
};
