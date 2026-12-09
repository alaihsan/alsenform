<?php

use App\Models\QuizForm;
use App\Models\User;
use Illuminate\Support\Facades\File;

/*
 * Ganti nama from the ⋮ menu of a card on Beranda: the teacher, a collaborator or an admin changes
 * the title of an exam without opening the editor. The link stays, so links already shared work.
 */

test('the owner renames an exam, and its link stays the same', function () {
    $teacher = User::factory()->create(['role' => 'guru']);
    $form = QuizForm::factory()->for($teacher)->create(['title' => 'Ulangan Harian 1', 'slug' => 'ulangan-harian-1']);

    $this->actingAs($teacher)
        ->from(route('dashboard'))
        ->patch(route('forms.rename', $form), ['title' => '  Ulangan Harian Bab 1  '])
        ->assertRedirect(route('dashboard'))
        ->assertSessionHasNoErrors();

    expect($form->fresh())
        ->title->toBe('Ulangan Harian Bab 1')
        ->slug->toBe('ulangan-harian-1');
});

test('admins and collaborators may rename, other teachers and students may not', function () {
    $owner = User::factory()->create(['role' => 'guru']);
    $form = QuizForm::factory()->for($owner)->create(['title' => 'Kuis Awal']);
    $collaborator = User::factory()->create(['role' => 'guru']);
    $form->collaborators()->attach($collaborator->id, ['role' => 'editor']);
    $admin = User::factory()->create(['role' => 'admin', 'is_admin' => true]);

    $this->actingAs($collaborator)->patch(route('forms.rename', $form), ['title' => 'Kuis Kolaborasi'])->assertRedirect();
    expect($form->fresh()->title)->toBe('Kuis Kolaborasi');

    $this->actingAs($admin)->patch(route('forms.rename', $form), ['title' => 'Kuis Admin'])->assertRedirect();
    expect($form->fresh()->title)->toBe('Kuis Admin');

    $this->actingAs(User::factory()->create(['role' => 'guru']))->patch(route('forms.rename', $form), ['title' => 'Diambil alih'])->assertForbidden();
    $this->actingAs(User::factory()->create(['role' => 'siswa', 'nis' => '2026001']))->patch(route('forms.rename', $form), ['title' => 'Iseng'])->assertForbidden();
    expect($form->fresh()->title)->toBe('Kuis Admin');
});

test('an empty or too long name is refused with a message', function () {
    $teacher = User::factory()->create(['role' => 'guru']);
    $form = QuizForm::factory()->for($teacher)->create(['title' => 'Tetap Sama']);

    $this->actingAs($teacher)->patch(route('forms.rename', $form), ['title' => '   '])
        ->assertSessionHasErrors(['title' => 'Nama ujian tidak boleh kosong.']);
    $this->actingAs($teacher)->patch(route('forms.rename', $form), ['title' => str_repeat('a', 256)])
        ->assertSessionHasErrors(['title' => 'Nama ujian paling panjang 255 karakter.']);

    expect($form->fresh()->title)->toBe('Tetap Sama');
});

test('the cards on Beranda carry the rename link, and its menu has Ganti nama', function () {
    $teacher = User::factory()->create(['role' => 'guru']);
    $form = QuizForm::factory()->for($teacher)->create();

    $response = $this->actingAs($teacher)->get(route('dashboard'));

    expect($response->inertiaProps('recentForms.0.renameUrl'))->toBe(route('forms.rename', $form));

    $dashboard = File::get(resource_path('js/pages/Dashboard.vue'));
    expect($dashboard)->toContain('@select="openRenameFormModal(form)"', 'Ganti nama', 'data-testid="form-rename-input"');
});
