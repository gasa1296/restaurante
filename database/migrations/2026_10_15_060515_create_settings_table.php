<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('settings', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            $table->string('label');
            $table->string('value');
            $table->string('group')->default('printing');
            $table->text('description')->nullable();
            $table->timestamps();
        });

        $now = now();

        DB::table('settings')->insert([
            [
                'key' => 'invoice_print_method',
                'label' => 'Método de Impresión de Facturas',
                'value' => 'pdf',
                'group' => 'printing',
                'description' => 'Formato de salida para la impresión de facturas y tickets fiscales.',
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'key' => 'report_print_method',
                'label' => 'Método de Impresión de Reportes',
                'value' => 'pdf',
                'group' => 'printing',
                'description' => 'Formato de salida para la impresión de reportes operativos y Corte Z.',
                'created_at' => $now,
                'updated_at' => $now,
            ],
        ]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('settings');
    }
};
