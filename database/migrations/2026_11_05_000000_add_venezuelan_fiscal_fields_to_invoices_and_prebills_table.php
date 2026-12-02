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
        if (Schema::hasTable('invoices')) {
            Schema::table('invoices', function (Blueprint $table) {
                if (! Schema::hasColumn('invoices', 'control_number')) {
                    $table->string('control_number')->nullable()->after('invoice_number')->index();
                }
                if (! Schema::hasColumn('invoices', 'fiscal_machine_serial')) {
                    $table->string('fiscal_machine_serial')->nullable()->after('control_number');
                }
                if (! Schema::hasColumn('invoices', 'issuer_business_name')) {
                    $table->string('issuer_business_name')->nullable()->after('fiscal_machine_serial');
                }
                if (! Schema::hasColumn('invoices', 'issuer_rif')) {
                    $table->string('issuer_rif')->nullable()->after('issuer_business_name');
                }
                if (! Schema::hasColumn('invoices', 'issuer_address')) {
                    $table->string('issuer_address')->nullable()->after('issuer_rif');
                }
                if (! Schema::hasColumn('invoices', 'customer_address')) {
                    $table->string('customer_address')->nullable()->after('customer_identification');
                }
                if (! Schema::hasColumn('invoices', 'customer_phone')) {
                    $table->string('customer_phone')->nullable()->after('customer_address');
                }
                if (! Schema::hasColumn('invoices', 'payment_condition')) {
                    $table->string('payment_condition')->default('contado')->after('payment_method');
                }
                if (! Schema::hasColumn('invoices', 'exempt_amount')) {
                    $table->bigInteger('exempt_amount')->default(0)->after('operation_id');
                }
                if (! Schema::hasColumn('invoices', 'taxable_base')) {
                    $table->bigInteger('taxable_base')->default(0)->after('exempt_amount');
                }
                if (! Schema::hasColumn('invoices', 'discount')) {
                    $table->bigInteger('discount')->default(0)->after('subtotal');
                }
                if (! Schema::hasColumn('invoices', 'igtf_amount')) {
                    $table->bigInteger('igtf_amount')->default(0)->after('tip');
                }
            });
        }

        if (Schema::hasTable('prebills')) {
            Schema::table('prebills', function (Blueprint $table) {
                if (! Schema::hasColumn('prebills', 'customer_id')) {
                    $table->foreignId('customer_id')->nullable()->after('user_id')->constrained('customers')->nullOnDelete();
                }
                if (! Schema::hasColumn('prebills', 'customer_name')) {
                    $table->string('customer_name')->nullable()->after('customer_id');
                }
                if (! Schema::hasColumn('prebills', 'customer_identification')) {
                    $table->string('customer_identification')->nullable()->after('customer_name');
                }
                if (! Schema::hasColumn('prebills', 'customer_address')) {
                    $table->string('customer_address')->nullable()->after('customer_identification');
                }
                if (! Schema::hasColumn('prebills', 'customer_phone')) {
                    $table->string('customer_phone')->nullable()->after('customer_address');
                }
                if (! Schema::hasColumn('prebills', 'issuer_business_name')) {
                    $table->string('issuer_business_name')->nullable()->after('customer_phone');
                }
                if (! Schema::hasColumn('prebills', 'issuer_rif')) {
                    $table->string('issuer_rif')->nullable()->after('issuer_business_name');
                }
                if (! Schema::hasColumn('prebills', 'issuer_address')) {
                    $table->string('issuer_address')->nullable()->after('issuer_rif');
                }
                if (! Schema::hasColumn('prebills', 'exempt_amount')) {
                    $table->bigInteger('exempt_amount')->default(0)->after('issuer_address');
                }
                if (! Schema::hasColumn('prebills', 'taxable_base')) {
                    $table->bigInteger('taxable_base')->default(0)->after('exempt_amount');
                }
                if (! Schema::hasColumn('prebills', 'discount')) {
                    $table->bigInteger('discount')->default(0)->after('subtotal');
                }
                if (! Schema::hasColumn('prebills', 'tip')) {
                    $table->bigInteger('tip')->default(0)->after('tax');
                }
                if (! Schema::hasColumn('prebills', 'igtf_amount')) {
                    $table->bigInteger('igtf_amount')->default(0)->after('tip');
                }
                if (! Schema::hasColumn('prebills', 'exchange_rate')) {
                    $table->bigInteger('exchange_rate')->nullable()->after('total');
                }
                if (! Schema::hasColumn('prebills', 'fiscal_data')) {
                    $table->json('fiscal_data')->nullable()->after('snapshot');
                }
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasTable('invoices')) {
            Schema::table('invoices', function (Blueprint $table) {
                $columns = [
                    'control_number',
                    'fiscal_machine_serial',
                    'issuer_business_name',
                    'issuer_rif',
                    'issuer_address',
                    'customer_address',
                    'customer_phone',
                    'payment_condition',
                    'exempt_amount',
                    'taxable_base',
                    'discount',
                    'igtf_amount',
                ];

                foreach ($columns as $col) {
                    if (Schema::hasColumn('invoices', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }

        if (Schema::hasTable('prebills')) {
            Schema::table('prebills', function (Blueprint $table) {
                if (Schema::hasColumn('prebills', 'customer_id')) {
                    $table->dropForeign(['customer_id']);
                    $table->dropColumn('customer_id');
                }

                $columns = [
                    'customer_name',
                    'customer_identification',
                    'customer_address',
                    'customer_phone',
                    'issuer_business_name',
                    'issuer_rif',
                    'issuer_address',
                    'exempt_amount',
                    'taxable_base',
                    'discount',
                    'tip',
                    'igtf_amount',
                    'exchange_rate',
                    'fiscal_data',
                ];

                foreach ($columns as $col) {
                    if (Schema::hasColumn('prebills', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }
    }
};
