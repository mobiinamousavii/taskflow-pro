<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ProjectRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $workspaceId = $this->route('workspace')?->id ?? $this->route('workspace');
        $projectId = $this->route('project')?->id ?? $this->route('project');
        $isUpdate = $this->isMethod('put') || $this->isMethod('patch');

        $uniqueName = Rule::unique('projects')
            ->where(fn ($q) => $q->where('workspace_id', $workspaceId));

        if ($isUpdate && $projectId) {
            $uniqueName = $uniqueName->ignore($projectId);
        }

        return [
            'name' => [
                $isUpdate ? 'sometimes' : 'required',
                'required',
                'string',
                'max:255',
                $uniqueName,
            ],
            'description' => 'nullable|string',
            'status' => 'nullable|in:planning,active,on_hold,completed,cancelled',
            'start_date' => [
                $isUpdate ? 'sometimes' : 'required',
                'required',
                'date',
            ],
            'deadline' => [
                $isUpdate ? 'sometimes' : 'required',
                'required',
                'date',
                'after_or_equal:start_date',
            ],
        ];
    }
}