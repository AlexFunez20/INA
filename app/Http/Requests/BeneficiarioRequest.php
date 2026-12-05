<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class BeneficiarioRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if ($this->exists('tipo') && $this->input('tipo') === null) {
            $this->merge(['tipo' => 'persona']);
        }
    }

    public function rules(): array
    {
        $req = $this->isMethod('post') ? 'required' : 'sometimes';

        return [
            'nombre' => [$req, 'string', 'max:200'],
            'identidad' => [
                Rule::requiredIf(fn () => $this->isMethod('post') && $this->input('tipo') === 'empresa_campesina'),
                'nullable', 'string', 'max:30',
            ],
            'rtn' => ['nullable', 'string', 'max:20', 'regex:/^[0-9\-]+$/'],
            'sexo' => ['nullable', Rule::in(['masculino', 'femenino'])],
            'telefono' => ['nullable', 'string', 'max:30'],
            'direccion' => ['nullable', 'string', 'max:255'],
            'tipo' => ['nullable', Rule::in(['persona', 'empresa_campesina'])],
        ];
    }

    public function messages(): array
    {
        return [
            'identidad.required' => 'La identidad es obligatoria para registrar una empresa campesina.',
            'rtn.regex' => 'El RTN solo puede llevar números y guiones.',
            'rtn.max' => 'El RTN no puede tener más de 20 caracteres.',
        ];
    }
}
