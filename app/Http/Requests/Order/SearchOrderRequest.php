<?php

namespace App\Http\Requests\Order;

use Illuminate\Foundation\Http\FormRequest;

class SearchOrderRequest extends FormRequest
{
    public const MIN_LENGTH = 3;

    public const MAX_LENGTH = 100;

    /**
     * Invalid input returns to the empty search page instead of the referrer,
     * so a malformed URL can never loop back onto itself.
     */
    protected $redirectRoute = 'orders.search';

    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'q' => ['nullable', 'string', 'min:'.self::MIN_LENGTH, 'max:'.self::MAX_LENGTH],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }

    public function messages(): array
    {
        return [
            'q.min' => 'Enter at least '.self::MIN_LENGTH.' characters to search.',
            'q.max' => 'Search text may not be longer than '.self::MAX_LENGTH.' characters.',
            'q.string' => 'Enter a valid search term.',
        ];
    }

    public function searchTerm(): string
    {
        return trim((string) $this->validated('q', ''));
    }
}
