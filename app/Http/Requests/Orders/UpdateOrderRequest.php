<?php

declare(strict_types=1);

namespace App\Http\Requests\Orders;

use App\Enums\OrderStatus;
use App\Models\Order;
use Illuminate\Foundation\Http\FormRequest;

class UpdateOrderRequest extends FormRequest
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
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'reported_issue' => ['nullable', 'string'],
            'client_notes' => ['nullable', 'string'],
            'preliminary_diagnosis' => ['nullable', 'string'],
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            $order = $this->route('order');
            if ($order instanceof Order) {
                if ($order->status === OrderStatus::ENTREGADA) {
                    $validator->errors()->add('order', 'La orden se encuentra en estado Entregada y es de solo lectura.');
                } elseif ($order->status === OrderStatus::CANCELADA) {
                    $validator->errors()->add('order', 'La orden se encuentra Cancelada y no admite modificaciones operativas.');
                }
            }
        });
    }
}
