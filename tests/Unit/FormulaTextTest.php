<?php

use App\Support\FormulaText;
use Illuminate\Support\Str;

test('short text is left as it is', function () {
    expect(FormulaText::limit('Hasil dari $\frac{3}{4}$ adalah ...', 80))->toBe('Hasil dari $\frac{3}{4}$ adalah ...');
});

test('text without a formula in the way is cut like before', function (string $text, int $limit) {
    expect(FormulaText::limit($text, $limit))->toBe(Str::limit($text, $limit));
})->with([
    'plain words' => ['Sebutkan tiga kerajaan Hindu tertua di Nusantara', 20],
    'prices are not formulas' => ['Harga $5 dan $10 ya, murah sekali', 8],
]);

test('a formula is never cut in half', function (string $text, int $limit, string $expected) {
    expect(FormulaText::limit($text, $limit))->toBe($expected);
})->with([
    'the formula starts late: the text stops before it' => [
        'Hasil dari $\frac{3}{4} + \frac{1}{2}$ adalah ...', 20, 'Hasil dari...',
    ],
    'the formula starts early: it is kept whole' => [
        'Jika $x^2 - 5x + 6 = 0$ maka nilai x yang positif adalah', 12, 'Jika $x^2 - 5x + 6 = 0$...',
    ],
    'display formula' => [
        'Hitung $$\int_0^1 x^2 \, dx$$ lalu tulis hasilnya', 15, 'Hitung $$\int_0^1 x^2 \, dx$$...',
    ],
    'bracket delimiters' => [
        'Nilai \(\sqrt{144} + 2^3\) adalah', 10, 'Nilai...',
    ],
]);

test('letters outside ASCII are counted as one character each', function () {
    expect(FormulaText::limit('Sudut α pada $\triangle ABC$ besarnya', 16))->toBe('Sudut α pada...');
});
