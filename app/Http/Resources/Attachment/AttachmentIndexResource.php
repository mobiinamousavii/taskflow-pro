<?php

namespace App\Http\Resources\Attachment;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AttachmentIndexResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'            => $this->id,
            'task_id'       => $this->task_id,
            'user_id'       => $this->user_id,
            'original_name' => $this->original_name,
            'file_size'     => $this->file_size,
            'file_type'     => $this->file_type,
            'created_at'    => $this->created_at,
        ];
    }
}