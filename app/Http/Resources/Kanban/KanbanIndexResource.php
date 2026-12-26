<?php

namespace App\Http\Resources\Kanban;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class KanbanIndexResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'           => $this->id,
            'project_id'   => $this->project_id,
            'name'         => $this->name,
            'position'     => $this->position,
            'is_completed' => $this->is_completed,
            'tasks'        => $this->whenLoaded('task', function () {
                return $this->task->map(fn($task) => [
                    'id'           => $task->id,
                    'project_id'   => $task->project_id,
                    'status_id'    => $task->status_id,
                    'title'        => $task->title,
                    'priority'     => $task->priority,
                    'position'     => $task->position,
                    'deadline'     => $task->deadline,
                    'completed_at' => $task->completed_at,
                    'assignee_id'  => $task->assignee_id,
                    'is_blocked'   => $task->is_blocked,
                ]);
            }),
        ];
    }
}