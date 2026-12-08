<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class Task_dependenciesRequest extends FormRequest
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
        $taskId = $this->route('task')?->id ?? $this->route('task');
        $projectId = $this->route('project')?->id ?? $this->route('project');
        return [
            'depends_on_task_id' => [
                'required',
                Rule::exists('tasks', 'id')->where('project_id', $projectId),
                Rule::notIn([$taskId]),
                Rule::unique('task_dependencies', 'depends_on_task_id')->where('task_id', $taskId),
            ],
        ];
    }
}
