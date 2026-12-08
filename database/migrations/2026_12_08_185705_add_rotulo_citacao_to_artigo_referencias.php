<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Rótulo autor-ano do legado (ex.: "WHO 2017"), numerado no corpo do artigo na exibição.
     */
    public function up(): void
    {
        Schema::table('artigo_referencias', function (Blueprint $table) {
            $table->string('rotulo_citacao')->nullable()->after('texto');
        });
    }

    public function down(): void
    {
        Schema::table('artigo_referencias', function (Blueprint $table) {
            $table->dropColumn('rotulo_citacao');
        });
    }
};
