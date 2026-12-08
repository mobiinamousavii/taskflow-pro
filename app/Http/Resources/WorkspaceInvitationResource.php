<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class WorkspaceInvitationResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'invitation_token' => $this->token,
            // ​toIso8601String(): متدی روی آبجکت تاریخ در لاراول که تاریخ رو به رشته استاندارد بین‌المللی تبدیل میکنه
            'expires_at' => $this->expires_at,
            // ?->​toIso8601String(),
        ];
    }
}
