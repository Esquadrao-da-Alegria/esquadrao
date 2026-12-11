import PainelLayout from '@/layouts/PainelLayout'
import BotaoSalvar from '@/components/Painel/Forms/BotaoSalvar/Show'
import FormularioRodape from '@/components/Painel/Forms/FormularioRodape/Show'
import { index, update } from '@/routes/hospitais'
import { toast } from 'react-toastify'
import React from 'react'
import { useForm } from '@inertiajs/react'
import { AlaHospital, Cidade, Hospital } from '@/types'
import AbasHospital from '@/components/Painel/Hospital/Abas/Show'

const inputClass =
    'w-full rounded-xl border bg-white px-4 py-3 focus:outline-none focus:ring-2'

const labelClass = 'mb-2 block text-sm font-medium text-amber-900'

interface Props {
    cidades: Cidade[]
    hospital: Hospital
}

interface CamposFormulario {
    cidade_id: number
    nome: string
    cnpj: string
    endereco: string
    telefone: string
    email: string
    ativo: boolean
    foto: File | null
    alas: Pick<AlaHospital, 'id' | 'nome'>[]
    observacoes?: string
}

const Edit: React.FC<Props> = ({ hospital, cidades }) => {
    const [novaAla, setNovaAla] = React.useState('')

    const { data, setData, post, transform, processing, errors } = useForm<CamposFormulario>({
        cidade_id: hospital.cidade_id,
        nome: hospital.nome,
        cnpj: hospital.cnpj,
        endereco: hospital.endereco,
        telefone: hospital.telefone,
        email: hospital.email,
        ativo: hospital.ativo,
        foto: null,
        alas: hospital.alas || [],
        observacoes: hospital.observacoes
    })

    const handleDataChange = <Campo extends keyof CamposFormulario>(campo: Campo, valor: CamposFormulario[Campo]) => {

        setData((prevData) => ({
            ...prevData,
            [campo]: valor
        }))
    }

    const handleFileChange = (e: React.ChangeEvent<HTMLInputElement>) => {
        const file = e.target.files?.[0] || null

        handleDataChange('foto', file)
    }

    const adicionarAla = () => {
        const ala = novaAla.trim()

        if (!ala) return

        if (data.alas.some((a) => a.nome === ala)) {
            toast.warning('Essa ala ja foi adicionada.')
            return
        }

        handleDataChange('alas', [...data.alas, { nome: ala }])

        setNovaAla('')
    }

    const removerAla = (nome: string) => {

        handleDataChange('alas', data.alas.filter((ala) => ala.nome !== nome))
    }

    const handleSubmit = async () => {
        if (!data.nome || !data.cnpj || !data.email || !data.telefone) {
            toast.error('Preencha todos os campos obrigatórios!')
            return
        }

        const url = update({ hospital: hospital.id! }).url;

        transform(() => ({ ...data, _method: 'put' }))
        post(url)
    }

    return (
        <PainelLayout>
            <section className="mx-auto w-full max-w-8xl px-4 py-6 sm:px-6 sm:py-10 lg:py-16">
                <div className="flex justify-center">
                    <div className="w-full max-w-7xl">
                        <div className="overflow-hidden rounded-3xl border bg-white">
                            <div className="p-4 sm:p-8 md:p-12">
                                <h2 className="mb-6 text-2xl font-bold text-amber-800 sm:mb-8 sm:text-3xl md:text-4xl">
                                    Alterar Hospital
                                </h2>

                                <div className="mb-8">
                                    <AbasHospital hospitalId={hospital.id!} abaAtiva="dados" podeEditarDados />
                                </div>

                                <form
                                    id="hospital-form"
                                    onSubmit={(e) => {
                                        e.preventDefault()
                                        handleSubmit()
                                    }}
                                    className="space-y-6"
                                >
                                    <div>
                                        <label htmlFor="nome" className={labelClass}>
                                            Nome *
                                        </label>
                                        <input
                                            type="text"
                                            name="nome"
                                            id="nome"
                                            required
                                            placeholder="Digite o nome do hospital"
                                            value={data.nome}
                                            onChange={(e) => handleDataChange('nome', e.target.value)}
                                            className={inputClass}
                                        />
                                    </div>

                                    <div>
                                        <label htmlFor="cnpj" className={labelClass}>
                                            CNPJ *
                                        </label>
                                        <input
                                            type="text"
                                            name="cnpj"
                                            id="cnpj"
                                            required
                                            placeholder="Digite o CNPJ (apenas números)"
                                            value={data.cnpj}
                                            onChange={(e) => handleDataChange('cnpj', e.target.value)}
                                            maxLength={14}
                                            className={inputClass}
                                        />
                                    </div>

                                    <div>
                                        <label htmlFor="email" className={labelClass}>
                                            Email *
                                        </label>
                                        <input
                                            type="email"
                                            name="email"
                                            id="email"
                                            required
                                            placeholder="Digite o email"
                                            value={data.email}
                                            onChange={(e) => handleDataChange('email', e.target.value)}
                                            className={inputClass}
                                        />
                                    </div>

                                    <div>
                                        <label htmlFor="telefone" className={labelClass}>
                                            Telefone *
                                        </label>
                                        <input
                                            type="text"
                                            name="telefone"
                                            id="telefone"
                                            required
                                            placeholder="Digite o telefone"
                                            value={data.telefone}
                                            onChange={(e) => handleDataChange('telefone', e.target.value)}
                                            className={inputClass}
                                        />
                                    </div>

                                    <div>
                                        <label htmlFor="endereco" className={labelClass}>
                                            Endereço *
                                        </label>
                                        <input
                                            type="text"
                                            name="endereco"
                                            id="endereco"
                                            required
                                            placeholder="Ex: R. Prof. Dr. Araújo, 538 - Centro, Pelotas - RS"
                                            value={data.endereco}
                                            onChange={(e) => handleDataChange('endereco', e.target.value)}
                                            className={inputClass}
                                        />
                                    </div>

                                    <div>
                                        <label
                                            htmlFor="cidade_id"
                                            className={labelClass}
                                        >
                                            Cidade *
                                        </label>

                                        <select
                                            name="cidade_id"
                                            id="cidade_id"
                                            required
                                            value={data.cidade_id}
                                            onChange={(e) => handleDataChange('cidade_id', Number(e.target.value))}
                                            className={inputClass}
                                        >
                                            <option value="">Selecione uma cidade...</option>

                                            {cidades.map((cidade: Cidade) => (
                                                <option key={cidade.id} value={cidade.id}>
                                                    {cidade.nome}
                                                </option>
                                            ))}
                                        </select>
                                    </div>

                                    <div>
                                        <label htmlFor="nova_ala" className={labelClass}>
                                            Alas do hospital
                                        </label>

                                        <div className="flex flex-col gap-2 sm:flex-row sm:items-center">
                                            <input
                                                type="text"
                                                name="nova_ala"
                                                id="nova_ala"
                                                placeholder="Digite o nome da ala"
                                                value={novaAla}
                                                onChange={(e) => setNovaAla(e.target.value)}
                                                onKeyDown={(e) => {
                                                    if (e.key === 'Enter') {
                                                        e.preventDefault()
                                                        adicionarAla()
                                                    }
                                                }}
                                                className={inputClass}
                                            />

                                            <button
                                                type="button"
                                                onClick={adicionarAla}
                                                className="min-h-11 w-full shrink-0 rounded-full border-2 border-amber-600 bg-white px-5 py-3 font-semibold text-amber-700 transition hover:bg-amber-50 sm:w-auto"
                                            >
                                                Adicionar
                                            </button>
                                        </div>

                                        <ul className="mt-3 space-y-2">
                                            {data.alas.map((ala) => (
                                                <li
                                                    key={ala.nome}
                                                    className="flex min-w-0 items-center justify-between gap-3 rounded-xl border border-amber-200 bg-white px-3 py-2 text-sm text-amber-950 sm:px-4"
                                                >
                                                    <span className="min-w-0 break-words">{ala.nome}</span>

                                                    <button
                                                        type="button"
                                                        onClick={() => removerAla(ala.nome)}
                                                        className="rounded-full px-3 py-1 text-xs font-semibold text-amber-700 hover:bg-amber-50 hover:text-amber-900"
                                                    >
                                                        Remover
                                                    </button>
                                                </li>
                                            ))}
                                        </ul>
                                    </div>

                                    <div>
                                        <label htmlFor="foto" className={labelClass}>
                                            Foto
                                        </label>
                                        {hospital.url_foto && (
                                            <img
                                                src={hospital.url_foto}
                                                alt={`Foto atual de ${hospital.nome}`}
                                                className="mb-3 size-28 rounded-xl object-cover ring-1 ring-amber-100"
                                            />
                                        )}
                                        <input
                                            type="file"
                                            name="foto"
                                            id="foto"
                                            accept="image/*"
                                            onChange={handleFileChange}
                                            className={`${inputClass} file:mr-4 file:rounded-lg file:border file:border-amber-200 file:bg-white file:px-4 file:py-2 file:text-sm file:font-medium file:text-amber-800 hover:file:bg-amber-50`}
                                        />
                                        {errors.foto && <p className="mt-2 text-sm text-red-600">{errors.foto}</p>}
                                    </div>

                                    <div>
                                        <label htmlFor="observacoes" className={labelClass}>
                                            Observações
                                        </label>
                                        <textarea
                                            name="observacoes"
                                            id="observacoes"
                                            rows={4}
                                            placeholder="Digite observações adicionais"
                                            value={data.observacoes}
                                            onChange={(e) => handleDataChange('observacoes', e.target.value)}
                                            className={`${inputClass} resize-none`}

                                        />
                                    </div>

                                    <div className="flex items-center gap-2">
                                        <input
                                            type="checkbox"
                                            name="ativo"
                                            id="ativo"
                                            checked={data.ativo}
                                            onChange={(e) => handleDataChange('ativo', e.target.checked)}
                                            className="h-4 w-4 rounded border-amber-300 text-amber-600 focus:ring-amber-500"
                                        />
                                        <label htmlFor="ativo" className="text-sm font-medium text-amber-900">
                                            Ativo
                                        </label>
                                    </div>

                                </form>
                            </div>

                            <FormularioRodape
                                voltarHref={index().url}
                                salvar={(
                                    <BotaoSalvar
                                        type="submit"
                                        form="hospital-form"
                                        disabled={processing}
                                        salvando={processing}
                                    />
                                )}
                            />
                        </div>
                    </div>
                </div>
            </section>
        </PainelLayout>
    )
}

export default Edit
