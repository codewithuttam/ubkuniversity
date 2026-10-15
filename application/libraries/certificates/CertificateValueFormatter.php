<?php
defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Turns raw snapshot values into the text printed on a certificate,
 * applying the placeholder filters allowed by CertificateTemplateValidator:
 *
 *   {{student.dob}}                    -> 15-08-2012 (branch date format)
 *   {{student.dob|date:d F Y}}         -> 15 August 2012
 *   {{student.dob|date_words}}         -> Fifteenth August Two Thousand Twelve
 *   {{attendance.total_present_days|number_words}} -> One Hundred Ninety Eight
 *   {{fees.total_paid_session|money}}  -> 45,000.00
 *   {{student.house|default:N/A|upper}}
 *
 * Output is plain text; the renderer escapes it.
 */
class CertificateValueFormatter
{
    private const ONES = ['', 'One', 'Two', 'Three', 'Four', 'Five', 'Six', 'Seven', 'Eight', 'Nine', 'Ten', 'Eleven', 'Twelve',
        'Thirteen', 'Fourteen', 'Fifteen', 'Sixteen', 'Seventeen', 'Eighteen', 'Nineteen'];
    private const TENS = ['', '', 'Twenty', 'Thirty', 'Forty', 'Fifty', 'Sixty', 'Seventy', 'Eighty', 'Ninety'];
    private const ORDINALS = [1 => 'First', 'Second', 'Third', 'Fourth', 'Fifth', 'Sixth', 'Seventh', 'Eighth', 'Ninth', 'Tenth',
        'Eleventh', 'Twelfth', 'Thirteenth', 'Fourteenth', 'Fifteenth', 'Sixteenth', 'Seventeenth', 'Eighteenth', 'Nineteenth',
        'Twentieth', 'Twenty First', 'Twenty Second', 'Twenty Third', 'Twenty Fourth', 'Twenty Fifth', 'Twenty Sixth',
        'Twenty Seventh', 'Twenty Eighth', 'Twenty Ninth', 'Thirtieth', 'Thirty First'];

    private string $dateFormat;

    public function __construct(string $dateFormat = 'd-m-Y')
    {
        $this->dateFormat = $dateFormat;
    }

    /**
     * @param mixed $value raw snapshot value
     */
    public function format($value, string $valueType, string $filterChain = ''): string
    {
        $text = $this->baseText($value, $valueType);
        $raw = is_scalar($value) ? (string) $value : '';

        foreach (array_filter(array_map('trim', explode('|', $filterChain))) as $filter) {
            [$name, $argument] = array_pad(explode(':', $filter, 2), 2, null);
            $text = match ($name) {
                'upper'        => mb_strtoupper($text),
                'lower'        => mb_strtolower($text),
                'title'        => mb_convert_case($text, MB_CASE_TITLE),
                'date'         => $this->formatDate($raw, $argument ?? $this->dateFormat) ?? $text,
                'date_words'   => $this->dateInWords($raw) ?? $text,
                'number_words' => is_numeric($raw) ? $this->numberInWords((int) floor((float) $raw)) : $text,
                'money'        => is_numeric($raw) ? number_format((float) $raw, 2) : $text,
                'default'      => $text === '' ? (string) $argument : $text,
                default        => $text,
            };
        }

        return $text;
    }

    /**
     * @param mixed $value
     */
    private function baseText($value, string $valueType): string
    {
        if ($value === null || is_array($value)) {
            return '';
        }
        $value = trim((string) $value);
        if ($value === '') {
            return '';
        }

        if ($valueType === 'date' && strpos($value, '0000-00-00') === 0) {
            return '';
        }

        return match ($valueType) {
            'date'  => $this->formatDate($value, $this->dateFormat) ?? $value,
            'money' => is_numeric($value) ? number_format((float) $value, 2) : $value,
            default => $value,
        };
    }

    public function formatDate(string $value, string $format): ?string
    {
        $date = $this->parseDate($value);

        return $date === null ? null : $date->format($format);
    }

    public function dateInWords(string $value): ?string
    {
        $date = $this->parseDate($value);
        if ($date === null) {
            return null;
        }

        return sprintf('%s %s %s', self::ORDINALS[(int) $date->format('j')], $date->format('F'), $this->numberInWords((int) $date->format('Y')));
    }

    /**
     * Indian numbering (Thousand, Lakh, Crore), title case, no "and".
     */
    public function numberInWords(int $number): string
    {
        if ($number === 0) {
            return 'Zero';
        }
        if ($number < 0) {
            return 'Minus ' . $this->numberInWords(-$number);
        }

        $parts = [];
        foreach ([[10000000, 'Crore'], [100000, 'Lakh'], [1000, 'Thousand'], [100, 'Hundred']] as [$unit, $name]) {
            if ($number >= $unit) {
                $parts[] = $this->numberInWords(intdiv($number, $unit)) . ' ' . $name;
                $number %= $unit;
            }
        }
        if ($number > 0) {
            $parts[] = $number < 20 ? self::ONES[$number] : trim(self::TENS[intdiv($number, 10)] . ' ' . self::ONES[$number % 10]);
        }

        return implode(' ', $parts);
    }

    private function parseDate(string $value): ?DateTimeImmutable
    {
        $value = trim($value);
        if ($value === '' || strpos($value, '0000-00-00') === 0) {
            return null;
        }
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', substr($value, 0, 10));

        return $date === false ? null : $date;
    }
}
