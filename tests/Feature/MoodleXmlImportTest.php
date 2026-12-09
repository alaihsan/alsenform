<?php

use App\Models\User;
use App\Support\HtmlToPlainText;
use App\Support\QuizScoring;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

/**
 * A Moodle XML export with these <question> elements.
 */
function moodleXmlUpload(string $questions, string $name = 'soal-moodle.xml'): UploadedFile
{
    $path = tempnam(sys_get_temp_dir(), 'moodle_xml_');
    file_put_contents($path, '<?xml version="1.0" encoding="UTF-8"?>'."\n<quiz>\n".$questions."\n</quiz>\n");

    return new UploadedFile($path, $name, 'text/xml', null, true);
}

/**
 * A PNG of one colour, as base64 for a Moodle <file> element.
 *
 * @param  array{0: int, 1: int, 2: int}  $color
 */
function moodlePng(array $color, int $width = 40, int $height = 30): string
{
    $image = imagecreatetruecolor($width, $height);
    imagefill($image, 0, 0, imagecolorallocate($image, ...$color));
    ob_start();
    imagepng($image);

    return base64_encode((string) ob_get_clean());
}

/**
 * The answer key of a grid as row text => column text.
 *
 * @param  array<string, mixed>  $question
 * @return array<string, string>
 */
function moodleGridKey(array $question): array
{
    $key = [];
    foreach ($question['answer'] as $row => $column) {
        $key[$question['rows'][$row]] = $question['columns'][$column];
    }

    return $key;
}

/**
 * @return array<string, mixed>
 */
function importMoodle(string $questions): array
{
    $teacher = User::factory()->create(['role' => 'guru']);

    return test()->actingAs($teacher)
        ->post(route('questions.import.moodle'), ['file' => moodleXmlUpload($questions)])
        ->assertOk()
        ->json();
}

beforeEach(function () {
    Storage::fake('public');
});

test('guests cannot import moodle questions', function () {
    $this->postJson(route('questions.import.moodle'), ['file' => moodleXmlUpload('')])->assertUnauthorized();
});

