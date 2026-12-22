<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::dropIfExists('prebills');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Prebills are strictly ephemeral and must never be stored in the database
    }
};
