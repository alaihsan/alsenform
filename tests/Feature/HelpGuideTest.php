<?php

use App\Models\User;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * The Panduan is a small blog: articles written in resources/js/constants/help-articles.ts, each with
 * pictures of the real screens in public/images/panduan, a search box over all of them, and one page
 * per article at /help?topic=<id>.
 */

function guideArticlesSource(): string
{
    return File::get(resource_path('js/constants/help-articles.ts'));
}

/** @return list<string> */
function guideArticleIds(): array
{
    preg_match_all("/^        id: '([a-z-]+)',$/m", guideArticlesSource(), $matches);

    return $matches[1];
}

test('every article has its own id and links only to articles and pages that exist', function () {
    $source = guideArticlesSource();
    $ids = guideArticleIds();

    expect($ids)->toHaveCount(28)
        ->and(array_unique($ids))->toHaveCount(count($ids))
        ->and($ids)->toContain('getting-started', 'folders', 'docx-import', 'proctoring-anti-cheat', 'student-locked', 'server-address', 'server-health');

    preg_match_all('/related: \[([^\]]+)\]/', $source, $related);
    $relatedIds = collect($related[1])->flatMap(fn (string $list) => str($list)->matchAll("/'([a-z-]+)'/")->all());
    expect($relatedIds)->not->toBeEmpty();
    $relatedIds->each(fn (string $id) => expect($ids)->toContain($id));

    preg_match_all("/action: \\{ label: '[^']+', route: '([a-z.-]+)' \\}/", $source, $actions);
    expect($actions[1])->not->toBeEmpty();
    collect($actions[1])->each(fn (string $name) => expect(Route::has($name))->toBeTrue("Route {$name} does not exist"));

    // The search also reads the tables of the math and Arabic articles and the score formula.
    expect($source)->toContain("block.widget === 'katex-table'", "block.widget === 'arabic-shortcuts'", "block.widget === 'score-formula'")
        ->and($source)->toContain("name: 'Fathah'", "label: 'Integral'");

    // The Word import button in the editor opens its article.
    expect(File::get(resource_path('js/pages/FormEditor.vue')))->toContain("route('help', { topic: 'docx-import' })");
});

test('every picture an article shows is in public/images/panduan, and every picture there is used', function () {
    preg_match_all("#/images/panduan/([a-z-]+)\\.webp|image\\(\\s*'([a-z-]+)'#", guideArticlesSource(), $matches);
    $used = collect($matches[1])->merge($matches[2])->filter()->unique()->sort()->values();

    $files = collect(File::files(public_path('images/panduan')))
        ->map(fn ($file) => $file->getFilenameWithoutExtension())
        ->sort()
        ->values();

    expect($used)->toHaveCount(20)
        ->and($used->all())->toBe($files->all());

    collect(File::files(public_path('images/panduan')))->each(function ($file) {
        [$width, $height] = getimagesize($file->getPathname());
        expect($file->getExtension())->toBe('webp')
            ->and([$width, $height])->toBe([1280, 800])
            ->and($file->getSize())->toBeLessThan(80 * 1024);
    });
});

test('the guide page has a search box, cards per category and an article page read from ?topic', function () {
    $page = File::get(resource_path('js/pages/Help.vue'));

    expect($page)
        ->toContain('data-testid="guide-search"')
        ->toContain('data-testid="guide-results"')
        ->toContain('data-testid="guide-no-results"')
        ->toContain('data-testid="guide-card"')
        ->toContain('data-testid="guide-article"')
        // ?topic is read from the URL without its #fragment.
        ->toContain("new URL(page.url, 'http://localhost').searchParams.get('topic')")
        ->toContain("route('help', { topic: article.id })")
        ->toContain('Di artikel ini')
        ->toContain('Baca juga')
        ->toContain('<DocxImportGuide :samples="docxImportGuide" />')
        ->toContain('<MediaLightboxModal')
        // Admin-only articles stay hidden from teachers, and students read only their own guides.
        ->toContain('!article.adminOnly || isAdmin.value')
        ->toContain('studentCategories.map')
        // Article text is plain text with **bold**, never HTML.
        ->not->toContain('v-html="');
});

test('teachers and students open the guide and an article of it', function () {
    $teacher = User::factory()->create(['role' => 'guru']);
    $student = User::factory()->create(['role' => 'siswa', 'nis' => '2026123']);

    $this->actingAs($teacher)->get(route('help', ['topic' => 'folders']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('Help')->where('docxImportGuide', fn ($guide) => count($guide) === 15));

    $this->actingAs($student)->get(route('help', ['topic' => 'student-locked']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('Help')->where('docxImportGuide', null));
});
