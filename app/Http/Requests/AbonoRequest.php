<?php

namespace App\Http\Requests;

use App\Models\OrdenIngreso;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class AbonoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        foreach (OrdenIngreso::CONCEPTOS as $campo) {
            if (! filled($this->input($campo))) {
                $this->merge([$campo => 0]);
            }
        }
    }

    public function rules(): array
    {
        return [
            'numero_recibo' => ['required', 'string', 'max:30', Rule::unique('abonos', 'numero_recibo')],
            'fecha' => ['required', 'date'],
            'valor_tierra' => ['required', 'numeric', 'min:0', 'decimal:0,2', 'max:999999999999.99'],
            'gastos_admon' => ['required', 'numeric', 'min:0', 'decimal:0,2', 'max:999999999999.99'],
            'otros_ingresos' => ['required', 'numeric', 'min:0', 'decimal:0,2', 'max:999999999999.99'],
            'banco' => ['nullable', 'string', 'max:120'],
            'forma_pago' => ['nullable', 'string', 'max:30'],
            'descripcion' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $total = OrdenIngreso::centavos($this->input('valor_tierra'))
                    + OrdenIngreso::centavos($this->input('gastos_admon'))
                    + OrdenIngreso::centavos($this->input('otros_ingresos'));

                if ($total <= 0) {
                    $validator->errors()->add('valor_tierra', 'El abono debe ser mayor que cero.');
                }
            },
        ];
    }

    public function messages(): array
    {
        return [
            'numero_recibo.required' => 'El número de recibo es obligatorio.',
            'numero_recibo.unique' => 'Ya existe un recibo con ese número (los recibos anulados también conservan su número).',
            'fecha.required' => 'La fecha es obligatoria.',
            'fecha.date' => 'La fecha no es válida.',
            '*.numeric' => 'El valor debe ser numérico.',
            '*.min' => 'El valor no puede ser negativo.',
            '*.decimal' => 'Los montos se escriben con máximo dos decimales.',
        ];
    }
}
