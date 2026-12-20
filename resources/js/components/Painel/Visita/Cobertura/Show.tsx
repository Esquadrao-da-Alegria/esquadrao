// REACT
import { type FC } from 'react';

// TIPOS
import type { Visita } from '@/types/visita';

// UTILS
import { classeIndicadorPorOcupacao } from '@/lib/visita';

export interface CoberturaLinha {
    ala_id: number | null;
    ala: string;
    meta: number | null;
    planejadas: number;
    saldo: number | null;
    situacao: 'sem_cobertura' | 'parcial' | 'completa' | 'acima_meta' | null;
    visita_ids: number[];
}

export interface CoberturaPeriodo {
    periodo: number;
    titulo: string;
    dia_inicio: number;
    dia_fim: number;
    linhas: CoberturaLinha[];
}

export interface CoberturaHospital {
    hospital_id: number;
    hospital: string;
    periodicidade: 'semanal' | 'quinzenal' | 'mensal';
    meta_mensal: number;
    planejadas_mes: number;
    saldo_mes: number;
    periodos: CoberturaPeriodo[];
}

type SituacaoCobertura = NonNullable<CoberturaLinha['situacao']>;

export const situacoesCobertura: Record<
    SituacaoCobertura,
    { texto: string; classe: string }
> = {
    sem_cobertura: {
        texto: 'Sem cobertura',
        classe: 'border-red-200 bg-red-50 text-red-700',
    },
    parcial: {
        texto: 'Parcial',
        classe: 'border-amber-300 bg-amber-50 text-amber-800',
    },
    completa: {
        texto: 'Completa',
        classe: 'border-emerald-200 bg-emerald-50 text-emerald-700',
    },
    acima_meta: {
        texto: 'Acima da meta',
        classe: 'border-indigo-200 bg-indigo-50 text-indigo-700',
    },
};

const blocos: {
    periodicidade: CoberturaHospital['periodicidade'];
    titulo: string;
}[] = [
    { periodicidade: 'semanal', titulo: 'Semanais' },
    { periodicidade: 'quinzenal', titulo: 'Quinzenais' },
    { periodicidade: 'mensal', titulo: 'Mensais' },
];

const formatarSaldo = (saldo: number): string => {
    if (saldo > 0) return `+${saldo}`;
    if (saldo < 0) return `−${Math.abs(saldo)}`;

    return '0';
};

const formatarDataVisita = (inicio: string): string => {
    const data = new Date(inicio);
    const dia = data.toLocaleDateString('pt-BR', {
        day: '2-digit',
        month: '2-digit',
    });
    const hora = data.toLocaleTimeString('pt-BR', {
        hour: '2-digit',
        minute: '2-digit',
    });

    return `${dia} · ${hora}`;
};

interface SeloSituacaoProps {
    situacao: SituacaoCobertura;
}

const SeloSituacao: FC<SeloSituacaoProps> = ({ situacao }) => {
    const selo = situacoesCobertura[situacao];

    return (
        <span
            className={`inline-flex rounded-md border px-1.5 py-0.5 text-[10px] font-semibold ${selo.classe}`}
        >
            {selo.texto}
        </span>
    );
};

interface ResumoMensalProps {
    hospital: CoberturaHospital;
}

const ResumoMensal: FC<ResumoMensalProps> = ({ hospital }) => {
    const saldo = formatarSaldo(hospital.saldo_mes);

    return (
        <span className="block text-[11px] font-normal text-amber-900/60 tabular-nums">
            Mês: meta {hospital.meta_mensal} · planejadas{' '}
            {hospital.planejadas_mes} · saldo {saldo}
        </span>
    );
};

interface DatasVisitasProps {
    visitaIds: number[];
    visitas: Visita[];
    onSelecionarVisita: (visita: Visita) => void;
}

