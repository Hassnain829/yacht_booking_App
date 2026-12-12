<?php

namespace App\Support;

use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * CSV downloads (Admin → Payments, payouts and owner ledgers; the owner's statement). A cell a spreadsheet would run
 * as a formula (=, +, -, @, tab, CR) is kept as text, so a guest's or an owner's text can't become a formula.
 */
final class Csv
{
    /**
     * @param  list<string>  $head
     * @param  iterable<list<mixed>>  $rows
     */
    public static function download(string $filename, array $head, iterable $rows): StreamedResponse
    {
        return response()->streamDownload(function () use ($head, $rows) {
            $out = fopen('php://output', 'w');
            fputcsv($out, $head, escape: '');
            foreach ($rows as $row) {
                fputcsv($out, array_map(self::safe(...), $row), escape: '');
            }
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=utf-8']);
    }

    /** A cell a spreadsheet would run as a formula is kept as text (a number such as -12.50 stays a number). */
    public static function safe(mixed $value): string
    {
        $text = (string) $value;

        return $text !== '' && in_array($text[0], ['=', '+', '-', '@', "\t", "\r"], true) && ! is_numeric($text) ? "'".$text : $text;
    }

    /** Cents → "1234.50" (no currency sign or thousands separator, so spreadsheets read it as a number). */
    public static function usd(?int $cents): string
    {
        return $cents === null ? '' : number_format($cents / 100, 2, '.', '');
    }
}
