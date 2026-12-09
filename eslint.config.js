import prettier from 'eslint-config-prettier';
import vue from 'eslint-plugin-vue';

import { defineConfigWithVueTs, vueTsConfigs } from '@vue/eslint-config-typescript';

export default defineConfigWithVueTs(
    vue.configs['flat/essential'],
    vueTsConfigs.recommended,
    {
        // storage: the copy the local CI tests (php artisan ci:run) lives in storage/ci; .claude: other sessions' worktrees.
        ignores: ['vendor', 'node_modules', 'public', 'storage', '.claude', 'bootstrap/ssr', 'tailwind.config.js', 'resources/js/components/ui/*'],
    },
    {
        rules: {
            'vue/multi-word-component-names': 'off',
            '@typescript-eslint/no-explicit-any': 'off',
            // Inertia's Link renders an <a> (the HTML labels of the page links), <component :is> a tag.
            'vue/no-v-text-v-html-on-component': ['error', { allow: ['Link', 'component'] }],
        },
    },
    prettier,
);