const DatasVisitas: FC<DatasVisitasProps> = ({
    visitaIds,
    visitas,
    onSelecionarVisita,
}) => {
    if (visitaIds.length === 0) {
        return (
            <p className="text-[11px] text-amber-900/50">
                Sem visitas planejadas
            </p>
        );
    }

    return (
        <div className="flex flex-wrap gap-1">
            {visitaIds.map((visitaId) => {
                const visita = visitas.find((item) => item.id === visitaId);

                if (!visita) return null;

                const classeIndicador = classeIndicadorPorOcupacao(visita);
                const dataVisita = formatarDataVisita(visita.inicio_em);

                return (
                    <button
                        key={visitaId}
                        type="button"
                        onClick={() => onSelecionarVisita(visita)}
                        className="inline-flex items-center gap-1 rounded-full border border-amber-100 bg-white px-2 py-0.5 text-[11px] text-amber-950 tabular-nums transition hover:bg-amber-50"
                    >
                        <span
                            className={`size-2 rounded-full ${classeIndicador}`}
                            aria-hidden
                        />
                        {dataVisita}
                    </button>
                );
            })}
        </div>
    );
};

interface ConteudoPeriodoProps {
    periodo: CoberturaPeriodo;
    visitas: Visita[];
    onSelecionarVisita: (visita: Visita) => void;
}

const ConteudoPeriodo: FC<ConteudoPeriodoProps> = ({
    periodo,
    visitas,
    onSelecionarVisita,
}) => {
    const linhaUnicaDoHospital =
        periodo.linhas.length === 1 && periodo.linhas[0].ala_id === null;

    return (
        <div className="space-y-2">
            {periodo.linhas.map((linha) => {
                const saldo =
                    linha.saldo === null ? null : formatarSaldo(linha.saldo);

                return (
                    <div
                        key={`${linha.ala_id ?? 'geral'}-${linha.ala}`}
                        className="space-y-1"
                    >
                        {!linhaUnicaDoHospital && (
                            <p className="font-medium text-amber-950">
                                {linha.ala}
                            </p>
                        )}
                        <div className="flex flex-wrap items-center gap-1.5 text-[11px] text-amber-900/70 tabular-nums">
                            {linha.meta === null ? (
                                <span>Sem meta no período</span>
                            ) : (
                                <span>
                                    {linha.planejadas}/{linha.meta} planejadas ·
                                    saldo {saldo}
                                </span>
                            )}
                            {linha.situacao && (
                                <SeloSituacao situacao={linha.situacao} />
                            )}
                        </div>
                        <DatasVisitas
                            visitaIds={linha.visita_ids}
                            visitas={visitas}
                            onSelecionarVisita={onSelecionarVisita}
                        />
                    </div>
                );
            })}
        </div>
    );
};

interface TabelaPeriodicidadeProps {
    titulo: string;
    hospitais: CoberturaHospital[];
    visitas: Visita[];
    onSelecionarVisita: (visita: Visita) => void;
}

