<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Translation\PotentiallyTranslatedString;

class AccountingAmount implements ValidationRule
{
    public const MIN_VALUE = '0.00';

    /**
     * Batas maksimum sesuai tipe kolom database DECIMAL(15, 2).
     */
    public const MAX_VALUE = '9999999999999.99';

    public const SCALE = 2;

    public const OUT_OF_RANGE_MESSAGE = 'Nilai yang dimasukkan berada di luar batas yang diperbolehkan.';

    public function __construct(
        public readonly string $min = self::MIN_VALUE,
        public readonly string $max = self::MAX_VALUE,
        public readonly int $scale = self::SCALE,
    ) {}

    /**
     * Run the validation rule.
     *
     * @param  Closure(string, ?string=): PotentiallyTranslatedString  $fail
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_int($value) && ! is_float($value) && ! is_string($value)) {
            $fail('Nilai yang dimasukkan harus berupa angka yang valid.');

            return;
        }

        if (is_float($value) && ! is_finite($value)) {
            $fail(self::OUT_OF_RANGE_MESSAGE);

            return;
        }

        $raw = (string) $value;

        if (preg_match('/[eE]/', $raw) === 1) {
            $fail('Format angka tidak valid. Notasi eksponensial tidak diperbolehkan.');

            return;
        }

        if (preg_match('/^-\d+(?:\.\d+)?$/', $raw) === 1) {
            $fail(self::OUT_OF_RANGE_MESSAGE);

            return;
        }

        $pattern = sprintf('/^\d+(?:\.\d{1,%d})?$/', $this->scale);
        if (preg_match($pattern, $raw) !== 1) {
            $fail(sprintf(
                'Nilai yang dimasukkan harus berupa angka yang valid dengan maksimal %d angka di belakang koma.',
                $this->scale
            ));

            return;
        }

        $normalized = bcadd($raw, '0', $this->scale);

        if (bccomp($normalized, $this->min, $this->scale) < 0 || bccomp($normalized, $this->max, $this->scale) > 0) {
            $fail(self::OUT_OF_RANGE_MESSAGE);
        }
    }

    public static function normalize(int|float|string $value): string
    {
        return bcadd((string) $value, '0', self::SCALE);
    }
}
