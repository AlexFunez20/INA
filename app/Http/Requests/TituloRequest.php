<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class TituloRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** Los datos de inscripción y del registro interno se pueden mandar anidados, igual que como los devuelve la API. */
    private const GRUPOS_REGISTRO = [
        'registro_propiedad' => ['numero' => 'reg_prop_numero', 'tomo' => 'reg_prop_tomo', 'fecha' => 'reg_prop_fecha'],
        'registro_ina' => ['numero' => 'ina_numero', 'lista' => 'ina_lista', 'rollo' => 'ina_rollo', 'fecha' => 'ina_fecha'],
    ];

    protected function prepareForValidation(): void
    {
        foreach (self::GRUPOS_REGISTRO as $grupo => $campos) {
            $datos = $this->input($grupo);

            if (! is_array($datos)) {
                continue;
            }

            foreach ($campos as $clave => $campo) {
                if (array_key_exists($clave, $datos)) {
                    $this->merge([$campo => $datos[$clave]]);
                }
            }
        }

        foreach (['area_has', 'valor_tierra', 'gastos_admon'] as $field) {
            if ($this->exists($field) && $this->input($field) === null) {
                $this->merge([$field => 0]);
            }
        }
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->hasAny(['fecha_incoado', 'fecha_emision'])
                    || ! $this->hasAny(['fecha_incoado', 'fecha_emision'])) {
                    return;
                }

                $titulo = $this->route('titulo');
                $incoado = $this->input('fecha_incoado', $titulo?->fecha_incoado?->toDateString());
                $emision = $this->input('fecha_emision', $titulo?->fecha_emision?->toDateString());

                if ($incoado !== null && $emision !== null && strtotime($emision) < strtotime($incoado)) {
                    $validator->errors()->add('fecha_emision', 'La fecha de emisión debe ser igual o posterior a la fecha de incoación.');
                }
            },
        ];
    }

    public function rules(): array
    {
        $req = $this->isMethod('post') ? 'required' : 'sometimes';
        $id = $this->route('titulo')?->id;

        $camposEmpresa = json_decode(file_get_contents(resource_path('campos-eacp.json')), true, flags: JSON_THROW_ON_ERROR);
        $reglasEmpresa = [];
        foreach ($camposEmpresa as $campo => [, $tipo]) {
            $reglasEmpresa["cartera_empresa_excel.{$campo}"] = ['nullable', ...match ($tipo) {
                'monto' => ['numeric', 'min:0', 'max:999999999999.99'],
                'entero' => ['integer', 'min:1', 'max:1000000'],
                'date' => ['date_format:Y-m-d'],
                default => ['string', 'max:255'],
            }];
        }

        return $reglasEmpresa + [
            'cartera_empresa_excel' => ['sometimes', 'array:'.implode(',', array_keys($camposEmpresa))],
            'numero' => ['nullable', 'integer', 'min:1'],
            'expediente' => [$req, 'string', 'max:50',
                Rule::unique('titulos', 'expediente')->ignore($id)->whereNull('deleted_at')],
            'beneficiario_id' => [$req, Rule::exists('beneficiarios', 'id')->whereNull('deleted_at')->where(fn ($query) => $query->when(request()->attributes->get('regional_id'), fn ($q, $id) => $q->where('regional_id', $id)))],
            'municipio_id' => [$req, 'exists:municipios,id'],
            'tipo_titulo_id' => ['nullable', 'exists:tipos_titulo,id'],
            'aldea' => ['nullable', 'string', 'max:150'],
            'area_has' => ['nullable', 'numeric', 'min:0'],
            'fecha_incoado' => ['nullable', 'date'],
            'fecha_emision' => ['nullable', 'date'],
            'valor_tierra' => ['nullable', 'numeric', 'min:0'],
            'gastos_admon' => ['nullable', 'numeric', 'min:0'],
            'ubicacion_fisica' => ['nullable', 'string', 'max:150'],
            'observaciones' => ['nullable', 'string'],
            'reg_prop_numero' => ['nullable', 'string', 'max:50'],
            'reg_prop_tomo' => ['nullable', 'string', 'max:50'],
            'reg_prop_fecha' => ['nullable', 'date'],
            'ina_numero' => ['nullable', 'string', 'max:50'],
            'ina_lista' => ['nullable', 'string', 'max:50'],
            'ina_rollo' => ['nullable', 'string', 'max:50'],
            'ina_fecha' => ['nullable', 'date'],
        ];
    }
}