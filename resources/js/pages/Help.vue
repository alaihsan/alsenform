<script setup lang="ts">
import DocxImportGuide, { type DocxGuideSample } from '@/components/help/DocxImportGuide.vue';
import MediaLightboxModal from '@/components/MediaLightboxModal.vue';
import RichContent from '@/components/RichContent.vue';
import {
    addonGuide,
    articleText,
    readingMinutes,
    studentArticles,
    studentCategories,
    teacherArticles,
    teacherCategories,
    type GuideArticle,
    type GuideImage,
} from '@/constants/help-articles';
import AlsenformLayout from '@/layouts/AlsenformLayout.vue';
import { Head, Link, usePage } from '@inertiajs/vue3';
import { AlertTriangle, ArrowLeft, ArrowRight, ChevronRight, Clock, Lightbulb, Search, X, ZoomIn } from 'lucide-vue-next';
import { computed, h, onBeforeUnmount, onMounted, ref, type FunctionalComponent } from 'vue';

/** A category with the articles the reader may see. */
interface GuideGroup {
    id: string;
    title: string;
    description: string;
    articles: GuideArticle[];
}

interface SearchHit {
    article: GuideArticle;
    score: number;
    order: number;
    snippet: string;
}

interface TextPiece {
    text: string;
    mark: boolean;
}

const page = usePage<any>();
const user = computed(() => page.props.auth?.user);
const isStudent = computed<boolean>(() => {
    const currentUser = user.value;
    if (!currentUser) {
        return false;
    }
    return currentUser.role === 'siswa' || currentUser.role === 'murid' || (!currentUser.is_admin && currentUser.role !== 'guru' && !!currentUser.nis);
});
const isAdmin = computed<boolean>(() => !!user.value && (user.value.is_admin || user.value.role === 'admin'));
const docxImportGuide = computed<DocxGuideSample[]>(() => page.props.docxImportGuide ?? []);

/** Students read their own guides; teachers read theirs, then the students' so they can answer questions. */
const groups = computed<GuideGroup[]>(() => {
    if (isStudent.value) {
        return studentCategories.map((category) => ({ ...category, articles: studentArticles.filter((article) => article.category === category.id) }));
    }

    const teacherGuides = teacherArticles.filter((article) => !article.adminOnly || isAdmin.value);

    return [
        ...teacherCategories.map((category) => ({ ...category, articles: teacherGuides.filter((article) => article.category === category.id) })),
        {
            id: 'untuk-siswa',
            title: 'Panduan untuk siswa',
            description: 'Yang dilihat siswa saat ujian. Bagikan tautannya bila siswa bertanya.',
            articles: studentArticles,
        },
    ].filter((group) => group.articles.length > 0);
});
const articles = computed<GuideArticle[]>(() => groups.value.flatMap((group) => group.articles));
const groupOf = (article: GuideArticle): GuideGroup | undefined => groups.value.find((group) => group.articles.includes(article));

const toneByGroup: Record<string, { tile: string; text: string }> = {
    mulai: { tile: 'bg-indigo-50 text-indigo-600', text: 'text-indigo-600' },
    soal: { tile: 'bg-sky-50 text-sky-600', text: 'text-sky-600' },
    ujian: { tile: 'bg-rose-50 text-rose-600', text: 'text-rose-600' },
    hasil: { tile: 'bg-emerald-50 text-emerald-600', text: 'text-emerald-600' },
    kelola: { tile: 'bg-amber-50 text-amber-600', text: 'text-amber-600' },
    'siswa-akun': { tile: 'bg-indigo-50 text-indigo-600', text: 'text-indigo-600' },
    'siswa-ujian': { tile: 'bg-emerald-50 text-emerald-600', text: 'text-emerald-600' },
    'untuk-siswa': { tile: 'bg-violet-50 text-violet-600', text: 'text-violet-600' },
};
const toneOf = (article: GuideArticle) => toneByGroup[groupOf(article)?.id ?? 'mulai'] ?? toneByGroup.mulai;

/* ---- The article being read: ?topic=<id> ---- */

const requestedTopic = computed<string | null>(() => new URLSearchParams(page.url.split('?')[1] ?? '').get('topic'));
const activeArticle = computed<GuideArticle | null>(() => articles.value.find((article) => article.id === requestedTopic.value) ?? null);
const activeIndex = computed<number>(() => (activeArticle.value ? articles.value.indexOf(activeArticle.value) : -1));
const previousArticle = computed<GuideArticle | null>(() => (activeIndex.value > 0 ? articles.value[activeIndex.value - 1] : null));
const nextArticle = computed<GuideArticle | null>(() =>
    activeIndex.value >= 0 && activeIndex.value < articles.value.length - 1 ? articles.value[activeIndex.value + 1] : null,
);
const tableOfContents = computed<{ id: string; heading: string }[]>(() =>
    (activeArticle.value?.blocks ?? []).flatMap((block, index) => (block.heading ? [{ id: `bagian-${index}`, heading: block.heading }] : [])),
);
/** The related articles named by the article, then the others of its category. */
const readNext = computed<GuideArticle[]>(() => {
    const article = activeArticle.value;
    if (!article) {
        return [];
    }
    const named = (article.related ?? [])
        .map((id) => articles.value.find((candidate) => candidate.id === id))
        .filter((candidate): candidate is GuideArticle => !!candidate);
    const sameCategory = groupOf(article)?.articles ?? [];

    return [...new Set([...named, ...sameCategory])].filter((candidate) => candidate !== article).slice(0, 3);
});

