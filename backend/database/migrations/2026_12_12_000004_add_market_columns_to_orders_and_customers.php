<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('orders', 'market_id')) {
            Schema::table('orders', fn (Blueprint $table) => $table->foreignId('market_id')->nullable()->constrained());
        }
        if (! Schema::hasColumn('orders', 'locale')) {
            Schema::table('orders', fn (Blueprint $table) => $table->string('locale', 16)->default('en'));
        }
        if (! Schema::hasColumn('customers', 'preferred_market')) {
            Schema::table('customers', fn (Blueprint $table) => $table->string('preferred_market', 8)->nullable());
        }
        if (! Schema::hasColumn('customers', 'preferred_locale')) {
            Schema::table('customers', fn (Blueprint $table) => $table->string('preferred_locale', 16)->nullable());
        }

        // Every order so far was placed in Thailand, in THB, in English.
        // `currency` already exists with a THB default.
        DB::table('orders')->whereNull('market_id')->update(['market_id' => DB::table('markets')->where('code', 'th')->value('id')]);
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropConstrainedForeignId('market_id');
            $table->dropColumn('locale');
        });
        Schema::table('customers', fn (Blueprint $table) => $table->dropColumn(['preferred_market', 'preferred_locale']));
    }
};
