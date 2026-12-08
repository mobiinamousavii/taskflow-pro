<?php

namespace App\Http\Resources\ProjectStatus;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ProjectStatusUpdateResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'           => $this->id,
            'project_id'   => $this->project_id,
            'name'         => $this->name,
            'position'     => $this->position,
            'is_completed' => (bool) $this->is_completed,
            'updated_at'   => $this->updated_at,
        ];
    }
}