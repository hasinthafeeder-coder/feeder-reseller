<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Http\UploadedFile;

class SquareImage implements ValidationRule
{
    public function __construct(
        private readonly string $label = 'Image',
    ) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! $value instanceof UploadedFile) {
            return;
        }

        $path = $value->getRealPath();

        if (! is_string($path) || $path === '') {
            $fail($this->label.' must be a valid image.');

            return;
        }

        $size = @getimagesize($path);

        if ($size === false) {
            $fail($this->label.' must be a valid image.');

            return;
        }

        if ((int) $size[0] !== (int) $size[1]) {
            $fail($this->label.' must use a 1:1 square aspect ratio.');
        }
    }
}
