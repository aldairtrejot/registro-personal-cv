<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class FechaInicioQuincena implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (!in_array(substr((string) $value, 8, 2), ['01', '16'], true)) {
            $fail('La fecha de inicio en el puesto solo puede ser el día 1 o 16 de cada mes.');
        }
    }
}
