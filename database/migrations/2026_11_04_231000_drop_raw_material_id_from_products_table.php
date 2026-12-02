<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (Schema::hasColumn('products', 'raw_material_id')) {
            Schema::table('products', function (Blueprint $table) {
                $table->dropForeign(['raw_material_id']);
                $table->dropColumn('raw_material_id');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (! Schema::hasColumn('products', 'raw_material_id')) {
            Schema::table('products', function (Blueprint $table) {
                $table->foreignId('raw_material_id')->nullable()->constrained('products')->nullOnDelete();
            });
        }
    }
};
