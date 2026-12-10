<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::table('stores', function (Blueprint $table) {
            $table->text('cd_format_categories')->nullable();
            $table->text('vinyl_format_categories')->nullable();
            $table->string('category_format_fallback', 10)->default('unknown');
        });
    }
    public function down(): void {
        Schema::table('stores', fn (Blueprint $table) => $table->dropColumn(['cd_format_categories','vinyl_format_categories','category_format_fallback']));
    }
};
