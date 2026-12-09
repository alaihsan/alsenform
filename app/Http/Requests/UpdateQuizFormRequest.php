<?php

namespace App\Http\Requests;

use App\Models\QuizForm;
use App\Rules\MaxVisibleCharacters;
use App\Support\Addon;
use App\Support\FormDesign;
use App\Support\QuizScoring;
use App\Support\RespondentIdentity;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateQuizFormRequest extends FormRequest
{
    /** The longest a spoken answer may be: ten minutes. */
    public const MAX_VOICE_SECONDS = 600;

    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        $quizForm = $this->route('quizForm');

        return $quizForm instanceof QuizForm
            && (bool) $this->user()
            && $quizForm->canBeEditedBy($this->user());
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $quizForm = $this->route('quizForm');

        return [
            'title' => ['required', 'string', 'max:255'],
            // Its formatting tags not counted; the whole stored text still fits the column.
            'description' => ['nullable', 'string', 'max:20000', new MaxVisibleCharacters(QuizForm::DESCRIPTION_MAX_CHARACTERS)],
            'slug' => [
                'required',
                'string',
                'max:255',
                'alpha_dash:ascii',
                Rule::unique('quiz_forms', 'slug')->ignore($quizForm),
            ],
            'questions' => ['required', 'array', 'min:1'],
            'questions.*.id' => ['required'],
            // A section or a "title and description" may go without a title (a description only).
            'questions.*.title' => ['required_unless:questions.*.type,Section,Title and description', 'nullable', 'string'],
            'questions.*.description' => ['nullable', 'string'],
            'questions.*.type' => ['required', 'string', 'max:100'],
            'questions.*.options' => ['nullable', 'array'],
            'questions.*.rows' => ['nullable', 'array'],
            'questions.*.columns' => ['nullable', 'array'],
            'questions.*.answer' => ['nullable'],
            'questions.*.required' => ['nullable', 'boolean'],
            'questions.*.media' => ['nullable', 'array'],
            // The sound of each choice, in the order of the choices: {url, duration} or null.
            'questions.*.optionAudio' => ['nullable', 'array'],
            'questions.*.optionAudio.*' => ['nullable', 'array:url,duration,size'],
            'questions.*.optionAudio.*.url' => ['nullable', 'string', 'max:2048'],
            'questions.*.optionAudio.*.duration' => ['nullable', 'numeric', 'min:0'],
            'questions.*.optionAudio.*.size' => ['nullable', 'integer', 'min:0'],
            // Jawaban Suara: the longest a spoken answer may be, in seconds.
            'questions.*.maxDuration' => ['nullable', 'integer', 'min:5', 'max:'.UpdateQuizFormRequest::MAX_VOICE_SECONDS],
            'questions.*.points' => ['nullable', 'integer', 'min:0'],
            // Pembahasan: shown to students with their results, when the teacher shows them in full.
            'questions.*.explanation' => ['nullable', 'string', 'max:5000'],
            // Going to another section, like in Google Forms (see SectionFlow): after a section, and
            // by the answer to a multiple-choice or drop-down question.
            'questions.*.goTo' => ['nullable'],
            'questions.*.branching' => ['nullable', 'boolean'],
            'questions.*.optionGoTo' => ['nullable', 'array'],
            'questions.*.optionGoTo.*' => ['nullable'],
            // Angket berskor: the score of each option, or of each column of a grid (see QuizScoring).
            'questions.*.optionScores' => ['nullable', 'array'],
            'questions.*.optionScores.*' => ['nullable', 'integer', 'min:0', 'max:'.QuizScoring::MAX_OPTION_SCORE],
            'questions.*.columnScores' => ['nullable', 'array'],
            'questions.*.columnScores.*' => ['nullable', 'integer', 'min:0', 'max:'.QuizScoring::MAX_OPTION_SCORE],
            // Mode pewawancara: the interviewer types the score of each choice made, up to its score.
            'questions.*.scoreEntry' => ['nullable', 'boolean'],
            'settings' => ['required', 'array'],
            // Who the exam is for; null until the teacher chooses (see after()).
            'settings.audience' => ['nullable', 'string', Rule::in([QuizForm::AUDIENCE_PUBLIC, QuizForm::AUDIENCE_COHORTS])],
            'settings.collectEmail' => ['boolean'],
            'settings.showProgress' => ['boolean'],
            'settings.shuffleQuestions' => ['boolean'],
            'settings.shuffleOptions' => ['nullable', 'boolean'],
            'settings.isQuiz' => ['nullable', 'boolean'],
            'settings.optionScoring' => ['nullable', 'boolean'],
            // Mode pewawancara: the questionnaire is filled for one candidate after another.
            'settings.interviewMode' => ['nullable', 'boolean'],
            // Off: a form open to everyone is not on the students' Beranda, only opened by its link.
            'settings.listedForStudents' => ['nullable', 'boolean'],
            'settings.emailCollectionMode' => ['nullable', 'string', Rule::in(['none', 'verified', 'responder'])],
            'settings.sendResponseCopy' => ['nullable', 'string', Rule::in(['off', 'request', 'always'])],
            'settings.allowResponseEditing' => ['nullable', 'boolean'],
            'settings.limitOneResponse' => ['nullable', 'boolean'],
            // How many times a student may take the quiz; 0 is no limit.
            'settings.maxAttempts' => ['nullable', 'integer', 'min:0', 'max:100'],
            'settings.resultsDetail' => ['nullable', 'string', Rule::in(['score', 'full'])],
            // Jadwal ujian: when students may start (ISO times).
            'settings.schedule' => ['nullable', 'array:opensAt,closesAt'],
            'settings.schedule.opensAt' => ['nullable', 'date'],
            'settings.schedule.closesAt' => ['nullable', 'date', 'after:settings.schedule.opensAt'],
            // Add-ons switched on or off for this exam, by add-on key.
            'settings.addons' => ['nullable', 'array:'.implode(',', array_column(Addon::cases(), 'value'))],
            'settings.addons.*' => ['boolean'],
            'settings.confirmationMessage' => ['nullable', 'string', 'max:500'],
            'settings.showSubmitAnotherResponse' => ['nullable', 'boolean'],
            'settings.showResultsSummary' => ['nullable', 'boolean'],
            'settings.showMadeWith' => ['nullable', 'boolean'],
            'settings.disableRespondentAutosave' => ['nullable', 'boolean'],
            'settings.defaultCollectEmailMode' => ['nullable', 'string', Rule::in(['none', 'verified', 'responder'])],
            'settings.defaultQuestionRequired' => ['nullable', 'boolean'],
            'settings.defaultQuestionPoints' => ['nullable', 'integer', 'min:0', 'max:1000'],
            'settings.maxUploadSize' => ['nullable', 'integer', 'min:1', 'max:40'],
            'settings.questionFont' => ['nullable', 'string', 'max:255'],
            'settings.answerFont' => ['nullable', 'string', 'max:255'],
            'settings.themeColorClass' => ['nullable', 'string', 'max:100'],
            'settings.backgroundColorClass' => ['nullable', 'string', 'max:100'],
            'settings.backgroundPatternClass' => ['nullable', 'string', 'max:100'],
            // Desainer Form add-on: normalised by FormDesign when saved.
            'settings.design' => ['nullable', 'array'],
            'settings.design.*' => ['nullable'],
            'settings.design.customCss' => ['nullable', 'string', 'max:'.FormDesign::MAX_CSS_LENGTH],
            'settings.lockOnBlur' => ['nullable', 'boolean'],
            'settings.timeLimit' => ['nullable', 'integer', 'min:0'],
            'settings.questionsPerPage' => ['nullable'],
            'settings.firstSectionGoTo' => ['nullable'],
            'settings.questionDraw' => ['nullable', 'array'],
            'settings.questionDraw.enabled' => ['nullable', 'boolean'],
            'settings.questionDraw.mode' => ['nullable', 'string', Rule::in(['count', 'difficulty'])],
            'settings.questionDraw.count' => ['nullable', 'integer', 'min:0', 'max:1000'],
            'settings.questionDraw.perDifficulty' => ['nullable', 'array'],
            'settings.questionDraw.perDifficulty.mudah' => ['nullable', 'integer', 'min:0', 'max:1000'],
            'settings.questionDraw.perDifficulty.sedang' => ['nullable', 'integer', 'min:0', 'max:1000'],
            'settings.questionDraw.perDifficulty.sulit' => ['nullable', 'integer', 'min:0', 'max:1000'],
            'settings.respondentFields' => ['nullable', 'array'],
            'settings.respondentFields.*' => ['string', Rule::in(RespondentIdentity::FIELDS)],
            'published' => ['nullable', 'boolean'],
            'base_version' => ['nullable', 'string', 'max:64'],
            'cohort_ids' => ['nullable', 'array'],
            'cohort_ids.*' => ['integer', 'exists:cohorts,id'],
        ];
    }

    /**
     * A draft is published only once it says who it is for: everyone, or at least one cohort.
     * Pages that do not send the audience yet (opened before it existed) are not held back, and
     * neither is a follow-up exam kept for its chosen students.
     *
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $quizForm = $this->route('quizForm');
                $settings = $this->input('settings');

                if (! $quizForm instanceof QuizForm
                    || $quizForm->published_at !== null
                    || ! $this->boolean('published')
                    || ! is_array($settings)
                    || ! array_key_exists('audience', $settings)) {
                    return;
                }

                if ($settings['audience'] === null && ! $quizForm->isRestrictedToParticipants()) {
                    $validator->errors()->add('settings.audience', 'Pilih dulu untuk siapa ujian ini: Umum (semua siswa) atau Kelompok tertentu.');
                }

                $cohortIds = $this->has('cohort_ids')
                    ? array_filter((array) $this->input('cohort_ids', []))
                    : $quizForm->cohorts()->pluck('cohorts.id')->all();

                if ($settings['audience'] === QuizForm::AUDIENCE_COHORTS && $cohortIds === []) {
                    $validator->errors()->add('cohort_ids', 'Pilih minimal satu kelompok, atau ubah peserta menjadi Umum.');
                }
            },
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'slug.unique' => 'Tautan sudah digunakan',
            'slug.alpha_dash' => 'Tautan hanya boleh berisi huruf, angka, tanda hubung, dan garis bawah.',
            'description.max' => 'Deskripsi terlalu panjang.',
        ];
    }
}