test('moodle: imports choice, true/false, short answer, numerical and essay questions with images and feedback', function () {
    $map = moodlePng([200, 30, 30]);
    $monas = moodlePng([30, 200, 30]);

    $data = importMoodle(<<<XML
<question type="category"><category><text>\$course\$/top/Default for Ulangan Harian 1 Bab 4</text></category></question>
<question type="multichoice">
  <name><text>Soal 1</text></name>
  <questiontext format="html">
    <text><![CDATA[<p>Perhatikan <strong>gambar</strong> berikut.</p><p><img src="@@PLUGINFILE@@/peta%20indonesia.png" alt="peta" width="300"></p><p>Ibu kota negara Indonesia adalah ...</p>]]></text>
    <file name="peta indonesia.png" path="/" encoding="base64">{$map}</file>
  </questiontext>
  <generalfeedback format="html"><text><![CDATA[<p>Ibu kota Indonesia adalah Jakarta.</p>]]></text></generalfeedback>
  <defaultgrade>2.0000000</defaultgrade>
  <penalty>0.3333333</penalty>
  <hidden>0</hidden>
  <single>true</single>
  <shuffleanswers>true</shuffleanswers>
  <answernumbering>abc</answernumbering>
  <answer fraction="0" format="html"><text><![CDATA[<p>Bandung</p>]]></text><feedback format="html"><text>Bandung ibu kota Jawa Barat.</text></feedback></answer>
  <answer fraction="100" format="html"><text><![CDATA[<p>Jakarta</p>]]></text><feedback format="html"><text></text></feedback></answer>
  <answer fraction="0" format="html">
    <text><![CDATA[<p><img src="@@PLUGINFILE@@/monas.png" alt=""></p>]]></text>
    <file name="monas.png" path="/" encoding="base64">{$monas}</file>
    <feedback format="html"><text></text></feedback>
  </answer>
  <hint format="html"><text>Kota terbesar di Indonesia.</text></hint>
</question>
<question type="multichoice">
  <name><text>Soal 2</text></name>
  <questiontext format="html"><text><![CDATA[<p>Pilih bilangan prima.</p>]]></text></questiontext>
  <defaultgrade>1.0000000</defaultgrade>
  <single>false</single>
  <answer fraction="50" format="html"><text>2</text></answer>
  <answer fraction="-50" format="html"><text>4</text></answer>
  <answer fraction="50" format="html"><text>5</text></answer>
</question>
<question type="truefalse">
  <name><text>Soal 3</text></name>
  <questiontext format="html"><text><![CDATA[<p>Matahari terbit dari timur.</p>]]></text></questiontext>
  <answer fraction="100" format="moodle_auto_format"><text>true</text><feedback format="html"><text>Benar, dari timur.</text></feedback></answer>
  <answer fraction="0" format="moodle_auto_format"><text>false</text><feedback format="html"><text></text></feedback></answer>
</question>
<question type="shortanswer">
  <name><text>Soal 4</text></name>
  <questiontext format="html"><text><![CDATA[<p>Rumus kimia air adalah H<sub>2</sub>O. Lambang unsur oksigen adalah ...</p>]]></text></questiontext>
  <usecase>0</usecase>
  <answer fraction="100" format="moodle_auto_format"><text>O</text></answer>
  <answer fraction="100" format="moodle_auto_format"><text>O2</text></answer>
</question>
<question type="numerical">
  <name><text>Soal 5</text></name>
  <questiontext format="html"><text><![CDATA[<p>Nilai $$\pi$$ sampai dua desimal adalah ...</p>]]></text></questiontext>
  <answer fraction="100" format="moodle_auto_format"><text>3.14</text><tolerance>0.01</tolerance></answer>
</question>
<question type="essay">
  <name><text>Soal 6</text></name>
  <questiontext format="html"><text><![CDATA[<p>Jelaskan proses terjadinya hujan!</p>]]></text></questiontext>
  <defaultgrade>10</defaultgrade>
  <responseformat>editor</responseformat>
  <attachments>0</attachments>
  <graderinfo format="html"><text><![CDATA[<p>Penguapan, kondensasi, presipitasi.</p>]]></text></graderinfo>
  <responsetemplate format="html"><text></text></responsetemplate>
</question>
XML);

    expect($data['success'])->toBeTrue()
        ->and($data['total'])->toBe(6)
        ->and($data['warnings'])->toBe([]);

    [$choice, $checkboxes, $trueFalse, $shortAnswer, $numerical, $essay] = $data['questions'];
    $scoring = new QuizScoring;

    expect($choice['type'])->toBe('Multiple choice')
        ->and($choice['title'])->toBe("Perhatikan <b>gambar</b> berikut.\n[Gambar 1]\nIbu kota negara Indonesia adalah ...")
        ->and($choice['options'])->toBe(['Bandung', 'Jakarta', '[Gambar 2]'])
        ->and($choice['answer'])->toBe(1)
        ->and($choice['points'])->toBe(2)
        ->and($choice['media'])->toHaveCount(2)
        ->and($choice['media'][0]['caption'])->toBe('Gambar 1')
        ->and($choice['media'][1]['caption'])->toBe('Gambar 2 (pilihan C)')
        ->and($choice['media'][0]['url'])->toStartWith('/storage/media/moodle/')
        ->and($choice['explanation'])->toBe("Ibu kota Indonesia adalah Jakarta.\nPilihan A: Bandung ibu kota Jawa Barat.\nPetunjuk 1: Kota terbesar di Indonesia.")
        ->and($scoring->isCorrect($choice, 'Jakarta'))->toBeTrue();

    expect(Storage::disk('public')->allFiles('media/moodle'))->toHaveCount(2);

    expect($checkboxes['type'])->toBe('Checkboxes')
        ->and($checkboxes['options'])->toBe(['2', '4', '5'])
        ->and($checkboxes['answer'])->toBe([0, 2])
        ->and($scoring->isCorrect($checkboxes, ['5', '2']))->toBeTrue()
        ->and($scoring->isCorrect($checkboxes, ['2']))->toBeFalse();

    expect($trueFalse['options'])->toBe(['Benar', 'Salah'])
        ->and($trueFalse['answer'])->toBe(0)
        ->and($trueFalse['explanation'])->toBe('Benar: Benar, dari timur.');

    expect($shortAnswer['type'])->toBe('Short answer')
        ->and($shortAnswer['title'])->toContain('H₂O')
        ->and($shortAnswer['answer'])->toBe('O | O2')
        ->and($scoring->isCorrect($shortAnswer, 'o2'))->toBeTrue();

    expect($numerical['title'])->toBe('Nilai \(\pi\) sampai dua desimal adalah ...')
        ->and($numerical['answer'])->toBe('3.13..3.15')
        ->and($scoring->isCorrect($numerical, '3,14'))->toBeTrue()
        ->and($scoring->isCorrect($numerical, '3.2'))->toBeFalse();

    expect($essay['type'])->toBe('Paragraph')
        ->and($essay['answer'])->toBe('Penguapan, kondensasi, presipitasi.')
        ->and($essay['points'])->toBe(10);
});

