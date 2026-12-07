<?php

namespace App\Services\Visita\Relatorio\Prazo;

use App\Models\Visita;
use Carbon\Carbon;
use Carbon\CarbonInterface;

class Service
{
    public const DIAS = 2;

    public function prazoEm(CarbonInterface|string $fimEm, CarbonInterface|string|null $criadoEm = null): CarbonInterface
    {
        $fimEm    = Carbon::parse($fimEm);
        $criadoEm = $criadoEm ? Carbon::parse($criadoEm) : null;
        $base     = $criadoEm && $criadoEm->gt($fimEm) ? $criadoEm : $fimEm;

        return $base->setTimezone(config('app.timezone'))
            ->startOfDay()
            ->addDays(self::DIAS)
            ->endOfDay();
    }

    public function foraDoPrazo(Visita $visita, CarbonInterface $enviadoEm): bool
    {
        return $enviadoEm->gt($this->prazoEm($visita->fim_em, $visita->created_at));
    }
}
