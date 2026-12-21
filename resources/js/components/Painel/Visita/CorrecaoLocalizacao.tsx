import InputError from '@/components/input-error';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { formatarDataHora, labelStatus } from '@/lib/visita';
import { store } from '@/routes/visitas/correcoes-localizacao';
import type { AlaHospital, Cidade, Hospital } from '@/types';
import type { CorrecaoLocalizacaoVisita, Visita } from '@/types/visita';
import { useForm } from '@inertiajs/react';
import { History, MapPinned } from 'lucide-react';
import { FormEvent, useState } from 'react';

interface Props {
    visita: Visita;
    hospitais: Hospital[];
    cidades: Cidade[];
    dados: CorrecaoLocalizacaoVisita;
}

type Formulario = {
    hospital_id: string;
    ala_unidade_id: string;
    motivo: string;
    alas_relatorios: Record<number, string>;
    confirmado: boolean;
};

const REMOVER_ALA = 'remover';
const classeCampo =
    'w-full rounded-xl border border-amber-200 bg-white px-3 py-2.5 text-sm';
const classeRotulo = 'mb-1 block text-sm font-medium text-amber-950';

const descreverLocal = (
    hospital?: { nome: string } | null,
    ala?: { nome: string } | null,
) => `${hospital?.nome ?? 'Sem hospital'} · ${ala?.nome ?? 'Sem ala'}`;