/** The first article with a picture opens the index as the "start here" story. */
const featuredArticle = computed<GuideArticle | undefined>(() => articles.value.find((article) => article.cover));

/* ---- Search ---- */

const searchQuery = ref('');
const searchField = ref<HTMLInputElement | null>(null);
const popularSearches = computed<string[]>(() =>
    isStudent.value ? ['token', 'terkunci', 'ragu-ragu', 'kirim jawaban', 'koneksi'] : ['folder', 'buka kunci', 'rumus', 'impor word', 'nilai esai', 'bank soal'],
);

/** Lower case with every other character a space, the same length as the text so a match can be marked in place. */
const normalize = (text: string): string => {
    let normalized = '';
    for (let index = 0; index < text.length; index++) {
        const character = text[index].toLowerCase();
        normalized += character.length === 1 && /[a-z0-9]/.test(character) ? character : ' ';
    }
    return normalized;
};
const queryWords = computed<string[]>(() => normalize(searchQuery.value).split(' ').filter(Boolean));
const isSearching = computed<boolean>(() => queryWords.value.length > 0);
/** A word matches the start of a word in the text: "impor" finds "import", "ai" does not find "pakai". */
const hasWord = (normalizedText: string, word: string): boolean => ` ${normalizedText}`.includes(` ${word}`);

const bodyText = (article: GuideArticle): string =>
    article.blocks
        .flatMap((block) => [
            block.heading,
            block.text,
            ...(block.steps ?? []),
            ...(block.bullets ?? []),
            ...(block.items ?? []).map((item) => `${item.title}: ${item.text}`),
            block.tip,
            block.warning,
        ])
        .filter((part): part is string => !!part)
        // A heading or a step without a full stop would run into the next sentence in a snippet.
        .map((part) => part.trim().replace(/([^.!?:…])$/, '$1.'))
        .join(' ')
        .replace(/\*\*|`/g, '');

/** A piece of the article around the first word found, cut at spaces. */
const snippetFor = (article: GuideArticle, words: string[]): string => {
    const body = bodyText(article);
    const normalizedBody = ` ${normalize(body)}`;
    const positions = words.map((word) => normalizedBody.indexOf(` ${word}`)).filter((position) => position >= 0);
    if (positions.length === 0) {
        return article.summary;
    }
    const position = Math.min(...positions);
    let start = Math.max(0, position - 60);
    if (start > 0) {
        const space = body.indexOf(' ', start);
        start = space >= 0 && space < position ? space + 1 : start;
    }
    let end = Math.min(body.length, position + 150);
    if (end < body.length) {
        const space = body.lastIndexOf(' ', end);
        end = space > position ? space : end;
    }

    return `${start > 0 ? '… ' : ''}${body.slice(start, end)}${end < body.length ? ' …' : ''}`;
};

/** Every word must be in the article; a word in the title, keywords or summary ranks it higher. */
const searchHits = computed<SearchHit[]>(() => {
    const words = queryWords.value;
    if (words.length === 0) {
        return [];
    }

    return articles.value
        .map((article, order) => {
            const everything = normalize(articleText(article));
            if (!words.every((word) => hasWord(everything, word))) {
                return null;
            }
            const title = normalize(article.title);
            const keywords = normalize((article.keywords ?? []).join(' '));
            const summary = normalize(article.summary);
            const score = words.reduce(
                (total, word) => total + (hasWord(title, word) ? 6 : 0) + (hasWord(keywords, word) ? 4 : 0) + (hasWord(summary, word) ? 2 : 0),
                0,
            );

            return { article, score, order, snippet: snippetFor(article, words) };
        })
        .filter((hit): hit is SearchHit => hit !== null)
        .sort((first, second) => second.score - first.score || first.order - second.order);
});

/** The text in pieces, the searched words marked. */
const highlight = (text: string): TextPiece[] => {
    const words = [...queryWords.value].sort((first, second) => second.length - first.length);
    const normalized = normalize(text);
    const pieces: TextPiece[] = [];
    let plainStart = 0;
    let index = 0;

    while (index < text.length) {
        const atWordStart = index === 0 || normalized[index - 1] === ' ';
        const word = atWordStart ? words.find((candidate) => normalized.startsWith(candidate, index)) : undefined;
        if (word) {
            if (index > plainStart) {
                pieces.push({ text: text.slice(plainStart, index), mark: false });
            }
            pieces.push({ text: text.slice(index, index + word.length), mark: true });
            index += word.length;
            plainStart = index;
        } else {
            index++;
        }
    }
    if (plainStart < text.length) {
        pieces.push({ text: text.slice(plainStart), mark: false });
    }

    return pieces;
};

const searchFor = (term: string) => {
    searchQuery.value = term;
    searchField.value?.focus();
};

/** "/" puts the cursor in the search box, as on most help sites. */
const focusSearchOnSlash = (event: KeyboardEvent) => {
    const target = event.target as HTMLElement | null;
    const isTyping = !!target && (target.isContentEditable || ['INPUT', 'TEXTAREA', 'SELECT'].includes(target.tagName));
    if (event.key === '/' && !isTyping && !event.ctrlKey && !event.metaKey && !event.altKey) {
        event.preventDefault();
        searchField.value?.focus();
    }
};
onMounted(() => window.addEventListener('keydown', focusSearchOnSlash));
onBeforeUnmount(() => window.removeEventListener('keydown', focusSearchOnSlash));

/* ---- Article text: **bold** and `code`, without v-html ---- */

const GuideText: FunctionalComponent<{ text: string }> = (props) =>
    props.text
        .split(/(\*\*[^*]+\*\*|`[^`]+`)/g)
        .filter(Boolean)
        .map((part) => {
            if (part.length > 4 && part.startsWith('**') && part.endsWith('**')) {
                return h('strong', { class: 'font-semibold text-slate-900' }, part.slice(2, -2));
            }
            if (part.length > 2 && part.startsWith('`') && part.endsWith('`')) {
                return h('code', { class: 'rounded-md bg-slate-100 px-1.5 py-0.5 font-mono text-[0.9em] text-indigo-700' }, part.slice(1, -1));
            }
            return part;
        });
