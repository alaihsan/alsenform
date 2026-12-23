<script setup lang="ts">
import InputError from '@/components/InputError.vue';
import { requestOnlineAddressRefresh } from '@/composables/useOnlineAddress';
import { alsenCard, alsenCardDescription, alsenCardTitle, alsenInput, alsenLabel, alsenPrimaryButton } from '@/constants/alsenform-ui';
import SettingsLayout from '@/layouts/settings/Layout.vue';
import { copyText } from '@/lib/clipboard';
import { Head, useForm } from '@inertiajs/vue3';
import axios from 'axios';
import { Check, CheckCircle2, Cloud, Copy, Globe, LoaderCircle, RefreshCw, School, TriangleAlert, Wifi, XCircle } from 'lucide-vue-next';
import type { Component } from 'vue';
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';

type PublicMode = 'off' | 'direct' | 'cloudflare';
type Tone = 'good' | 'warn' | 'bad';
interface AddressCheck {
    key: string;
    label: string;
    value: string;
    tone: Tone;
    hint: string | null;
}

/*
 * Alamat Server: the address on the school network, which is always open, and the domain on the
 * internet, tried out for real after every change.
 */
const props = defineProps<{
    lanUrls: string[];
    lanName: string | null;
    publicUrl: string | null;
    publicMode: PublicMode;
    publicDomain: string | null;
    hasTunnelToken: boolean;
    tunnelService: string;
    directProblem: string | null;
    isPackage: boolean;
}>();

const form = useForm({
    public_mode: props.publicMode,
    public_domain: props.publicDomain ?? '',
    tunnel_token: '',
});

const choices = computed<{ value: PublicMode; title: string; text: string; icon: Component; disabled?: boolean }[]>(() => [
    { value: 'off', title: 'Di sekolah saja', text: 'Tidak bisa dibuka dari internet.', icon: School },
    {
        value: 'cloudflare',
        title: 'Domain lewat Cloudflare Tunnel',
        text: 'Untuk internet sekolah atau rumah. Tanpa IP publik dan tanpa mengatur router.',
        icon: Cloud,
    },
    {
        value: 'direct',
        title: 'Domain langsung ke server ini',
        text: props.directProblem ?? 'Untuk server dengan IP publik. HTTPS dibuat otomatis.',
        icon: Globe,
        disabled: props.directProblem !== null,
    },
]);

/** The token field stays closed while a saved token is in use. */
const isReplacingToken = ref(false);
const showsTokenField = computed(() => !props.hasTunnelToken || isReplacingToken.value);

const checks = ref<AddressCheck[]>([]);
const isChecking = ref(false);
const checkFailed = ref(false);

const TONES: Record<Tone, { icon: Component; color: string }> = {
    good: { icon: CheckCircle2, color: 'text-emerald-600' },
    warn: { icon: TriangleAlert, color: 'text-amber-600' },
    bad: { icon: XCircle, color: 'text-rose-600' },
};

/** A tunnel that is still connecting is looked at again by itself, for about a minute. */
const RECHECK_DELAY = 5_000;
const MAX_RECHECKS = 12;
let rechecks = 0;
let recheckTimer: ReturnType<typeof setTimeout> | null = null;

const runCheck = async () => {
    if (isChecking.value) {
        return;
    }
    if (recheckTimer) {
        clearTimeout(recheckTimer);
        recheckTimer = null;
    }
    isChecking.value = true;
    checkFailed.value = false;
    try {
        const { data } = await axios.post(route('server-address.check'), {}, { timeout: 90_000 });
        checks.value = data.checks;
        if (checks.value.some((check) => check.key === 'tunnel' && check.tone === 'warn') && rechecks < MAX_RECHECKS) {
            rechecks++;
            recheckTimer = setTimeout(() => void runCheck(), RECHECK_DELAY);
        }
    } catch {
        checkFailed.value = true;
    } finally {
        isChecking.value = false;
    }
};

const save = () => {
    form.put(route('server-address.update'), {
        preserveScroll: true,
        onSuccess: () => {
            form.tunnel_token = '';
            form.public_domain = props.publicDomain ?? '';
            isReplacingToken.value = false;
            checks.value = [];
            rechecks = 0;
            requestOnlineAddressRefresh();
            if (props.publicMode !== 'off') {
                void runCheck();
            }
        },
    });
};

onMounted(() => {
    if (props.publicMode !== 'off') {
        void runCheck();
    }
});

const copied = ref<string | null>(null);
let copiedTimer: ReturnType<typeof setTimeout> | null = null;
const copy = async (url: string) => {
    if (!(await copyText(url))) {
        return;
    }
    copied.value = url;
    if (copiedTimer) {
        clearTimeout(copiedTimer);
    }
    copiedTimer = setTimeout(() => (copied.value = null), 2_000);
};
onBeforeUnmount(() => {
    if (recheckTimer) {
        clearTimeout(recheckTimer);
    }
    if (copiedTimer) {
        clearTimeout(copiedTimer);
    }
});

