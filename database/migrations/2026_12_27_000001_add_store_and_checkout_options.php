<?php

use App\Support\MessengerLink;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Options behind the ad-ready checkout. Everything here is editable in the admin panel.
 *  - delivery time and a free-delivery on/off per zone, and a switch for the prepaid discount
 *  - free delivery starts switched OFF (zone amounts are kept, they apply again once it is on)
 *  - guest checkout is switched ON
 *  - a broken facebook.com/m.me/… Messenger link is replaced
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('delivery_zones', function (Blueprint $table) {
            $table->string('delivery_days', 60)->nullable()->after('delivery_charge');
            $table->boolean('free_delivery_enabled')->default(true)->after('delivery_days');
        });
        Schema::table('payment_settings', function (Blueprint $table) {
            $table->boolean('instant_discount_enabled')->default(true)->after('instant_payment_enabled');
        });

        DB::table('delivery_settings')->update(['enable_free_delivery' => false]);

        DB::table('website_settings')->updateOrInsert(['key' => 'guest_checkout_enabled'], ['value' => '1', 'updated_at' => now()]);

        $messenger = (string) DB::table('website_settings')->where('key', 'messenger_url')->value('value');
        if (MessengerLink::isBroken($messenger)) {
            DB::table('website_settings')->where('key', 'messenger_url')
                ->update(['value' => 'https://m.me/MoslaMartBD', 'updated_at' => now()]);
        }
    }

    public function down(): void
    {
        Schema::table('delivery_zones', fn (Blueprint $table) => $table->dropColumn(['delivery_days', 'free_delivery_enabled']));
        Schema::table('payment_settings', fn (Blueprint $table) => $table->dropColumn('instant_discount_enabled'));
    }
};