test('moodle: imports matching, ordering and missing words as grids with a working answer key', function () {
    $data = importMoodle(<<<'XML'
<question type="matching">
  <name><text>Menjodohkan</text></name>
  <questiontext format="html"><text><![CDATA[<p>Jodohkan hewan dengan kelompoknya.</p>]]></text></questiontext>
  <defaultgrade>3</defaultgrade>
  <subquestion format="html"><text><![CDATA[<p>Kucing</p>]]></text><answer><text>Mamalia</text></answer></subquestion>
  <subquestion format="html"><text><![CDATA[<p>Elang</p>]]></text><answer><text>Burung</text></answer></subquestion>
  <subquestion format="html"><text></text><answer><text>Ikan</text></answer></subquestion>
</question>
<question type="ordering">
  <name><text>Mengurutkan</text></name>
  <questiontext format="html"><text><![CDATA[<p>Urutkan dari yang terkecil.</p>]]></text></questiontext>
  <layouttype>VERTICAL</layouttype>
  <answer fraction="1.0000000" format="moodle_auto_format"><text>Satu</text></answer>
  <answer fraction="2.0000000" format="moodle_auto_format"><text>Dua</text></answer>
  <answer fraction="3.0000000" format="moodle_auto_format"><text>Tiga</text></answer>
  <answer fraction="4.0000000" format="moodle_auto_format"><text>Empat</text></answer>
</question>
<question type="gapselect">
  <name><text>Rumpang</text></name>
  <questiontext format="html"><text><![CDATA[<p>Ibu kota Jawa Barat adalah [[1]] dan ibu kota Jawa Timur adalah [[2]].</p>]]></text></questiontext>
  <selectoption><text>Bandung</text><group>1</group></selectoption>
  <selectoption><text>Surabaya</text><group>1</group></selectoption>
  <selectoption><text>Semarang</text><group>1</group></selectoption>
</question>
<question type="ddwtos">
  <name><text>Seret kata</text></name>
  <questiontext format="html"><text><![CDATA[<p>Hewan pemakan tumbuhan disebut [[2]].</p>]]></text></questiontext>
  <dragbox><text>karnivora</text><group>1</group></dragbox>
  <dragbox><text>herbivora</text><group>1</group></dragbox>
  <dragbox><text>omnivora</text><group>1</group></dragbox>
</question>
XML);

    [$matching, $ordering, $gapSelect, $dragWords] = $data['questions'];
    $scoring = new QuizScoring;

    // The export lists the answers in the order of the rows; the grid mixes them.
    expect($matching['type'])->toBe('Multiple-choice grid')
        ->and($matching['rows'])->toBe(['Kucing', 'Elang'])
        ->and($matching['columns'])->toEqualCanonicalizing(['Mamalia', 'Burung', 'Ikan'])
        ->and($matching['answer'])->not->toBe([0, 1])
        ->and(moodleGridKey($matching))->toBe(['Kucing' => 'Mamalia', 'Elang' => 'Burung'])
        ->and($matching['points'])->toBe(3)
        ->and($scoring->isCorrect($matching, $matching['answer']))->toBeTrue();

    $rightOrder = ['Satu', 'Dua', 'Tiga', 'Empat'];
    expect($ordering['type'])->toBe('Multiple-choice grid')
        ->and($ordering['columns'])->toBe(['Urutan 1', 'Urutan 2', 'Urutan 3', 'Urutan 4'])
        ->and($ordering['rows'])->toEqualCanonicalizing($rightOrder)
        ->and($ordering['rows'])->not->toBe($rightOrder);
    foreach ($ordering['rows'] as $row => $item) {
        expect($ordering['answer'][$row])->toBe(array_search($item, $rightOrder, true));
    }

    expect($gapSelect['type'])->toBe('Multiple-choice grid')
        ->and($gapSelect['title'])->toBe('Ibu kota Jawa Barat adalah (1) ______ dan ibu kota Jawa Timur adalah (2) ______.')
        ->and($gapSelect['rows'])->toBe(['Rumpang (1)', 'Rumpang (2)'])
        ->and($gapSelect['columns'])->toEqualCanonicalizing(['Bandung', 'Surabaya', 'Semarang'])
        ->and(moodleGridKey($gapSelect))->toBe(['Rumpang (1)' => 'Bandung', 'Rumpang (2)' => 'Surabaya']);

    expect($dragWords['type'])->toBe('Multiple choice')
        ->and($dragWords['title'])->toBe('Hewan pemakan tumbuhan disebut ______.')
        ->and($dragWords['options'])->toBe(['karnivora', 'herbivora', 'omnivora'])
        ->and($dragWords['answer'])->toBe(1);
});

