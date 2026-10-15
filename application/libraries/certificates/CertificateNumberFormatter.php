<?php
defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Certificate number formats, e.g. "{PREFIX}/{SESSION}/{SEQ:4}" -> TC/2026-2027/0007.
 *
 * Tokens: {PREFIX} type prefix, {TYPE} type code, {SESSION} academic session
 * name, {YYYY} {YY} {MM} issue date, {BRANCH} branch id, {SEQ} or {SEQ:n}
 * zero-padded sequence (n = 1..10). Literal text may use letters, digits
 * and / - _ .
 *
 * The format rules guarantee that two different sequences can never print
 * the same number (which the unique key on certificate_issued would reject):
 *  - per-type numbering must include {PREFIX} or {TYPE};
 *  - numbering that resets every academic year must include {SESSION}.
 */
class CertificateNumberFormatter
{
    public const MAX_LENGTH = 80;
    private const TOKEN_PATTERN = '/\{(PREFIX|TYPE|SESSION|YYYY|YY|MM|BRANCH|SEQ(?::(\d{1,2}))?)\}/';

    /**
     * @return list<string> error messages (empty = valid)
     */
    public static function validateFormat(string $format, string $reset, string $scope): array
    {
        $errors = [];
        if ($format === '' || strlen($format) > 60) {
            return ['format is required (max 60 characters).'];
        }

        $literal = preg_replace(self::TOKEN_PATTERN, '', $format);
        if (!preg_match('#^[A-Za-z0-9/\-_.]*$#', (string) $literal)) {
            $errors[] = 'Only the tokens {PREFIX} {TYPE} {SESSION} {YYYY} {YY} {MM} {BRANCH} {SEQ:n} and the characters A-Z 0-9 / - _ . are allowed.';
        }

        preg_match_all(self::TOKEN_PATTERN, $format, $matches, PREG_SET_ORDER);
        $tokens = array_map(static fn (array $match): string => explode(':', $match[1])[0], $matches);
        $seqCount = count(array_keys($tokens, 'SEQ', true));
        if ($seqCount !== 1) {
            $errors[] = 'format must contain {SEQ} (or {SEQ:n}) exactly once.';
        }
        foreach ($matches as $match) {
            if (isset($match[2]) && $match[2] !== '' && ((int) $match[2] < 1 || (int) $match[2] > 10)) {
                $errors[] = '{SEQ:n} padding must be between 1 and 10.';
            }
        }
        if ($scope === 'type' && !in_array('PREFIX', $tokens, true) && !in_array('TYPE', $tokens, true)) {
            $errors[] = 'Per-type numbering must include {PREFIX} or {TYPE}, otherwise two types could print the same number.';
        }
        if ($reset === 'academic_year' && !in_array('SESSION', $tokens, true)) {
            $errors[] = 'Numbering that resets every academic year must include {SESSION}, otherwise numbers would repeat across years.';
        }

        return $errors;
    }

    /**
     * @param array{prefix:string,type:string,session:string,branch:int,date:string} $values
     */
    public static function format(string $format, int $sequence, array $values): string
    {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $values['date']) ?: new DateTimeImmutable('today');

        $number = (string) preg_replace_callback(self::TOKEN_PATTERN, static function (array $match) use ($sequence, $values, $date): string {
            $token = explode(':', $match[1])[0];

            return match ($token) {
                'PREFIX'  => self::clean($values['prefix']),
                'TYPE'    => self::clean($values['type']),
                'SESSION' => self::clean($values['session']) !== '' ? self::clean($values['session']) : 'NA',
                'YYYY'    => $date->format('Y'),
                'YY'      => $date->format('y'),
                'MM'      => $date->format('m'),
                'BRANCH'  => (string) $values['branch'],
                'SEQ'     => str_pad((string) $sequence, isset($match[2]) && $match[2] !== '' ? (int) $match[2] : 1, '0', STR_PAD_LEFT),
                default   => '',
            };
        }, $format);

        if (strlen($number) > self::MAX_LENGTH) {
            throw new CertificateException(422, 'The generated certificate number is too long. Shorten the numbering format or prefix.', 'NUMBER_TOO_LONG');
        }

        return $number;
    }

    private static function clean(string $value): string
    {
        return trim((string) preg_replace('/[^A-Za-z0-9\-\/_.]+/', '-', trim($value)), '-');
    }
}
