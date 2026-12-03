<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreConteoRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user()?->hasAccesoDistrito() || $this->user()?->isLocal();
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'iglesia_id' => ['required', 'integer', 'exists:iglesias,id'],
            'anio' => ['required', 'integer', 'between:2000,2050'],
            'mes' => ['required', 'integer', 'between:1,12'],
            'total_activos' => ['required', 'integer', 'min:0'],
            'total_inactivos' => ['nullable', 'integer', 'min:0'],
            'total_nuevos' => ['nullable', 'integer', 'min:0'],
            'total_transferidos' => ['nullable', 'integer', 'min:0'],
            'total_bajas' => ['nullable', 'integer', 'min:0'],
            'fecha_corte' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'estado' => ['nullable', 'in:borrador'],
            'es_sintetico' => ['sometimes', 'boolean'],
            'fuente_datos' => [Rule::requiredIf(fn (): bool => ! $this->boolean('es_sintetico', true)), 'nullable', 'string', 'max:150'],
            'version_datos' => ['nullable', 'string', 'max:80'],
            'observaciones_calidad' => ['nullable', 'string', 'max:500'],
        ];
    }

    /** @return array<int, callable> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->hasAny(['anio', 'mes', 'fecha_corte'])) {
                return;
            }
            if ($this->integer('anio') * 12 + $this->integer('mes') > (int) now()->year * 12 + (int) now()->month) {
                $validator->errors()->add('mes', 'No se puede registrar un conteo de un mes futuro.');
            }
            if ($this->filled('fecha_corte') && substr($this->string('fecha_corte')->toString(), 0, 7) !== sprintf('%04d-%02d', $this->integer('anio'), $this->integer('mes'))) {
                $validator->errors()->add('fecha_corte', 'La fecha de corte debe pertenecer al año y mes registrados.');
            }
        }];
    }

    public function messages(): array
    {
        return ['estado.in' => 'El registro manual se guarda como borrador; la validación corresponde al responsable institucional.'];
    }
}
