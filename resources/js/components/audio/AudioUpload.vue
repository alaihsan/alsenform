<script setup lang="ts">
import { AUDIO_ACCEPT, durationLabel } from '@/lib/audio';
import { LoaderCircle, Upload } from 'lucide-vue-next';

/*
 * Sending a sound: one "Upload suara" button that opens the file picker. The file goes to the
 * server, which compresses it. A recording is made before, with the voice recorder of the phone
 * or laptop: recording in the page needs https, which the school's address does not have.
 */
const props = withDefaults(
    defineProps<{
        /** The longest sound in seconds, told beside the button (the server refuses a longer one). */
        maxSeconds?: number | null;
        /** The page is sending the last sound. */
        busy?: boolean;
        /** Percent sent, while busy. */
        progress?: number | null;
        error?: string;
        disabled?: boolean;
        /** A small button: for a choice. */
        compact?: boolean;
        /** Words on the button. */
        label?: string;
    }>(),
    { maxSeconds: null, busy: false, progress: null, error: '', disabled: false, compact: false, label: 'Upload suara' },
);

const emit = defineEmits<{
    picked: [file: File];
}>();

const pickFile = (event: Event) => {
    const input = event.target as HTMLInputElement;
    const file = input.files?.[0];
    input.value = '';
    if (!file || props.disabled || props.busy) {
        return;
    }
    emit('picked', file);
};
</script>

<template>
    <div class="af-audio-upload space-y-2" data-testid="audio-upload">
        <!-- Sending: the server compresses the sound -->
        <div
            v-if="busy"
            :class="[
                'flex items-center gap-2 rounded-xl border border-indigo-200 bg-indigo-50/70 font-bold text-indigo-700',
                compact ? 'px-2.5 py-1.5 text-xs' : 'px-3.5 py-3 text-sm',
            ]"
            role="status"
        >
            <LoaderCircle class="h-4 w-4 shrink-0 animate-spin" />
            <span>{{ progress !== null && progress < 100 ? `Mengirim suara... ${progress}%` : 'Mengompres suara...' }}</span>
        </div>

        <div v-else :class="['flex flex-wrap items-center', compact ? 'gap-1.5' : 'gap-2']">
            <label
                :class="[
                    'inline-flex cursor-pointer items-center gap-1.5 rounded-full font-bold transition focus-within:ring-2 focus-within:ring-indigo-300 active:scale-95',
                    compact
                        ? 'bg-indigo-50 px-2.5 py-1.5 text-xs text-indigo-700 hover:bg-indigo-100'
                        : 'bg-indigo-600 px-4 py-2.5 text-sm text-white shadow-sm hover:bg-indigo-700',
                    disabled ? 'pointer-events-none opacity-50' : '',
                ]"
                @click.stop
            >
                <Upload class="h-4 w-4" />
                {{ compact ? 'Upload' : label }}
                <input type="file" class="sr-only" :accept="AUDIO_ACCEPT" :disabled="disabled" data-testid="audio-upload-file" @change="pickFile" />
            </label>
            <span v-if="!compact && maxSeconds" class="text-xs font-semibold text-slate-500">Paling lama {{ durationLabel(maxSeconds) }}</span>
        </div>

        <p v-if="error" :class="['font-semibold text-rose-700', compact ? 'text-xs' : 'text-sm']" role="alert">{{ error }}</p>
    </div>
</template>
