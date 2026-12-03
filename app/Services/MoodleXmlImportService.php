<?php

namespace App\Services;

use App\Support\HtmlToPlainText;
use App\Support\ImportedGrid;
use App\Support\MediaUrl;
use App\Support\RichText;
use DOMDocument;
use finfo;
use GdImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Random\Engine\Mt19937;
use Random\Randomizer;
use SimpleXMLElement;
use Throwable;

/**
 * Import questions exported from a Moodle question bank in "Moodle XML format".
 *
 * Moodle XML is the one Moodle export that keeps all of a question: its files (images, sound,
 * video) are embedded as base64 next to the text that shows them (<file name="..."> referenced
 * as @@PLUGINFILE@@/name), with the answer key, the points (defaultgrade) and the feedback.
 *
 * Moodle question types and what they become here:
 *  - multichoice, multichoiceset: Multiple choice (one answer) or Checkboxes (several answers);
 *  - truefalse: Multiple choice with Benar / Salah;
 *  - shortanswer, numerical: Short answer (alternatives "a | b", a tolerance as a range "9.5..10.5");
 *  - essay: Paragraph with the information for graders as its key, File upload when only files are asked;
 *  - matching, ordering, gapselect, ddwtos: Multiple-choice grid (one gap: Multiple choice);
 *  - ddimageortext, ddmarker: Multiple-choice grid, the drop zones numbered on the background image;
 *  - multianswer (Cloze): one question for one gap, a grid when every gap is a choice, otherwise
 *    the text as a "Title and description" item followed by one question per gap;
 *  - calculated, calculatedsimple, calculatedmulti: with the first set of values of the dataset;
 *  - description: a "Title and description" item (with images: shown with the next question).
 * The general feedback, the feedback of each answer and the hints become the Pembahasan.
 */
class MoodleXmlImportService
{
    /**
     * Points used when the export does not define a score for a question.
     */
    protected const DEFAULT_POINTS = 1;

    /**
     * Question numbers start here so they never collide with questions already in the editor.
     */
    protected const FIRST_QUESTION_ID = 1000;

    /**
     * Longest Pembahasan the editor saves (see UpdateQuizFormRequest).
     */
    protected const EXPLANATION_MAX_CHARACTERS = 5000;

    /**
     * Largest image downloaded from the internet when a question links to one.
     */
    protected const MAX_REMOTE_IMAGE_BYTES = 10 * 1024 * 1024;

    protected const MEDIA_DIRECTORY = 'media/moodle';

    /**
     * Image types that are stored, by detected MIME type.
     *
     * @var array<string, string>
     */
    protected const RASTER_IMAGE_EXTENSIONS = [
        'image/png' => 'png',
        'image/jpeg' => 'jpg',
        'image/gif' => 'gif',
        'image/webp' => 'webp',
        'image/bmp' => 'bmp',
        'image/x-ms-bmp' => 'bmp',
        'image/x-bmp' => 'bmp',
        'image/tiff' => 'tif',
    ];

    /**
     * Video types that are stored, by detected MIME type.
     *
     * @var array<string, string>
     */
    protected const VIDEO_EXTENSIONS = [
        'video/mp4' => 'mp4',
        'video/x-m4v' => 'mp4',
        'video/webm' => 'webm',
        'video/quicktime' => 'mov',
        'video/ogg' => 'ogv',
    ];

    /**
     * Extensions of linked sound and video files, which Moodle's media filter shows as a player.
     *
     * @var array<string, list<string>>
     */
    protected const LINKED_MEDIA_EXTENSIONS = [
        'audio' => ['mp3', 'm4a', 'aac', 'wav', 'ogg', 'oga', 'opus', 'flac', 'amr', 'weba'],
        'video' => ['mp4', 'm4v', 'webm', 'mov', 'ogv'],
    ];

    /**
     * How media is named in the text and captions of a question.
     *
     * @var array<string, string>
     */
    protected const MEDIA_LABELS = ['image' => 'Gambar', 'audio' => 'Audio', 'video' => 'Video'];

    /**
     * Cloze (multianswer) sub-question types by kind.
     *
     * @var array<string, string>
     */
    protected const CLOZE_KINDS = [
        'MULTICHOICE' => 'choice', 'MC' => 'choice', 'MULTICHOICE_V' => 'choice', 'MCV' => 'choice',
        'MULTICHOICE_H' => 'choice', 'MCH' => 'choice', 'MULTICHOICE_S' => 'choice', 'MCS' => 'choice',
        'MULTICHOICE_VS' => 'choice', 'MCVS' => 'choice', 'MULTICHOICE_HS' => 'choice', 'MCHS' => 'choice',
        'MULTIRESPONSE' => 'multi', 'MR' => 'multi', 'MULTIRESPONSE_H' => 'multi', 'MRH' => 'multi',
        'MULTIRESPONSE_S' => 'multi', 'MRS' => 'multi', 'MULTIRESPONSE_HS' => 'multi', 'MRHS' => 'multi',
        'SHORTANSWER' => 'short', 'SA' => 'short', 'MW' => 'short',
        'SHORTANSWER_C' => 'short_case', 'SAC' => 'short_case', 'MWC' => 'short_case',
        'NUMERICAL' => 'numeric', 'NM' => 'numeric',
    ];

    /**
     * A Cloze gap: {weight:TYPE:answers}, where "}" inside the answers is escaped as "\}".
     */
    protected const CLOZE_PATTERN = '/\{(\d*):([A-Z_]+):((?:[^}\\\\]|\\\\.)*)\}/s';

    /**
     * Functions a Moodle calculated formula may use, with their least and most arguments.
     *
     * @var array<string, array{0: int, 1: int}>
     */
    protected const FORMULA_FUNCTIONS = [
        'abs' => [1, 1], 'acos' => [1, 1], 'acosh' => [1, 1], 'asin' => [1, 1], 'asinh' => [1, 1],
        'atan' => [1, 1], 'atan2' => [2, 2], 'atanh' => [1, 1], 'ceil' => [1, 1], 'cos' => [1, 1],
        'cosh' => [1, 1], 'deg2rad' => [1, 1], 'exp' => [1, 1], 'expm1' => [1, 1], 'floor' => [1, 1],
        'fmod' => [2, 2], 'log' => [1, 2], 'log10' => [1, 1], 'log1p' => [1, 1], 'max' => [1, 99],
        'min' => [1, 99], 'pi' => [0, 0], 'pow' => [2, 2], 'rad2deg' => [1, 1], 'round' => [1, 2],
        'sin' => [1, 1], 'sinh' => [1, 1], 'sqrt' => [1, 1], 'tan' => [1, 1], 'tanh' => [1, 1],
    ];

    /**
     * @var list<string>
     */
    protected array $warnings = [];

    /**
     * Stored media per content hash (a file used twice is stored once).
     *
     * @var array<string, array<string, mixed>|null>
     */
    protected array $storedMedia = [];

    /**
     * Number of the question being parsed, used in warnings.
     */
    protected int $questionNumber = 0;

    /**
     * Moodle name of the question being parsed, used in warnings.
     */
    protected string $questionName = '';

    /**
     * The question being parsed: its files are looked up when a text refers to one.
     */
    protected ?SimpleXMLElement $questionNode = null;

    /**
     * A Moodle description with images: a "Title and description" item cannot show images, so its
     * text and images go with the next question.
     *
     * @var array{text: string, media: list<array<string, mixed>>}|null
     */
    protected ?array $carriedDescription = null;

    /**
     * Tokens of the formula being evaluated.
     *
     * @var list<string>
     */
    protected array $formulaTokens = [];

    protected int $formulaPosition = 0;

    public function __construct(
        protected MediaUrl $mediaUrl = new MediaUrl,
        protected ImageOptimizationService $imageOptimizer = new ImageOptimizationService,
        protected HtmlToPlainText $htmlToText = new HtmlToPlainText,
        protected AudioCompressor $audioCompressor = new AudioCompressor,
    ) {}

    /**
     * Problems found during the last import (missing images, unsupported question types, ...).
     *
     * @return list<string>
     */
    public function warnings(): array
    {
        return $this->warnings;
    }

    /**
     * Parse a Moodle XML question export.
     *
     * @return list<array<string, mixed>>
     *
     * @throws \RuntimeException
     */
    public function parseXml(UploadedFile|string $file): array
    {
        $path = $file instanceof UploadedFile ? (string) $file->getRealPath() : $file;

        $this->warnings = [];
        $this->storedMedia = [];
        $this->questionNumber = 0;
        $this->carriedDescription = null;

        $root = $this->loadXml((string) @file_get_contents($path));
        if ($root === null || strtolower($root->getName()) !== 'quiz') {
            throw new \RuntimeException('Berkas bukan hasil ekspor Moodle XML. Di Moodle buka Bank soal > Ekspor, pilih "Moodle XML format", lalu unggah berkas .xml hasil ekspor tersebut. Format Aiken, GIFT dan XHTML tidak memuat gambar dan kunci jawaban selengkap Moodle XML.');
        }

        $items = [];
        $nextId = self::FIRST_QUESTION_ID;

        foreach ($root->question as $node) {
            $type = strtolower(trim((string) $node['type']));
            if ($type === '' || $type === 'category') {
                continue;
            }

            $this->questionNumber++;
            $this->questionName = $this->plainText($this->elementText($this->child($node, 'name')));
            $this->questionNode = $node;

            try {
                $parsed = $this->parseQuestion($node, $type);
            } catch (Throwable $exception) {
                report($exception);
                $this->warn('soal tidak dapat dibaca sehingga dilewati ('.$exception->getMessage().').');

                continue;
            }

            foreach ($parsed as $item) {
                $item['id'] = $nextId++;
                $items[] = $item;
            }
        }

        $this->questionNode = null;

        if ($this->carriedDescription !== null) {
            // A description with images at the very end: kept as text, its images in the item.
            $media = $this->carriedDescription['media'];
            $item = $this->contentItem('');
            $item['media'] = $media;
            $item['id'] = $nextId;
            $items[] = $item;
        }

        if (array_filter($items, fn (array $item): bool => $item['type'] !== 'Title and description') === []) {
            throw new \RuntimeException('Tidak ditemukan soal di dalam berkas Moodle XML. Pastikan kategori yang diekspor berisi soal (bukan hanya subkategori kosong).');
        }

        return $items;
    }

