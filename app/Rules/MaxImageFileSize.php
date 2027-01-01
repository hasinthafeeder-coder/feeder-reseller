<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Http\UploadedFile;

class MaxImageFileSize implements ValidationRule
{
    public function __construct(
        private readonly int $maxKilobytes = 2048,
    ) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! $value instanceof UploadedFile) {
            return;
        }

        $mimeType = (string) $value->getMimeType();

        if (! str_starts_with($mimeType, 'image/')) {
            return;
        }

        if ($value->getSize() > ($this->maxKilobytes * 1024)) {
            $fail('Image files must be 2 MB or smaller.');
        }
    }
}
