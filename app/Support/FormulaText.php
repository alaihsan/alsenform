<?php

namespace App\Support;

/**
 * Plain question text with its LaTeX formulas ($…$, $$…$$, \(…\), \[…\]), shortened for a summary
 * without cutting a formula in two: a cut formula cannot be shown as one, only as its raw code.
 */
class FormulaText
{
    /**
     * The formulas the quiz renderer shows with KaTeX (see utils/rich-content.ts).
     */
    protected const FORMULA_PATTERN = '/\$\$[\s\S]+?\$\$|\\\\\[[\s\S]+?\\\\\]|\$(?!\s)[^$\n]*[^\s$]\$|\\\\\([\s\S]+?\\\\\)/u';

    /**
     * The text up to about $limit characters. A formula across the cut is left out, or kept whole
     * when it starts early enough that leaving it out would leave too little.
     */
    public static function limit(string $text, int $limit, string $end = '...'): string
    {
        $length = mb_strlen($text);
        if ($length <= $limit) {
            return $text;
        }

        $cut = $limit;
        preg_match_all(self::FORMULA_PATTERN, $text, $matches, PREG_OFFSET_CAPTURE);
        foreach ($matches[0] as [$formula, $byteOffset]) {
            $start = mb_strlen(substr($text, 0, $byteOffset));
            $finish = $start + mb_strlen($formula);

            if ($start < $cut && $cut < $finish) {
                $cut = $start > $limit / 2 ? $start : $finish;

                break;
            }
        }

        if ($cut >= $length) {
            return $text;
        }

        return rtrim(mb_substr($text, 0, $cut)).$end;
    }
}