const TabelaPeriodicidade: FC<TabelaPeriodicidadeProps> = ({
    titulo,
    hospitais,
    visitas,
    onSelecionarVisita,
}) => {
    const periodos = hospitais[0].periodos;

    return (
        <section>
            <h3 className="mb-2 text-sm font-semibold text-amber-950">
                {titulo}
            </h3>
            <div className="overflow-x-auto rounded-xl border border-amber-100 bg-white">
                <table className="min-w-full text-left text-xs">
                    <thead className="border-b border-amber-100 bg-amber-50">
                        <tr>
                            <th className="sticky left-0 bg-amber-50 px-3 py-2 font-semibold text-amber-950">
                                Período
                            </th>
                            {hospitais.map((hospital) => (
                                <th
                                    key={hospital.hospital_id}
                                    className="min-w-52 px-3 py-2 align-top font-semibold text-amber-950"
                                >
                                    {hospital.hospital}
                                    <ResumoMensal hospital={hospital} />
                                </th>
                            ))}
                        </tr>
                    </thead>
                    <tbody className="divide-y divide-amber-50">
                        {periodos.map((periodo) => (
                            <tr key={periodo.periodo}>
                                <th
                                    scope="row"
                                    className="sticky left-0 bg-white px-3 py-2 align-top font-medium whitespace-nowrap text-amber-950"
                                >
                                    {periodo.titulo}
                                    <span className="block text-[11px] font-normal text-amber-900/50">
                                        dias {periodo.dia_inicio}–
                                        {periodo.dia_fim}
                                    </span>
                                </th>
                                {hospitais.map((hospital) => {
                                    const periodoDoHospital =
                                        hospital.periodos.find(
                                            (item) =>
                                                item.periodo ===
                                                periodo.periodo,
                                        );

                                    return (
                                        <td
                                            key={hospital.hospital_id}
                                            className="px-3 py-2 align-top"
                                        >
                                            {periodoDoHospital && (
                                                <ConteudoPeriodo
                                                    periodo={periodoDoHospital}
                                                    visitas={visitas}
                                                    onSelecionarVisita={
                                                        onSelecionarVisita
                                                    }
                                                />
                                            )}
                                        </td>
                                    );
                                })}
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>
        </section>
    );
};

interface Props {
    hospitais: CoberturaHospital[];
    visitas: Visita[];
    cidadeSelecionada: boolean;
    onSelecionarVisita: (visita: Visita) => void;
}

const Show: FC<Props> = ({
    hospitais,
    visitas,
    cidadeSelecionada,
    onSelecionarVisita,
}) => {
    if (!cidadeSelecionada || hospitais.length === 0) {
        const mensagem = cidadeSelecionada
            ? 'Nenhum hospital com meta cadastrada neste mês.'
            : 'Selecione uma cidade para ver a cobertura das metas.';

        return (
            <p className="rounded-xl border border-amber-100 bg-white px-4 py-6 text-center text-sm text-amber-900/60">
                {mensagem}
            </p>
        );
    }

    return (
        <section aria-label="Cobertura das metas">
            <div className="space-y-3 sm:hidden">
                {hospitais.map((hospital) => (
                    <article
                        key={hospital.hospital_id}
                        className="overflow-hidden rounded-xl border border-amber-100 bg-white text-xs"
                    >
                        <header className="border-b border-amber-100 bg-amber-50/50 px-3 py-2">
                            <h3 className="font-semibold text-amber-950">
                                {hospital.hospital}
                            </h3>
                            <ResumoMensal hospital={hospital} />
                        </header>
                        <div className="divide-y divide-amber-50">
                            {hospital.periodos.map((periodo) => (
                                <div
                                    key={periodo.periodo}
                                    className="space-y-1.5 px-3 py-2"
                                >
                                    <p className="font-medium text-amber-950">
                                        {periodo.titulo}
                                        <span className="font-normal text-amber-900/50">
                                            {' '}
                                            · dias {periodo.dia_inicio}–
                                            {periodo.dia_fim}
                                        </span>
                                    </p>
                                    <ConteudoPeriodo
                                        periodo={periodo}
                                        visitas={visitas}
                                        onSelecionarVisita={onSelecionarVisita}
                                    />
                                </div>
                            ))}
                        </div>
                    </article>
                ))}
            </div>

            <div className="hidden space-y-4 sm:block">
                {blocos.map((bloco) => {
                    const hospitaisDoBloco = hospitais.filter(
                        (hospital) =>
                            hospital.periodicidade === bloco.periodicidade,
                    );

                    if (hospitaisDoBloco.length === 0) return null;

                    return (
                        <TabelaPeriodicidade
                            key={bloco.periodicidade}
                            titulo={bloco.titulo}
                            hospitais={hospitaisDoBloco}
                            visitas={visitas}
                            onSelecionarVisita={onSelecionarVisita}
                        />
                    );
                })}
            </div>
        </section>
    );
};

export default Show;
