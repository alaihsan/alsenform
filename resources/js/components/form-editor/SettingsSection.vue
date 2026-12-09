<script setup lang="ts">
import { ChevronDown } from 'lucide-vue-next';
import type { Component } from 'vue';

/**
 * One section of the exam's Pengaturan: closed by default, its header saying what is set inside,
 * so the teacher sees everything at a glance and opens only what they want to change.
 */
defineProps<{
    title: string;
    /** What is set inside, in a few words. */
    summary: string;
    icon?: Component;
    /** Something here still needs the teacher (shown in amber). */
    attention?: boolean;
}>();

const open = defineModel<boolean>('open', { default: false });
</script>

<template>
    <section class="border-t border-slate-200 first:border-t-0">
        <button
            type="button"
            class="flex w-full items-center gap-4 px-5 py-4 text-left transition hover:bg-slate-50 sm:px-7 sm:py-5"
            :aria-expanded="open"
            @click="open = !open"
        >
            <span
                v-if="icon"
                :class="[
                    'flex h-10 w-10 shrink-0 items-center justify-center rounded-xl',
                    attention ? 'bg-amber-100 text-amber-700' : 'bg-indigo-50 text-indigo-600',
                ]"
            >
                <component :is="icon" class="h-5 w-5" />
            </span>
            <span class="min-w-0 flex-1">
                <span class="block text-base font-bold text-slate-950 sm:text-lg">{{ title }}</span>
                <span :class="['mt-0.5 line-clamp-2 text-sm', attention ? 'font-bold text-amber-700' : 'text-slate-500']">{{ summary }}</span>
            </span>
            <ChevronDown :class="['h-5 w-5 shrink-0 text-slate-400 transition-transform', open ? 'rotate-180' : '']" />
        </button>
        <div v-if="open" class="space-y-6 px-5 pb-7 pt-1 sm:px-7 sm:pl-[5.25rem]">
            <slot />
        </div>
    </section>
</template>
