<?php

namespace App\Http\Controllers;

use Illuminate\Support\Str;

abstract class Controller
{
    /**
     * Text from a request, without the spaces around it. A list or anything else that isn't text counts as empty.
     */
    protected function text(mixed $value): string
    {
        return is_scalar($value) ? Str::trim((string) $value) : '';
    }

    /**
     * Whether this is a number the database can hold ("1e999" is numeric, but too large to store).
     */
    protected function isNumber(mixed $value): bool
    {
        return is_numeric($value) && is_finite((float) $value);
    }
}