GuideText.props = { text: { type: String, required: true } };

/* ---- Pictures open large ---- */

const zoomedImage = ref<GuideImage | null>(null);
const zoomedMedia = computed(() => (zoomedImage.value ? { url: zoomedImage.value.src, type: 'image' as const, caption: zoomedImage.value.caption } : null));

/* ---- Widgets ---- */

const mathExamples: { label: string; code: string }[] = [
    { label: 'Pecahan', code: '$\\frac{a}{b}$' },
    { label: 'Akar', code: '$\\sqrt{x^2 + y^2}$' },
    { label: 'Pangkat & indeks bawah', code: '$x^2 + y_1$' },
    { label: 'Kali & bagi', code: '$5 \\times 4 \\div 2$' },
    { label: 'Integral', code: '$\\int_{0}^{\\infty} f(x)\\,dx$' },
    { label: 'Reaksi kimia', code: '$\\ce{2H2 + O2 -> 2H2O}$' },
    { label: 'Kesetimbangan & ion', code: '$\\ce{NH3 + H2O <=> NH4+ + OH-}$' },
    { label: 'Besaran dengan satuan', code: '$g = 9{,}8\\ \\mathrm{m/s^{2}}$' },
];

const arabicShortcuts: { name: string; mark: string; keys: string }[] = [
    { name: 'Fathah', mark: 'ـَ', keys: 'Shift + Q' },
    { name: 'Kasrah', mark: 'ـِ', keys: 'Shift + A' },
    { name: 'Dhommah', mark: 'ـُ', keys: 'Shift + E' },
    { name: 'Sukun', mark: 'ـْ', keys: 'Shift + X' },
    { name: 'Tasydid', mark: 'ـّ', keys: 'Shift + ~' },
    { name: 'Fathatain', mark: 'ـً', keys: 'Shift + W' },
    { name: 'Kasratain', mark: 'ـٍ', keys: 'Shift + S' },
    { name: 'Dhommatain', mark: 'ـٌ', keys: 'Shift + R' },
    { name: 'Kurung ayat', mark: '﴿ ﴾', keys: 'Salin dari contoh di atas' },
];
</script>

