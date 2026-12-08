<?php

namespace App\Http\Resources\Project;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ProjectStoreResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'           => $this->id,
            'workspace_id' => $this->workspace_id,
            'name'         => $this->name,
            'description'  => $this->description,
            'start_date'   => $this->start_date,
            'deadline'     => $this->deadline,
            'status'       => $this->status,
            'created_by'   => $this->created_by,
            'created_at'   => $this->created_at,
            'statuses'     => $this->whenLoaded('status'),
        ];
    }
}