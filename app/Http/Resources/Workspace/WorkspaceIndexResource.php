<?php

namespace App\Http\Resources\Workspace;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class WorkspaceIndexResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
        'id'=>$this->id,
              'owner_id'=>$this->owner_id,
              'name'=>$this->name,
              'description'=>$this->description,
              'created_at'=>$this->created_at,
              'projects_count'=>$this->whenCounted('projects'),
        ];
    }
}
