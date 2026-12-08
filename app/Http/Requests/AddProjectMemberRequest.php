<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AddProjectMemberRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $workspaceId = $this->route('workspace')?->id ?? $this->route('workspace');

        return [
            'user_id' => [
                'required',
                Rule::exists('workspace_users', 'user_id')->where('workspace_id', $workspaceId),
            ],
            'role_id' => [
                'required',
                Rule::exists('roles', 'id')->where('workspace_id', $workspaceId),
            ],
        ];
    }
}