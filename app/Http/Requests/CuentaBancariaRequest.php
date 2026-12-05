<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class CuentaBancariaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'nombre' => ['sometimes', 'required', 'string', 'max:100'],
            'numero_cuenta' => ['sometimes', 'required', 'string', 'max:30', 'regex:/^[0-9\-]+$/'],
            'banco' => ['sometimes', 'required', 'string', 'max:50'],
        ];
    }

    public function messages(): array
    {
        return [
            'numero_cuenta.regex' => 'El número de cuenta solo puede llevar números y guiones.',
            '*.required' => 'Este dato es obligatorio.',
        ];
    }
}