    /**
     * The items one Moodle question becomes (most often one question).
     *
     * @return list<array<string, mixed>>
     */
    protected function parseQuestion(SimpleXMLElement $node, string $type): array
    {
        if ($type === 'description') {
            return $this->description($node);
        }

        if ($type === 'random') {
            $this->warn('soal acak Moodle (random) hanya rujukan ke kategori lain dan tidak berisi soal. Ekspor juga kategori asal soalnya.');

            return [];
        }

        if ($type === 'randomsamatch') {
            $this->warn('soal menjodohkan acak (randomsamatch) disusun Moodle dari soal isian lain saat ujian sehingga tidak dapat diimpor. Buat ulang sebagai soal menjodohkan.');

            return [];
        }

        $points = $this->points($node);

        return match ($type) {
            'multichoice' => [$this->multipleChoice($node, false, $points)],
            'multichoiceset' => [$this->multipleChoice($node, true, $points)],
            'truefalse' => [$this->trueFalse($node, $points)],
            'shortanswer' => [$this->shortAnswer($node, $points)],
            'numerical' => [$this->numerical($node, $points)],
            'essay' => [$this->essay($node, $points)],
            'matching' => [$this->matching($node, $points)],
            'ordering' => [$this->ordering($node, $points)],
            'gapselect', 'ddwtos' => [$this->missingWords($node, $type, $points)],
            'ddimageortext' => [$this->dragOntoImage($node, $points)],
            'ddmarker' => [$this->dragMarkers($node, $points)],
            'multianswer' => $this->cloze($node, $points),
            'calculated', 'calculatedsimple' => [$this->calculated($node, $points)],
            'calculatedmulti' => [$this->calculatedMultipleChoice($node, $points)],
            default => [$this->unsupported($node, $type, $points)],
        };
    }

    /**
     * Multiple choice with one answer, or with several answers (also "All-or-Nothing").
     *
     * @return array<string, mixed>
     */
    protected function multipleChoice(SimpleXMLElement $node, bool $allOrNothing, int $points): array
    {
        $media = $this->startMedia();
        $title = $this->questionText($node, $media);
        $answers = $this->answers($node, $media);
        $isSingle = ! $allOrNothing && $this->isTrue($this->childText($node, 'single'), true);

        return $this->choiceQuestion($node, $title, $media, $answers, $isSingle, $points);
    }

    /**
     * @param  list<array<string, mixed>>  $media
     * @param  list<array{text: string, fraction: float, feedback: string}>  $answers
     * @return array<string, mixed>
     */
    protected function choiceQuestion(SimpleXMLElement $node, string $title, array $media, array $answers, bool $isSingle, int $points): array
    {
        if ($answers === []) {
            $this->warn('pilihan jawaban tidak ditemukan, diimpor sebagai soal uraian.');

            return $this->question('Paragraph', $title, $media, $points, explanation: $this->explanation($node));
        }

        $options = $this->uniqueOptions(array_column($answers, 'text'));
        $explanation = $this->explanation($node, $this->choiceFeedback($answers));

        if (! $isSingle) {
            $correct = array_keys(array_filter($answers, fn (array $answer): bool => $answer['fraction'] > 0));
            if ($correct === []) {
                $this->warn('kunci jawaban tidak ditemukan, silakan pilih jawaban benar secara manual.');
            }

            return $this->question('Checkboxes', $title, $media, $points, options: $options, answer: array_values($correct), explanation: $explanation);
        }

        return $this->question('Multiple choice', $title, $media, $points, options: $options, answer: $this->bestAnswerIndex($answers), explanation: $explanation);
    }

    /**
     * @return array<string, mixed>
     */
    protected function trueFalse(SimpleXMLElement $node, int $points): array
    {
        $media = $this->startMedia();
        $title = $this->questionText($node, $media);
        $trueFraction = 0.0;
        $falseFraction = 0.0;
        $feedback = [];

        foreach ($node->answer as $answer) {
            $isTrue = strtolower($this->plainText($this->elementText($answer))) === 'true';
            if ($isTrue) {
                $trueFraction = $this->fraction($answer);
            } else {
                $falseFraction = $this->fraction($answer);
            }

            $text = $this->feedbackText($this->child($answer, 'feedback'));
            if ($text !== '') {
                $feedback[] = ($isTrue ? 'Benar' : 'Salah').': '.$text;
            }
        }

        $answer = match (true) {
            $trueFraction > 0 => 0,
            $falseFraction > 0 => 1,
            default => '',
        };

        if ($answer === '') {
            $this->warn('kunci jawaban benar/salah tidak ditemukan, silakan pilih secara manual.');
        }

        return $this->question('Multiple choice', $title, $media, $points, options: ['Benar', 'Salah'], answer: $answer, explanation: $this->explanation($node, $feedback));
    }

    /**
     * @return array<string, mixed>
     */
    protected function shortAnswer(SimpleXMLElement $node, int $points): array
    {
        $media = $this->startMedia();
        $title = $this->questionText($node, $media);

        $answers = [];
        foreach ($node->answer as $answer) {
            $answers[] = [
                'text' => $this->plainText($this->elementText($answer)),
                'fraction' => $this->fraction($answer),
                'feedback' => $this->feedbackText($this->child($answer, 'feedback')),
            ];
        }

        if ($this->isTrue($this->childText($node, 'usecase'), false)) {
            $this->warn('di Moodle jawaban ini peka huruf besar/kecil; di sini huruf besar/kecil tidak dibedakan.');
        }

        return $this->question(
            'Short answer',
            $title,
            $media,
            $points,
            answer: $this->acceptedAnswers($answers),
            explanation: $this->explanation($node, $this->quotedFeedback($answers)),
        );
    }

    /**
     * @return array<string, mixed>
     */
    protected function numerical(SimpleXMLElement $node, int $points): array
    {
        $media = $this->startMedia();
        $title = $this->questionText($node, $media);

        $best = $this->bestFraction($node);
        $keys = [];
        $feedback = [];

        foreach ($node->answer as $answer) {
            $value = $this->plainText($this->elementText($answer));
            $text = $this->feedbackText($this->child($answer, 'feedback'));
            if ($text !== '') {
                $feedback[] = '"'.$value.'": '.$text;
            }

            if ($best <= 0 || $this->fraction($answer) < $best || $value === '*') {
                continue;
            }

            $key = $this->numericKey($value, $this->childText($answer, 'tolerance'));
            if ($key === null) {
                $this->warn('jawaban angka "'.$value.'" tidak dapat dibaca.');

                continue;
            }

            $keys[] = $key;
        }

        $this->warnAboutUnits($node);

        if ($keys === []) {
            $this->warn('kunci jawaban angka tidak ditemukan, silakan isi secara manual.');
        }

        return $this->question('Short answer', $title, $media, $points, answer: implode(' | ', array_unique($keys)), explanation: $this->explanation($node, $feedback));
    }

    /**
     * @return array<string, mixed>
     */
    protected function essay(SimpleXMLElement $node, int $points): array
    {
        $media = $this->startMedia();
        $title = $this->questionText($node, $media);
        $graderInfo = $this->feedbackText($this->child($node, 'graderinfo'));
        $template = $this->feedbackText($this->child($node, 'responsetemplate'));
        $explanation = $this->explanation($node);
        $description = $template !== '' ? 'Templat jawaban:'."\n".$template : '';

        if (strtolower($this->childText($node, 'responseformat')) === 'noinline') {
            // An answer key would make the upload scored automatically (and always wrong).
            if ($graderInfo !== '') {
                $this->warn('informasi untuk penilai tidak ikut, karena soal unggah berkas tidak punya kolom kunci jawaban.');
            }

            return $this->question('File upload', $title, $media, $points, explanation: $explanation, description: $description);
        }

        if ((int) $this->childText($node, 'attachments') !== 0) {
            $this->warn('lampiran berkas pada soal esai tidak ikut; siswa menjawab dengan teks.');
        }

        return $this->question('Paragraph', $title, $media, $points, answer: $graderInfo, explanation: $explanation, description: $description);
    }

    /**
     * Matching: the questions become grid rows, the answers (with the extra wrong answers) the columns.
     *
     * @return array<string, mixed>
     */
    protected function matching(SimpleXMLElement $node, int $points): array
    {
        $media = $this->startMedia();
        $title = $this->questionText($node, $media);
        $rows = [];
        $rowAnswers = [];
        $columns = [];

        foreach ($node->subquestion as $subquestion) {
            $answer = $this->plainText($this->elementText($this->child($subquestion, 'answer')));
            if ($answer !== '' && ! in_array($answer, $columns, true)) {
                $columns[] = $answer;
            }

            $text = $this->textOf($subquestion, $media, 'pernyataan '.(count($rows) + 1));
            if ($text === '') {
                // A subquestion without text only adds a wrong answer.
                continue;
            }

            $rows[] = $text;
            $rowAnswers[] = $answer;
        }

        $answer = [];
        foreach ($rowAnswers as $rowIndex => $rowAnswer) {
            $columnIndex = array_search($rowAnswer, $columns, true);
            if ($columnIndex !== false) {
                $answer[$rowIndex] = $columnIndex;
            }
        }

        if ($rows === [] || count($answer) < count($rows)) {
            $this->warn('sebagian pasangan jawaban menjodohkan tidak ditemukan, periksa kunci jawabannya.');
        }

        return $this->gridQuestion($title, $media, $points, $this->uniqueOptions($rows), $columns, $answer, $this->explanation($node));
    }

    /**
     * Ordering (qtype_ordering): each item is a row, the columns are the positions 1..n. The rows are
     * mixed, as the export lists the items in their right order.
     *
     * @return array<string, mixed>
     */
    protected function ordering(SimpleXMLElement $node, int $points): array
    {
        $media = $this->startMedia();
        $title = $this->questionText($node, $media);
        $items = [];

        foreach ($node->answer as $answer) {
            $items[] = [
                'text' => $this->textOf($answer, $media, 'urutan '.(count($items) + 1)),
                'fraction' => $this->fraction($answer),
            ];
        }

        if (count($items) < 2) {
            $this->warn('bagian yang diurutkan tidak ditemukan, diimpor sebagai soal uraian.');

            return $this->question('Paragraph', $title, $media, $points, explanation: $this->explanation($node));
        }

        // The ordering plugin keeps the right position of each item as its fraction (1, 2, 3, ...).
        $correctOrder = array_keys($items);
        $fractions = array_column($items, 'fraction');
        if (min($fractions) > 0 && count(array_unique(array_map('strval', $fractions))) === count($fractions)) {
            usort($correctOrder, fn (int $a, int $b): int => $fractions[$a] <=> $fractions[$b]);
        }

        $shown = (new Randomizer(new Mt19937(crc32($title))))->shuffleArray($correctOrder);
        if ($shown === $correctOrder) {
            $shown[] = array_shift($shown);
        }

        $rows = $this->uniqueOptions(array_map(fn (int $index): string => $items[$index]['text'], $shown));
        $columns = array_map(fn (int $position): string => 'Urutan '.$position, range(1, count($items)));
        $answer = [];
        foreach ($shown as $rowIndex => $itemIndex) {
            $answer[$rowIndex] = (int) array_search($itemIndex, $correctOrder, true);
        }

        return $this->question('Multiple-choice grid', $title, $media, $points, rows: $rows, columns: $columns, answer: (object) $answer, explanation: $this->explanation($node));
    }

