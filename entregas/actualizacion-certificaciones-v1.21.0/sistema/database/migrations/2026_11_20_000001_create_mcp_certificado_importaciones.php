<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mcp_certificado_importaciones', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('user_id');
            $t->string('portal', 50);
            $t->string('referencia', 80);
            $t->unsignedBigInteger('archivo_id');
            $t->string('sha256', 64);
            $t->string('numero', 100);
            $t->timestamps();
            $t->unique(['portal', 'referencia']);
            $t->unique('sha256');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mcp_certificado_importaciones');
    }
};
