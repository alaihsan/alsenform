<?php

namespace App\Http\Controllers;

use App\Actions\DuplicateQuizForm;
use App\Actions\SubmitExpiredAttempts;
use App\Http\Requests\MoveQuizFormToFolderRequest;
use App\Http\Requests\RenameQuizFormRequest;
use App\Http\Requests\UpdateQuizFormRequest;
use App\Http\Requests\UploadQuizFormAudioRequest;
use App\Http\Requests\UploadQuizFormMediaRequest;
use App\Models\QuizFolder;
use App\Models\QuizForm;
use App\Services\AudioCompressor;
use App\Services\ImageOptimizationService;
use App\Services\QuestionBank;
use App\Support\FormDesign;
use App\Support\MediaUrl;
use App\Support\QuizFormPayloads;
use App\Support\QuizItems;
use App\Support\SectionFlow;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class QuizFormController extends Controller
{
    /** Choices that can carry a sound of their own (a drop-down list cannot play one). */
    protected const AUDIO_CHOICE_TYPES = ['Multiple choice', 'Checkboxes'];

    public function create(Request $request, ?string $template = null): RedirectResponse
    {
        Gate::authorize('create', QuizForm::class);

        $preset = $this->preset($template ?? 'blank');

        $quizForm = QuizForm::query()->create([
            'user_id' => $request->user()->id,
            'title' => $preset['title'],
            'description' => $preset['description'],
            'slug' => QuizForm::generateComplexSlug(),
            'template' => $template ?? 'blank',
            'questions' => [
                [
                    'id' => 1,
                    'title' => $preset['question'],
                    'description' => '',
                    'type' => 'Multiple choice',
                    'options' => $preset['options'],
                    'answer' => '',
                    'required' => true,
                    'media' => [],
                ],
            ],
            'settings' => QuizForm::defaultSettingsFor($request->user()),
        ]);

        return to_route('forms.edit', ['quizForm' => $quizForm->slug]);
    }

    public function edit(Request $request, QuizForm $quizForm, QuizFormPayloads $payloads, SubmitExpiredAttempts $submitExpiredAttempts): Response
    {
        Gate::authorize('update', $quizForm);

        $quizForm->touch();

        // Students whose time ran out with the page closed are in the results as well.
        $submitExpiredAttempts->handleQuietly($quizForm);

        return Inertia::render('FormEditor', [
            'template' => $quizForm->template,
            'quizForm' => $payloads->editor($quizForm),
        ]);
    }

    public function update(UpdateQuizFormRequest $request, QuizForm $quizForm, MediaUrl $mediaUrl, QuestionBank $questionBank): RedirectResponse
    {
        $validated = $request->validated();

        $savedForm = DB::transaction(function () use ($request, $validated, $quizForm, $mediaUrl): ?QuizForm {
            $current = QuizForm::query()->whereKey($quizForm->getKey())->lockForUpdate()->firstOrFail();

            // An editor showing an older copy (another tab or device) must not overwrite newer questions.
            if (isset($validated['base_version']) && $validated['base_version'] !== $current->contentVersion()) {
                return null;
            }

            $wasLockingOnBlur = $current->locksOnBlur();
            $questions = $this->optionAudioToStore($this->choiceScoresToStore($validated['questions'], $validated['settings']));
            $flow = SectionFlow::normalize($mediaUrl->normalizeQuestions($questions), $this->settingsToStore($validated['settings']));

            $current->update([
                'title' => $validated['title'],
                'description' => $validated['description'] ?? '',
                'slug' => $validated['slug'],
                'questions' => $flow['items'],
                'settings' => $flow['settings'],
                'published_at' => $request->boolean('published') ? ($current->published_at ?? now()) : null,
            ]);

            if ($request->has('cohort_ids')) {
                // Only an exam for some cohorts keeps cohorts: open to everyone, or not chosen yet, it has none.
                $isForCohorts = ! array_key_exists('audience', $validated['settings'])
                    || $validated['settings']['audience'] === QuizForm::AUDIENCE_COHORTS;

                $current->cohorts()->sync($isForCohorts ? $request->input('cohort_ids', []) : []);
            }

            // Switching the tab-switch lock off releases the students it locked; their exam
            // pages pick the change up while they are working.
            if ($wasLockingOnBlur && ! $current->locksOnBlur()) {
                $current->releaseLockedSessions();
            }

            return $current;
        });

        if ($savedForm !== null) {
            // Every question written is kept in the teacher's question bank, to reuse later. A
            // problem there never stops the exam from being saved.
            rescue(fn () => $questionBank->sync($savedForm));
        }

        if ($savedForm === null) {
            return back()->withErrors([
                'conflict' => 'Ujian ini sudah diubah dari tab, perangkat, atau akun lain setelah halaman ini dibuka. Perubahan di halaman ini belum disimpan agar soal terbaru tidak tertimpa. Muat ulang halaman untuk melihat versi terbaru.',
            ]);
        }

        return to_route('forms.edit', ['quizForm' => $savedForm->slug]);
    }

    /**
     * The settings as saved: the Desainer Form design keeps known keys with safe values only.
     *
     * @param  array<string, mixed>  $settings
     * @return array<string, mixed>
     */
    protected function settingsToStore(array $settings): array
    {
        if (isset($settings['design'])) {
            $settings['design'] = app(FormDesign::class)->normalize($settings['design']);
        }

        return $settings;
    }

    /**
     * The score of each choice is kept only while the quiz is a scored questionnaire (Angket
     * berskor): switched back to answer keys, its questions are scored by their keys again.
     *
     * @param  array<int, mixed>  $questions
     * @param  array<string, mixed>  $settings
     * @return array<int, mixed>
     */
    protected function choiceScoresToStore(array $questions, array $settings): array
    {
        if (($settings['isQuiz'] ?? true) !== false && ! empty($settings['optionScoring'])) {
            return $questions;
        }

        return array_map(
            fn (mixed $question): mixed => is_array($question) ? Arr::except($question, ['optionScores', 'columnScores', 'scoreEntry']) : $question,
            $questions,
        );
    }

    /**
     * The sound of each choice as a list beside the choices, in their order: {url, duration, size}
     * or null. Validation rebuilds the list key by key, so it is put back in order here; questions
     * whose choices cannot play a sound (or that have none) keep no list.
     *
     * @param  array<int, mixed>  $questions
     * @return array<int, mixed>
     */
    protected function optionAudioToStore(array $questions): array
    {
        return array_map(function (mixed $question): mixed {
            if (! is_array($question) || ! array_key_exists('optionAudio', $question)) {
                return $question;
            }

            $sounds = is_array($question['optionAudio']) ? $question['optionAudio'] : [];
            $choices = in_array($question['type'] ?? '', self::AUDIO_CHOICE_TYPES, true) && is_array($question['options'] ?? null)
                ? array_values($question['options'])
                : [];

            $clips = array_map(function (int $index) use ($sounds): ?array {
                $clip = $sounds[$index] ?? null;
                if (! is_array($clip) || ! is_string($clip['url'] ?? null) || trim($clip['url']) === '') {
                    return null;
                }

                return array_filter([
                    'url' => $clip['url'],
                    'duration' => is_numeric($clip['duration'] ?? null) ? round((float) $clip['duration'], 2) : null,
                    'size' => is_numeric($clip['size'] ?? null) ? (int) $clip['size'] : null,
                ], fn (mixed $value): bool => $value !== null);
            }, array_keys($choices));

            if (array_filter($clips) === []) {
                unset($question['optionAudio']);
            } else {
                $question['optionAudio'] = $clips;
            }

            return $question;
        }, $questions);
    }

    public function duplicate(QuizForm $quizForm, DuplicateQuizForm $duplicateQuizForm): RedirectResponse
    {
        Gate::authorize('update', $quizForm);

        $duplicate = $duplicateQuizForm->handle($quizForm);

        return to_route('forms.edit', ['quizForm' => $duplicate->slug]);
    }

    public function moveToFolder(MoveQuizFormToFolderRequest $request, QuizForm $quizForm): RedirectResponse
    {
        $validated = $request->validated();
        $folder = null;

        if (isset($validated['folder_id'])) {
            $folder = QuizFolder::query()
                ->whereBelongsTo($request->user())
                ->findOrFail($validated['folder_id']);
        } elseif (isset($validated['folder']) && trim($validated['folder']) !== '') {
            $folder = QuizFolder::query()->firstOrCreate([
                'user_id' => $request->user()->id,
                'name' => trim($validated['folder']),
            ]);
        }

        $quizForm->update([
            'folder' => $folder?->name,
            'quiz_folder_id' => $folder?->id,
        ]);

        return to_route('dashboard');
    }

    /**
     * Ganti nama on Beranda: the title only. The link (slug) stays, so links already shared keep working.
     */
    public function rename(RenameQuizFormRequest $request, QuizForm $quizForm): RedirectResponse
    {
        $quizForm->update(['title' => $request->validated('title')]);

        return back();
    }

    public function destroy(QuizForm $quizForm): RedirectResponse
    {
        Gate::authorize('delete', $quizForm);

        $quizForm->delete();

        return to_route('dashboard');
    }

    public function restore(QuizForm $quizForm): RedirectResponse
    {
        Gate::authorize('restore', $quizForm);

        $quizForm->restore();

        return to_route('dashboard');
    }

    public function forceDelete(QuizForm $quizForm): RedirectResponse
    {
        Gate::authorize('forceDelete', $quizForm);

        $quizForm->forceDelete();

        return to_route('dashboard');
    }

    public function uploadMedia(UploadQuizFormMediaRequest $request, ImageOptimizationService $imageOptimizer, MediaUrl $mediaUrl): JsonResponse
    {
        $path = $imageOptimizer->optimizeAndStore($request->file('file'), 'media', 'public');

        return response()->json([
            'url' => $mediaUrl->forPublicPath($path),
        ]);
    }

    /**
     * Sound for a question or a choice, recorded in the editor or chosen as a file: compressed to
     * a light MP3 (AudioCompressor), with its length so the exam page shows it without loading it.
     */
    public function uploadAudio(UploadQuizFormAudioRequest $request, AudioCompressor $compressor, MediaUrl $mediaUrl): JsonResponse
    {
        $probe = $compressor->probe((string) $request->file('file')->getRealPath());
        if ($probe !== null && ! $probe['hasAudio']) {
            return response()->json(['message' => 'Berkas ini tidak berisi suara.', 'errors' => ['file' => ['Berkas ini tidak berisi suara.']]], 422);
        }

        $stored = $compressor->store($request->file('file'), 'media/audio', 'public', AudioCompressor::LISTENING_KBPS);

        return response()->json([
            'url' => $mediaUrl->forPublicPath($stored['path']),
            'duration' => $stored['duration'],
            'size' => $stored['size'],
            'originalSize' => $stored['originalSize'],
            'compressed' => $stored['compressed'],
        ]);
    }

    /**
     * @return array{title: string, description: string, question: string, options: array<int, string>}
     */
    private function preset(string $template): array
    {
        return match ($template) {
            'pilihan-ganda' => [
                'title' => 'Penilaian Tengah Semester (PTS)',
                'description' => 'Petunjuk: Pilihlah satu jawaban yang paling tepat pada butir soal berikut.',
                'question' => 'Manakah di bawah ini yang merupakan fungsi utama Pancasila sebagai dasar negara Republik Indonesia?',
                'options' => ['Pedoman hidup bangsa dan sumber dari segala sumber hukum', 'Alat kekuasaan pemerintah pusat', 'Hukum sementara peralihan', 'Peraturan teknis kementerian'],
            ],
            'pai-arab' => [
                'title' => 'Ujian PAI & Bahasa Arab (Madinah)',
                'description' => 'Ujian pemahaman ayat Al-Qur\'an dan kaidah tajwid standar Mushaf Madinah.',
                'question' => "بِسْمِ ٱللَّهِ ٱلرَّحْمَـٰنِ ٱلرَّحِيمِ ﴿١﴾ - Hukum tajwid pada lafaz 'ٱلرَّحْمَـٰنِ' adalah?",
                'options' => ['Alif Lam Syamsiyah', 'Alif Lam Qamariyah', 'Idgham Bighunnah', 'Ikhfa Haqiqi'],
            ],
            'matematika' => [
                'title' => 'Ujian Matematika & Eksakta',
                'description' => 'Petunjuk: Selesaikan soal matematika berikut dengan perhitungan yang teliti.',
                'question' => 'Jika diketahui persamaan kuadrat $f(x) = x^2 - 5x + 6 = 0$, maka akar-akar persamaan tersebut adalah?',
                'options' => ['$x_1 = 2$ dan $x_2 = 3$', '$x_1 = -2$ dan $x_2 = -3$', '$x_1 = 1$ dan $x_2 = 6$', '$x_1 = -1$ dan $x_2 = -6$'],
            ],
            'esai-analisis' => [
                'title' => 'Ujian Esai & Uraian Analisis',
                'description' => 'Jawablah pertanyaan analisis berikut dengan uraian yang jelas, runut, dan mendalam.',
                'question' => 'Jelaskan dampak perkembangan teknologi kecerdasan buatan terhadap masa depan dunia pendidikan!',
                'options' => ['Tuliskan uraian analisis Anda secara terstruktur.'],
            ],
            'survei-belajar' => [
                'title' => 'Refleksi & Evaluasi Pembelajaran Siswa',
                'description' => 'Kuesioner evaluasi proses belajar mengajar di kelas untuk peningkatan mutu pembelajaran.',
                'question' => 'Seberapa baik pemahaman Anda terhadap materi yang diajarkan pada bab ini?',
                'options' => ['Sangat memahami materi', 'Cukup memahami materi', 'Kurang memahami materi', 'Perlu bimbingan tambahan guru'],
            ],
            'contact-information' => [
                'title' => 'Contact Information',
                'description' => 'Kumpulkan informasi kontak responden.',
                'question' => 'Informasi apa yang ingin dikirim?',
                'options' => ['Nama lengkap', 'Email', 'Nomor WhatsApp'],
            ],
            'party-invite' => [
                'title' => 'Party Invite',
                'description' => 'Konfirmasi undangan acara.',
                'question' => 'Apakah Anda akan hadir?',
                'options' => ['Ya, hadir', 'Belum pasti', 'Tidak bisa hadir'],
            ],
            'work-request' => [
                'title' => 'Work Request',
                'description' => 'Detail permintaan pekerjaan untuk tim.',
                'question' => 'Jenis pekerjaan apa yang dibutuhkan?',
                'options' => ['Desain', 'Dokumen', 'Perbaikan teknis'],
            ],
            'rsvp' => [
                'title' => 'RSVP',
                'description' => 'Konfirmasi kehadiran peserta.',
                'question' => 'Status kehadiran Anda?',
                'options' => ['Hadir', 'Tidak hadir', 'Mungkin hadir'],
            ],
            't-shirt-sign-up' => [
                'title' => 'T-Shirt Sign Up',
                'description' => 'Pemesanan kaos dan pilihan ukuran.',
                'question' => 'Ukuran kaos yang dipilih?',
                'options' => ['S', 'M', 'L', 'XL'],
            ],
            default => [
                'title' => 'Formulir tanpa judul',
                'description' => '',
                'question' => QuizItems::UNTITLED_QUESTION,
                'options' => ['Opsi 1'],
            ],
        };
    }
}
