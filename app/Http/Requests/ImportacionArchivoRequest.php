<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ImportacionArchivoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'archivo' => ['required', 'file', 'mimes:xlsx,xls', 'max:20480'],
            'hoja' => ['nullable', 'string', 'max:100'],
        ];
    }

    public function messages(): array
    {
        return [
            'archivo.required' => 'Debes subir el libro de Excel del INA.',
            'archivo.file' => 'El archivo no se pudo subir. Intenta de nuevo.',
            'archivo.mimes' => 'El archivo debe ser un libro de Excel (.xlsx o .xls).',
            'archivo.max' => 'El archivo pesa más de 20 MB.',
        ];
    }
}