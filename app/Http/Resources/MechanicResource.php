<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class MechanicResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'user_id' => $this->user_id,
            'name' => $this->name ?? $this->full_name,
            'first_name' => $this->first_name,
            'last_name' => $this->last_name,
            'full_name' => $this->full_name,
            'document_type' => $this->document_type ?? 'CC',
            'document_number' => $this->document_number,
            'phone' => $this->phone,
            'email' => $this->email,
            'specialty' => $this->specialty,
            'status' => $this->status,
            'is_active' => (bool) ($this->is_active ?? in_array(strtolower((string) $this->status), ['active', 'activo'], true)),
            'orders_count' => $this->whenCounted('orders'),
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