    /**
     * Select missing words (gapselect) and drag and drop into text (ddwtos): gaps [[n]] where
     * choice n is right, out of the choices of its group.
     *
     * @return array<string, mixed>
     */
    protected function missingWords(SimpleXMLElement $node, string $type, int $points): array
    {
        $media = $this->startMedia();
        $choices = [];
        foreach ($node->{$type === 'gapselect' ? 'selectoption' : 'dragbox'} as $choice) {
            $choices[count($choices) + 1] = [
                'text' => $this->inlineText($this->elementText($choice)),
                'group' => max(1, (int) $this->childText($choice, 'group')),
            ];
        }

        $gaps = [];
        $prepare = function (string $html) use (&$gaps): string {
            $count = (int) preg_match_all('/\[\[(\d+)\]\]/', $html);

            return (string) preg_replace_callback('/\[\[(\d+)\]\]/', function (array $match) use (&$gaps, $count): string {
                $gaps[] = (int) $match[1];

                return $count === 1 ? '______' : '('.count($gaps).') ______';
            }, $html);
        };

        $title = $this->questionText($node, $media, $prepare);
        $explanation = $this->explanation($node);

        if ($gaps === [] || $choices === []) {
            $this->warn('rumpang atau pilihan kata tidak ditemukan, diimpor sebagai soal uraian.');

            return $this->question('Paragraph', $title, $media, $points, explanation: $explanation);
        }

        if (count($gaps) === 1) {
            $group = $choices[$gaps[0]]['group'] ?? 1;
            $numbers = array_keys(array_filter($choices, fn (array $choice): bool => $choice['group'] === $group));
            $answer = array_search($gaps[0], $numbers, true);
            if ($answer === false) {
                $this->warn('kunci jawaban rumpang tidak ditemukan, silakan pilih secara manual.');
            }

            return $this->question(
                'Multiple choice',
                $title,
                $media,
                $points,
                options: $this->uniqueOptions(array_map(fn (int $number): string => $choices[$number]['text'], $numbers)),
                answer: $answer === false ? '' : $answer,
                explanation: $explanation,
            );
        }

        $groups = array_unique(array_map(fn (int $number): int => $choices[$number]['group'] ?? 0, $gaps));
        $columns = [];
        $columnOfChoice = [];
        foreach ($choices as $number => $choice) {
            if (in_array($choice['group'], $groups, true)) {
                $columnOfChoice[$number] = $this->columnIndex($columns, $choice['text'] !== '' ? $choice['text'] : 'Pilihan '.$number);
            }
        }

        $rows = [];
        $answer = [];
        foreach ($gaps as $index => $number) {
            $rows[] = 'Rumpang ('.($index + 1).')';
            if (isset($columnOfChoice[$number])) {
                $answer[$index] = $columnOfChoice[$number];
            }
        }

        if (count($answer) < count($rows)) {
            $this->warn('sebagian kunci jawaban rumpang tidak ditemukan, periksa kunci jawabannya.');
        }

        return $this->gridQuestion($title, $media, $points, $rows, $columns, $answer, $explanation);
    }

    /**
     * Drag and drop onto image: the drop zones are numbered on the background image, each zone is a
     * grid row and the drag items (text or images) are the columns.
     *
     * @return array<string, mixed>
     */
    protected function dragOntoImage(SimpleXMLElement $node, int $points): array
    {
        $media = $this->startMedia();
        $title = $this->questionText($node, $media);

        $drops = [];
        foreach ($node->drop as $drop) {
            $drops[] = [
                'no' => (int) $this->childText($drop, 'no'),
                'choice' => (int) $this->childText($drop, 'choice'),
                'coords' => [[(float) $this->childText($drop, 'xleft'), (float) $this->childText($drop, 'ytop')]],
            ];
        }
        usort($drops, fn (array $a, array $b): int => $a['no'] <=> $b['no']);

        $this->addZoneImage($node, $media, array_map(
            fn (array $drop, int $index): array => ['shape' => 'point', 'coords' => $drop['coords'], 'label' => (string) ($index + 1)],
            $drops,
            array_keys($drops),
        ));

        $drags = [];
        foreach ($node->drag as $drag) {
            $drags[(int) $this->childText($drag, 'no')] = $drag;
        }
        ksort($drags);

        $columns = [];
        $columnOfDrag = [];
        $dragIndex = 0;
        foreach ($drags as $number => $drag) {
            $text = $this->inlineText($this->elementText($drag));
            $file = $this->child($drag, 'file');
            if ($file !== null) {
                $placeholder = $this->addEmbeddedImage($file, $media, $this->optionLabel($dragIndex));
                $text = trim($placeholder.' '.$text);
            }

            $columnOfDrag[$number] = $this->columnIndex($columns, $text !== '' ? $text : 'Pilihan '.$this->optionLetter($dragIndex));
            $dragIndex++;
        }

        return $this->zoneGrid($node, $title, $media, $points, $drops, $columns, $columnOfDrag, 'Zona');
    }

    /**
     * Drag and drop markers: the areas are drawn numbered on the background image, each area is a grid
     * row and the markers are the columns.
     *
     * @return array<string, mixed>
     */
    protected function dragMarkers(SimpleXMLElement $node, int $points): array
    {
        $media = $this->startMedia();
        $title = $this->questionText($node, $media);

        $drops = [];
        foreach ($node->drop as $drop) {
            $drops[] = [
                'no' => (int) $this->childText($drop, 'no'),
                'choice' => (int) $this->childText($drop, 'choice'),
                'shape' => strtolower($this->childText($drop, 'shape')),
                'coords' => $this->coordinates($this->childText($drop, 'coords')),
            ];
        }
        usort($drops, fn (array $a, array $b): int => $a['no'] <=> $b['no']);

        $this->addZoneImage($node, $media, array_map(
            fn (array $drop, int $index): array => ['shape' => $drop['shape'], 'coords' => $drop['coords'], 'label' => (string) ($index + 1)],
            $drops,
            array_keys($drops),
        ));

        $drags = [];
        foreach ($node->drag as $drag) {
            $drags[(int) $this->childText($drag, 'no')] = $this->inlineText($this->elementText($drag));
        }
        ksort($drags);

        $columns = [];
        $columnOfDrag = [];
        $markerIndex = 0;
        foreach ($drags as $number => $text) {
            $markerIndex++;
            $columnOfDrag[$number] = $this->columnIndex($columns, $text !== '' ? $text : 'Penanda '.$markerIndex);
        }

        $this->warn('soal penanda pada gambar (ddmarker) diimpor sebagai kisi pilihan: area jawaban diberi nomor pada gambar dan siswa memilih penanda untuk setiap area.');

        return $this->zoneGrid($node, $title, $media, $points, $drops, $columns, $columnOfDrag, 'Area');
    }

    /**
     * @param  list<array<string, mixed>>  $media
     * @param  list<array{no: int, choice: int}>  $drops
     * @param  list<string>  $columns
     * @param  array<int, int>  $columnOfDrag
     * @return array<string, mixed>
     */
    protected function zoneGrid(SimpleXMLElement $node, string $title, array $media, int $points, array $drops, array $columns, array $columnOfDrag, string $rowLabel): array
    {
        if ($drops === [] || $columns === []) {
            $this->warn('zona jawaban atau pilihan tidak ditemukan, diimpor sebagai soal uraian.');

            return $this->question('Paragraph', $title, $media, $points, explanation: $this->explanation($node));
        }

        $rows = [];
        $answer = [];
        foreach ($drops as $index => $drop) {
            $rows[] = $rowLabel.' '.($index + 1);
            if (isset($columnOfDrag[$drop['choice']])) {
                $answer[$index] = $columnOfDrag[$drop['choice']];
            }
        }

        if (count($answer) < count($rows)) {
            $this->warn('sebagian kunci jawaban zona tidak ditemukan, periksa kunci jawabannya.');
        }

        return $this->gridQuestion($title, $media, $points, $rows, $columns, $answer, $this->explanation($node));
    }

    /**
     * A grid question. Moodle exports the choices in the order of the questions or gaps they
     * belong to and shuffles them when showing them; the exam shows a grid as saved, so a key in
     * that order (row 1 = column 1, ...) is mixed.
     *
     * @param  list<array<string, mixed>>  $media
     * @param  list<string>  $rows
     * @param  list<string>  $columns
     * @param  array<int, int>  $answer
     * @return array<string, mixed>
     */
    protected function gridQuestion(string $title, array $media, int $points, array $rows, array $columns, array $answer, string $explanation): array
    {
        [$columns, $answer] = ImportedGrid::mixDiagonalColumns($columns, $answer, $title.implode("\n", $rows));
        ksort($answer);

        return $this->question('Multiple-choice grid', $title, $media, $points, rows: $rows, columns: $columns, answer: (object) $answer, explanation: $explanation);
    }

