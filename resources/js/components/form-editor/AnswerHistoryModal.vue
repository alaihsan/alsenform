<script setup lang="ts">
import RichContent from '@/components/RichContent.vue';
import axios from 'axios';
import { ChevronDown, History, ShieldAlert, ShieldCheck, X } from 'lucide-vue-next';
import { onMounted, ref } from 'vue';

type DescribedAnswer = { number: number; title: string; answer: string };
type AnswerHistory = {
    receipt: string | null;
    receiptIntact: boolean | null;
    submittedAt: string | null;
    submitAttempts: number | null;
    maxSyncDelaySeconds: number | null;
    final: { answered: number; answers: DescribedAnswer[] };
    snapshots: { id: number; time: string | null; answered: number; answers: DescribedAnswer[] }[];
};

/*
 * What the server had of one student's answers during the exam (a copy every few minutes) and what
 * was handed in, with the receipt the student got: to look into "my answers are gone" with facts.
 */
const props = defineProps<{
    url: string;
    name: string;
}>();

const emit = defineEmits<{
    close: [];
}>();

const history = ref<AnswerHistory | null>(null);
const loadError = ref('');
const openedSnapshot = ref<number | 'final' | null>(null);

onMounted(async () => {
    try {
        history.value = (await axios.get(props.url, { timeout: 15000 })).data;
    } catch {
        loadError.value = 'Riwayat jawaban belum dapat dimuat. Coba lagi.';
    }
});

const toggle = (id: number | 'final') => (openedSnapshot.value = openedSnapshot.value === id ? null : id);
const delayLabel = (seconds: number) => (seconds >= 60 ? `${Math.round(seconds / 60)} menit` : `${seconds} detik`);
</script>

