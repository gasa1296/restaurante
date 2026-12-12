<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Upgrade non-monetary precision columns (inventory stock, costs, recipes, and exchange rates)
     * from 2-decimal cent integers (* 100) to 4-decimal scaled integers (* 10000).
     */
    public function up(): void
    {
        if (Schema::hasTable('recipes')) {
            DB::table('recipes')->update([
                'quantity' => DB::raw('quantity * 100'),
                'yield_factor' => DB::raw('yield_factor * 100'),
            ]);

            Schema::table('recipes', function (Blueprint $table) {
                $table->bigInteger('yield_factor')->default(10000)->change();
            });
        }

        if (Schema::hasTable('products')) {
            DB::table('products')->update([
                'cost' => DB::raw('cost * 100'),
                'average_cost' => DB::raw('average_cost * 100'),
                'current_stock' => DB::raw('current_stock * 100'),
                'minimum_stock' => DB::raw('minimum_stock * 100'),
            ]);
        }

        if (Schema::hasTable('exchange_rates')) {
            DB::table('exchange_rates')->update([
                'rate' => DB::raw('rate * 100'),
            ]);
        }

        if (Schema::hasTable('invoices')) {
            DB::table('invoices')
                ->whereNotNull('exchange_rate')
                ->update([
                    'exchange_rate' => DB::raw('exchange_rate * 100'),
                ]);
        }

        if (Schema::hasTable('prebills')) {
            DB::table('prebills')
                ->whereNotNull('exchange_rate')
                ->update([
                    'exchange_rate' => DB::raw('exchange_rate * 100'),
                ]);
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasTable('prebills')) {
            DB::table('prebills')
                ->whereNotNull('exchange_rate')
                ->update([
                    'exchange_rate' => DB::raw('CAST(ROUND(exchange_rate / 100.0) AS INTEGER)'),
                ]);
        }

        if (Schema::hasTable('invoices')) {
            DB::table('invoices')
                ->whereNotNull('exchange_rate')
                ->update([
                    'exchange_rate' => DB::raw('CAST(ROUND(exchange_rate / 100.0) AS INTEGER)'),
                ]);
        }

        if (Schema::hasTable('exchange_rates')) {
            DB::table('exchange_rates')->update([
                'rate' => DB::raw('CAST(ROUND(rate / 100.0) AS INTEGER)'),
            ]);
        }

        if (Schema::hasTable('products')) {
            DB::table('products')->update([
                'cost' => DB::raw('CAST(ROUND(cost / 100.0) AS INTEGER)'),
                'average_cost' => DB::raw('CAST(ROUND(average_cost / 100.0) AS INTEGER)'),
                'current_stock' => DB::raw('CAST(ROUND(current_stock / 100.0) AS INTEGER)'),
                'minimum_stock' => DB::raw('CAST(ROUND(minimum_stock / 100.0) AS INTEGER)'),
            ]);
        }

        if (Schema::hasTable('recipes')) {
            Schema::table('recipes', function (Blueprint $table) {
                $table->bigInteger('yield_factor')->default(100)->change();
            });

            DB::table('recipes')->update([
                'quantity' => DB::raw('CAST(ROUND(quantity / 100.0) AS INTEGER)'),
                'yield_factor' => DB::raw('CAST(ROUND(yield_factor / 100.0) AS INTEGER)'),
            ]);
        }
    }
};