    /**
     * Embedded answers (Cloze).
     *
     * @return list<array<string, mixed>>
     */
    protected function cloze(SimpleXMLElement $node, int $points): array
    {
        $media = $this->startMedia();
        $gaps = [];
        $prepare = function (string $html) use (&$gaps): string {
            preg_match_all(self::CLOZE_PATTERN, $html, $found, PREG_SET_ORDER);
            $count = count(array_filter($found, fn (array $match): bool => isset(self::CLOZE_KINDS[$match[2]])));

            if (preg_match('/\{#\d+\}/', $html)) {
                $this->warn('sebagian rumpang Cloze tidak tertulis lengkap di berkas ekspor.');
            }

            return (string) preg_replace_callback(self::CLOZE_PATTERN, function (array $match) use (&$gaps, $count): string {
                $gap = $this->clozeGap($match[1], $match[2], $match[3]);
                if ($gap === null) {
                    return $match[0];
                }

                $gaps[] = $gap;

                return $count === 1 ? '______' : '('.count($gaps).') ______';
            }, $html);
        };

        $passage = $this->questionText($node, $media, $prepare);
        $explanation = $this->explanation($node);

        if ($gaps === []) {
            $this->warn('isian Cloze tidak ditemukan, diimpor sebagai soal uraian.');

            return [$this->question('Paragraph', $passage, $media, $points, explanation: $explanation)];
        }

        if (count($gaps) === 1) {
            return [$this->clozeGapQuestion($gaps[0], $passage, $media, $points, $explanation)];
        }

        if (array_filter($gaps, fn (array $gap): bool => $gap['kind'] !== 'choice') === []) {
            $columns = [];
            $rows = [];
            $answer = [];
            $feedback = [];
            foreach ($gaps as $index => $gap) {
                $rows[] = 'Rumpang ('.($index + 1).')';
                $columnIndexes = [];
                foreach ($gap['answers'] as $choice) {
                    $columnIndexes[] = $this->columnIndex($columns, $choice['text']);
                }
                $best = $this->bestAnswerIndex($gap['answers']);
                if ($best !== '') {
                    $answer[$index] = $columnIndexes[$best];
                }
                array_push($feedback, ...$this->quotedFeedback($gap['answers']));
            }

            return [$this->gridQuestion($passage, $media, $points, $rows, $columns, $answer, $this->withLines($explanation, $feedback))];
        }

        $this->warn('soal Cloze dengan '.count($gaps).' isian dipecah menjadi teks bacaan dan '.count($gaps).' soal (satu soal untuk setiap rumpang).');

        $items = [$this->contentItem($passage)];
        foreach ($gaps as $index => $gap) {
            $items[] = $this->clozeGapQuestion(
                $gap,
                'Rumpang ('.($index + 1).')',
                $index === 0 ? $media : [],
                $gap['weight'],
                $index === 0 ? $explanation : '',
            );
        }

        return $items;
    }

    /**
     * One gap of a Cloze question: {weight:TYPE:=right#feedback~wrong~%50%half}.
     *
     * @return array{kind: string, weight: int, answers: list<array{text: string, fraction: float, feedback: string}>}|null
     */
    protected function clozeGap(string $weight, string $type, string $body): ?array
    {
        $kind = self::CLOZE_KINDS[$type] ?? null;
        if ($kind === null) {
            return null;
        }

        $answers = [];
        foreach (preg_split('/(?<!\\\\)~/', $body) ?: [] as $part) {
            if (! preg_match('/^\s*(?:(=)|%(-?\d+(?:[.,]\d+)?)%)?(.*)$/s', $part, $match)) {
                continue;
            }

            [$value, $feedback] = array_pad(preg_split('/(?<!\\\\)#/', $match[3], 2) ?: [], 2, '');
            $text = $this->clozeText($value);
            if ($text === '') {
                continue;
            }

            $answers[] = [
                'text' => $text,
                'fraction' => $match[1] === '=' ? 100.0 : ($match[2] !== '' ? (float) str_replace(',', '.', $match[2]) : 0.0),
                'feedback' => $this->clozeText($feedback),
            ];
        }

        return ['kind' => $kind, 'weight' => $weight === '' ? 1 : max(1, (int) $weight), 'answers' => $answers];
    }

    /**
     * @param  array{kind: string, weight: int, answers: list<array{text: string, fraction: float, feedback: string}>}  $gap
     * @param  list<array<string, mixed>>  $media
     * @return array<string, mixed>
     */
    protected function clozeGapQuestion(array $gap, string $title, array $media, int $points, string $explanation): array
    {
        $answers = $gap['answers'];
        $explanation = $this->withLines($explanation, $this->quotedFeedback($answers));

        if ($gap['kind'] === 'choice' || $gap['kind'] === 'multi') {
            $options = $this->uniqueOptions(array_column($answers, 'text'));

            if ($gap['kind'] === 'multi') {
                $correct = array_keys(array_filter($answers, fn (array $answer): bool => $answer['fraction'] > 0));

                return $this->question('Checkboxes', $title, $media, $points, options: $options, answer: array_values($correct), explanation: $explanation);
            }

            return $this->question('Multiple choice', $title, $media, $points, options: $options, answer: $this->bestAnswerIndex($answers), explanation: $explanation);
        }

        if ($gap['kind'] === 'numeric') {
            $best = max(array_column($answers, 'fraction') ?: [0]);
            $keys = [];
            foreach ($answers as $answer) {
                if ($best > 0 && $answer['fraction'] >= $best && $answer['text'] !== '*') {
                    [$value, $tolerance] = array_pad(explode(':', $answer['text'], 2), 2, '');
                    $key = $this->numericKey($value, $tolerance);
                    if ($key !== null) {
                        $keys[] = $key;
                    }
                }
            }

            if ($keys === []) {
                $this->warn('kunci jawaban angka pada rumpang tidak ditemukan, silakan isi secara manual.');
            }

            return $this->question('Short answer', $title, $media, $points, answer: implode(' | ', array_unique($keys)), explanation: $explanation);
        }

        if ($gap['kind'] === 'short_case') {
            $this->warn('di Moodle isian rumpang ini peka huruf besar/kecil; di sini huruf besar/kecil tidak dibedakan.');
        }

        return $this->question('Short answer', $title, $media, $points, answer: $this->acceptedAnswers($answers), explanation: $explanation);
    }

    /**
     * Calculated and simple calculated: the formula of the answer worked out with the first set of
     * values of the dataset, which every student gets.
     *
     * @return array<string, mixed>
     */
    protected function calculated(SimpleXMLElement $node, int $points): array
    {
        $values = $this->datasetValues($node);
        $media = $this->startMedia();
        $title = $this->questionText($node, $media, fn (string $html): string => $this->substituteValues($html, $values));
        $explanation = $this->explanation($node);

        $best = $this->bestFraction($node);
        $keys = [];
        $formulas = [];

        foreach ($node->answer as $answer) {
            if ($best <= 0 || $this->fraction($answer) < $best) {
                continue;
            }

            $formula = $this->plainText($this->elementText($answer));
            $formulas[] = $formula;
            $result = $values === [] ? null : $this->evaluate($this->insertValues($formula, $values));
            if ($result === null) {
                $this->warn('rumus jawaban "'.$formula.'" tidak dapat dihitung.');

                continue;
            }

            $tolerance = abs((float) str_replace(',', '.', $this->childText($answer, 'tolerance')));
            $delta = (int) $this->childText($answer, 'tolerancetype') === 2 ? $tolerance : abs($result) * $tolerance;

            $keys[] = $delta > 0
                ? $this->formatNumber($result - $delta).'..'.$this->formatNumber($result + $delta)
                : $this->formatResult($result, $answer);
        }

        $this->warnAboutUnits($node);

        if ($keys === []) {
            $this->warn('soal calculated diimpor sebagai soal uraian karena nilainya tidak dapat dihitung.');

            return $this->question('Paragraph', $title, $media, $points, answer: implode(' | ', $formulas), explanation: $explanation);
        }

        $this->warnAboutFixedValues($values);

        return $this->question('Short answer', $title, $media, $points, answer: implode(' | ', array_unique($keys)), explanation: $explanation);
    }

    /**
     * Calculated multichoice: choices with {=formula}, worked out with the first set of values.
     *
     * @return array<string, mixed>
     */
    protected function calculatedMultipleChoice(SimpleXMLElement $node, int $points): array
    {
        $values = $this->datasetValues($node);
        $media = $this->startMedia();
        $title = $this->questionText($node, $media, fn (string $html): string => $this->substituteValues($html, $values));

        $answers = [];
        foreach ($node->answer as $answer) {
            $answers[] = [
                'text' => $this->textOf($answer, $media, $this->optionLabel(count($answers)), fn (string $html): string => $this->substituteValues($html, $values, $answer)),
                'fraction' => $this->fraction($answer),
                'feedback' => $this->feedbackText($this->child($answer, 'feedback')),
            ];
        }

        if ($values !== []) {
            $this->warnAboutFixedValues($values);
        }

        return $this->choiceQuestion($node, $title, $media, $answers, $this->isTrue($this->childText($node, 'single'), true), $points);
    }

    /**
     * A Moodle description: text without a question. With images it goes with the next question,
     * since a "Title and description" item shows no images.
     *
     * @return list<array<string, mixed>>
     */
    protected function description(SimpleXMLElement $node): array
    {
        $media = $this->startMedia();
        $previous = $this->consumeCarriedDescription();
        $text = trim($previous."\n".$this->textOf($this->child($node, 'questiontext'), $media));

        if ($media !== []) {
            $this->carriedDescription = ['text' => $text, 'media' => $media];
            $this->warn('deskripsi bergambar digabung ke soal sesudahnya, karena blok judul dan deskripsi tidak dapat menampilkan gambar.');

            return [];
        }

        return $text === '' ? [] : [$this->contentItem($text)];
    }

    /**
     * Question types without an equivalent: the text stays, the right answers become the key for
     * grading by hand.
     *
     * @return array<string, mixed>
     */
    protected function unsupported(SimpleXMLElement $node, string $type, int $points): array
    {
        $media = $this->startMedia();
        $title = $this->questionText($node, $media);

        $answers = [];
        foreach ($node->answer as $answer) {
            $text = RichText::plain($this->inlineText($this->elementText($answer)));
            if ($text !== '' && $this->fraction($answer) > 0) {
                $answers[] = $text;
            }
        }

        $this->warn('tipe soal Moodle "'.$type.'" belum didukung, diimpor sebagai soal uraian (dinilai manual).');

        return $this->question('Paragraph', $title, $media, $points, answer: implode(' | ', $answers), explanation: $this->explanation($node));
    }

    /**
     * @param  list<array<string, mixed>>  $media
     * @param  list<string>  $options
     * @param  list<string>  $rows
     * @param  list<string>  $columns
     * @return array<string, mixed>
     */
    protected function question(string $type, string $title, array $media, int $points, array $options = [], array $rows = [], array $columns = [], mixed $answer = '', string $explanation = '', string $description = ''): array
    {
        $carried = $this->consumeCarriedDescription();

        $question = [
            'id' => 0,
            'title' => $title,
            'description' => trim($carried."\n".$description),
            'type' => $type,
            'options' => $options,
            'rows' => $rows,
            'columns' => $columns,
            'answer' => $answer,
            'required' => false,
            'media' => $media,
            'points' => $points,
        ];

        if ($explanation !== '') {
            $question['explanation'] = $explanation;
        }

        return $question;
    }

    /**
     * A "Title and description" item: text shown to students, not a question.
     *
     * @return array<string, mixed>
     */
    protected function contentItem(string $text): array
    {
        return [
            'id' => 0,
            'title' => '',
            'description' => trim($this->consumeCarriedDescription()."\n".$text),
            'type' => 'Title and description',
            'options' => [],
            'rows' => [],
            'columns' => [],
            'answer' => '',
            'required' => false,
            'media' => [],
            'points' => 0,
        ];
    }

