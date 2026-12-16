<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['label_x', 'label_y'] as $column) {
            if (! Schema::hasColumn('mikrotik_device_models', $column)) {
                Schema::table('mikrotik_device_models', function (Blueprint $table) use ($column) {
                    $table->double($column)->nullable();
                });
            }
        }
    }

    public function down(): void
    {
        // Preserve existing user layout settings.
    }
};
