<?php

use App\Models\QuizForm;
use App\Models\QuizSession;
use App\Models\UnlockRequest;
use App\Models\User;

/**
 * An exam that opens tomorrow, with a time limit and the lock on.
 *
 * @param  array<string, mixed>  $settings
 */
function protectedExam(array $settings = []): QuizForm
{
    return QuizForm::factory()->create([
        'published_at' => now(),
        'settings' => array_merge(['collectEmail' => false, 'lockOnBlur' => true, 'timeLimit' => 30], $settings),
    ]);
}

test('the lock request never opens an exam that the student has not started', function (string $reason) {
    $student = User::factory()->create(['role' => 'siswa', 'nis' => '70010001']);
    $quizForm = protectedExam(['schedule' => ['opensAt' => now()->addDay()->toIso8601String()]]);

    $this->actingAs($student)
        ->postJson(route('forms.responses.lock', $quizForm->slug), ['reason' => $reason])
        ->assertOk()
        ->assertJsonPath('locked', false);

    expect(QuizSession::query()->count())->toBe(0);

    $this->get(route('forms.public', $quizForm->slug))
        ->assertInertia(fn ($page) => $page->where('accessRestricted', true)->where('quizForm.questions', []));
})->with(['unload', 'blur']);

test('an unlock request is always about the attempt of the one who asks', function () {
    $quizForm = protectedExam();
    $victim = User::factory()->create(['role' => 'siswa', 'nis' => '70010002']);
    $student = User::factory()->create(['role' => 'siswa', 'nis' => '70010003']);

    $this->postJson(route('forms.public.unlock-requests.store', $quizForm->slug), ['respondent_identifier' => 'user_'.$victim->id])
        ->assertForbidden();

    $this->actingAs($student)
        ->postJson(route('forms.public.unlock-requests.store', $quizForm->slug), ['respondent_identifier' => 'user_'.$victim->id])
        ->assertOk();

    expect(UnlockRequest::query()->pluck('respondent_identifier')->all())->toBe(['user_'.$student->id]);
});

test('a student whose login expired still asks to be unlocked with the token of the attempt', function () {
    $quizForm = protectedExam();
    $student = User::factory()->create(['role' => 'siswa', 'nis' => '70010004']);
    $session = startedAttempt($quizForm, $student);

    $this->postJson(route('forms.public.unlock-requests.store', $quizForm->slug), [
        'respondent_identifier' => 'user_'.$student->id,
        'session_token' => $session->session_token,
    ])->assertOk();

    expect(UnlockRequest::query()->value('respondent_identifier'))->toBe($session->respondent_identifier);
});

test('an account that became a student no longer edits or previews the exams it worked on', function () {
    $formerTeacher = User::factory()->create(['role' => 'siswa', 'nis' => '70010005']);
    $ownExam = QuizForm::factory()->create(['user_id' => $formerTeacher->id, 'published_at' => now()]);
    $sharedExam = protectedExam();
    $sharedExam->collaborators()->attach($formerTeacher->id, ['role' => 'editor']);

    expect($ownExam->canBeEditedBy($formerTeacher))->toBeFalse()
        ->and($sharedExam->fresh()->canBeEditedBy($formerTeacher))->toBeFalse()
        ->and($sharedExam->fresh()->isPreviewedBy($formerTeacher))->toBeFalse();
});
