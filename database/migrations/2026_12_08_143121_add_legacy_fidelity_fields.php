<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Campos exibidos pelo portal legado (Joomla) que o novo site precisa reproduzir.
     */
    public function up(): void
    {
        Schema::table('tipos_artigos', function (Blueprint $table) {
            $table->string('nome_lista', 100)->nullable()->after('nome');
            $table->string('nome_artigo', 100)->nullable()->after('nome_lista');
        });

        Schema::table('artigos', function (Blueprint $table) {
            $table->string('paginas', 100)->nullable()->after('doi');
        });

        Schema::table('palavras_chave', function (Blueprint $table) {
            $table->string('nome_html', 255)->nullable()->after('nome');
        });

        Schema::table('artigo_palavra_chave', function (Blueprint $table) {
            $table->unsignedInteger('ordem')->nullable();
        });

        Schema::table('artigo_referencias', function (Blueprint $table) {
            $table->json('links')->nullable()->after('texto');
        });

        Schema::table('artigo_documentos', function (Blueprint $table) {
            $table->string('nome_original', 255)->nullable()->after('arquivo');
        });
    }

    public function down(): void
    {
        Schema::table('artigo_documentos', function (Blueprint $table) {
            $table->dropColumn('nome_original');
        });

        Schema::table('artigo_referencias', function (Blueprint $table) {
            $table->dropColumn('links');
        });

        Schema::table('artigo_palavra_chave', function (Blueprint $table) {
            $table->dropColumn('ordem');
        });

        Schema::table('palavras_chave', function (Blueprint $table) {
            $table->dropColumn('nome_html');
        });

        Schema::table('artigos', function (Blueprint $table) {
            $table->dropColumn('paginas');
        });

        Schema::table('tipos_artigos', function (Blueprint $table) {
            $table->dropColumn(['nome_lista', 'nome_artigo']);
        });
    }
};