export default function CorrecaoLocalizacao({
    visita,
    hospitais,
    cidades,
    dados,
}: Props) {
    const [aberto, setAberto] = useState(false);
    const hospitaisAtivos = hospitais.filter((hospital) => hospital.ativo);
    const hospitalAtualAtivo = hospitaisAtivos.some(
        (hospital) => hospital.id === visita.hospital_id,
    );
    const form = useForm<Formulario>({
        hospital_id: hospitalAtualAtivo ? String(visita.hospital_id) : '',
        ala_unidade_id:
            hospitalAtualAtivo && visita.ala_unidade_id
                ? String(visita.ala_unidade_id)
                : '',
        motivo: '',
        alas_relatorios: {},
        confirmado: false,
    });
    const erros = form.errors as Record<string, string | undefined>;

    const hospitalDestino = hospitaisAtivos.find(
        (hospital) => String(hospital.id) === form.data.hospital_id,
    );
    const alas: AlaHospital[] = hospitalDestino?.alas ?? [];
    const alaDestino = alas.find(
        (ala) => String(ala.id) === form.data.ala_unidade_id,
    );
    const relatoriosParaRevisar = hospitalDestino
        ? dados.relatorios.filter(
              (relatorio) =>
                  relatorio.ala &&
                  relatorio.ala.hospital_id !== hospitalDestino.id,
          )
        : [];
    const revisaoCompleta = relatoriosParaRevisar.every(
        (relatorio) => form.data.alas_relatorios[relatorio.id],
    );
    const mudaLocalizacao =
        hospitalDestino?.id !== visita.hospital_id ||
        (alaDestino?.id ?? null) !== (visita.ala_unidade_id ?? null);
    const possuiCorrecao = mudaLocalizacao || relatoriosParaRevisar.length > 0;
    const podeEnviar =
        hospitalDestino &&
        possuiCorrecao &&
        revisaoCompleta &&
        form.data.motivo.trim() &&
        form.data.confirmado;

    const idsCidades = cidades.map((cidade) => cidade.id);
    const gruposHospitais = [
        ...cidades.map((cidade) => ({
            nome: cidade.nome,
            hospitais: hospitaisAtivos.filter(
                (hospital) => hospital.cidade_id === cidade.id,
            ),
        })),
        {
            nome: 'Outras cidades',
            hospitais: hospitaisAtivos.filter(
                (hospital) => !idsCidades.includes(hospital.cidade_id),
            ),
        },
    ].filter((grupo) => grupo.hospitais.length > 0);

    const alterarHospital = (hospitalId: string) => {
        form.setData((atual) => ({
            ...atual,
            hospital_id: hospitalId,
            ala_unidade_id: '',
            alas_relatorios: {},
            confirmado: false,
        }));
    };

    const alterarAla = (alaId: string) => {
        form.setData((atual) => ({
            ...atual,
            ala_unidade_id: alaId,
            confirmado: false,
        }));
    };

    const alterarAlaRelatorio = (relatorioId: number, valor: string) => {
        form.setData((atual) => ({
            ...atual,
            alas_relatorios: { ...atual.alas_relatorios, [relatorioId]: valor },
            confirmado: false,
        }));
    };

    const enviar = (event: FormEvent) => {
        event.preventDefault();

        const relatorios = relatoriosParaRevisar.map((relatorio) => {
            const escolha = form.data.alas_relatorios[relatorio.id];
            const removerAla = escolha === REMOVER_ALA;

            return {
                id: relatorio.id,
                ala_unidade_id: removerAla ? null : Number(escolha),
                remover_ala: removerAla,
            };
        });
        const rota = store.url({ visita: visita.id! });

        form.transform((data) => ({
            hospital_id: Number(data.hospital_id),
            ala_unidade_id: data.ala_unidade_id
                ? Number(data.ala_unidade_id)
                : null,
            motivo: data.motivo,
            relatorios,
        }));
        // Em caso de sucesso, a tela recarrega os campos com a nova localização.
        form.post(rota, { preserveScroll: true, preserveState: 'errors' });
    };

    return (
        <section className="overflow-hidden rounded-2xl border border-amber-100 bg-white shadow-sm">
            <div className="flex flex-col gap-3 border-b border-amber-50 px-5 py-4 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <div className="flex items-center gap-2">
                        <MapPinned className="size-4 text-amber-700" />
                        <h3 className="font-semibold text-amber-950">
                            Correção de localização
                        </h3>
                    </div>
                    <p className="mt-1 text-xs text-amber-900/55">
                        Corrige hospital e ala sem mudar o status nem refazer
                        relatórios. Salve antes as outras alterações desta tela.
                    </p>
                </div>
                <Dialog open={aberto} onOpenChange={setAberto}>
                    <DialogTrigger asChild>
                        <button
                            type="button"
                            className="inline-flex cursor-pointer items-center justify-center gap-2 rounded-full border-2 border-amber-600 bg-white px-4 py-2 text-sm font-semibold text-amber-700 hover:bg-amber-50"
                        >
                            <MapPinned className="size-4" />
                            Corrigir localização
                        </button>
                    </DialogTrigger>
                    <DialogContent className="max-h-[90vh] overflow-y-auto border-amber-100 bg-white sm:max-w-lg">
                        <DialogHeader>
                            <DialogTitle>Corrigir localização</DialogTitle>
                            <DialogDescription>
                                Local atual:{' '}
                                {descreverLocal(
                                    visita.hospital,
                                    visita.ala_unidade,
                                )}
                            </DialogDescription>
                        </DialogHeader>
                        <form onSubmit={enviar} className="space-y-4">
                            <InputError message={erros.geral} />
                            <div>
                                <label
                                    htmlFor="correcao_hospital_id"
                                    className={classeRotulo}
                                >
                                    Hospital correto
                                </label>
                                <select
                                    id="correcao_hospital_id"
                                    className={classeCampo}
                                    value={form.data.hospital_id}
                                    onChange={(e) =>
                                        alterarHospital(e.target.value)
                                    }
                                >
                                    <option value="">Selecione</option>
                                    {gruposHospitais.map((grupo) => (
                                        <optgroup
                                            key={grupo.nome}
                                            label={grupo.nome}
                                        >
                                            {grupo.hospitais.map((hospital) => (
                                                <option
                                                    key={hospital.id}
                                                    value={hospital.id}
                                                >
                                                    {hospital.nome}
                                                </option>
                                            ))}
                                        </optgroup>
                                    ))}
                                </select>
                                <InputError message={erros.hospital_id} />
                            </div>
                            <div>
                                <label
                                    htmlFor="correcao_ala_unidade_id"
                                    className={classeRotulo}
                                >
                                    Ala correta
                                </label>
                                <select
                                    id="correcao_ala_unidade_id"
                                    className={classeCampo}
                                    disabled={!hospitalDestino}
                                    value={form.data.ala_unidade_id}
                                    onChange={(e) => alterarAla(e.target.value)}
                                >
                                    <option value="">Sem ala</option>
                                    {alas.map((ala) => (
                                        <option key={ala.id} value={ala.id}>
                                            {ala.nome}
                                        </option>
                                    ))}
                                </select>
                                <InputError message={erros.ala_unidade_id} />
                            </div>

                            {relatoriosParaRevisar.length > 0 && (
                                <div className="space-y-3 rounded-xl border border-orange-200 bg-orange-50 p-4">
                                    <p className="text-sm text-orange-900">
                                        Estes relatórios usam alas de outro
                                        hospital. Escolha a ala correta de cada
                                        um ou remova o vínculo.
                                    </p>
                                    {relatoriosParaRevisar.map(
                                        (relatorio, indice) => (
                                            <div key={relatorio.id}>
                                                <label
                                                    htmlFor={`correcao_relatorio_${relatorio.id}`}
                                                    className={classeRotulo}
                                                >
                                                    {relatorio.autor ?? '—'} ·{' '}
                                                    {formatarDataHora(
                                                        relatorio.enviado_em,
                                                    )}
                                                </label>
                                                <p className="mb-1 text-xs text-orange-900/70">
                                                    Ala atual:{' '}
                                                    {relatorio.ala?.nome}
                                                    {relatorio.unidades_visitadas &&
                                                        ` · Unidades descritas pelo autor: ${relatorio.unidades_visitadas}`}
                                                </p>
                                                <select
                                                    id={`correcao_relatorio_${relatorio.id}`}
                                                    className={classeCampo}
                                                    value={
                                                        form.data
                                                            .alas_relatorios[
                                                            relatorio.id
                                                        ] ?? ''
                                                    }
                                                    onChange={(e) =>
                                                        alterarAlaRelatorio(
                                                            relatorio.id,
                                                            e.target.value,
                                                        )
                                                    }
                                                >
                                                    <option value="">
                                                        Selecione
                                                    </option>
                                                    {alas.map((ala) => (
                                                        <option
                                                            key={ala.id}
                                                            value={ala.id}
                                                        >
                                                            {ala.nome}
                                                        </option>
                                                    ))}
                                                    <option value={REMOVER_ALA}>
                                                        Remover vínculo com a
                                                        ala
                                                    </option>
                                                </select>
                                                <InputError
                                                    message={
                                                        erros[
                                                            `relatorios.${indice}.ala_unidade_id`
                                                        ]
                                                    }
                                                />
                                            </div>
                                        ),
                                    )}
                                </div>
                            )}

                            <div>
                                <label
                                    htmlFor="correcao_motivo"
                                    className={classeRotulo}
                                >
                                    Motivo
                                </label>
                                <textarea
                                    id="correcao_motivo"
                                    rows={3}
                                    maxLength={2000}
                                    className={`${classeCampo} resize-none`}
                                    value={form.data.motivo}
                                    onChange={(e) =>
                                        form.setData('motivo', e.target.value)
                                    }
                                />
                                <InputError message={erros.motivo} />
                            </div>

                            {hospitalDestino && possuiCorrecao && (
                                <div className="rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-950">
                                    <p className="font-medium">
                                        O que vai mudar
                                    </p>
                                    <p className="mt-1">
                                        De:{' '}
                                        {descreverLocal(
                                            visita.hospital,
                                            visita.ala_unidade,
                                        )}
                                    </p>
                                    <p>
                                        Para:{' '}
                                        {descreverLocal(
                                            hospitalDestino,
                                            alaDestino,
                                        )}
                                    </p>
                                    <p className="mt-2 text-amber-900/70">
                                        Dashboards, metas, calendário e PDFs
                                        passam a considerar o novo local. O
                                        status ({labelStatus(visita.status)}),
                                        os participantes e o conteúdo e o prazo
                                        dos relatórios não mudam.
                                    </p>
                                    <label className="mt-3 flex items-start gap-2">
                                        <input
                                            type="checkbox"
                                            className="mt-0.5"
                                            checked={form.data.confirmado}
                                            onChange={(e) =>
                                                form.setData(
                                                    'confirmado',
                                                    e.target.checked,
                                                )
                                            }
                                        />
                                        Confirmo que a visita ocorreu neste
                                        local.
                                    </label>
                                </div>
                            )}

                            <button
                                disabled={form.processing || !podeEnviar}
                                className="w-full rounded-full border-2 border-amber-600 bg-white px-5 py-2.5 font-semibold text-amber-700 hover:bg-amber-50 disabled:opacity-50"
                            >
                                {form.processing
                                    ? 'Corrigindo...'
                                    : 'Corrigir localização'}
                            </button>
                        </form>
                    </DialogContent>
                </Dialog>
            </div>
            <div className="p-5">
                <div className="mb-3 flex items-center gap-2 text-sm font-medium text-amber-950">
                    <History className="size-4" />
                    Histórico de correções
                </div>
                {!dados.correcoes.length ? (
                    <p className="text-sm text-amber-900/50">
                        Nenhuma correção registrada.
                    </p>
                ) : (
                    <div className="space-y-3">
                        {dados.correcoes.map((correcao) => (
                            <div
                                key={correcao.id}
                                className="rounded-xl border border-amber-100 bg-amber-50/30 p-4 text-sm text-amber-900/70"
                            >
                                <p className="text-amber-900/50">
                                    {formatarDataHora(correcao.created_at)} ·
                                    por {correcao.administrador.name}
                                </p>
                                <p className="mt-1">
                                    De:{' '}
                                    {descreverLocal(
                                        correcao.dados_anteriores.hospital,
                                        correcao.dados_anteriores.ala,
                                    )}
                                </p>
                                <p>
                                    Para:{' '}
                                    {descreverLocal(
                                        correcao.dados_posteriores.hospital,
                                        correcao.dados_posteriores.ala,
                                    )}
                                </p>
                                {correcao.dados_anteriores.relatorios.map(
                                    (relatorio, indice) => (
                                        <p key={relatorio.id}>
                                            Relatório #{relatorio.id}:{' '}
                                            {relatorio.ala?.nome ?? 'Sem ala'} →{' '}
                                            {correcao.dados_posteriores
                                                .relatorios[indice]?.ala
                                                ?.nome ?? 'Sem ala'}
                                        </p>
                                    ),
                                )}
                                <p className="mt-2 text-amber-950">
                                    {correcao.motivo}
                                </p>
                            </div>
                        ))}
                    </div>
                )}
            </div>
        </section>
    );
}
