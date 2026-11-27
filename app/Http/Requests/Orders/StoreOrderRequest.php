<?php

declare(strict_types=1);

namespace App\Http\Requests\Orders;

use App\Models\Vehicle;
use Illuminate\Foundation\Http\FormRequest;

class StoreOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('client_notes') && ! $this->has('reported_issue')) {
            $this->merge([
                'reported_issue' => $this->input('client_notes'),
            ]);
        }
        if (! $this->has('reported_issue')) {
            $this->merge([
                'reported_issue' => 'Revisión técnica vehicular general',
            ]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'vehicle_id' => ['required', 'integer', 'exists:vehicles,id'],
            'client_id' => ['nullable', 'integer', 'exists:clients,id'],
            'entry_mileage' => ['required', 'integer', 'min:0'],
            'reported_issue' => ['nullable', 'string'],
            'client_notes' => ['nullable', 'string'],
            'estimated_delivery_date' => ['nullable', 'date'],
            'preliminary_diagnosis' => ['nullable', 'string'],
            'allow_lower_mileage' => ['nullable', 'boolean'],
            'override_mileage' => ['nullable', 'boolean'],
            'mileage_correction_reason' => ['nullable', 'string', 'max:500'],
            'override_reason' => ['nullable', 'string', 'max:500'],
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            $vehicleId = $this->input('vehicle_id');
            $entryMileage = $this->input('entry_mileage');

            if ($vehicleId && is_numeric($entryMileage)) {
                $vehicle = Vehicle::find($vehicleId);
                if ($vehicle && (int) $entryMileage < (int) $vehicle->current_mileage) {
                    $allowLower = (bool) ($this->input('allow_lower_mileage') ?? $this->input('override_mileage') ?? false);
                    $reason = trim((string) ($this->input('mileage_correction_reason') ?? $this->input('override_reason') ?? ''));
                    $user = $this->user();
                    $isAdmin = $user && $user->isAdmin();

                    if (! $isAdmin || ! $allowLower || strlen($reason) < 10) {
                        $validator->errors()->add(
                            'entry_mileage',
                            "El kilometraje de entrada ({$entryMileage} km) no puede ser inferior al último registrado en el vehículo ({$vehicle->current_mileage} km) sin autorización administrativa debidamente justificada."
                        );
                    }
                }
            }
        });
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'vehicle_id.required' => 'Debe asociar un vehículo activo existente a la orden.',
            'vehicle_id.exists' => 'El vehículo indicado no existe en el sistema.',
            'entry_mileage.required' => 'El kilometraje de recepción es obligatorio.',
            'reported_issue.required' => 'Debe ingresar el problema reportado por el cliente.',
        ];
    }
}
