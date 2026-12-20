// REACT
import { type FC } from 'react';

// COMPONENTES
import { situacoesCobertura } from '@/components/Painel/Visita/Cobertura/Show';

const selos = Object.values(situacoesCobertura);

const Show: FC = () => (
    <div
        className="mt-3 space-y-2 px-1 text-xs text-amber-900/65"
        aria-label="Legenda da cobertura"
    >
        <div className="flex flex-wrap items-center gap-x-4 gap-y-2">
            {selos.map((selo) => (
                <span
                    key={selo.texto}
                    className={`inline-flex rounded-md border px-1.5 py-0.5 text-[10px] font-semibold ${selo.classe}`}
                >
                    {selo.texto}
                </span>
            ))}
            <span>Sem meta no período: sem selo</span>
        </div>
        <p>
            A bolinha ao lado de cada data mostra a ocupação da visita. O selo
            mostra a cobertura da meta no período.
        </p>
    </div>
);

export default Show;
