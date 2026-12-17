<?php

namespace App\Http\Resources\ActivityLog;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ActivityLogIndexResource extends JsonResource
{
    // public function toArray(Request $request): array
    // {
    //     return [
    //         'id'          => $this->id,
    //         'task_id'     => $this->task_id,
    //         'project_id'  => $this->project_id,
    //         'user_id'     => $this->user_id,
    //         'action'      => $this->action,
    //         'description' => $this->description,
    //         'created_at'  => $this->created_at,
    //         'user'        => $this->whenLoaded('user'),
    //         'old_value'  => $this->old_value,
    //         'new_value'  => $this->new_value,
    //     ];
    // }

    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'action' => $this->action,
            'description' => $this->description,
            'user' => $this->whenLoaded('user'),
            'old_value' => $this->old_value,
            'new_value' => $this->new_value,
            'created_at' => $this->created_at,
        ];
    }
}
