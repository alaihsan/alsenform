<?php

use App\Models\Cohort;
use App\Models\QuizForm;
use App\Models\User;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

/**
 * What the editor sends when saving: the form as it is, with the given settings and changes.
 *
 * @param  array<string, mixed>  $settings
 * @param  array<string, mixed>  $changes
 * @return array<string, mixed>
 */
function audiencePayload(QuizForm $quizForm, array $settings, array $changes = []): array
{
    return [
        'title' => $quizForm->title,
        'slug' => $quizForm->slug,
        'questions' => $quizForm->questions,
        'settings' => [...($quizForm->settings ?? []), ...$settings],
        'cohort_ids' => [],
        ...$changes,
    ];
}

function audienceTeacher(): User
{
    return User::factory()->create(['role' => 'guru', 'is_admin' => false]);
}

test('a new exam is for no one yet: neither everyone nor a cohort', function () {
    $teacher = audienceTeacher();

    $this->actingAs($teacher)->get(route('forms.create'))->assertRedirect();

    $quizForm = QuizForm::query()->where('user_id', $teacher->id)->latest('id')->firstOrFail();
    expect($quizForm->settings)->toHaveKey('audience')
        ->and($quizForm->settings['audience'])->toBeNull()
        ->and($quizForm->isRestrictedToCohorts())->toBeFalse()
        ->and($quizForm->published_at)->toBeNull();
});

test('a draft whose audience is not chosen is saved but not published', function () {
    $teacher = audienceTeacher();
    $quizForm = QuizForm::factory()->for($teacher)->create(['published_at' => null]);

    $this->actingAs($teacher)
        ->patch(route('forms.update', $quizForm), audiencePayload($quizForm, ['audience' => null], ['published' => true]))
        ->assertSessionHasErrors(['settings.audience' => 'Pilih dulu untuk siapa ujian ini: Umum (semua siswa) atau Kelompok tertentu.']);

    expect($quizForm->fresh()->published_at)->toBeNull();

    $this->actingAs($teacher)
        ->patch(route('forms.update', $quizForm), audiencePayload($quizForm, ['audience' => null], ['title' => 'Draf baru', 'published' => false]))
        ->assertSessionHasNoErrors();

    expect($quizForm->fresh()->title)->toBe('Draf baru');
});

test('a draft for some cohorts is published only with at least one cohort', function () {
    $teacher = audienceTeacher();
    $cohort = Cohort::create(['name' => 'Kelas 8A', 'created_by' => $teacher->id]);
    $quizForm = QuizForm::factory()->for($teacher)->create(['published_at' => null]);

    $this->actingAs($teacher)
        ->patch(route('forms.update', $quizForm), audiencePayload($quizForm, ['audience' => QuizForm::AUDIENCE_COHORTS], ['published' => true]))
        ->assertSessionHasErrors('cohort_ids');

    expect($quizForm->fresh()->published_at)->toBeNull();

    $this->actingAs($teacher)
        ->patch(route('forms.update', $quizForm), audiencePayload(
            $quizForm,
            ['audience' => QuizForm::AUDIENCE_COHORTS],
            ['published' => true, 'cohort_ids' => [$cohort->id]],
        ))
        ->assertSessionHasNoErrors();

    $quizForm->refresh();
    expect($quizForm->published_at)->not->toBeNull()
        ->and($quizForm->settings['audience'])->toBe(QuizForm::AUDIENCE_COHORTS)
        ->and($quizForm->cohorts()->pluck('cohorts.id')->all())->toBe([$cohort->id]);
});

test('an exam for everyone is published and keeps no cohorts', function () {
    $teacher = audienceTeacher();
    $cohort = Cohort::create(['name' => 'Kelas 8B', 'created_by' => $teacher->id]);
    $quizForm = QuizForm::factory()->for($teacher)->create(['published_at' => null]);
    $quizForm->cohorts()->attach($cohort->id);

    // A stale page still sending the cohorts it had: an exam for everyone keeps none.
    $this->actingAs($teacher)
        ->patch(route('forms.update', $quizForm), audiencePayload(
            $quizForm,
            ['audience' => QuizForm::AUDIENCE_PUBLIC],
            ['published' => true, 'cohort_ids' => [$cohort->id]],
        ))
        ->assertSessionHasNoErrors();

    $quizForm->refresh();
    expect($quizForm->published_at)->not->toBeNull()
        ->and($quizForm->settings['audience'])->toBe(QuizForm::AUDIENCE_PUBLIC)
        ->and($quizForm->isRestrictedToCohorts())->toBeFalse();
});

test('an unknown audience is refused', function () {
    $teacher = audienceTeacher();
    $quizForm = QuizForm::factory()->for($teacher)->create();

    $this->actingAs($teacher)
        ->patch(route('forms.update', $quizForm), audiencePayload($quizForm, ['audience' => 'kelas-7']))
        ->assertSessionHasErrors('settings.audience');
});

test('exams already published and pages without the audience are not held back', function () {
    $teacher = audienceTeacher();

    // Published before the audience existed: saving it again keeps it published.
    $published = QuizForm::factory()->for($teacher)->create(['published_at' => now()->subDay()]);
    $this->actingAs($teacher)
        ->patch(route('forms.update', $published), audiencePayload($published, ['audience' => null], ['published' => true]))
        ->assertSessionHasNoErrors();
    expect($published->fresh()->published_at)->not->toBeNull();

    // A page opened before the audience existed sends no audience at all.
    $draft = QuizForm::factory()->for($teacher)->create(['published_at' => null, 'settings' => ['isQuiz' => true]]);
    $this->actingAs($teacher)
        ->patch(route('forms.update', $draft), audiencePayload($draft, [], ['published' => true]))
        ->assertSessionHasNoErrors();
    expect($draft->fresh()->published_at)->not->toBeNull();
});

test('a follow-up exam kept for its chosen students needs no audience', function () {
    $teacher = audienceTeacher();
    $student = User::factory()->create(['role' => 'siswa']);
    $quizForm = QuizForm::factory()->for($teacher)->create(['published_at' => null]);
    $quizForm->participants()->attach($student->id);

    $this->actingAs($teacher)
        ->patch(route('forms.update', $quizForm), audiencePayload($quizForm, ['audience' => null], ['published' => true]))
        ->assertSessionHasNoErrors();

    expect($quizForm->fresh()->published_at)->not->toBeNull();
});

/*
 * The editor: the audience is asked when publishing, and each setting is changed in one place only.
 */
test('the editor asks who the exam is for when publishing, and keeps one control per setting', function () {
    $editor = File::get(resource_path('js/pages/FormEditor.vue'));
    $settingsTab = Str::betweenFirst($editor, "<template v-else-if=\"activeTab === 'settings'\">", "<div v-else-if=\"activeTab === 'keamanan'\"");

    expect($editor)->toContain('data-testid="publish-audience-dialog"', 'data-testid="audience-reminder"', 'audienceSummary')
        // The guests' email is chosen with their other details, not in a second list.
        ->and($editor)->not->toContain('id="emailCollectionMode"')
        // The tab-switch lock is switched on the Keamanan tab only.
        ->and($settingsTab)->not->toContain("toggleSetting('lockOnBlur')")
        ->and($editor)->toContain("@toggle-lock=\"toggleSetting('lockOnBlur')\"")
        // Every section of Pengaturan starts closed.
        ->and(substr_count($settingsTab, '<SettingsSection'))->toBe(5);

    preg_match_all('/const is\w+SettingsOpen = ref\((true|false)\)/', $editor, $openStates);
    expect($openStates[1])->not->toBeEmpty()->each->toBe('false');
});
