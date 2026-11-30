<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class EnvioIpRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'fecha' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'referencia' => ['required', 'string', 'max:100'],
            'responsable' => ['required', 'string', 'max:150'],
            'observaciones' => ['nullable', 'string', 'max:1000'],
            'titulos' => ['required', 'array', 'min:1', 'max:200'],
            'titulos.*' => ['integer', 'distinct', Rule::exists('titulos', 'id')->whereNull('deleted_at')],
        ];
    }

    public function messages(): array
    {
        return [
            'fecha.before_or_equal' => 'La fecha de envío no puede ser futura.',
            'referencia.required' => 'Escriba la referencia del trámite.',
            'responsable.required' => 'Indique quién lleva los títulos.',
            'titulos.required' => 'Seleccione al menos un título.',
            'titulos.*.distinct' => 'Hay títulos repetidos en la lista.',
            'titulos.*.exists' => 'Alguno de los títulos no existe.',
        ];
    }
}