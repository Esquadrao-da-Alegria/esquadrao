<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('visitas_correcoes_localizacao', function (Blueprint $table) {
            $table->id();
            $table->foreignId('visita_id')->constrained('visitas')->restrictOnDelete();
            $table->foreignId('administrador_id')->constrained('users')->restrictOnDelete();
            $table->text('motivo');
            $table->json('dados_anteriores');
            $table->json('dados_posteriores');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('visitas_correcoes_localizacao');
    }
};
