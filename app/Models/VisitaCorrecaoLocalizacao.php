<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class VisitaCorrecaoLocalizacao extends Model
{
    protected $table = 'visitas_correcoes_localizacao';

    protected $fillable = [
        'visita_id',
        'administrador_id',
        'motivo',
        'dados_anteriores',
        'dados_posteriores',
    ];

    protected function casts(): array
    {
        return [
            'dados_anteriores' => 'array',
            'dados_posteriores' => 'array',
        ];
    }

    public function visita(): BelongsTo
    {
        return $this->belongsTo(Visita::class);
    }

    public function administrador(): BelongsTo
    {
        return $this->belongsTo(User::class, 'administrador_id');
    }
}
