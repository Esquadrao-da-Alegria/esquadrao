<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('hospitais')
            ->where('cidade_id', 4316907)
            ->where('nome', 'Hospital Geral de Santa Maria (HGSM)')
            ->where('endereco', "R. Mal. Hermes, 190 - Passo D'areia, Santa Maria - RS")
            ->whereNull('url_foto')
            ->update(['url_foto' => '/assets/images/hospital-geral-santa-maria.png']);

        DB::table('hospitais')
            ->where('cidade_id', 4316907)
            ->where('nome', 'Unimed')
            ->where('endereco', 'R. Venâncio Aires, 1078 - Centro, Santa Maria - RS')
            ->whereNull('url_foto')
            ->update(['url_foto' => '/assets/images/unimed_24h.png']);
    }

    public function down(): void
    {
        // As fotos restauradas permanecem vinculadas ao cadastro.
    }
};
