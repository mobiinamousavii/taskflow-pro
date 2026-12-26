<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\DB;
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
                function ($attribute, $value, $fail) use ($taskId) {
                    $taskId = (int) $taskId;
                    $targetId = (int) $value;

                    $visited = [];
                    $queue = [$targetId];

                    while (! empty($queue)) {
                        $currentId = array_shift($queue);

                        if ($currentId === $taskId) {
                            $fail('وابستگی حلقه‌ای مجاز نیست.');
                            return;
                        }

                        if (isset($visited[$currentId])) {
                            continue;
                        }
                        $visited[$currentId] = true;

                        $parents = DB::table('task_dependencies')
                            ->where('task_id', $currentId)
                            ->pluck('depends_on_task_id');

                        foreach ($parents as $parentId) {
                            $parentId = (int) $parentId;
                            if (! isset($visited[$parentId])) {
                                $queue[] = $parentId;
                            }
                        }
                    }
                },
            ],
        ];
    }
}
