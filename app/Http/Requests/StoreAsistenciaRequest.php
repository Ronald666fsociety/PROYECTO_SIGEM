<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreAsistenciaRequest extends FormRequest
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
            'total_asistencias' => ['required', 'integer', 'min:0'],
            'numero_reuniones' => ['required', 'integer', 'between:0,31'],
            'es_sintetico' => ['sometimes', 'boolean'],
            'fuente_datos' => [Rule::requiredIf(fn (): bool => ! $this->boolean('es_sintetico', true)), 'nullable', 'string', 'max:150'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            if (! $validator->errors()->hasAny(['anio', 'mes']) && $this->integer('anio') * 12 + $this->integer('mes') > (int) now()->year * 12 + (int) now()->month) {
                $validator->errors()->add('mes', 'No se puede registrar asistencia de un mes futuro.');
            }
            if (! $validator->errors()->hasAny(['total_asistencias', 'numero_reuniones']) && $this->integer('total_asistencias') > 0 && $this->integer('numero_reuniones') === 0) {
                $validator->errors()->add('numero_reuniones', 'Registre el número de reuniones incluidas en el total de asistencias.');
            }
        }];
    }
}
