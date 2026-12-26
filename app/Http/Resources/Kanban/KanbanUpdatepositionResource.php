<?php

namespace App\Http\Resources\Kanban;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class KanbanUpdatePositionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'           => $this->id,
            'project_id'   => $this->project_id,
            'status_id'    => $this->status_id,
            'title'        => $this->title,
            'priority'     => $this->priority,
            'position'     => $this->position,
            'completed_at' => $this->completed_at,
            'status'       => $this->whenLoaded('status'),
            'is_blocked'   => $this->is_blocked,
        ];
    }
}