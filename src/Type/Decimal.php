<?php

namespace Popov\DatagridBundle\Type;

use NumberFormatter;
use ZfcDatagrid\Column\Type\AbstractType;
use ZfcDatagrid\Filter;

/**
 * Converts grid values to numbers. Localized input requires an explicit locale.
 */
class Decimal extends AbstractType
{
    protected $filterDefaultOperation = Filter::EQUAL;

    private ?NumberFormatter $formatter = null;
    private ?NumberFormatter $integerFormatter = null;

    public function __construct(
        private ?string $locale = null,
        private int $formatStyle = NumberFormatter::DECIMAL
    ) {}

    public function getTypeName(): string
    {
        return 'number';
    }

    public function getUserValue($val): int|float|null
    {
        if (is_bool($val)) {
            return (int) $val;
        }

        if (is_numeric($val) && (!$this->locale || !is_string($val) || !str_contains($val, '.'))) {
            $number = $val + 0;

            return is_int($number) || is_finite($number) ? $number : null;
        }

        if (!$this->locale || !is_string($val)) {
            return null;
        }

        return $this->parseLocalized(trim($val));
    }

    protected function parseLocalized(string $value): int|float|null
    {
        $this->formatter ??= new NumberFormatter($this->locale, $this->formatStyle);

        // ICU reports its offset in UTF-16 code units.
        $length = intdiv(strlen(mb_convert_encoding($value, 'UTF-16LE', 'UTF-8')), 2);
        $offset = 0;
        $number = $this->formatter->parse($value, NumberFormatter::TYPE_DOUBLE, $offset);
        if ($number === false || $offset !== $length || !is_finite($number)) {
            return null;
        }

        if (abs($number) < 2 ** 53) {
            return floor($number) === $number ? (int) $number : $number;
        }

        // Re-read large integers without the intermediate double rounding them.
        if ($this->integerFormatter === null) {
            $this->integerFormatter = clone $this->formatter;
            $this->integerFormatter->setAttribute(NumberFormatter::PARSE_INT_ONLY, 1);
        }

        $offset = 0;
        $integer = $this->integerFormatter->parse($value, NumberFormatter::TYPE_INT64, $offset);

        return $integer !== false && $offset === $length ? $integer : $number;
    }
}
