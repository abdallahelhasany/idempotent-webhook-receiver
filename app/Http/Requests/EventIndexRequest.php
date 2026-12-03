<?php

namespace App\Http\Requests;

use App\Enums\EventStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class EventIndexRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'status' => ['nullable', Rule::enum(EventStatus::class)],
            'provider' => ['nullable', Rule::in(array_keys(config('webhooks.providers')))],
            'q' => ['nullable', 'string', 'max:100'],
        ];
    }
}