<template>
    <div
        class="fixed inset-0 z-50 flex items-end justify-center bg-slate-950/40 p-0 sm:items-center sm:p-4"
        role="dialog"
        aria-modal="true"
        aria-labelledby="answer-history-title"
    >
        <section class="max-h-[90vh] w-full max-w-2xl overflow-y-auto rounded-t-3xl bg-white p-5 shadow-2xl sm:rounded-3xl sm:p-6">
            <div class="flex items-center justify-between gap-3">
                <div class="flex min-w-0 items-center gap-3">
                    <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-indigo-50 text-indigo-600">
                        <History class="h-5 w-5" />
                    </div>
                    <div class="min-w-0">
                        <h2 id="answer-history-title" class="truncate text-base font-bold text-slate-900">{{ name }}</h2>
                        <p class="text-xs text-slate-500">Riwayat jawaban</p>
                    </div>
                </div>
                <button type="button" class="rounded-full p-2 text-slate-400 hover:bg-slate-100" aria-label="Tutup" @click="emit('close')">
                    <X class="h-5 w-5" />
                </button>
            </div>

            <p v-if="loadError" class="mt-4 text-sm font-semibold text-rose-700" role="alert">{{ loadError }}</p>
            <p v-else-if="!history" class="mt-4 text-sm text-slate-500">Memuat riwayat...</p>

            <template v-else>
                <!-- The receipt: one line saying whether the answers kept are still the ones handed in -->
                <p
                    v-if="history.receipt"
                    :class="[
                        'mt-5 flex items-center gap-2 rounded-xl px-3.5 py-2.5 text-sm',
                        history.receiptIntact ? 'bg-emerald-50 text-emerald-900' : 'bg-rose-50 text-rose-900',
                    ]"
                    title="Cocokkan dengan kode yang tampil di layar siswa setelah mengirim."
                >
                    <ShieldCheck v-if="history.receiptIntact" class="h-4 w-4 shrink-0 text-emerald-600" />
                    <ShieldAlert v-else class="h-4 w-4 shrink-0 text-rose-600" />
                    <strong class="select-all font-mono tracking-wider">{{ history.receipt }}</strong>
                    <span>{{ history.receiptIntact ? 'cocok dengan yang dikirim' : 'jawaban diubah setelah dikirim' }}</span>
                </p>

                <div class="mt-3 flex flex-wrap gap-x-4 gap-y-1 text-xs text-slate-500">
                    <span
                        >Dikirim <b class="font-semibold text-slate-700">{{ history.submittedAt }}</b></span
                    >
                    <span v-if="history.submitAttempts && history.submitAttempts > 1"
                        ><b class="font-semibold text-slate-700">{{ history.submitAttempts }}×</b> percobaan kirim</span
                    >
                    <span v-if="history.maxSyncDelaySeconds !== null"
                        >Jeda simpan terlama
                        <b :class="['font-semibold', history.maxSyncDelaySeconds > 30 ? 'text-amber-700' : 'text-slate-700']">{{
                            delayLabel(history.maxSyncDelaySeconds)
                        }}</b></span
                    >
                </div>

                <!-- A timeline: the copies saved while working, then what was handed in -->
                <ol class="relative mt-5 space-y-1 before:absolute before:bottom-4 before:left-[11px] before:top-4 before:w-px before:bg-slate-200">
                    <li v-for="snapshot in history.snapshots" :key="snapshot.id" class="relative">
                        <button
                            type="button"
                            class="flex w-full items-center gap-3 rounded-xl py-2 pl-0 pr-2 text-left text-sm hover:bg-slate-50"
                            :aria-expanded="openedSnapshot === snapshot.id"
                            @click="toggle(snapshot.id)"
                        >
                            <span class="relative z-10 flex h-6 w-6 shrink-0 items-center justify-center">
                                <span class="h-2.5 w-2.5 rounded-full border-2 border-slate-300 bg-white"></span>
                            </span>
                            <span class="font-mono tabular-nums text-slate-700">{{ snapshot.time }}</span>
                            <span class="ml-auto text-xs text-slate-500">{{ snapshot.answered }} terjawab</span>
                            <ChevronDown :class="['h-4 w-4 text-slate-400 transition', openedSnapshot === snapshot.id ? 'rotate-180' : '']" />
                        </button>
                        <ul v-if="openedSnapshot === snapshot.id" class="mb-2 ml-9 space-y-1.5 rounded-xl bg-slate-50 p-3">
                            <li v-for="answer in snapshot.answers" :key="answer.number" class="flex gap-2 text-sm">
                                <span class="w-5 shrink-0 text-right text-xs font-bold leading-5 text-slate-400">{{ answer.number }}</span>
                                <span class="min-w-0">
                                    <RichContent :content="answer.title" as="span" class="line-clamp-1 block text-xs text-slate-500" />
                                    <RichContent :content="answer.answer" as="span" class="block font-medium text-slate-900" />
                                </span>
                            </li>
                        </ul>
                    </li>
                    <li class="relative">
                        <button
                            type="button"
                            class="flex w-full items-center gap-3 rounded-xl py-2 pl-0 pr-2 text-left text-sm hover:bg-indigo-50/60"
                            :aria-expanded="openedSnapshot === 'final'"
                            @click="toggle('final')"
                        >
                            <span class="relative z-10 flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-indigo-600">
                                <span class="h-2 w-2 rounded-full bg-white"></span>
                            </span>
                            <span class="font-bold text-indigo-800">Jawaban yang dikirim</span>
                            <span class="ml-auto text-xs text-indigo-700">{{ history.final.answered }} terjawab</span>
                            <ChevronDown :class="['h-4 w-4 text-indigo-400 transition', openedSnapshot === 'final' ? 'rotate-180' : '']" />
                        </button>
                        <ul v-if="openedSnapshot === 'final'" class="mb-2 ml-9 space-y-1.5 rounded-xl bg-indigo-50/50 p-3">
                            <li v-for="answer in history.final.answers" :key="answer.number" class="flex gap-2 text-sm">
                                <span class="w-5 shrink-0 text-right text-xs font-bold leading-5 text-slate-400">{{ answer.number }}</span>
                                <span class="min-w-0">
                                    <RichContent :content="answer.title" as="span" class="line-clamp-1 block text-xs text-slate-500" />
                                    <RichContent :content="answer.answer" as="span" class="block font-medium text-slate-900" />
                                </span>
                            </li>
                        </ul>
                    </li>
                </ol>
                <p v-if="!history.snapshots.length" class="mt-2 text-xs text-slate-500">Belum ada salinan otomatis selama ujian.</p>
            </template>
        </section>
    </div>
</template>
