<?php

declare(strict_types=1);

namespace Faridibin\PaystackLaravel\Http\Requests;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Response;

/**
 * Form request for validating incoming Paystack webhook payloads.
 *
 * Ensures the `event` field is a string and that `data` is present as an array.
 * Events this package doesn't know are accepted, so Paystack gets a 200 for them
 * instead of retrying them.
 */
class WebhookRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     *
     * @return bool
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'event' => ['required', 'string'],
            'data' => ['present', 'array'],
        ];
    }

    /**
     * Handle a failed validation attempt.
     *
     * @param  \Illuminate\Contracts\Validation\Validator  $validator
     * @return void
     *
     * @throws \Illuminate\Http\Exceptions\HttpResponseException
     */
    protected function failedValidation(Validator $validator)
    {
        $response = new Response('Validation failed:' . $validator->errors()->toJson(), 422);

        throw new HttpResponseException($response);
    }
}