    /**
     * The media a question starts with: the images of a Moodle description just before it.
     *
     * @return list<array<string, mixed>>
     */
    protected function startMedia(): array
    {
        return $this->carriedDescription['media'] ?? [];
    }

    protected function consumeCarriedDescription(): string
    {
        $text = $this->carriedDescription['text'] ?? '';
        $this->carriedDescription = null;

        return $text;
    }

    /**
     * The question text, or a hint when the question is only an image or a sound.
     *
     * @param  list<array<string, mixed>>  $media
     * @param  (callable(string): string)|null  $prepare
     */
    protected function questionText(SimpleXMLElement $node, array &$media, ?callable $prepare = null): string
    {
        $text = $this->textOf($this->child($node, 'questiontext'), $media, '', $prepare);

        if (trim(RichText::plain((string) preg_replace('/\[(Gambar|Audio|Video) \d+\]/', '', $text))) !== '') {
            return $text;
        }

        if ($media !== []) {
            $lead = match ($media[0]['type']) {
                'audio' => 'Dengarkan audio berikut.',
                'video' => 'Perhatikan video berikut.',
                default => 'Perhatikan gambar berikut.',
            };

            return trim($lead.' '.$text);
        }

        $this->warn('teks soal kosong.');

        return $this->questionName !== '' ? $this->questionName : 'Pertanyaan '.$this->questionNumber;
    }

    /**
     * The text of a Moodle text element (questiontext, answer, feedback, ...) as the editor stores it:
     * bold, italic and underline kept, images, sound and video stored and named in the text.
     *
     * @param  list<array<string, mixed>>  $media
     * @param  (callable(string): string)|null  $prepare  Changes the HTML before it is read (gaps, values).
     */
    protected function textOf(?SimpleXMLElement $element, array &$media, string $captionNote = '', ?callable $prepare = null, bool $withMedia = true): string
    {
        if ($element === null) {
            return '';
        }

        $raw = $this->elementText($element);
        if (trim($raw) === '') {
            return '';
        }

        $html = match (strtolower((string) ($element['format'] ?? 'html'))) {
            'plain_text', 'markdown' => nl2br(htmlspecialchars($raw, ENT_QUOTES | ENT_HTML5, 'UTF-8'), false),
            'moodle_auto_format' => nl2br($raw, false),
            default => $raw,
        };

        if ($prepare !== null) {
            $html = $prepare($html);
        }

        $html = $this->markEmbeddedMedia($html);

        $onMedia = $withMedia
            ? function (string $source) use ($element, &$media, $captionNote): string {
                return $this->addMedia($source, $element, $media, $captionNote);
            }
        : function (string $source): string {
            $this->warn('gambar atau media di dalam pembahasan/umpan balik tidak ikut diimpor; pembahasan hanya berupa teks.');

            return '';
        };

        return $this->cleanText($this->htmlToText->convert($html, $onMedia, true));
    }

    /**
     * Feedback, hints and information for graders: text only.
     */
    protected function feedbackText(?SimpleXMLElement $element): string
    {
        $media = [];

        return $this->textOf($element, $media, withMedia: false);
    }

    /**
     * Short HTML text (drag items, choices of a gap) without media.
     */
    protected function inlineText(string $html): string
    {
        return $this->cleanText($this->htmlToText->convert($html, null, true));
    }

    /**
     * Plain text as Moodle keeps it (answers of short answer and matching questions, formulas,
     * names): taken as written, so "x<5" stays "x<5".
     */
    protected function plainText(string $text): string
    {
        return $this->htmlToText->plain($text);
    }

    /**
     * An answer inside a Cloze gap, with its escapes (\~, \}, \#, \/, \") removed.
     */
    protected function clozeText(string $text): string
    {
        return $this->inlineText((string) preg_replace('/\\\\([~}#\/"\\\\])/', '$1', $text));
    }

    /**
     * Formulas the way the editor shows them, written as the editor stores formatted text.
     */
    protected function cleanText(string $text): string
    {
        // Moodle's TeX filter: [tex]...[/tex], and $$...$$ inside a sentence is inline.
        $text = (string) preg_replace('/\[tex\](.+?)\[\/tex\]/is', '\\\\($1\\\\)', $text);
        $text = implode("\n", array_map(
            fn (string $line): string => preg_match('/^\s*\$\$[^$]+\$\$\s*$/', $line) ? $line : (string) preg_replace('/\$\$(.+?)\$\$/', '\\\\($1\\\\)', $line),
            explode("\n", $text),
        ));

        return RichText::normalize(RichText::trim($text));
    }

