<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class UserResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'role' => $this->role->value,
            'is_active' => $this->is_active,
            'must_change_password' => (bool) $this->must_change_password,
            // Relatif terhadap base URL API; ?v= memecah cache saat foto diganti.
            'avatar_url' => $this->avatar_path
                ? "/users/{$this->id}/avatar?v={$this->updated_at?->timestamp}"
                : null,
            'employee' => new EmployeeResource($this->whenLoaded('employee')),
        ];
    }
}
