<?php

namespace App\Http\Resources\Checklistitem;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ChecklistitemStoreResource extends JsonResource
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
            'items' => $this->whenLoaded('items', fn() => $this->items->map(fn($item) => [
                'id' => $item->id,
                'title' => $item->title,
                'is_completed' => (bool) $item->is_completed,
                'created_at' => $item->created_at,
            ])),
        ];
    }
}
