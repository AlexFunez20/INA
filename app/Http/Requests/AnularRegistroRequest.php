<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Motivo obligatorio para anular órdenes y abonos (nada se borra, solo se anula). */
class AnularRegistroRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return ['motivo' => ['required', 'string', 'max:500']];
    }

    public function messages(): array
    {
        return ['motivo.required' => 'Debe escribir el motivo de la anulación.'];
    }
}
