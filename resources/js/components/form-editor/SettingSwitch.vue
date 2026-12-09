<script setup lang="ts">
/**
 * An on/off setting of the exam: its name, an optional hint, and the switch.
 */
defineProps<{
    label: string;
    hint?: string;
}>();

const checked = defineModel<boolean>({ required: true });
</script>

<template>
    <div class="flex items-center justify-between gap-4 sm:gap-8">
        <span class="min-w-0">
            <span class="block text-base text-slate-950">{{ label }}</span>
            <span v-if="hint" class="mt-0.5 block text-sm text-slate-500">{{ hint }}</span>
        </span>
        <button
            type="button"
            role="switch"
            :aria-checked="checked"
            :aria-label="label"
            :class="['relative h-5 w-11 shrink-0 rounded-full transition', checked ? 'bg-indigo-500' : 'bg-slate-300']"
            @click="checked = !checked"
        >
            <span
                :class="['absolute top-1/2 h-7 w-7 -translate-y-1/2 rounded-full bg-white shadow-md transition', checked ? 'left-5' : '-left-1']"
            ></span>
        </button>
    </div>
</template>
