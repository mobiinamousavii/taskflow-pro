<?php

namespace App\Http\Resources\Comment;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CommentUpdateResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'         => $this->id,
            'task_id'    => $this->task_id,
            'user_id'    => $this->user_id,
            'body'       => $this->body,
            'updated_at' => $this->updated_at,
            'user'       => $this->whenLoaded('user'),
        ];
    }
}