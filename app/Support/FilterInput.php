<?php

namespace App\Support;

use Illuminate\Http\Request;

class FilterInput
{
    /** Nilai filter checklist: menerima satu nilai maupun array, mengabaikan isian kosong/bersarang. */
    public static function values(Request $request, string $key): array
    {
        return array_values(array_filter(
            (array) $request->query($key),
            fn ($value) => is_string($value) && $value !== ''
        ));
    }
}
