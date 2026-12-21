<?php

namespace App\Http\Requests\Web\Visita\Localizacao;

use App\Models\Ala;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->cargos->contains('slug', 'administrador') ?? false;
    }

    public function rules(): array
    {
        return [
            'hospital_id' => [
                'required',
                'integer',
                Rule::exists('hospitais', 'id')->where(fn ($q) => $q->where('ativo', true)),
            ],
            'ala_unidade_id'              => ['nullable', 'integer'],
            'motivo'                      => ['required', 'string', 'min:10', 'max:2000'],
            'relatorios'                  => ['nullable', 'array'],
            'relatorios.*.id'             => ['required', 'integer', 'distinct'],
            'relatorios.*.ala_unidade_id' => ['nullable', 'integer'],
            'relatorios.*.remover_ala'    => ['required', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'hospital_id.required' => 'Selecione o hospital correto.',
            'hospital_id.exists'   => 'O hospital selecionado não existe ou está inativo.',
            'motivo.required'      => 'Informe o motivo da correção.',
            'motivo.min'           => 'O motivo deve ter pelo menos 10 caracteres.',
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $alasDoHospital = Ala::query()
                ->where('hospital_id', $this->integer('hospital_id'))
                ->pluck('id');

            if ($this->filled('ala_unidade_id') && ! $alasDoHospital->contains($this->integer('ala_unidade_id'))) {
                $validator->errors()->add('ala_unidade_id', 'A ala não pertence ao hospital selecionado.');
            }

            foreach ($this->input('relatorios') ?? [] as $indice => $relatorio) {
                $alaId = $relatorio['ala_unidade_id'] ?? null;
                $removerAla = filter_var($relatorio['remover_ala'], FILTER_VALIDATE_BOOLEAN);
                $campo = "relatorios.{$indice}.ala_unidade_id";

                if (($alaId !== null) === $removerAla) {
                    $validator->errors()->add($campo, 'Escolha a ala correta ou confirme a remoção do vínculo.');
                } elseif ($alaId !== null && ! $alasDoHospital->contains((int) $alaId)) {
                    $validator->errors()->add($campo, 'A ala não pertence ao hospital selecionado.');
                }
            }
        });
    }
}
