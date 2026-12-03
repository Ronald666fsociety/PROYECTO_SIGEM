<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreComunicacionRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $user = $this->user();
        if ($user?->isLocal()) {
            $this->merge([
                'nivel' => 'iglesia',
                'iglesia_id' => $user->iglesia_id,
                'circuito_id' => $user->circuito_id,
            ]);
        } elseif ($user?->isCircuito()) {
            $this->merge(['circuito_id' => $user->circuito_id]);
        }
    }

    public function authorize(): bool
    {
        return $this->user()?->puedePublicarCirculares() ?? false;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'tipo' => ['required', 'in:circular'],
            'nivel' => ['required', 'in:iglesia,circuito,distrito'],
            'iglesia_id' => ['nullable', 'required_if:nivel,iglesia', 'integer', 'exists:iglesias,id'],
            'circuito_id' => ['nullable', 'required_if:nivel,circuito', 'integer', 'exists:circuitos,id'],
            'titulo' => ['required', 'string', 'max:255'],
            'contenido' => ['required', 'string', 'max:5000'],
            'prioridad' => ['required', 'in:normal,urgente'],
            'imagen_evidencia' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'iglesia_id.required_if' => 'Seleccione la iglesia destinataria.',
            'circuito_id.required_if' => 'Seleccione el circuito destinatario.',
            'imagen_evidencia.image' => 'El archivo adjunto debe ser una imagen válida de la nota firmada.',
            'imagen_evidencia.mimes' => 'La evidencia debe estar en formato JPG, JPEG, PNG o WEBP.',
            'imagen_evidencia.max' => 'La imagen de la nota firmada no debe superar los 5 MB.',
        ];
    }
}
