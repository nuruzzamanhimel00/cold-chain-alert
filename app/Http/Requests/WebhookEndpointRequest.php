<?php

namespace App\Http\Requests;

use App\Enums\WebhookEvent;
use App\Models\WebhookEndpoint;
use App\Rules\SafeWebhookUrl;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class WebhookEndpointRequest extends FormRequest
{
    /**
     * Get the validation rules for creating and updating a webhook endpoint.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(SafeWebhookUrl $safeUrl): array
    {
        // An unchanged URL is not looked up again, so an endpoint whose host
        // stopped resolving can still be switched off. Sending always checks it.
        $endpoint = $this->route('endpoint');
        $urlIsNew = ! $endpoint instanceof WebhookEndpoint || $this->input('url') !== $endpoint->url;

        return [
            'url' => ['bail', 'required', 'string', 'max:2048', 'url:http,https', Rule::when($urlIsNew, [$safeUrl])],
            'events' => ['required', 'array', 'min:1'],
            'events.*' => ['required', 'distinct', Rule::enum(WebhookEvent::class)],
            'is_active' => ['sometimes', 'boolean'],
            // Optional: generated for a new endpoint and kept on update.
            'secret' => ['nullable', 'string', 'min:16', 'max:255'],
        ];
    }
}
