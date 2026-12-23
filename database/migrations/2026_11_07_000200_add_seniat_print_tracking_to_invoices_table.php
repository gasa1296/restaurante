<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('invoices')) {
            Schema::table('invoices', function (Blueprint $table) {
                if (! Schema::hasColumn('invoices', 'print_count')) {
                    $table->unsignedInteger('print_count')->default(0)->after('fiscal_data');
                }
                if (! Schema::hasColumn('invoices', 'first_printed_at')) {
                    $table->timestamp('first_printed_at')->nullable()->after('print_count');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('invoices')) {
            Schema::table('invoices', function (Blueprint $table) {
                if (Schema::hasColumn('invoices', 'first_printed_at')) {
                    $table->dropColumn('first_printed_at');
                }
                if (Schema::hasColumn('invoices', 'print_count')) {
                    $table->dropColumn('print_count');
                }
            });
        }
    }
};
