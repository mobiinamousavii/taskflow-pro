<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ProjectStatusRequest extends FormRequest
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
        $isUpdate = $this->isMethod('put') || $this->isMethod('patch');
        $project = $this->route('project');
        $statusId = $this->route('status');

        return [
            'name' => [
                $isUpdate ? 'sometimes' : 'required',
                'string',
                'max:100',
                Rule::unique('project_statuses', 'name')
                    ->where('project_id', $project->id)
                    ->ignore($statusId),
            ],
            'position' => 'sometimes|integer|min:1',
            'is_completed' => 'nullable|boolean',
            'is_in_progress' => 'nullable|boolean',
        ];
    }
}
