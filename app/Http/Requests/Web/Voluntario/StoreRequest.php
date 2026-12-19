<?php

namespace App\Http\Requests\Web\Voluntario;

use Illuminate\Foundation\Http\FormRequest;

class StoreRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'nome_doutor' => ['nullable', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:voluntarios,email', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
            'cargo_ids' => ['required', 'array', 'min:1'],
            'cargo_ids.*' => ['integer', 'exists:cargos,id'],
        ];
    }

    public function messages(): array
    {
        return [
            'name.required' => 'O nome é obrigatório.',
            'nome_doutor.max' => 'O nome do palhaço deve ter no máximo :max caracteres.',
            'email.required' => 'O e-mail é obrigatório.',
            'email.email' => 'Informe um e-mail válido.',
            'email.unique' => 'Este e-mail já está em uso.',
            'password.required' => 'A senha é obrigatória.',
            'password.min' => 'A senha deve ter pelo menos :min caracteres.',
            'password.confirmed' => 'A confirmação da senha não confere.',
            'cargo_ids.required' => 'Selecione pelo menos um cargo.',
            'cargo_ids.min' => 'Selecione pelo menos um cargo.',
            'cargo_ids.*.exists' => 'Um dos cargos selecionados é inválido.',
        ];
    }
}
