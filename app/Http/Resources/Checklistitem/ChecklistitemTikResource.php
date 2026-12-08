<?php

namespace App\Http\Resources\Checklistitem;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ChecklistitemTikResource extends JsonResource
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
            'title' => $this->title,
            'is_completed' => (bool) $this->is_completed,
            'updated_at' => $this->updated_at,
        ];
    }
}
