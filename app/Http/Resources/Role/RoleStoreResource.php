<?php

namespace App\Http\Resources\Role;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class RoleStoreResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'           => $this->id,
            'workspace_id' => $this->workspace_id,
            'name'         => $this->name,
            'label'        => $this->label,
            'created_at'   => $this->created_at,
            'updated_at'   => $this->updated_at,
            'permissions'  => $this->whenLoaded('permissions'),
        ];
    }
}