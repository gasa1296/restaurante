<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // 1. Widen users.pin_code to support bcrypt/argon2 hashes and hash existing plaintext PINs
        if (Schema::hasTable('users') && Schema::hasColumn('users', 'pin_code')) {
            Schema::table('users', function (Blueprint $table) {
                $table->string('pin_code', 255)->nullable()->change();
            });

            DB::table('users')
                ->whereNotNull('pin_code')
                ->where('pin_code', '!=', '')
                ->orderBy('id')
                ->chunkById(100, function ($users) {
                    foreach ($users as $user) {
                        $pin = (string) $user->pin_code;
                        if (Hash::needsRehash($pin)) {
                            DB::table('users')
                                ->where('id', $user->id)
                                ->update(['pin_code' => Hash::make($pin)]);
                        }
                    }
                });
        }

        // 2. Create atomic fiscal_sequences table for SENIAT control_number generation
        if (! Schema::hasTable('fiscal_sequences')) {
            Schema::create('fiscal_sequences', function (Blueprint $table) {
                $table->id();
                $table->string('series', 10)->unique();
                $table->unsignedBigInteger('last_number')->default(0);
                $table->timestamps();
            });

            $initialLastNumber = 0;
            if (Schema::hasTable('invoices')) {
                $initialLastNumber = (int) DB::table('invoices')->count();
            }

            DB::table('fiscal_sequences')->insert([
                'series' => '00',
                'last_number' => $initialLastNumber,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        // 3. Reconcile schema drift on invoices (unique control_number + cash_shift_id/created_at index)
        if (Schema::hasTable('invoices')) {
            $indexes = collect(Schema::getIndexes('invoices'))->pluck('name')->all();

            Schema::table('invoices', function (Blueprint $table) use ($indexes) {
                if (! in_array('invoices_control_number_unique', $indexes, true)) {
                    if (in_array('invoices_control_number_index', $indexes, true)) {
                        $table->dropIndex('invoices_control_number_index');
                    }
                    $table->unique('control_number', 'invoices_control_number_unique');
                }

                if (! in_array('invoices_cash_shift_created_at_perf_idx', $indexes, true)) {
                    $table->index(['cash_shift_id', 'created_at'], 'invoices_cash_shift_created_at_perf_idx');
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
            $indexes = collect(Schema::getIndexes('invoices'))->pluck('name')->all();

            Schema::table('invoices', function (Blueprint $table) use ($indexes) {
                if (in_array('invoices_cash_shift_created_at_perf_idx', $indexes, true)) {
                    $table->dropIndex('invoices_cash_shift_created_at_perf_idx');
                }

                if (in_array('invoices_control_number_unique', $indexes, true)) {
                    $table->dropUnique('invoices_control_number_unique');
                    $table->index('control_number', 'invoices_control_number_index');
                }
            });
        }

        Schema::dropIfExists('fiscal_sequences');
    }
};
