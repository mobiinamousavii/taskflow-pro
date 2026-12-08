<?php

namespace App\Http\Resources\Task;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TaskShowResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
         return [
            'id' => $this->id,
            'project_id' => $this->project_id,
            'status_id' => $this->status_id,
            'creator_id' => $this->creator_id,
            'assignee_id' => $this->assignee_id,
            'title' => $this->title,
            'description' => $this->description,
            'priority' => $this->priority,
            'position' => $this->position,
            'start_date' => $this->start_date,
            'deadline' => $this->deadline,
            'completed_at' => $this->completed_at,
            'created_at' => $this->created_at,
            'updated_at'=>$this->updated_at,
            'status' => $this->whenLoaded('status'),
            'assignee' => $this->whenLoaded('assignee'),
            'creator' => $this->whenLoaded('creator'),
        ];
    }
}
