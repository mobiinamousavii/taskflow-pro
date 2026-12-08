<?php

namespace App\Http\Resources\TaskDependency;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TaskDependencyStoreResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'                 => $this->id,
            'task_id'            => $this->task_id,
            'depends_on_task_id' => $this->depends_on_task_id,
            'created_at'         => $this->created_at,
            'updated_at'         => $this->updated_at,
        ];
    }
}