test('moodle: imports cloze questions as one question, a grid, or a text with one question per gap', function () {
    $data = importMoodle(<<<'XML'
<question type="multianswer">
  <name><text>Cloze satu</text></name>
  <questiontext format="html"><text><![CDATA[<p>Planet terbesar adalah {1:MULTICHOICE:Mars#Bukan~=Jupiter#Tepat~Venus}.</p>]]></text></questiontext>
</question>
<question type="multianswer">
  <name><text>Cloze pilihan</text></name>
  <questiontext format="html"><text><![CDATA[<p>Hewan berkaki empat: {1:MC:=kucing~ayam}, hewan bersayap: {1:MCV:kucing~=ayam}.</p>]]></text></questiontext>
  <defaultgrade>2</defaultgrade>
</question>
<question type="multianswer">
  <name><text>Cloze campuran</text></name>
  <questiontext format="html"><text><![CDATA[<p>Ibu kota Jepang adalah {1:SHORTANSWER:=Tokyo~%50%tokyo city}. Hasil 2 + 2 = {2:NUMERICAL:=4:0}. Warna langit {1:MC:=biru~merah}.</p>]]></text></questiontext>
  <generalfeedback format="html"><text>Pembahasan umum.</text></generalfeedback>
</question>
XML);

    $items = $data['questions'];
    expect($items)->toHaveCount(6);

    expect($items[0]['type'])->toBe('Multiple choice')
        ->and($items[0]['title'])->toBe('Planet terbesar adalah ______.')
        ->and($items[0]['options'])->toBe(['Mars', 'Jupiter', 'Venus'])
        ->and($items[0]['answer'])->toBe(1)
        ->and($items[0]['explanation'])->toBe("\"Mars\": Bukan\n\"Jupiter\": Tepat");

    expect($items[1]['type'])->toBe('Multiple-choice grid')
        ->and($items[1]['rows'])->toBe(['Rumpang (1)', 'Rumpang (2)'])
        ->and($items[1]['columns'])->toBe(['kucing', 'ayam'])
        ->and($items[1]['answer'])->toBe([0, 1])
        ->and($items[1]['points'])->toBe(2);

    expect($items[2]['type'])->toBe('Title and description')
        ->and($items[2]['description'])->toBe('Ibu kota Jepang adalah (1) ______. Hasil 2 + 2 = (2) ______. Warna langit (3) ______.');

    expect($items[3]['type'])->toBe('Short answer')
        ->and($items[3]['title'])->toBe('Rumpang (1)')
        ->and($items[3]['answer'])->toBe('Tokyo')
        ->and($items[3]['explanation'])->toBe('Pembahasan umum.');

    expect($items[4]['answer'])->toBe('4')
        ->and($items[4]['points'])->toBe(2);

    expect($items[5]['type'])->toBe('Multiple choice')
        ->and($items[5]['answer'])->toBe(0);

    expect($data['total'])->toBe(6)
        ->and(implode("\n", $data['warnings']))->toContain('dipecah menjadi teks bacaan dan 3 soal')
        ->and(implode("\n", $data['warnings']))->toContain('parsial');
});

test('moodle: works out calculated questions with the first values of the dataset', function () {
    $data = importMoodle(<<<'XML'
<question type="calculated">
  <name><text>Luas</text></name>
  <questiontext format="html"><text><![CDATA[<p>Sebuah persegi panjang berukuran {p} cm x {l} cm. Luasnya adalah ...</p>]]></text></questiontext>
  <answer fraction="100">
    <text>{p}*{l}</text>
    <tolerance>0.01</tolerance><tolerancetype>1</tolerancetype>
    <correctanswerformat>1</correctanswerformat><correctanswerlength>2</correctanswerlength>
  </answer>
  <units><unit><multiplier>1</multiplier><unit_name>cm2</unit_name></unit></units>
  <dataset_definitions>
    <dataset_definition>
      <status><text>private</text></status><name><text>p</text></name><type>calculated</type>
      <dataset_items>
        <dataset_item><number>2</number><value>9</value></dataset_item>
        <dataset_item><number>1</number><value>5</value></dataset_item>
      </dataset_items>
    </dataset_definition>
    <dataset_definition>
      <status><text>private</text></status><name><text>l</text></name><type>calculated</type>
      <dataset_items><dataset_item><number>1</number><value>4</value></dataset_item></dataset_items>
    </dataset_definition>
  </dataset_definitions>
</question>
<question type="calculatedmulti">
  <name><text>Dua kali</text></name>
  <questiontext format="html"><text><![CDATA[<p>Jika a = {a}, maka 2a = ...</p>]]></text></questiontext>
  <single>1</single>
  <answer fraction="100"><text>{={a}*2}</text><tolerance>0</tolerance><tolerancetype>1</tolerancetype><correctanswerformat>1</correctanswerformat><correctanswerlength>0</correctanswerlength></answer>
  <answer fraction="0"><text>{={a}+2}</text><tolerance>0</tolerance><tolerancetype>1</tolerancetype><correctanswerformat>1</correctanswerformat><correctanswerlength>0</correctanswerlength></answer>
  <answer fraction="0"><text>{=pow({a}, 2) - -1}</text><tolerance>0</tolerance><tolerancetype>1</tolerancetype><correctanswerformat>1</correctanswerformat><correctanswerlength>0</correctanswerlength></answer>
  <dataset_definitions>
    <dataset_definition>
      <status><text>private</text></status><name><text>a</text></name><type>calculated</type>
      <dataset_items><dataset_item><number>1</number><value>3</value></dataset_item></dataset_items>
    </dataset_definition>
  </dataset_definitions>
</question>
XML);

    [$calculated, $calculatedChoice] = $data['questions'];

    expect($calculated['type'])->toBe('Short answer')
        ->and($calculated['title'])->toBe('Sebuah persegi panjang berukuran 5 cm x 4 cm. Luasnya adalah ...')
        ->and($calculated['answer'])->toBe('19.8..20.2')
        ->and((new QuizScoring)->isCorrect($calculated, '20'))->toBeTrue();

    expect($calculatedChoice['type'])->toBe('Multiple choice')
        ->and($calculatedChoice['title'])->toBe('Jika a = 3, maka 2a = ...')
        ->and($calculatedChoice['options'])->toBe(['6', '5', '10'])
        ->and($calculatedChoice['answer'])->toBe(0);

    $warnings = implode("\n", $data['warnings']);
    expect($warnings)->toContain('p = 5, l = 4')
        ->and($warnings)->toContain('cm2');
});

test('moodle: numbers the drop zones of drag and drop questions on the background image', function () {
    $background = moodlePng([255, 255, 255], 200, 150);
    $flower = moodlePng([250, 200, 0], 20, 20);
    $map = moodlePng([240, 240, 255], 200, 150);

    $data = importMoodle(<<<XML
<question type="ddimageortext">
  <name><text>Bagian tumbuhan</text></name>
  <questiontext format="html"><text><![CDATA[<p>Seret nama ke bagian tumbuhan.</p>]]></text></questiontext>
  <file name="tumbuhan.png" path="/" encoding="base64">{$background}</file>
  <drag><no>1</no><text>Akar</text><draggroup>1</draggroup></drag>
  <drag><no>2</no><text>Daun</text><draggroup>1</draggroup></drag>
  <drag><no>3</no><text></text><draggroup>1</draggroup><file name="bunga.png" path="/" encoding="base64">{$flower}</file></drag>
  <drop><text></text><no>2</no><choice>1</choice><xleft>80</xleft><ytop>120</ytop></drop>
  <drop><text></text><no>1</no><choice>2</choice><xleft>20</xleft><ytop>10</ytop></drop>
</question>
<question type="ddmarker">
  <name><text>Peta</text></name>
  <questiontext format="html"><text><![CDATA[<p>Tandai letak kota.</p>]]></text></questiontext>
  <file name="peta.png" path="/" encoding="base64">{$map}</file>
  <drag><no>1</no><text>Jakarta</text><noofdrags>1</noofdrags></drag>
  <drag><no>2</no><text>Surabaya</text><noofdrags>1</noofdrags></drag>
  <drop><no>1</no><shape>circle</shape><coords>50,50;15</coords><choice>2</choice></drop>
  <drop><no>2</no><shape>rectangle</shape><coords>100,20;40,30</coords><choice>1</choice></drop>
  <drop><no>3</no><shape>polygon</shape><coords>10,100;60,100;35,140</coords><choice>1</choice></drop>
</question>
XML);

    [$onto, $markers] = $data['questions'];

    expect($onto['type'])->toBe('Multiple-choice grid')
        ->and($onto['rows'])->toBe(['Zona 1', 'Zona 2'])
        ->and($onto['columns'])->toBe(['Akar', 'Daun', '[Gambar 2]'])
        ->and($onto['answer'])->toBe([1, 0])
        ->and($onto['media'])->toHaveCount(2)
        ->and($onto['media'][0]['caption'])->toBe('Gambar 1 (zona bernomor)')
        ->and($onto['media'][1]['caption'])->toBe('Gambar 2 (pilihan C)');

    // Zone 1 (top left at 20,10) carries a red badge centred at 31,21, the number in its middle.
    $stored = imagecreatefromstring(Storage::disk('public')->get(str_replace('/storage/', '', $onto['media'][0]['url'])));
    expect(imagesx($stored))->toBe(200);
    $pixel = imagecolorsforindex($stored, imagecolorat($stored, 23, 21));
    expect($pixel['red'])->toBeGreaterThan(180)
        ->and($pixel['green'])->toBeLessThan(90);

    expect($markers['rows'])->toBe(['Area 1', 'Area 2', 'Area 3'])
        ->and($markers['columns'])->toBe(['Jakarta', 'Surabaya'])
        ->and($markers['answer'])->toBe([1, 0, 0])
        ->and($markers['media'])->toHaveCount(1);
});

test('moodle: keeps descriptions, sound and video of questions', function () {
    config(['services.ffmpeg.enabled' => false]);
    $chart = moodlePng([10, 10, 200]);
    $thermometer = moodlePng([200, 10, 10]);
    $sound = base64_encode("ID3\x04\x00\x00\x00\x00\x00\x00".str_repeat("\xFF\xFB\x90\x64".str_repeat("\x00", 413), 3));

    $data = importMoodle(<<<XML
<question type="description">
  <name><text>Petunjuk</text></name>
  <questiontext format="html"><text><![CDATA[<p>Kerjakan dengan jujur.</p>]]></text></questiontext>
</question>
<question type="description">
  <name><text>Grafik</text></name>
  <questiontext format="html">
    <text><![CDATA[<p>Gunakan grafik berikut untuk soal 1-2.</p><p><img src="@@PLUGINFILE@@/grafik.png"></p>]]></text>
    <file name="grafik.png" path="/" encoding="base64">{$chart}</file>
  </questiontext>
</question>
<question type="multichoice">
  <name><text>Suhu</text></name>
  <questiontext format="html">
    <text><![CDATA[<p>Kapan suhu tertinggi?</p><p><img src="@@PLUGINFILE@@/termometer.png"></p>]]></text>
    <file name="termometer.png" path="/" encoding="base64">{$thermometer}</file>
  </questiontext>
  <single>true</single>
  <answer fraction="100"><text>Siang</text></answer>
  <answer fraction="0"><text>Malam</text></answer>
</question>
<question type="multichoice">
  <name><text>Listening</text></name>
  <questiontext format="html">
    <text><![CDATA[<p>Listen to the audio.</p><audio controls="true"><source src="@@PLUGINFILE@@/listening%201.mp3">@@PLUGINFILE@@/listening%201.mp3</audio><p>Watch <a href="https://www.youtube.com/watch?v=dQw4w9WgXcQ">this video</a>. What did the speaker buy?</p>]]></text>
    <file name="listening 1.mp3" path="/" encoding="base64">{$sound}</file>
  </questiontext>
  <single>true</single>
  <answer fraction="100"><text>A book</text></answer>
  <answer fraction="0"><text>A pen</text></answer>
</question>
XML);

    [$intro, $temperature, $listening] = $data['questions'];

    expect($intro['type'])->toBe('Title and description')
        ->and($intro['title'])->toBe('')
        ->and($intro['description'])->toBe('Kerjakan dengan jujur.');

    expect($temperature['description'])->toBe("Gunakan grafik berikut untuk soal 1-2.\n[Gambar 1]")
        ->and($temperature['title'])->toBe("Kapan suhu tertinggi?\n[Gambar 2]")
        ->and($temperature['media'])->toHaveCount(2);

    expect($listening['title'])->toBe("Listen to the audio.\n[Audio 1]\nWatch [Video 1]. What did the speaker buy?")
        ->and($listening['media'][0]['type'])->toBe('audio')
        ->and($listening['media'][0]['url'])->toStartWith('/storage/media/audio/')
        ->and($listening['media'][1])->toMatchArray(['type' => 'video', 'url' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ']);

    expect(Storage::disk('public')->allFiles('media/audio'))->toHaveCount(1)
        ->and($data['total'])->toBe(3)
        ->and(implode("\n", $data['warnings']))->toContain('digabung ke soal sesudahnya');
});

test('moodle: downloads images of public web addresses only', function () {
    Http::fake([
        '93.184.216.34/*' => Http::response(base64_decode(moodlePng([0, 0, 0])), 200, ['Content-Type' => 'image/png']),
        '*' => Http::response('nope', 500),
    ]);

    $data = importMoodle(<<<'XML'
<question type="shortanswer">
  <name><text>Web</text></name>
  <questiontext format="html"><text><![CDATA[<p>Gambar <img src="http://93.184.216.34/gambar.png"> dan <img src="http://127.0.0.1/rahasia.png"></p>]]></text></questiontext>
  <answer fraction="100"><text>ya</text></answer>
</question>
XML);

    $question = $data['questions'][0];

    expect($question['media'][0]['url'])->toStartWith('/storage/media/moodle/')
        ->and($question['media'][1]['url'])->toBe('http://127.0.0.1/rahasia.png')
        ->and(implode("\n", $data['warnings']))->toContain('http://127.0.0.1/rahasia.png');

    Http::assertSentCount(1);
});

test('moodle: imports unknown question types as essays and explains what was left out', function () {
    $svg = base64_encode('<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>');

    $data = importMoodle(<<<XML
<question type="random">
  <name><text>Acak</text></name>
  <questiontext format="html"><text>0</text></questiontext>
</question>
<question type="gapfill">
  <name><text>Plugin</text></name>
  <questiontext format="plain_text"><text>Jika x &lt; 5 maka [x] kurang dari lima.</text></questiontext>
  <defaultgrade>1.5</defaultgrade>
  <answer fraction="100"><text>x</text></answer>
</question>
<question type="essay">
  <name><text>Gambar hilang</text></name>
  <questiontext format="html">
    <text><![CDATA[<p>Jelaskan <img src="@@PLUGINFILE@@/hilang.png"> dan <img src="@@PLUGINFILE@@/vektor.svg"></p>]]></text>
    <file name="vektor.svg" path="/" encoding="base64">{$svg}</file>
  </questiontext>
  <responseformat>noinline</responseformat>
  <attachments>1</attachments>
  <graderinfo format="html"><text>Rubrik</text></graderinfo>
</question>
XML);

    [$plugin, $upload] = $data['questions'];
    $warnings = implode("\n", $data['warnings']);

    expect($data['total'])->toBe(2)
        ->and($plugin['type'])->toBe('Paragraph')
        ->and($plugin['title'])->toBe('Jika x < 5 maka [x] kurang dari lima.')
        ->and($plugin['answer'])->toBe('x')
        ->and($plugin['points'])->toBe(2)
        ->and($upload['type'])->toBe('File upload')
        ->and($upload['answer'])->toBe('')
        ->and($upload['media'])->toBe([])
        ->and($warnings)->toContain('Soal 1 (Acak): soal acak Moodle (random)')
        ->and($warnings)->toContain('tipe soal Moodle "gapfill" belum didukung')
        ->and($warnings)->toContain('poin 1.5 dibulatkan menjadi 2')
        ->and($warnings)->toContain('gambar "hilang.png" tidak ditemukan')
        ->and($warnings)->toContain('berformat SVG tidak didukung');
});

test('moodle: rejects files that are not a moodle xml export', function () {
    $teacher = User::factory()->create(['role' => 'guru']);

    $this->actingAs($teacher)
        ->postJson(route('questions.import.moodle'), ['file' => UploadedFile::fake()->create('soal.txt', 10, 'text/plain')])
        ->assertStatus(422);

    $gift = tempnam(sys_get_temp_dir(), 'gift_');
    file_put_contents($gift, "::Soal 1:: Ibu kota Indonesia? {=Jakarta ~Bandung}\n");
    $this->actingAs($teacher)
        ->postJson(route('questions.import.moodle'), ['file' => new UploadedFile($gift, 'soal.xml', 'text/xml', null, true)])
        ->assertStatus(422)
        ->assertJsonPath('message', fn (string $message): bool => str_contains($message, 'bukan hasil ekspor Moodle XML'));

    $this->actingAs($teacher)
        ->postJson(route('questions.import.moodle'), ['file' => moodleXmlUpload('<question type="category"><category><text>$course$/top</text></category></question>')])
        ->assertStatus(422)
        ->assertJsonPath('message', fn (string $message): bool => str_contains($message, 'Tidak ditemukan soal'));
});

test('the html converter keeps bold, italic and underline only when asked', function () {
    $html = '<p><strong>Tebal</strong> dan <em>miring</em> dan <span style="text-decoration: underline;">garis</span> x<sup><b>2</b></sup></p>';
    $converter = new HtmlToPlainText;

    expect($converter->convert($html, null, true))->toBe('<b>Tebal</b> dan <i>miring</i> dan <u>garis</u> x²')
        ->and($converter->convert($html))->toBe('Tebal dan miring dan garis x²');
});