    /**
     * Turn sound and video players, links to sound and video files and embedded YouTube videos
     * into image tags with an "audio::" or "video::" source, so the text converter reports them.
     */
    protected function markEmbeddedMedia(string $html): string
    {
        $html = (string) preg_replace_callback('/<(audio|video)\b([^>]*)>(.*?)<\/\1\s*>/is', function (array $match): string {
            foreach ([$match[2], $match[3]] as $markup) {
                if (preg_match('/\ssrc\s*=\s*(["\'])(.*?)\1/is', $markup, $source) && trim($source[2]) !== '') {
                    return '<img src="'.strtolower($match[1]).'::'.$source[2].'">';
                }
            }

            return $match[0];
        }, $html);

        $html = (string) preg_replace_callback('/<a\b[^>]*?\bhref\s*=\s*(["\'])(.*?)\1[^>]*>(.*?)<\/a\s*>/is', function (array $match): string {
            $kind = $this->linkedMediaKind(html_entity_decode($match[2], ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            if ($kind !== null) {
                return '<img src="'.$kind.'::'.$match[2].'">';
            }

            // Keep the address of a link to a web page next to its text.
            $text = trim(html_entity_decode(strip_tags($match[3]), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            $href = html_entity_decode($match[2], ENT_QUOTES | ENT_HTML5, 'UTF-8');

            if (str_starts_with($href, '@@PLUGINFILE@@')) {
                // A link to an embedded image shows the image; other attached files are not kept.
                if ($this->isImagePath($href)) {
                    return preg_match('/<img\b/i', $match[3]) ? $match[3] : $match[3].' <img src="'.$match[2].'">';
                }

                $this->warn('lampiran "'.$this->referenceName($href).'" (tautan berkas) tidak ikut diimpor; hanya gambar, audio dan video yang didukung.');
            }

            return preg_match('#^https?://#i', $href) && $text !== $href ? $match[3].' ('.$match[2].')' : $match[3];
        }, $html);

        return (string) preg_replace_callback('/<iframe\b[^>]*?\bsrc\s*=\s*(["\'])(.*?)\1[^>]*>.*?<\/iframe\s*>/is', function (array $match): string {
            if ($this->isVideoLink($match[2])) {
                return '<img src="video::'.$match[2].'">';
            }

            $this->warn('konten sematan (iframe) '.html_entity_decode($match[2], ENT_QUOTES | ENT_HTML5, 'UTF-8').' tidak didukung dan tidak ikut diimpor.');

            return '';
        }, $html);
    }

    protected function linkedMediaKind(string $href): ?string
    {
        if ($this->isVideoLink($href)) {
            return 'video';
        }

        $extension = strtolower(pathinfo(rawurldecode((string) (preg_split('/[?#]/', $href)[0] ?? '')), PATHINFO_EXTENSION));

        foreach (self::LINKED_MEDIA_EXTENSIONS as $kind => $extensions) {
            if (in_array($extension, $extensions, true)) {
                return $kind;
            }
        }

        return null;
    }

    protected function isImagePath(string $path): bool
    {
        return preg_match('/\.(png|jpe?g|gif|bmp|webp|svg|tiff?)(\?.*)?$/i', $path) === 1;
    }

    protected function isVideoLink(string $url): bool
    {
        return preg_match('#^(https?:)?//([\w-]+\.)*(youtube\.com|youtube-nocookie\.com|youtu\.be|vimeo\.com)/#i', trim($url)) === 1;
    }

    /**
     * Store a medium of the text (image, sound, video) and return its "[Gambar n]" placeholder.
     *
     * @param  list<array<string, mixed>>  $media
     */
    protected function addMedia(string $source, ?SimpleXMLElement $element, array &$media, string $captionNote): string
    {
        $kind = 'image';
        if (preg_match('/^(audio|video)::(.*)$/s', $source, $match)) {
            [$kind, $source] = [$match[1], trim($match[2])];
        }

        if ($source === '') {
            return '';
        }

        $entry = $kind === 'image' ? $this->imageFromSource($source, $element) : $this->mediaFromSource($kind, $source, $element);

        return $entry === null ? '' : $this->attachMedia($entry, $media, $captionNote);
    }

    /**
     * Add a stored medium to the question (once) and return its placeholder.
     *
     * @param  array<string, mixed>  $entry
     * @param  list<array<string, mixed>>  $media
     */
    protected function attachMedia(array $entry, array &$media, string $captionNote): string
    {
        $label = self::MEDIA_LABELS[$entry['type']];
        $number = 0;

        foreach ($media as $existing) {
            if ($existing['type'] !== $entry['type']) {
                continue;
            }

            $number++;
            if ($existing['url'] === $entry['url']) {
                return '['.$label.' '.$number.']';
            }
        }

        $number++;
        $media[] = $entry + ['caption' => $label.' '.$number.($captionNote !== '' ? ' ('.$captionNote.')' : '')];

        return '['.$label.' '.$number.']';
    }

    /**
     * An image from a <file> element (a drag item), added to the question.
     *
     * @param  list<array<string, mixed>>  $media
     */
    protected function addEmbeddedImage(SimpleXMLElement $file, array &$media, string $captionNote): string
    {
        $decoded = $this->decodeFile($file);
        $url = $decoded === null ? null : $this->storeImageBytes($decoded['bytes'], pathinfo($decoded['name'], PATHINFO_EXTENSION), $decoded['name']);

        return $url === null ? '' : $this->attachMedia(['type' => 'image', 'url' => $url], $media, $captionNote);
    }

    /**
     * @return array{type: string, url: string}|null
     */
    protected function imageFromSource(string $source, ?SimpleXMLElement $element): ?array
    {
        if (preg_match('#^data:(image/[\w.+-]+);base64,(.+)$#is', $source, $match)) {
            $bytes = base64_decode((string) preg_replace('/\s+/', '', $match[2]), true);
            $url = $bytes ? $this->storeImageBytes($bytes, explode('/', $match[1])[1] ?? 'png', 'gambar tersemat') : null;

            return $url === null ? null : ['type' => 'image', 'url' => $url];
        }

        if (preg_match('#^(https?:)?//#i', $source)) {
            $source = str_starts_with($source, '//') ? 'https:'.$source : $source;
            $bytes = $this->downloadImage($source);
            $url = $bytes === null ? null : $this->storeImageBytes($bytes, pathinfo((string) parse_url($source, PHP_URL_PATH), PATHINFO_EXTENSION), basename((string) parse_url($source, PHP_URL_PATH)));

            if ($url === null) {
                $this->warn('gambar '.$source.' berasal dari internet dan tidak dapat diunduh; gambar hanya tampil saat ada internet.');

                return ['type' => 'image', 'url' => $source];
            }

            return ['type' => 'image', 'url' => $url];
        }

        $file = $this->embeddedFile($source, $element);
        if ($file === null) {
            $this->warn('gambar "'.$this->referenceName($source).'" tidak ditemukan di dalam berkas XML.');

            return null;
        }

        $url = $this->storeImageBytes($file['bytes'], pathinfo($file['name'], PATHINFO_EXTENSION), $file['name']);

        return $url === null ? null : ['type' => 'image', 'url' => $url];
    }

    /**
     * Sound or video: an embedded file is stored, a YouTube or other web address is kept.
     *
     * @return array<string, mixed>|null
     */
    protected function mediaFromSource(string $kind, string $source, ?SimpleXMLElement $element): ?array
    {
        if (preg_match('#^(https?:)?//#i', $source)) {
            $what = $kind === 'audio' ? 'audio' : 'video';
            $this->warn($what.' '.$source.' berasal dari internet dan hanya dapat diputar saat ada internet.');

            return ['type' => $kind, 'url' => $source];
        }

        $file = $this->embeddedFile($source, $element);
        if ($file === null) {
            $this->warn('berkas '.$kind.' "'.$this->referenceName($source).'" tidak ditemukan di dalam berkas XML.');

            return null;
        }

        return $kind === 'audio' ? $this->storeAudio($file) : $this->storeVideo($file);
    }

    /**
     * The embedded <file> a text refers to as @@PLUGINFILE@@/path/name: first among the files of the
     * text element, then among all files of the question.
     *
     * @return array{name: string, bytes: string}|null
     */
    protected function embeddedFile(string $reference, ?SimpleXMLElement $element): ?array
    {
        $reference = (string) preg_replace('#^@@PLUGINFILE@@#', '', trim($reference));
        $reference = preg_split('/[?#]/', $reference)[0] ?? '';
        $path = '/'.ltrim(rawurldecode(str_replace('\\', '/', $reference)), '/');
        $name = basename($path);

        $candidates = [];
        if ($element !== null) {
            foreach ($element->file as $file) {
                $candidates[] = $file;
            }
        }
        foreach ($this->questionNode?->xpath('.//file') ?: [] as $file) {
            $candidates[] = $file;
        }

        foreach ([true, false] as $exact) {
            foreach ($candidates as $file) {
                $fileName = (string) $file['name'];
                $fullPath = rtrim('/'.trim((string) ($file['path'] ?? '/'), '/'), '/').'/'.$fileName;

                if ($exact ? $fullPath === $path : strcasecmp($fileName, $name) === 0) {
                    $decoded = $this->decodeFile($file);
                    if ($decoded !== null) {
                        return $decoded;
                    }
                }
            }
        }

        return null;
    }

    /**
     * @return array{name: string, bytes: string}|null
     */
    protected function decodeFile(SimpleXMLElement $file): ?array
    {
        $bytes = base64_decode((string) preg_replace('/\s+/', '', (string) $file), true);

        return $bytes === false || $bytes === '' ? null : ['name' => (string) $file['name'], 'bytes' => $bytes];
    }

    protected function referenceName(string $reference): string
    {
        return basename(rawurldecode((string) (preg_split('/[?#]/', (string) preg_replace('#^@@PLUGINFILE@@#', '', $reference))[0] ?? '')));
    }

    /**
     * An image of the internet, downloaded so it also shows on the school network without internet.
     * Only public addresses are fetched: never one of the server itself or of the school network.
     */
    protected function downloadImage(string $url): ?string
    {
        $host = parse_url($url, PHP_URL_HOST);
        if (! is_string($host) || ! $this->isPublicHost($host)) {
            return null;
        }

        try {
            $response = Http::timeout(10)->connectTimeout(5)->withOptions(['allow_redirects' => false])->get($url);
        } catch (Throwable) {
            return null;
        }

        $body = $response->successful() ? $response->body() : '';
        if ($body === '' || strlen($body) > self::MAX_REMOTE_IMAGE_BYTES) {
            return null;
        }

        $mime = (string) ((new finfo(FILEINFO_MIME_TYPE))->buffer($body) ?: '');

        return isset(self::RASTER_IMAGE_EXTENSIONS[$mime]) ? $body : null;
    }

    protected function isPublicHost(string $host): bool
    {
        $host = trim($host, '[]');
        $addresses = filter_var($host, FILTER_VALIDATE_IP) !== false ? [$host] : (gethostbynamel($host) ?: []);

        foreach ($addresses as $address) {
            if (filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
                return false;
            }
        }

        return $addresses !== [];
    }

    protected function storeImageBytes(string $bytes, string $extension, string $name): ?string
    {
        $hash = 'image:'.md5($bytes);
        if (array_key_exists($hash, $this->storedMedia)) {
            return $this->storedMedia[$hash]['url'] ?? null;
        }

        $mime = (string) ((new finfo(FILEINFO_MIME_TYPE))->buffer($bytes) ?: '');
        $extension = strtolower($extension);

        if (in_array($extension, ['wmf', 'emf'], true) || in_array($mime, ['image/wmf', 'image/x-wmf', 'image/emf', 'image/x-emf', 'application/x-msmetafile'], true)) {
            $this->warn('gambar "'.$name.'" berformat WMF/EMF yang tidak dapat ditampilkan browser. Ubah gambar menjadi PNG/JPG di Moodle lalu ekspor ulang.');

            return null;
        }

        if ($mime === 'image/svg+xml' || $extension === 'svg') {
            // SVG can carry scripts that would run on the application origin: never store it.
            $this->warn('gambar "'.$name.'" berformat SVG tidak didukung demi keamanan. Ubah gambar menjadi PNG/JPG di Moodle lalu ekspor ulang.');

            return null;
        }

        // The stored extension comes from the detected content, never from the name in the file.
        $storedExtension = self::RASTER_IMAGE_EXTENSIONS[$mime] ?? null;
        if ($storedExtension === null) {
            $this->warn('berkas "'.$name.'" bukan gambar yang didukung (PNG, JPG, GIF, WebP, BMP atau TIFF).');

            return null;
        }

        if ($mime === 'image/tiff') {
            $this->warn('gambar "'.$name.'" berformat TIFF dan mungkin tidak tampil di Chrome/Android.');
        }

        $path = $this->imageOptimizer->optimizeAndStoreBytes($bytes, $storedExtension, self::MEDIA_DIRECTORY, 'public');
        $url = $this->mediaUrl->forPublicPath($path);
        $this->storedMedia[$hash] = ['type' => 'image', 'url' => $url];

        return $url;
    }

    /**
     * @param  array{name: string, bytes: string}  $file
     * @return array<string, mixed>|null
     */
    protected function storeAudio(array $file): ?array
    {
        $hash = 'audio:'.md5($file['bytes']);
        if (array_key_exists($hash, $this->storedMedia)) {
            return $this->storedMedia[$hash];
        }

        $mime = (string) ((new finfo(FILEINFO_MIME_TYPE))->buffer($file['bytes']) ?: '');
        if (! str_starts_with($mime, 'audio/') && ! in_array($mime, ['video/mp4', 'video/webm', 'video/ogg', 'application/ogg', 'application/octet-stream'], true)) {
            $this->warn('berkas "'.$file['name'].'" bukan berkas audio yang didukung.');

            return $this->storedMedia[$hash] = null;
        }

        $temporary = (string) tempnam(sys_get_temp_dir(), 'moodle_audio_');
        file_put_contents($temporary, $file['bytes']);

        try {
            $stored = $this->audioCompressor->store(new UploadedFile($temporary, $file['name'], $mime, null, true), 'media/audio', 'public');
        } finally {
            @unlink($temporary);
        }

        return $this->storedMedia[$hash] = [
            'type' => 'audio',
            'url' => $this->mediaUrl->forPublicPath($stored['path']),
            'duration' => $stored['duration'],
            'size' => $stored['size'],
        ];
    }

    /**
     * @param  array{name: string, bytes: string}  $file
     * @return array<string, mixed>|null
     */
    protected function storeVideo(array $file): ?array
    {
        $hash = 'video:'.md5($file['bytes']);
        if (array_key_exists($hash, $this->storedMedia)) {
            return $this->storedMedia[$hash];
        }

        $mime = (string) ((new finfo(FILEINFO_MIME_TYPE))->buffer($file['bytes']) ?: '');
        $extension = self::VIDEO_EXTENSIONS[$mime] ?? null;
        if ($extension === null) {
            $this->warn('berkas "'.$file['name'].'" bukan video yang didukung (MP4, WebM, MOV).');

            return $this->storedMedia[$hash] = null;
        }

        $path = self::MEDIA_DIRECTORY.'/'.Str::random(40).'.'.$extension;
        Storage::disk('public')->put($path, $file['bytes']);

        return $this->storedMedia[$hash] = ['type' => 'video', 'url' => $this->mediaUrl->forPublicPath($path)];
    }

    /**
     * The background image of a drag and drop question with its zones drawn numbered on it.
     *
     * @param  list<array<string, mixed>>  $media
     * @param  list<array{shape: string, coords: list<list<float>>, label: string}>  $zones
     */
    protected function addZoneImage(SimpleXMLElement $node, array &$media, array $zones): void
    {
        $background = null;
        foreach ($node->file as $file) {
            $background = $this->decodeFile($file);
            if ($background !== null) {
                break;
            }
        }

        if ($background === null) {
            $this->warn('gambar latar soal seret dan lepas tidak ditemukan.');

            return;
        }

        $annotated = $this->drawZones($background['bytes'], $zones);
        if ($annotated === null) {
            $this->warn('nomor zona tidak dapat digambar pada gambar latar; gambar asli dipakai.');
        }

        $url = $this->storeImageBytes($annotated ?? $background['bytes'], $annotated === null ? pathinfo($background['name'], PATHINFO_EXTENSION) : 'png', $background['name']);
        if ($url !== null) {
            $this->attachMedia(['type' => 'image', 'url' => $url], $media, 'zona bernomor');
        }
    }

    /**
     * Draw each zone (a point, circle, rectangle or polygon) with a red numbered badge.
     *
     * @param  list<array{shape: string, coords: list<list<float>>, label: string}>  $zones
     */
    protected function drawZones(string $bytes, array $zones): ?string
    {
        if (! function_exists('imagecreatefromstring')) {
            return null;
        }

        $image = @imagecreatefromstring($bytes);
        if (! $image instanceof GdImage) {
            return null;
        }

        if (! imageistruecolor($image)) {
            imagepalettetotruecolor($image);
        }
        imagealphablending($image, true);

        $width = imagesx($image);
        $height = imagesy($image);
        $radius = max(11, (int) round(max($width, $height) / 50));
        $badge = (int) imagecolorallocate($image, 220, 38, 38);
        $outline = (int) imagecolorallocatealpha($image, 220, 38, 38, 25);
        imagesetthickness($image, max(2, (int) round($radius / 5)));

        foreach ($zones as $zone) {
            $points = array_values(array_filter($zone['coords'], fn (array $point): bool => count($point) >= 2));
            if ($points === []) {
                continue;
            }

            [$x, $y] = $points[0];
            $size = $zone['coords'][1] ?? [];

            if ($zone['shape'] === 'circle' && isset($size[0])) {
                imageellipse($image, (int) round($x), (int) round($y), (int) round($size[0] * 2), (int) round($size[0] * 2), $outline);
            } elseif ($zone['shape'] === 'rectangle' && isset($size[1])) {
                imagerectangle($image, (int) round($x), (int) round($y), (int) round($x + $size[0]), (int) round($y + $size[1]), $outline);
                [$x, $y] = [$x + $size[0] / 2, $y + $size[1] / 2];
            } elseif ($zone['shape'] === 'polygon' && count($points) >= 3) {
                imagepolygon($image, array_map(fn (float $value): int => (int) round($value), array_merge(...$points)), $outline);
                $x = array_sum(array_column($points, 0)) / count($points);
                $y = array_sum(array_column($points, 1)) / count($points);
            } else {
                // A drop zone of drag and drop onto image: its top left corner.
                [$x, $y] = [$x + $radius, $y + $radius];
            }

            $this->drawBadge($image, (int) round(max($radius, min($width - $radius, $x))), (int) round(max($radius, min($height - $radius, $y))), $radius, $zone['label'], $badge);
        }

        ob_start();
        imagepng($image);
        $png = (string) ob_get_clean();

        return $png !== '' ? $png : null;
    }

    protected function drawBadge(GdImage $image, int $x, int $y, int $radius, string $label, int $color): void
    {
        imagefilledellipse($image, $x, $y, $radius * 2, $radius * 2, $color);

        // GD's own font is small: write the number on its own image and scale it to the badge.
        $font = 5;
        $textWidth = imagefontwidth($font) * strlen($label);
        $textHeight = imagefontheight($font);
        $text = imagecreatetruecolor($textWidth, $textHeight);
        imagefill($text, 0, 0, (int) imagecolorallocate($text, 220, 38, 38));
        imagestring($text, $font, 0, 0, $label, (int) imagecolorallocate($text, 255, 255, 255));

        $scale = min(($radius * 1.2) / $textHeight, ($radius * 1.5) / $textWidth);
        $scaledWidth = max(1, (int) round($textWidth * $scale));
        $scaledHeight = max(1, (int) round($textHeight * $scale));
        imagecopyresampled($image, $text, $x - intdiv($scaledWidth, 2), $y - intdiv($scaledHeight, 2), 0, 0, $scaledWidth, $scaledHeight, $textWidth, $textHeight);
    }

    /**
     * Moodle drop zone coordinates: "x,y;r" (circle), "x,y;w,h" (rectangle), "x1,y1;x2,y2;..." (polygon).
     *
     * @return list<list<float>>
     */
    protected function coordinates(string $coords): array
    {
        return array_values(array_map(
            fn (string $pair): array => array_map(fn (string $value): float => (float) trim($value), explode(',', $pair)),
            array_filter(explode(';', $coords), fn (string $pair): bool => trim($pair) !== ''),
        ));
    }

    /**
     * The answers of a choice question, each with the text, the fraction of the grade and the feedback.
     *
     * @param  list<array<string, mixed>>  $media
     * @return list<array{text: string, fraction: float, feedback: string}>
     */
    protected function answers(SimpleXMLElement $node, array &$media): array
    {
        $answers = [];

        foreach ($node->answer as $answer) {
            $answers[] = [
                'text' => $this->textOf($answer, $media, $this->optionLabel(count($answers))),
                'fraction' => $this->fraction($answer),
                'feedback' => $this->feedbackText($this->child($answer, 'feedback')),
            ];
        }

        return $answers;
    }

    /**
     * Index of the answer with the highest grade, or '' when no answer earns points.
     *
     * @param  list<array{text: string, fraction: float, feedback: string}>  $answers
     */
    protected function bestAnswerIndex(array $answers): int|string
    {
        $fractions = array_column($answers, 'fraction');
        $best = $fractions === [] ? 0 : max($fractions);

        if ($best <= 0) {
            $this->warn('kunci jawaban tidak ditemukan, silakan pilih jawaban benar secara manual.');

            return '';
        }

        if (count(array_filter($fractions, fn (float $fraction): bool => $fraction > 0)) > 1) {
            $this->warn('nilai sebagian (parsial) pada beberapa pilihan tidak didukung; hanya pilihan bernilai tertinggi yang dianggap benar.');
        }

        return (int) array_search($best, $fractions, true);
    }

    protected function bestFraction(SimpleXMLElement $node): float
    {
        $best = 0.0;
        foreach ($node->answer as $answer) {
            $best = max($best, $this->fraction($answer));
        }

        return $best;
    }

    /**
     * Short answer key: the answers with the highest grade as alternatives "a | b".
     *
     * @param  list<array{text: string, fraction: float, feedback: string}>  $answers
     */
    protected function acceptedAnswers(array $answers): string
    {
        $best = max(array_column($answers, 'fraction') ?: [0]);
        $accepted = [];
        $hasPartial = false;

        foreach ($answers as $answer) {
            $text = $answer['text'];
            if ($best <= 0 || $text === '' || $text === '*') {
                continue;
            }

            if ($answer['fraction'] < $best) {
                $hasPartial = $hasPartial || $answer['fraction'] > 0;

                continue;
            }

            if (str_contains($text, '*')) {
                $this->warn('tanda bintang (*) pada jawaban "'.$text.'" di Moodle berarti huruf apa saja; di sini dibaca apa adanya.');
            }

            $accepted[] = str_replace('|', '/', RichText::plain($text));
        }

        if ($hasPartial) {
            $this->warn('jawaban bernilai sebagian (parsial) tidak didukung dan tidak dihitung benar.');
        }

        if ($accepted === []) {
            $this->warn('kunci jawaban isian tidak ditemukan, silakan isi secara manual.');
        }

        return implode(' | ', array_unique($accepted));
    }

    /**
     * Key of a numerical answer: the number, or a range with the tolerance.
     */
    protected function numericKey(string $value, string $tolerance): ?string
    {
        $value = str_replace([',', ' '], ['.', ''], trim($value));
        if (! is_numeric($value)) {
            return null;
        }

        $number = (float) $value;
        $margin = abs((float) str_replace(',', '.', trim($tolerance)));

        return $margin > 0
            ? $this->formatNumber($number - $margin).'..'.$this->formatNumber($number + $margin)
            : $this->formatNumber($number);
    }

    protected function warnAboutUnits(SimpleXMLElement $node): void
    {
        $units = array_filter(array_map(
            fn (SimpleXMLElement $unit): string => trim((string) $unit),
            $node->xpath('units/unit/unit_name') ?: [],
        ));

        if ($units !== []) {
            $this->warn('satuan jawaban ('.implode(', ', $units).') tidak dinilai; minta siswa menulis angkanya saja.');
        }
    }

    /**
     * @param  array<string, string>  $values
     */
    protected function warnAboutFixedValues(array $values): void
    {
        $this->warn('nilai acak soal calculated tidak didukung: semua siswa mendapat '
            .implode(', ', array_map(fn (string $name, string $value): string => $name.' = '.$value, array_keys($values), $values))
            .' (set data pertama).');
    }

    /**
     * The first value of each variable of a calculated question.
     *
     * @return array<string, string>
     */
    protected function datasetValues(SimpleXMLElement $node): array
    {
        $values = [];

        foreach ($node->xpath('dataset_definitions/dataset_definition') ?: [] as $definition) {
            $name = trim((string) ($definition->name->text ?? ''));
            $items = $definition->xpath('dataset_items/dataset_item') ?: [];
            usort($items, fn (SimpleXMLElement $a, SimpleXMLElement $b): int => (int) $a->number <=> (int) $b->number);
            $value = isset($items[0]) ? trim((string) $items[0]->value) : '';

            if ($name !== '' && is_numeric($value)) {
                $values[$name] = $value;
            }
        }

        return $values;
    }

    /**
     * Put the values of the variables in a text: {=formula} becomes its result and {name} its value.
     *
     * @param  array<string, string>  $values
     */
    protected function substituteValues(string $text, array $values, ?SimpleXMLElement $answer = null): string
    {
        if ($values === []) {
            return $text;
        }

        $text = (string) preg_replace_callback('/\{=((?:[^{}]|\{[^{}]*\})*)\}/', function (array $match) use ($values, $answer): string {
            $result = $this->evaluate($this->insertValues(html_entity_decode(strip_tags($match[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8'), $values));

            return $result === null ? $match[0] : ($answer !== null ? $this->formatResult($result, $answer) : $this->formatNumber($result, 6));
        }, $text);

        return $this->insertValues($text, $values, true);
    }

    /**
     * @param  array<string, string>  $values
     */
    protected function insertValues(string $formula, array $values, bool $forDisplay = false): string
    {
        foreach ($values as $name => $value) {
            $formula = str_replace('{'.$name.'}', ! $forDisplay && (float) $value < 0 ? '('.$value.')' : $value, $formula);
        }

        return $formula;
    }

    /**
     * A result shown as Moodle shows it: with the answer's number of decimals or significant figures.
     */
    protected function formatResult(float $value, SimpleXMLElement $answer): string
    {
        $length = $this->childText($answer, 'correctanswerlength');
        $length = $length === '' ? 2 : max(0, (int) $length);

        if ((int) $this->childText($answer, 'correctanswerformat') === 2) {
            if ($value == 0.0) {
                return '0';
            }

            $decimals = max(1, $length) - (int) floor(log10(abs($value))) - 1;

            return $this->formatNumber(round($value, $decimals), max(0, $decimals));
        }

        return number_format($value, $length, '.', '');
    }

    protected function formatNumber(float $value, int $decimals = 10): string
    {
        $text = number_format($value, $decimals, '.', '');
        if (str_contains($text, '.')) {
            $text = rtrim(rtrim($text, '0'), '.');
        }

        return $text === '-0' ? '0' : $text;
    }

    /**
     * Value of a Moodle formula once the values are in: numbers, + - * / % ^ (or **), brackets and the
     * functions Moodle allows. Null when it is not such a formula.
     */
    protected function evaluate(string $formula): ?float
    {
        $formula = str_replace('**', '^', strtolower(trim($formula)));
        if ($formula === '' || ! preg_match_all('/\s*(\d+(?:\.\d*)?(?:e[+-]?\d+)?|\.\d+(?:e[+-]?\d+)?|[a-z_][a-z0-9_]*|[-+*\/^%(),])/A', $formula, $matches)) {
            return null;
        }

        if (strlen(implode('', $matches[0])) !== strlen($formula)) {
            return null;
        }

        $this->formulaTokens = $matches[1];
        $this->formulaPosition = 0;

        try {
            $value = $this->parseExpression();
        } catch (\InvalidArgumentException|\ArithmeticError|\ValueError) {
            return null;
        }

        return $this->formulaPosition === count($this->formulaTokens) && is_finite($value) ? $value : null;
    }

    protected function parseExpression(): float
    {
        $value = $this->parseTerm();

        while (in_array($this->peekToken(), ['+', '-'], true)) {
            $value = $this->nextToken() === '+' ? $value + $this->parseTerm() : $value - $this->parseTerm();
        }

        return $value;
    }

    protected function parseTerm(): float
    {
        $value = $this->parseUnary();

        while (in_array($this->peekToken(), ['*', '/', '%'], true)) {
            $operator = $this->nextToken();
            $right = $this->parseUnary();

            if ($operator !== '*' && $right == 0.0) {
                throw new \InvalidArgumentException('Division by zero.');
            }

            $value = match ($operator) {
                '*' => $value * $right,
                '/' => $value / $right,
                default => fmod($value, $right),
            };
        }

        return $value;
    }

    protected function parseUnary(): float
    {
        if (in_array($this->peekToken(), ['+', '-'], true)) {
            return $this->nextToken() === '-' ? -$this->parseUnary() : $this->parseUnary();
        }

        $base = $this->parsePrimary();

        if ($this->peekToken() === '^') {
            $this->nextToken();

            return $base ** $this->parseUnary();
        }

        return $base;
    }

    protected function parsePrimary(): float
    {
        $token = $this->nextToken();

        if ($token === '(') {
            $value = $this->parseExpression();
            $this->expectToken(')');

            return $value;
        }

        if ($token !== null && is_numeric($token)) {
            return (float) $token;
        }

        if ($token !== null && isset(self::FORMULA_FUNCTIONS[$token])) {
            $this->expectToken('(');
            $arguments = [];
            if ($this->peekToken() !== ')') {
                $arguments[] = $this->parseExpression();
                while ($this->peekToken() === ',') {
                    $this->nextToken();
                    $arguments[] = $this->parseExpression();
                }
            }
            $this->expectToken(')');

            [$least, $most] = self::FORMULA_FUNCTIONS[$token];
            if (count($arguments) < $least || count($arguments) > $most) {
                throw new \InvalidArgumentException('Wrong number of arguments.');
            }

            return match ($token) {
                'pi' => M_PI,
                'round' => round($arguments[0], (int) ($arguments[1] ?? 0)),
                'max' => (float) max($arguments),
                'min' => (float) min($arguments),
                default => (float) $token(...$arguments),
            };
        }

        throw new \InvalidArgumentException('Unexpected token.');
    }

    protected function peekToken(): ?string
    {
        return $this->formulaTokens[$this->formulaPosition] ?? null;
    }

    protected function nextToken(): ?string
    {
        return $this->formulaTokens[$this->formulaPosition++] ?? null;
    }

    protected function expectToken(string $token): void
    {
        if ($this->nextToken() !== $token) {
            throw new \InvalidArgumentException('Expected '.$token.'.');
        }
    }

    /**
     * The Pembahasan: Moodle's general feedback, the feedback of the answers and the hints.
     *
     * @param  list<string>  $answerFeedback
     */
    protected function explanation(SimpleXMLElement $node, array $answerFeedback = []): string
    {
        $lines = [];

        $general = $this->feedbackText($this->child($node, 'generalfeedback'));
        if ($general !== '') {
            $lines[] = $general;
        }

        array_push($lines, ...$answerFeedback);

        $hintNumber = 0;
        foreach ($node->hint as $hint) {
            $text = $this->feedbackText($hint);
            if ($text !== '') {
                $lines[] = 'Petunjuk '.(++$hintNumber).': '.$text;
            }
        }

        return $this->withLines('', $lines);
    }

    /**
     * The explanation with more lines, cut to the length the editor saves.
     *
     * @param  list<string>  $lines
     */
    protected function withLines(string $explanation, array $lines): string
    {
        $text = trim(implode("\n", array_filter([$explanation, ...$lines], fn (string $line): bool => $line !== '')));

        if (mb_strlen($text) > self::EXPLANATION_MAX_CHARACTERS) {
            $this->warn('pembahasan terlalu panjang dan dipotong menjadi '.self::EXPLANATION_MAX_CHARACTERS.' karakter.');
            $text = RichText::normalize(mb_substr(RichText::plain($text), 0, self::EXPLANATION_MAX_CHARACTERS));
        }

        return $text;
    }

    /**
     * "Pilihan A: ..." for each choice with feedback.
     *
     * @param  list<array{text: string, fraction: float, feedback: string}>  $answers
     * @return list<string>
     */
    protected function choiceFeedback(array $answers): array
    {
        $lines = [];
        foreach ($answers as $index => $answer) {
            if ($answer['feedback'] !== '') {
                $lines[] = 'Pilihan '.$this->optionLetter($index).': '.$answer['feedback'];
            }
        }

        return $lines;
    }

    /**
     * "\"answer\": ..." for each answer with feedback.
     *
     * @param  list<array{text: string, fraction: float, feedback: string}>  $answers
     * @return list<string>
     */
    protected function quotedFeedback(array $answers): array
    {
        $lines = [];
        foreach ($answers as $answer) {
            if ($answer['feedback'] !== '') {
                $lines[] = '"'.RichText::plain($answer['text']).'": '.$answer['feedback'];
            }
        }

        return $lines;
    }

    /**
     * Options that are never empty and never twice the same (the key of a grid refers to their place,
     * the editor tells them apart by their text).
     *
     * @param  list<string>  $texts
     * @return list<string>
     */
    protected function uniqueOptions(array $texts): array
    {
        $options = [];

        foreach (array_values($texts) as $index => $text) {
            $text = $text !== '' ? $text : 'Pilihan '.$this->optionLetter($index);
            $unique = $text;
            $suffix = 2;
            while (in_array($unique, $options, true)) {
                $unique = $text.' ('.$suffix++.')';
            }

            $options[] = $unique;
        }

        return $options;
    }

    /**
     * The index of a column with this text, added when it is new.
     *
     * @param  list<string>  $columns
     */
    protected function columnIndex(array &$columns, string $text): int
    {
        $index = array_search($text, $columns, true);
        if ($index === false) {
            $columns[] = $text;

            return count($columns) - 1;
        }

        return $index;
    }

    /**
     * Points of the question: Moodle's default mark, rounded to a whole number.
     */
    protected function points(SimpleXMLElement $node): int
    {
        $grade = str_replace(',', '.', $this->childText($node, 'defaultgrade'));
        if ($grade === '' || ! is_numeric($grade)) {
            return self::DEFAULT_POINTS;
        }

        $value = (float) $grade;
        if ($value <= 0) {
            return 0;
        }

        $points = max(1, (int) round($value));
        if (abs($points - $value) > 0.0001) {
            $this->warn('poin '.$this->formatNumber($value, 4).' dibulatkan menjadi '.$points.'.');
        }

        return $points;
    }

    protected function fraction(SimpleXMLElement $answer): float
    {
        return (float) str_replace(',', '.', (string) ($answer['fraction'] ?? '0'));
    }

    protected function optionLetter(int $index): string
    {
        return $index < 26 ? chr(ord('A') + $index) : (string) ($index + 1);
    }

    protected function optionLabel(int $index): string
    {
        return 'pilihan '.$this->optionLetter($index);
    }

    protected function isTrue(string $value, bool $default): bool
    {
        $value = strtolower(trim($value));

        return $value === '' ? $default : in_array($value, ['true', '1', 'yes'], true);
    }

    protected function child(SimpleXMLElement $node, string $name): ?SimpleXMLElement
    {
        return isset($node->{$name}) ? $node->{$name}[0] : null;
    }

    protected function childText(SimpleXMLElement $node, string $name): string
    {
        return isset($node->{$name}) ? trim((string) $node->{$name}) : '';
    }

    /**
     * The text of a Moodle element: its <text> child, or its own content.
     */
    protected function elementText(?SimpleXMLElement $element): string
    {
        if ($element === null) {
            return '';
        }

        return isset($element->text) ? (string) $element->text : (string) $element;
    }

    protected function warn(string $message): void
    {
        $prefix = 'Soal '.$this->questionNumber.($this->questionName !== '' ? ' ('.$this->questionName.')' : '');
        $warning = $prefix.': '.$message;

        if (! in_array($warning, $this->warnings, true) && count($this->warnings) < 100) {
            $this->warnings[] = $warning;
        }
    }

    /**
     * Parse the export; large embedded files need LIBXML_PARSEHUGE. External entities are never loaded.
     */
    protected function loadXml(string $xml): ?SimpleXMLElement
    {
        $xml = (string) preg_replace('/^\xEF\xBB\xBF/', '', $xml);
        if (trim($xml) === '') {
            return null;
        }

        $options = LIBXML_NOCDATA | LIBXML_NONET | LIBXML_COMPACT | (defined('LIBXML_PARSEHUGE') ? LIBXML_PARSEHUGE : 0);
        $previous = libxml_use_internal_errors(true);

        try {
            $root = simplexml_load_string($xml, SimpleXMLElement::class, $options);

            if ($root === false) {
                // Text that is not XML at all (GIFT, Aiken) leaves no root element to recover.
                $document = new DOMDocument;
                $document->recover = true;
                $root = @$document->loadXML($xml, $options) && $document->documentElement !== null
                    ? simplexml_import_dom($document->documentElement)
                    : null;
            }
        } catch (Throwable) {
            $root = null;
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }

        return $root ?: null;
    }
}
