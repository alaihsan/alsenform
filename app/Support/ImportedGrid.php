<?php

namespace App\Support;

use Random\Engine\Mt19937;
use Random\Randomizer;

/**
 * The rows, columns and answer key (column index by row index) of an imported matching grid.
 *
 * The exam shows a grid's rows and columns in their saved order (only the choices of other
 * questions are shuffled, see ExamLayout), so the key must not show in that order.
 */
class ImportedGrid
{
    /**
     * Columns with the same text become one, like Blackboard's right-hand list "Benar, Benar,
     * Salah, Salah": students cannot tell them apart, so either one must count as right.
     *
     * @param  list<string>  $columns
     * @param  array<int, int>  $answer
     * @return array{0: list<string>, 1: array<int, int>}
     */
    public static function mergeDuplicateColumns(array $columns, array $answer): array
    {
        $merged = [];
        $newIndex = [];

        foreach (array_values($columns) as $index => $column) {
            $existing = array_search($column, $merged, true);
            if ($existing === false) {
                $merged[] = $column;
                $existing = count($merged) - 1;
            }

            $newIndex[$index] = $existing;
        }

        return [$merged, array_map(fn (int $column): int => $newIndex[$column] ?? $column, $answer)];
    }

    /**
     * Exports list the answers of a matching question in the order of its rows: row 1 goes with
     * column 1, row 2 with column 2, ... Shown like that, the grid gives its answers away, so the
     * columns are mixed, the same way every time the same question is imported. Two columns
     * (Benar / Salah) keep their order.
     *
     * @param  list<string>  $columns
     * @param  array<int, int>  $answer
     * @return array{0: list<string>, 1: array<int, int>}
     */
    public static function mixDiagonalColumns(array $columns, array $answer, string $seed): array
    {
        if (count($columns) < 3 || ! self::isDiagonal($answer)) {
            return [$columns, $answer];
        }

        $order = self::mixedOrder(count($columns), $seed);
        $newIndex = array_flip($order);

        return [
            array_map(fn (int $index): string => $columns[$index], $order),
            array_map(fn (int $column): int => $newIndex[$column], $answer),
        ];
    }

    /**
     * Ordering questions: the items listed in their right order (row 1 at position 1, ...) are mixed.
     *
     * @param  list<string>  $rows
     * @param  array<int, int>  $answer
     * @return array{0: list<string>, 1: array<int, int>}
     */
    public static function mixDiagonalRows(array $rows, array $answer, string $seed): array
    {
        if (count($rows) < 2 || ! self::isDiagonal($answer)) {
            return [$rows, $answer];
        }

        $order = self::mixedOrder(count($rows), $seed);
        $mixedAnswer = [];
        foreach ($order as $newRow => $oldRow) {
            if (array_key_exists($oldRow, $answer)) {
                $mixedAnswer[$newRow] = $answer[$oldRow];
            }
        }

        return [array_map(fn (int $index): string => $rows[$index], $order), $mixedAnswer];
    }

    /**
     * @param  array<int, int>  $answer
     */
    protected static function isDiagonal(array $answer): bool
    {
        if ($answer === []) {
            return false;
        }

        foreach ($answer as $row => $column) {
            if ($row !== $column) {
                return false;
            }
        }

        return true;
    }

    /**
     * Positions 0..n-1 in a mixed order that is never the original one.
     *
     * @return list<int>
     */
    protected static function mixedOrder(int $count, string $seed): array
    {
        $order = (new Randomizer(new Mt19937(crc32($seed))))->shuffleArray(range(0, $count - 1));

        if ($order === range(0, $count - 1)) {
            $order[] = array_shift($order);
        }

        return $order;
    }
}
