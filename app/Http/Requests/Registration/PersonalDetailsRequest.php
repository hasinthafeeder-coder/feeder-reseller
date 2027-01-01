<?php

namespace App\Http\Requests\Registration;

use App\Rules\SquareImage;
use Feeder\Core\Services\CountryRegistrationRuleService;
use Feeder\Core\Validation\Rules\ValidCountryIdentityDocument;
use Illuminate\Foundation\Http\FormRequest;

class PersonalDetailsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $rules = app(CountryRegistrationRuleService::class)->resolveForResellerRegistration();

        $this->merge([
            'first_name' => trim((string) $this->input('first_name')),
            'last_name' => trim((string) $this->input('last_name')),
            'nic' => $rules->normalizeIdentityDocument((string) $this->input('nic')),
            'address' => trim((string) $this->input('address')),
            'profile_photo_uuid' => filled($this->input('profile_photo_uuid'))
                ? strtoupper(trim((string) $this->input('profile_photo_uuid')))
                : null,
        ]);
    }

    public function rules(): array
    {
        $rules = app(CountryRegistrationRuleService::class)->resolveForResellerRegistration();

        return [
            'user_uuid' => ['required', 'string', 'size:10'],
            'first_name' => ['required', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
            'nic' => [
                'required',
                'string',
                'max:50',
                new ValidCountryIdentityDocument($rules),
            ],
            'address' => ['required', 'string', 'max:500'],
            'profile_photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048', new SquareImage('Profile photo')],
            'profile_photo_uuid' => ['nullable', 'string', 'size:10'],
        ];
    }

    public function messages(): array
    {
        return [
            'user_uuid.required' => 'Registration session is required.',
            'user_uuid.size' => 'Invalid registration session.',
            'first_name.required' => 'First name is required.',
            'last_name.required' => 'Last name is required.',
            'nic.required' => 'NIC number is required.',
            'address.required' => 'Residential address is required.',
            'profile_photo.image' => 'Profile photo must be an image.',
            'profile_photo.mimes' => 'Profile photo must be a JPG, PNG, or WebP image.',
            'profile_photo.max' => 'Maximum profile photo size is 2 MB.',
            'profile_photo_uuid.size' => 'Invalid profile photo reference.',
        ];
    }
}
