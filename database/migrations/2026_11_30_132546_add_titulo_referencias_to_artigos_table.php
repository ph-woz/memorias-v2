<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('artigos', function (Blueprint $table) {
            $table->string('titulo_referencias')->nullable()->after('conteudo');
        });
    }

    public function down(): void
    {
        Schema::table('artigos', function (Blueprint $table) {
            $table->dropColumn('titulo_referencias');
        });
    }
};
