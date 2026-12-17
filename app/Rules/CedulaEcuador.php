<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Cédula ecuatoriana de 10 dígitos: provincia 01-24 o 30, tercer dígito menor a 6
 * y dígito verificador (módulo 10).
 */
class CedulaEcuador implements ValidationRule
{
    public static function esValida(string $ci): bool
    {
        if (!preg_match('/^\d{10}$/', $ci)) {
            return false;
        }
        $provincia = (int) substr($ci, 0, 2);
        if (!(($provincia >= 1 && $provincia <= 24) || $provincia === 30)) {
            return false;
        }
        if ((int) $ci[2] >= 6) {
            return false;
        }
        $suma = 0;
        for ($i = 0; $i < 9; $i++) {
            $d = (int) $ci[$i] * ($i % 2 === 0 ? 2 : 1);
            $suma += $d > 9 ? $d - 9 : $d;
        }
        $verificador = (10 - ($suma % 10)) % 10;
        return $verificador === (int) $ci[9];
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (!self::esValida((string) $value)) {
            $fail('La cédula no es válida.');
        }
    }
}