<template>
    <Head :title="activeArticle && !isSearching ? `${activeArticle.title} · Panduan` : 'Panduan'" />

    <AlsenformLayout>
        <main class="mx-auto max-w-6xl px-4 pb-16 pt-5 sm:px-6 sm:pt-8">
            <!-- Index: a welcome with the search box -->
            <template v-if="!activeArticle">
                <Link
                    :href="route('dashboard')"
                    class="inline-flex items-center gap-1.5 text-sm font-semibold text-slate-500 transition hover:text-indigo-700"
                >
                    <ArrowLeft class="h-4 w-4" />
                    Kembali ke Beranda
                </Link>

                <header class="mt-3 overflow-hidden rounded-3xl bg-gradient-to-br from-indigo-600 to-violet-600 px-5 py-8 text-white sm:px-10 sm:py-12">
                    <p class="text-xs font-bold uppercase tracking-[0.2em] text-indigo-200">Panduan</p>
                    <h1 class="mt-2 text-2xl font-black tracking-tight sm:text-4xl">Ada yang bisa dibantu?</h1>
                    <p class="mt-2 max-w-xl text-sm text-indigo-100 sm:text-base">
                        {{
                            isStudent
                                ? 'Cara masuk, mengerjakan ujian, dan mengirim jawaban, langkah demi langkah dengan gambar.'
                                : 'Cara membuat ujian, menulis soal, mengawasi kelas, sampai membaca nilai, langkah demi langkah dengan gambar layar.'
                        }}
                    </p>

                    <label class="relative mt-6 block max-w-2xl">
                        <span class="sr-only">Cari panduan</span>
                        <Search class="pointer-events-none absolute left-4 top-1/2 h-5 w-5 -translate-y-1/2 text-slate-400" />
                        <input
                            ref="searchField"
                            v-model="searchQuery"
                            type="search"
                            data-testid="guide-search"
                            placeholder="Cari panduan..."
                            class="w-full rounded-2xl border-0 bg-white py-4 pl-12 pr-12 text-base text-slate-900 shadow-lg shadow-indigo-900/20 outline-none [&::-webkit-search-cancel-button]:hidden placeholder:text-slate-400 focus:ring-4 focus:ring-white/40"
                            @keydown.esc="searchQuery = ''"
                        />
                        <button
                            v-if="searchQuery"
                            type="button"
                            class="absolute right-3 top-1/2 flex h-8 w-8 -translate-y-1/2 items-center justify-center rounded-full text-slate-400 hover:bg-slate-100 hover:text-slate-700"
                            aria-label="Hapus pencarian"
                            @click="searchFor('')"
                        >
                            <X class="h-4 w-4" />
                        </button>
                        <kbd
                            v-else
                            class="pointer-events-none absolute right-4 top-1/2 hidden -translate-y-1/2 rounded-md border border-slate-200 px-1.5 text-xs font-semibold text-slate-400 sm:block"
                            >/</kbd
                        >
                    </label>

                    <div class="mt-4 flex flex-wrap items-center gap-2 text-sm">
                        <span class="text-indigo-200">Sering dicari:</span>
                        <button
                            v-for="term in popularSearches"
                            :key="term"
                            type="button"
                            class="rounded-full bg-white/15 px-3 py-1 font-semibold text-white transition hover:bg-white/25"
                            @click="searchFor(term)"
                        >
                            {{ term }}
                        </button>
                    </div>
                </header>
            </template>

            <!-- Article: where you are, and a small search box -->
            <div v-else class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                <nav class="flex min-w-0 items-center gap-1.5 text-sm font-semibold text-slate-500" aria-label="Lokasi" data-testid="guide-breadcrumb">
                    <Link :href="route('help')" class="inline-flex shrink-0 items-center gap-1.5 transition hover:text-indigo-700">
                        <ArrowLeft class="h-4 w-4" />
                        Panduan
                    </Link>
                    <ChevronRight class="h-4 w-4 shrink-0 text-slate-300" />
                    <Link :href="`${route('help')}#kategori-${groupOf(activeArticle)?.id}`" class="truncate transition hover:text-indigo-700">{{
                        groupOf(activeArticle)?.title
                    }}</Link>
                </nav>
                <label class="relative block w-full sm:w-72">
                    <span class="sr-only">Cari panduan</span>
                    <Search class="pointer-events-none absolute left-3.5 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" />
                    <input
                        ref="searchField"
                        v-model="searchQuery"
                        type="search"
                        data-testid="guide-search"
                        placeholder="Cari panduan lain..."
                        class="w-full rounded-xl border border-slate-200 bg-white py-2.5 pl-10 pr-9 text-sm text-slate-800 outline-none transition placeholder:text-slate-400 focus:border-indigo-400 [&::-webkit-search-cancel-button]:hidden focus:ring-4 focus:ring-indigo-100"
                        @keydown.esc="searchQuery = ''"
                    />
                    <button
                        v-if="searchQuery"
                        type="button"
                        class="absolute right-2 top-1/2 flex h-7 w-7 -translate-y-1/2 items-center justify-center rounded-full text-slate-400 hover:bg-slate-100 hover:text-slate-700"
                        aria-label="Hapus pencarian"
                        @click="searchFor('')"
                    >
                        <X class="h-4 w-4" />
                    </button>
                </label>
            </div>

            <!-- Search results -->
            <section v-if="isSearching" class="mt-6" aria-live="polite" data-testid="guide-results">
                <p class="text-sm text-slate-500">
                    <template v-if="searchHits.length">
                        <strong class="text-slate-900">{{ searchHits.length }} panduan</strong> cocok dengan "{{ searchQuery.trim() }}"
                    </template>
                    <template v-else>Belum ada panduan yang cocok dengan "{{ searchQuery.trim() }}".</template>
                </p>

                <ul v-if="searchHits.length" class="mt-3 space-y-3">
                    <li v-for="hit in searchHits" :key="hit.article.id">
                        <Link
                            :href="route('help', { topic: hit.article.id })"
                            class="group flex gap-4 rounded-2xl border border-slate-200 bg-white p-4 transition hover:border-indigo-200 hover:shadow-md"
                            data-testid="guide-result"
                        >
                            <span :class="['flex h-11 w-11 shrink-0 items-center justify-center rounded-xl', toneOf(hit.article).tile]">
                                <component :is="hit.article.icon" class="h-5 w-5" />
                            </span>
                            <span class="min-w-0 flex-1">
                                <span :class="['block text-[11px] font-bold uppercase tracking-wider', toneOf(hit.article).text]">
                                    {{ groupOf(hit.article)?.title }}
                                </span>
                                <span class="mt-0.5 block font-bold text-slate-900 group-hover:text-indigo-700">
                                    <template v-for="(piece, index) in highlight(hit.article.title)" :key="index">
                                        <mark v-if="piece.mark" class="rounded bg-amber-100 px-0.5 text-inherit">{{ piece.text }}</mark>
                                        <template v-else>{{ piece.text }}</template>
                                    </template>
                                </span>
                                <span class="mt-1 block text-sm leading-6 text-slate-600">
                                    <template v-for="(piece, index) in highlight(hit.snippet)" :key="index">
                                        <mark v-if="piece.mark" class="rounded bg-amber-100 px-0.5 text-slate-900">{{ piece.text }}</mark>
                                        <template v-else>{{ piece.text }}</template>
                                    </template>
                                </span>
                            </span>
                            <ArrowRight
                                class="mt-3 hidden h-4 w-4 shrink-0 text-slate-300 transition group-hover:translate-x-0.5 group-hover:text-indigo-500 sm:block"
                            />
                        </Link>
                    </li>
                </ul>

                <div v-else class="mt-4 rounded-2xl border border-dashed border-slate-300 bg-white p-6 text-center" data-testid="guide-no-results">
                    <p class="font-bold text-slate-800">Coba kata lain yang lebih umum.</p>
                    <p class="mt-1 text-sm text-slate-500">Misalnya:</p>
                    <div class="mt-3 flex flex-wrap justify-center gap-2">
                        <button
                            v-for="term in popularSearches"
                            :key="term"
                            type="button"
                            class="rounded-full border border-slate-200 px-3 py-1 text-sm font-semibold text-slate-600 transition hover:border-indigo-300 hover:text-indigo-700"
                            @click="searchFor(term)"
                        >
                            {{ term }}
                        </button>
                    </div>
                </div>
            </section>

            <!-- Index: every guide by category -->
            <template v-else-if="!activeArticle">
                <nav class="-mx-4 mt-6 flex gap-2 overflow-x-auto px-4 pb-1 sm:mx-0 sm:flex-wrap sm:px-0" aria-label="Kategori panduan">
                    <a
                        v-for="group in groups"
                        :key="group.id"
                        :href="`#kategori-${group.id}`"
                        class="shrink-0 rounded-full border border-slate-200 bg-white px-3.5 py-1.5 text-sm font-semibold text-slate-600 transition hover:border-indigo-300 hover:text-indigo-700"
                    >
                        {{ group.title }} <span class="text-slate-400">{{ group.articles.length }}</span>
                    </a>
                </nav>

                <Link
                    v-if="featuredArticle"
                    :href="route('help', { topic: featuredArticle.id })"
                    class="group mt-6 grid overflow-hidden rounded-3xl border border-slate-200 bg-white transition hover:border-indigo-200 hover:shadow-lg md:grid-cols-2"
                    data-testid="guide-featured"
                >
                    <span class="block aspect-[16/10] overflow-hidden bg-slate-100">
                        <img
                            :src="featuredArticle.cover"
                            alt=""
                            width="1280"
                            height="800"
                            class="h-full w-full object-cover object-top transition duration-300 group-hover:scale-[1.02]"
                        />
                    </span>
                    <span class="flex flex-col justify-center p-5 sm:p-8">
                        <span class="text-xs font-bold uppercase tracking-wider text-indigo-600">Mulai dari sini</span>
                        <span class="mt-2 text-xl font-black leading-tight text-slate-900 group-hover:text-indigo-700 sm:text-2xl">
                            {{ featuredArticle.title }}
                        </span>
                        <span class="mt-2 text-sm leading-6 text-slate-600 sm:text-base">{{ featuredArticle.summary }}</span>
                        <span class="mt-4 inline-flex items-center gap-1.5 text-sm font-bold text-indigo-600">
                            Baca panduan
                            <ArrowRight class="h-4 w-4 transition group-hover:translate-x-0.5" />
                        </span>
                    </span>
                </Link>

                <section v-for="group in groups" :id="`kategori-${group.id}`" :key="group.id" class="mt-10 scroll-mt-20" data-testid="guide-category">
                    <h2 class="text-lg font-black text-slate-900 sm:text-xl">{{ group.title }}</h2>
                    <p class="mt-0.5 text-sm text-slate-500">{{ group.description }}</p>

                    <div class="mt-4 grid gap-3 sm:grid-cols-2 sm:gap-4 lg:grid-cols-3">
                        <Link
                            v-for="article in group.articles.filter((candidate) => candidate !== featuredArticle)"
                            :key="article.id"
                            :href="route('help', { topic: article.id })"
                            class="group flex gap-3 overflow-hidden rounded-2xl border border-slate-200 bg-white p-3 transition hover:-translate-y-0.5 hover:border-indigo-200 hover:shadow-lg sm:flex-col sm:gap-0 sm:p-0"
                            data-testid="guide-card"
                        >
                            <span class="block aspect-[4/3] w-24 shrink-0 overflow-hidden rounded-xl bg-slate-100 sm:aspect-[16/9] sm:w-full sm:rounded-none">
                                <img
                                    v-if="article.cover"
                                    :src="article.cover"
                                    alt=""
                                    width="1280"
                                    height="800"
                                    loading="lazy"
                                    class="h-full w-full object-cover object-top transition duration-300 group-hover:scale-[1.03]"
                                />
                                <span v-else :class="['flex h-full w-full items-center justify-center', toneOf(article).tile]">
                                    <component :is="article.icon" class="h-8 w-8 sm:h-10 sm:w-10" />
                                </span>
                            </span>
                            <span class="flex min-w-0 flex-1 flex-col sm:p-4">
                                <span class="font-bold leading-snug text-slate-900 group-hover:text-indigo-700">{{ article.title }}</span>
                                <span class="mt-1 line-clamp-2 text-sm leading-5 text-slate-500">{{ article.summary }}</span>
                                <span class="mt-auto inline-flex items-center gap-1 pt-2 text-xs text-slate-400">
                                    <Clock class="h-3.5 w-3.5" />
                                    {{ readingMinutes(article) }} menit baca
                                </span>
                            </span>
                        </Link>
                    </div>
                </section>
            </template>

            <!-- One article -->
            <div v-else class="mt-6 grid gap-10 lg:grid-cols-[minmax(0,1fr)_14rem]">
                <article class="min-w-0 max-w-3xl" data-testid="guide-article">
                    <span :class="['inline-flex h-11 w-11 items-center justify-center rounded-2xl', toneOf(activeArticle).tile]">
                        <component :is="activeArticle.icon" class="h-5 w-5" />
                    </span>
                    <h1 class="mt-4 text-2xl font-black leading-tight tracking-tight text-slate-900 sm:text-4xl">{{ activeArticle.title }}</h1>
                    <p class="mt-3 text-base leading-7 text-slate-600 sm:text-lg">{{ activeArticle.summary }}</p>
                    <p class="mt-3 inline-flex items-center gap-1.5 text-sm text-slate-400">
                        <Clock class="h-4 w-4" />
                        {{ readingMinutes(activeArticle) }} menit baca
                    </p>

                    <div class="mt-8 space-y-10 border-t border-slate-100 pt-8">
                        <section
                            v-for="(block, index) in activeArticle.blocks"
                            :id="block.heading ? `bagian-${index}` : undefined"
                            :key="index"
                            class="scroll-mt-20"
                        >
                            <h2 v-if="block.heading" class="text-lg font-bold text-slate-900 sm:text-xl">{{ block.heading }}</h2>
                            <p v-if="block.text" :class="['text-[15px] leading-7 text-slate-700', block.heading ? 'mt-3' : '']">
                                <GuideText :text="block.text" />
                            </p>

                            <ol v-if="block.steps" class="mt-4 space-y-3">
                                <li v-for="(step, stepIndex) in block.steps" :key="stepIndex" class="flex gap-3">
                                    <span
                                        class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-indigo-600 text-xs font-bold text-white"
                                        aria-hidden="true"
                                        >{{ stepIndex + 1 }}</span
                                    >
                                    <span class="pt-0.5 text-[15px] leading-7 text-slate-700"><GuideText :text="step" /></span>
                                </li>
                            </ol>

                            <ul v-if="block.bullets" class="mt-4 space-y-2.5">
                                <li v-for="(bullet, bulletIndex) in block.bullets" :key="bulletIndex" class="flex gap-3">
                                    <span class="mt-[11px] h-1.5 w-1.5 shrink-0 rounded-full bg-indigo-400" aria-hidden="true" />
                                    <span class="text-[15px] leading-7 text-slate-700"><GuideText :text="bullet" /></span>
                                </li>
                            </ul>

                            <dl v-if="block.items" class="mt-4 grid gap-3 sm:grid-cols-2">
                                <div v-for="item in block.items" :key="item.title" class="rounded-2xl border border-slate-200 bg-white p-4">
                                    <dt class="font-bold text-slate-900">{{ item.title }}</dt>
                                    <dd class="mt-1 text-sm leading-6 text-slate-600"><GuideText :text="item.text" /></dd>
                                </div>
                            </dl>

                            <figure v-if="block.image" class="mt-5">
                                <button
                                    type="button"
                                    class="group relative block w-full overflow-hidden rounded-2xl border border-slate-200 bg-slate-50 shadow-sm"
                                    :aria-label="`Perbesar gambar: ${block.image.alt}`"
                                    data-testid="guide-image"
                                    @click="zoomedImage = block.image"
                                >
                                    <img :src="block.image.src" :alt="block.image.alt" width="1280" height="800" loading="lazy" class="h-auto w-full" />
                                    <span
                                        class="absolute right-3 top-3 flex h-9 w-9 items-center justify-center rounded-full bg-slate-900/60 text-white opacity-0 transition group-hover:opacity-100 group-focus-visible:opacity-100"
                                    >
                                        <ZoomIn class="h-4 w-4" />
                                    </span>
                                </button>
                                <figcaption class="mt-2 text-center text-sm text-slate-500">{{ block.image.caption }}</figcaption>
                            </figure>

                            <!-- Widgets -->
                            <div v-if="block.widget === 'score-formula'" class="mt-4 rounded-2xl border border-indigo-100 bg-indigo-50/60 p-4 sm:p-5">
                                <p class="rounded-xl bg-white px-4 py-3 text-center font-mono text-sm font-bold text-indigo-700 shadow-sm">
                                    Nilai = poin diperoleh ÷ total poin soal yang dinilai × 100
                                </p>
                                <ul class="mt-4 space-y-2 text-sm leading-6 text-slate-700">
                                    <li>Contoh: 20 soal masing-masing 1 poin, 15 benar → nilai <strong>75</strong>.</li>
                                    <li>Poin tiap soal bisa diganti. Poin bawaan untuk soal baru diatur di Pengaturan › Lanjutan.</li>
                                    <li>Uraian, unggah berkas dan jawaban suara dinilai guru. Sebelum dinilai, nilai siswa ditandai "sementara".</li>
                                    <li>Soal tanpa kunci (misalnya survei) tidak ikut dihitung.</li>
                                    <li>Kunci yang diperbaiki langsung memperbarui nilai semua siswa.</li>
                                </ul>
                            </div>

                            <div v-else-if="block.widget === 'katex-table'" class="mt-4 overflow-x-auto rounded-2xl border border-slate-200 bg-white">
                                <table class="w-full min-w-[32rem] text-left text-sm">
                                    <thead class="border-b border-slate-200 bg-slate-50 text-xs font-bold uppercase tracking-wider text-slate-500">
                                        <tr>
                                            <th class="px-4 py-3">Untuk</th>
                                            <th class="px-4 py-3">Ketik</th>
                                            <th class="px-4 py-3">Tampil</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-slate-100">
                                        <tr v-for="example in mathExamples" :key="example.label">
                                            <td class="px-4 py-3 font-semibold text-slate-800">{{ example.label }}</td>
                                            <td class="px-4 py-3 font-mono text-xs text-indigo-700">{{ example.code }}</td>
                                            <td class="px-4 py-3 text-slate-900"><RichContent :content="example.code" /></td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>

                            <div v-else-if="block.widget === 'arabic-shortcuts'" class="mt-4 space-y-4">
                                <div class="rounded-2xl border border-emerald-100 bg-emerald-50/60 p-4">
                                    <p class="text-xs font-bold uppercase tracking-wider text-emerald-700">Contoh tampilan</p>
                                    <p class="mt-2 text-right font-arabic text-2xl leading-loose text-emerald-950" dir="rtl" lang="ar">
                                        بِسْمِ ٱللَّهِ ٱلرَّحْمَـٰنِ ٱلرَّحِيمِ ﴿١﴾ ٱلْحَمْدُ لِلَّهِ رَبِّ ٱلْعَـٰلَمِينَ ﴿٢﴾
                                    </p>
                                </div>
                                <div class="overflow-x-auto rounded-2xl border border-slate-200 bg-white">
                                    <table class="w-full text-left text-sm">
                                        <thead class="border-b border-slate-200 bg-slate-50 text-xs font-bold uppercase tracking-wider text-slate-500">
                                            <tr>
                                                <th class="px-4 py-3">Tanda</th>
                                                <th class="px-4 py-3 text-center">Bentuk</th>
                                                <th class="px-4 py-3">Tombol</th>
                                            </tr>
                                        </thead>
                                        <tbody class="divide-y divide-slate-100">
                                            <tr v-for="shortcut in arabicShortcuts" :key="shortcut.name">
                                                <td class="px-4 py-2.5 font-semibold text-slate-800">{{ shortcut.name }}</td>
                                                <td class="px-4 py-2.5 text-center font-arabic text-xl" lang="ar">{{ shortcut.mark }}</td>
                                                <td class="px-4 py-2.5">
                                                    <kbd
                                                        v-if="shortcut.keys.startsWith('Shift')"
                                                        class="rounded-md border border-slate-200 bg-slate-50 px-2 py-0.5 font-mono text-xs font-bold text-slate-700"
                                                        >{{ shortcut.keys }}</kbd
                                                    >
                                                    <span v-else class="text-xs text-slate-500">{{ shortcut.keys }}</span>
                                                </td>
                                            </tr>
                                        </tbody>
                                    </table>
                                </div>
                            </div>

                            <div v-else-if="block.widget === 'docx-guide'" class="mt-4">
                                <DocxImportGuide :samples="docxImportGuide" />
                            </div>

                            <div v-else-if="block.widget === 'addon-list'" class="mt-4 grid gap-3 sm:grid-cols-2">
                                <div v-for="addon in addonGuide" :key="addon.name" class="rounded-2xl border border-slate-200 bg-white p-4">
                                    <p class="font-bold text-slate-900">{{ addon.name }}</p>
                                    <p class="mt-1 text-sm leading-6 text-slate-600">{{ addon.text }}</p>
                                </div>
                            </div>

                            <aside v-if="block.tip" class="mt-5 flex gap-3 rounded-2xl border border-amber-200 bg-amber-50 p-4">
                                <Lightbulb class="mt-0.5 h-5 w-5 shrink-0 text-amber-500" />
                                <div>
                                    <p class="text-xs font-bold uppercase tracking-wider text-amber-700">Tips</p>
                                    <p class="mt-1 text-sm leading-6 text-amber-950"><GuideText :text="block.tip" /></p>
                                </div>
                            </aside>
                            <aside v-if="block.warning" class="mt-5 flex gap-3 rounded-2xl border border-rose-200 bg-rose-50 p-4">
                                <AlertTriangle class="mt-0.5 h-5 w-5 shrink-0 text-rose-500" />
                                <div>
                                    <p class="text-xs font-bold uppercase tracking-wider text-rose-700">Perhatian</p>
                                    <p class="mt-1 text-sm leading-6 text-rose-950"><GuideText :text="block.warning" /></p>
                                </div>
                            </aside>
                        </section>
                    </div>

                    <Link
                        v-if="activeArticle.action"
                        :href="route(activeArticle.action.route)"
                        class="mt-10 inline-flex items-center gap-2 rounded-xl bg-indigo-600 px-5 py-3 text-sm font-bold text-white shadow-sm transition hover:bg-indigo-700"
                        data-testid="guide-action"
                    >
                        {{ activeArticle.action.label }}
                        <ArrowRight class="h-4 w-4" />
                    </Link>

                    <section v-if="readNext.length" class="mt-12 border-t border-slate-100 pt-8">
                        <h2 class="text-sm font-bold uppercase tracking-wider text-slate-400">Baca juga</h2>
                        <div class="mt-4 grid gap-3 sm:grid-cols-3">
                            <Link
                                v-for="article in readNext"
                                :key="article.id"
                                :href="route('help', { topic: article.id })"
                                class="group rounded-2xl border border-slate-200 bg-white p-4 transition hover:border-indigo-200 hover:shadow-md"
                                data-testid="guide-read-next"
                            >
                                <span :class="['flex h-9 w-9 items-center justify-center rounded-xl', toneOf(article).tile]">
                                    <component :is="article.icon" class="h-4 w-4" />
                                </span>
                                <span class="mt-3 block text-sm font-bold leading-snug text-slate-900 group-hover:text-indigo-700">{{ article.title }}</span>
                            </Link>
                        </div>
                    </section>

                    <nav class="mt-8 grid gap-3 sm:grid-cols-2" aria-label="Panduan sebelum dan sesudahnya">
                        <Link
                            v-if="previousArticle"
                            :href="route('help', { topic: previousArticle.id })"
                            class="group rounded-2xl border border-slate-200 p-4 transition hover:border-indigo-200"
                        >
                            <span class="inline-flex items-center gap-1 text-xs font-semibold text-slate-400"><ArrowLeft class="h-3.5 w-3.5" /> Sebelumnya</span>
                            <span class="mt-1 block text-sm font-bold text-slate-800 group-hover:text-indigo-700">{{ previousArticle.title }}</span>
                        </Link>
                        <span v-else class="hidden sm:block" />
                        <Link
                            v-if="nextArticle"
                            :href="route('help', { topic: nextArticle.id })"
                            class="group rounded-2xl border border-slate-200 p-4 text-right transition hover:border-indigo-200"
                        >
                            <span class="inline-flex items-center gap-1 text-xs font-semibold text-slate-400">Berikutnya <ArrowRight class="h-3.5 w-3.5" /></span>
                            <span class="mt-1 block text-sm font-bold text-slate-800 group-hover:text-indigo-700">{{ nextArticle.title }}</span>
                        </Link>
                    </nav>
                </article>

                <aside class="hidden lg:block">
                    <div class="sticky top-20">
                        <template v-if="tableOfContents.length">
                            <p class="text-xs font-bold uppercase tracking-wider text-slate-400">Di artikel ini</p>
                            <ul class="mt-3 space-y-0.5 border-l border-slate-200" data-testid="guide-contents">
                                <li v-for="entry in tableOfContents" :key="entry.id">
                                    <a
                                        :href="`#${entry.id}`"
                                        class="-ml-px block border-l-2 border-transparent py-1.5 pl-3 text-sm leading-snug text-slate-600 transition hover:border-indigo-400 hover:text-indigo-700"
                                        >{{ entry.heading }}</a
                                    >
                                </li>
                            </ul>
                        </template>
                        <Link :href="route('help')" class="mt-6 inline-flex items-center gap-1.5 text-sm font-semibold text-indigo-600 hover:text-indigo-800">
                            <ArrowLeft class="h-4 w-4" />
                            Semua panduan
                        </Link>
                    </div>
                </aside>
            </div>
        </main>

        <MediaLightboxModal :show="!!zoomedImage" :media="zoomedMedia" @close="zoomedImage = null" />
    </AlsenformLayout>
</template>
