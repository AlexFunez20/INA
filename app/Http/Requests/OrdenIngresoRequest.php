<?php

namespace App\Http\Requests;

use App\Models\OrdenIngreso;
use App\Models\Titulo;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class OrdenIngresoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /*
     * Si no se envían los montos, se toman del título (valor tierra y gastos administrativos).
     * Se pueden enviar para cambiarlos (el monto del título puede variar, pendiente de confirmar con el INA).
     */
    protected function prepareForValidation(): void
    {
        $titulo = is_numeric($this->input('titulo_id')) ? Titulo::find($this->input('titulo_id')) : null;

        foreach (['valor_tierra', 'gastos_admon'] as $campo) {
            if (! filled($this->input($campo)) && $titulo) {
                $this->merge([$campo => $titulo->{$campo}]);
            }
        }

        if (! filled($this->input('otros_ingresos'))) {
            $this->merge(['otros_ingresos' => 0]);
        }

        if ($this->input('forma_pago') === OrdenIngreso::FORMA_CONTADO) {
            $this->merge(['num_cuotas' => null, 'tipo_cuota' => null]);
        }
    }

    public function rules(): array
    {
        $credito = fn () => $this->input('forma_pago') === OrdenIngreso::FORMA_CREDITO;

        return [
            'numero' => ['required', 'string', 'max:30', Rule::unique('ordenes_ingreso', 'numero')],
            'fecha' => ['required', 'date'],
            'titulo_id' => ['required', 'integer', Rule::exists('titulos', 'id')->whereNull('deleted_at')->where(fn ($query) => $query->when(request()->attributes->get('regional_id'), fn ($q, $id) => $q->where('regional_id', $id)))],
            'valor_tierra' => ['required', 'numeric', 'min:0', 'decimal:0,2', 'max:999999999999.99'],
            'gastos_admon' => ['required', 'numeric', 'min:0', 'decimal:0,2', 'max:999999999999.99'],
            'otros_ingresos' => ['required', 'numeric', 'min:0', 'decimal:0,2', 'max:999999999999.99'],
            'forma_pago' => ['required', Rule::in([OrdenIngreso::FORMA_CONTADO, OrdenIngreso::FORMA_CREDITO])],
            'num_cuotas' => [Rule::requiredIf($credito), 'nullable', 'integer', 'min:1', 'max:600'],
            'tipo_cuota' => [Rule::requiredIf($credito), 'nullable', 'string', 'max:30'],
            'observaciones' => ['nullable', 'string'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $titulo = Titulo::find($this->input('titulo_id'));

                if ($titulo->estado === Titulo::ESTADO_ANULADO) {
                    $validator->errors()->add('titulo_id', 'El título está anulado y no admite órdenes de ingreso.');

                    return;
                }

                $vigente = OrdenIngreso::where('titulo_id', $titulo->id)
                    ->where('estado', '!=', OrdenIngreso::ESTADO_ANULADA)
                    ->exists();

                if ($vigente) {
                    $validator->errors()->add('titulo_id', 'El título ya tiene una orden de ingreso vigente.');
                }

                $total = OrdenIngreso::centavos($this->input('valor_tierra'))
                    + OrdenIngreso::centavos($this->input('gastos_admon'))
                    + OrdenIngreso::centavos($this->input('otros_ingresos'));

                if ($total <= 0) {
                    $validator->errors()->add('valor_tierra', 'El total de la orden debe ser mayor que cero.');
                }
            },
        ];
    }

    public function messages(): array
    {
        return [
            'numero.required' => 'El número de orden es obligatorio.',
            'numero.unique' => 'Ya existe una orden con ese número.',
            'fecha.required' => 'La fecha es obligatoria.',
            'fecha.date' => 'La fecha no es válida.',
            'titulo_id.required' => 'Debe indicar el título.',
            'titulo_id.exists' => 'El título indicado no existe.',
            '*.numeric' => 'El valor debe ser numérico.',
            '*.min' => 'El valor no puede ser negativo.',
            '*.decimal' => 'Los montos se escriben con máximo dos decimales.',
            'forma_pago.required' => 'Indique si el pago es de contado o a crédito.',
            'forma_pago.in' => 'La forma de pago debe ser «contado» o «credito».',
            'num_cuotas.required' => 'Indique en cuántas cuotas se paga.',
            'tipo_cuota.required' => 'Indique el tipo de cuota (por ejemplo, anual).',
        ];
    }
}
