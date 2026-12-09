<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Título interno do admin (campo "Title" do Joomla), separado do título exibido no site.
     */
    public function up(): void
    {
        Schema::table('artigos', function (Blueprint $table) {
            $table->string('referencia_interna')->nullable()->after('titulo');
        });
    }

    public function down(): void
    {
        Schema::table('artigos', function (Blueprint $table) {
            $table->dropColumn('referencia_interna');
        });
    }
};