const localUrls = computed(() => [...(props.lanName ? [props.lanName] : []), ...props.lanUrls]);
</script>

<template>
    <Head title="Alamat Server" />

    <SettingsLayout>
        <section :class="alsenCard">
            <div class="flex items-start justify-between gap-3">
                <div>
                    <h2 :class="alsenCardTitle">Di sekolah</h2>
                    <p :class="alsenCardDescription">Untuk perangkat di Wi-Fi atau jaringan sekolah, juga saat internet mati.</p>
                </div>
                <span
                    class="inline-flex shrink-0 items-center gap-1.5 rounded-full bg-emerald-50 px-2.5 py-1 text-xs font-bold text-emerald-700"
                    data-testid="lan-status"
                >
                    <Wifi class="h-3.5 w-3.5" />
                    Selalu terbuka
                </span>
            </div>

            <ul v-if="localUrls.length" class="mt-4 space-y-2">
                <li
                    v-for="url in localUrls"
                    :key="url"
                    class="flex items-center justify-between gap-3 rounded-2xl border border-slate-200 bg-slate-50 py-1.5 pl-4 pr-1.5"
                >
                    <span class="min-w-0 break-all font-mono text-sm font-semibold text-slate-800">{{ url }}</span>
                    <button
                        type="button"
                        class="inline-flex shrink-0 items-center gap-1.5 rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs font-bold text-slate-700 transition hover:bg-slate-50"
                        @click="copy(url)"
                    >
                        <component :is="copied === url ? Check : Copy" class="h-3.5 w-3.5" />
                        {{ copied === url ? 'Disalin' : 'Salin' }}
                    </button>
                </li>
            </ul>
            <p v-else class="mt-4 rounded-2xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm font-medium text-amber-900">
                Komputer server belum tersambung ke jaringan.
            </p>
            <p v-if="lanUrls.length" class="mt-3 text-xs leading-relaxed text-slate-500">
                <template v-if="lanName">Alamat dengan nama berlaku setelah namanya didaftarkan di DNS router. </template>
                Agar IP ini tidak berganti, kunci di router (DHCP Reservation).{{
                    isPackage ? ' Terlanjur berganti? Jalankan lagi ./install.sh.' : ''
                }}
            </p>
        </section>

        <form :class="alsenCard" @submit.prevent="save">
            <h2 id="public-mode" :class="alsenCardTitle">Dari internet</h2>
            <p :class="alsenCardDescription">Perlu bila siswa atau guru membuka dari rumah.</p>

            <div class="mt-4 space-y-2.5" role="radiogroup" aria-labelledby="public-mode">
                <label
                    v-for="choice in choices"
                    :key="choice.value"
                    :class="[
                        'flex items-start gap-3 rounded-2xl border p-4 transition',
                        form.public_mode === choice.value ? 'border-indigo-500 bg-indigo-50/60' : 'border-slate-200 bg-white',
                        choice.disabled ? 'cursor-not-allowed opacity-60' : 'cursor-pointer hover:border-indigo-300',
                    ]"
                >
                    <input
                        v-model="form.public_mode"
                        type="radio"
                        name="public_mode"
                        :value="choice.value"
                        :disabled="choice.disabled"
                        class="mt-1 h-4 w-4 shrink-0 border-slate-300 accent-indigo-600 focus:ring-indigo-500"
                    />
                    <span class="min-w-0 flex-1">
                        <span class="block text-sm font-bold text-slate-900">{{ choice.title }}</span>
                        <span class="mt-0.5 block text-xs leading-relaxed text-slate-500">{{ choice.text }}</span>
                    </span>
                    <component :is="choice.icon" class="h-5 w-5 shrink-0 text-slate-400" />
                </label>
            </div>
            <InputError class="mt-2" :message="form.errors.public_mode" />

            <div v-if="form.public_mode !== 'off'" class="mt-5 space-y-5">
                <div>
                    <label for="public_domain" :class="alsenLabel">Domain</label>
                    <input
                        id="public_domain"
                        v-model="form.public_domain"
                        type="text"
                        :class="[alsenInput, 'mt-1.5']"
                        placeholder="ujian.sekolah.sch.id"
                        autocomplete="off"
                        autocapitalize="none"
                        spellcheck="false"
                    />
                    <InputError class="mt-1.5" :message="form.errors.public_domain" />
                </div>

                <ol
                    v-if="form.public_mode === 'direct'"
                    class="list-decimal space-y-1.5 rounded-2xl bg-slate-50 py-4 pl-9 pr-4 text-sm leading-relaxed text-slate-600"
                >
                    <li>Di pengelola domain, buat catatan DNS jenis <strong>A</strong> yang berisi IP publik server ini.</li>
                    <li>Server di belakang router? Teruskan port <strong>80</strong> dan <strong>443</strong> ke server ini.</li>
                    <li v-if="!isPackage">
                        Pasang situsnya di Caddy: <code class="font-mono text-xs font-semibold text-slate-800">php artisan lan:caddy</code>
                    </li>
                </ol>

                <template v-else>
                    <ol class="list-decimal space-y-1.5 rounded-2xl bg-slate-50 py-4 pl-9 pr-4 text-sm leading-relaxed text-slate-600">
                        <li>
                            Buka
                            <a
                                href="https://one.dash.cloudflare.com"
                                target="_blank"
                                rel="noopener"
                                class="font-semibold text-indigo-600 hover:text-indigo-700"
                                >one.dash.cloudflare.com</a
                            >
                            › Networks › Tunnels, lalu buat tunnel jenis Cloudflared.
                        </li>
                        <li>
                            Di Public Hostname, isi domain di atas dengan Service <strong>HTTP</strong> dan alamat <strong>{{ tunnelService }}</strong
                            >.
                        </li>
                        <li>Salin perintah pemasangan yang ditampilkan, lalu tempel di bawah. Tokennya diambil otomatis.</li>
                        <li v-if="!isPackage">
                            Di komputer server, jalankan
                            <code class="font-mono text-xs font-semibold text-slate-800">php artisan tunnel:run</code> dan biarkan menyala.
                        </li>
                    </ol>

                    <div>
                        <label for="tunnel_token" :class="alsenLabel">Token tunnel</label>
                        <input
                            v-if="showsTokenField"
                            id="tunnel_token"
                            v-model="form.tunnel_token"
                            type="text"
                            :class="[alsenInput, 'mt-1.5 font-mono']"
                            placeholder="cloudflared service install eyJ…"
                            autocomplete="off"
                            spellcheck="false"
                        />
                        <p v-else class="mt-1.5 flex items-center gap-2 text-sm text-slate-600">
                            <CheckCircle2 class="h-4 w-4 text-emerald-600" />
                            Tersimpan.
                            <button type="button" class="font-semibold text-indigo-600 hover:text-indigo-700" @click="isReplacingToken = true">
                                Ganti token
                            </button>
                        </p>
                        <InputError class="mt-1.5" :message="form.errors.tunnel_token" />
                    </div>
                </template>
            </div>

            <div class="mt-6">
                <button type="submit" :class="alsenPrimaryButton" :disabled="form.processing">
                    <LoaderCircle v-if="form.processing" class="h-4 w-4 animate-spin" />
                    Simpan
                </button>
            </div>
        </form>

        <section v-if="publicUrl" :class="alsenCard" data-testid="address-checks">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div class="min-w-0">
                    <h2 :class="alsenCardTitle">Sudah terbuka?</h2>
                    <a
                        :href="publicUrl"
                        target="_blank"
                        rel="noopener"
                        class="break-all font-mono text-sm font-semibold text-indigo-600 hover:underline"
                    >
                        {{ publicUrl }}
                    </a>
                </div>
                <button
                    type="button"
                    class="inline-flex items-center gap-2 rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs font-bold text-slate-700 shadow-sm transition hover:bg-slate-50 disabled:opacity-60"
                    :disabled="isChecking"
                    @click="runCheck"
                >
                    <RefreshCw :class="['h-3.5 w-3.5', isChecking && 'animate-spin']" />
                    {{ isChecking ? 'Memeriksa…' : 'Periksa lagi' }}
                </button>
            </div>

            <div aria-live="polite">
                <p v-if="isChecking && !checks.length" class="mt-4 text-sm text-slate-500">
                    Membuka domain Anda dari server. Domain baru bisa butuh setengah menit.
                </p>
                <p v-else-if="checkFailed" class="mt-4 text-sm font-medium text-rose-600">Pemeriksaan terputus. Coba lagi.</p>

                <ul v-if="checks.length" :class="['mt-4 divide-y divide-slate-100', isChecking && 'opacity-50']">
                    <li v-for="check in checks" :key="check.key" class="flex gap-3 py-3">
                        <component :is="TONES[check.tone].icon" :class="['mt-0.5 h-5 w-5 shrink-0', TONES[check.tone].color]" />
                        <div class="min-w-0">
                            <p class="text-sm text-slate-900">
                                <span class="font-bold">{{ check.label }}:</span> {{ check.value }}
                            </p>
                            <p v-if="check.hint" class="mt-1 break-words text-sm leading-relaxed text-slate-500">{{ check.hint }}</p>
                        </div>
                    </li>
                </ul>
            </div>
        </section>
    </SettingsLayout>
</template>
