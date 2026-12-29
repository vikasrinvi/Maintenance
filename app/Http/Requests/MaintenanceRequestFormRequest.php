<?php

namespace App\Http\Requests;

use App\Models\MaintenanceRequest;
use App\Services\AttachmentService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class MaintenanceRequestFormRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'subject_type'        => ['required', Rule::in(array_keys(MaintenanceRequest::SUBJECTS))],
            'asset_id'            => 'nullable|required_if:subject_type,machine|exists:pm_assets,id',
            'subject'             => 'nullable|exclude_if:subject_type,machine|required_unless:subject_type,machine|string|max:150',
            'location'            => 'nullable|string|max:150',
            'entity_id'           => ['nullable', Rule::requiredIf(fn () => $this->subject_type !== 'machine' && $this->companies()->isNotEmpty()), Rule::in($this->companies()->modelKeys())],
            'component_id'        => 'nullable|exists:pm_assets,id|different:asset_id',
            'department_id'       => 'nullable|required_unless:subject_type,machine|exists:pm_departments,id',
            'request_type'        => ['required', Rule::in(array_keys(MaintenanceRequest::TYPES))],
            'priority'            => ['required', Rule::in(array_keys(MaintenanceRequest::PRIORITIES))],
            'shift_id'            => 'nullable|exists:pm_shifts,id',
            'problem_description' => 'required|string|min:10|max:3000',
            'problem_category_id' => 'nullable|exists:pm_categories,id',
            'machine_stopped'     => 'boolean',
            'production_affected' => 'boolean',
            'remarks'             => 'nullable|string|max:2000',
        ] + AttachmentService::stepRules();
    }

    protected function companies()
    {
        return app(\App\Services\EntityContext::class)->options();
    }

    public function messages(): array
    {
        return [
            'asset_id.required_if'         => 'Please choose the machine.',
            'subject.required_unless'      => 'Please say what needs work, for example "Toilet door, first floor".',
            'department_id.required_unless' => 'Please choose the department.',
            'entity_id.required'           => 'Please choose the company.',
        ];
    }

    protected function prepareForValidation(): void
    {
        $machine = $this->input('subject_type', 'machine') === 'machine';
        $this->merge([
            'subject_type'        => $this->input('subject_type') ?: 'machine',
            'asset_id'            => $machine ? $this->input('asset_id') : null,
            'component_id'        => $machine ? $this->input('component_id') : null,
            'entity_id'           => $this->input('entity_id') ?: app(\App\Services\EntityContext::class)->default(),
            'machine_stopped'     => $machine && $this->boolean('machine_stopped'),
            'production_affected' => $this->boolean('production_affected'),
        ]);
    }
}
