<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class Workspace_InvitationRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $workspace = $this->route('workspace');
        $workspaceId = is_object($workspace) ? $workspace->id : $workspace;
        return [
            'email' => ['required', 'email'],
            'role_id' => [
                'required',
                Rule::exists('roles', 'id')->where('workspace_id', $workspaceId)
            ],
        ];
    }
}
