<?php

namespace App\Http\Resources\Subtask;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SubtaskUpdateResource extends JsonResource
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
            'task_id' => $this->task_id,
            'title' => $this->title,
            'is_complete' => $this->is_complete,
            'updated_at' => $this->updated_at,
        ];
    }
}
