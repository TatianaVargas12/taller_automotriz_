<?php

declare(strict_types=1);

namespace App\Http\Requests\Mechanics;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreMechanicRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('name') && (! $this->has('first_name') || ! $this->has('last_name'))) {
            $parts = explode(' ', trim((string) $this->input('name')), 2);
            $this->merge([
                'first_name' => $this->input('first_name') ?: ($parts[0] ?? ''),
                'last_name' => $this->input('last_name') ?: ($parts[1] ?? $parts[0] ?? ''),
            ]);
        }
        if ($this->has('is_active') && ! $this->has('status')) {
            $this->merge([
                'status' => $this->boolean('is_active') ? 'Activo' : 'Inactivo',
            ]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'user_id' => ['nullable', 'integer', 'exists:users,id'],
            'name' => ['nullable', 'string', 'max:150'],
            'document_type' => ['nullable', 'string', 'max:20'],
            'first_name' => ['nullable', 'string', 'max:100'],
            'last_name' => ['nullable', 'string', 'max:100'],
            'document_number' => ['required', 'string', 'max:50', 'unique:mechanics,document_number'],
            'phone' => ['nullable', 'string', 'max:50'],
            'email' => ['nullable', 'string', 'email:rfc,filter', 'max:150'],
            'specialty' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'string', Rule::in(['Activo', 'Inactivo'])],
            'is_active' => ['nullable', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'first_name.required' => 'Los nombres del mecánico son obligatorios.',
            'last_name.required' => 'Los apellidos del mecánico son obligatorios.',
            'document_number.required' => 'El documento de identidad del mecánico es obligatorio.',
            'phone.required' => 'El teléfono del mecánico es obligatorio.',
        ];
    }
}
