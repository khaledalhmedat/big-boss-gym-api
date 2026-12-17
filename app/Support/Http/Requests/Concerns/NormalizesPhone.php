<?php

namespace App\Support\Http\Requests\Concerns;

use App\Support\Phone\PhoneNumber;

/** Normalizes the listed phone fields before validation runs. */
trait NormalizesPhone
{
    /** @return list<string> */
    protected function phoneFields(): array
    {
        return ['phone'];
    }

    protected function prepareForValidation(): void
    {
        $normalized = [];

        foreach ($this->phoneFields() as $field) {
            if ($this->has($field)) {
                $normalized[$field] = PhoneNumber::normalize($this->input($field));
            }
        }

        $this->merge($normalized);
    }

    /** @return list<string> */
    protected function phoneRules(): array
    {
        return ['required', 'string', 'regex:'.PhoneNumber::PATTERN];
    }
}
