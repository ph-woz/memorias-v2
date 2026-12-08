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
        Schema::table('artigos', function (Blueprint $table) {
            $table->longText('autores_html')->nullable()->after('conteudo');
        });

        $artigos = DB::table('artigos')->select('id')->orderBy('id')->cursor();

        foreach ($artigos as $artigo) {
            $autores = DB::table('artigo_autores')
                ->where('artigo_id', $artigo->id)
                ->orderBy('ordem')
                ->orderBy('id')
                ->get(['nome', 'marcadores_afiliacao']);

            if ($autores->isEmpty()) {
                continue;
            }

            $partes = $autores->map(static function (object $autor): string {
                $html = e((string) $autor->nome);

                if (filled($autor->marcadores_afiliacao)) {
                    $html .= '<sup>'.e((string) $autor->marcadores_afiliacao).'</sup>';
                }

                return $html;
            })->all();

            DB::table('artigos')
                ->where('id', $artigo->id)
                ->update([
                    'autores_html' => '<p>'.implode(', ', $partes).'</p>',
                ]);
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('artigos', function (Blueprint $table) {
            $table->dropColumn('autores_html');
        });
    }
};
