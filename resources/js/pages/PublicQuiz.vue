<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import {
    Check,
    Star,
    Lock,
    Clock,
    Eye,
    LoaderCircle,
    RefreshCw,
    ShieldAlert,
    ArrowLeft,
    Users,
    CheckCircle2,
    ChevronLeft,
    ChevronRight,
    FileText,
    Flag,
    KeyRound,
    Mic,
    Send,
    LayoutGrid,
    AlertCircle,
    Maximize2,
    ZoomIn,
    ArrowLeftRight,
    PanelLeftClose,
    PanelRightClose,
    ListChecks,
    Play,
    ScrollText,
    Upload,
    UserRound,
    Wifi,
    WifiOff,
    X,
} from 'lucide-vue-next';
import { computed, nextTick, onMounted, onUnmounted, reactive, ref, watch } from 'vue';
import axios from 'axios';
import CollapsibleContent from '@/components/CollapsibleContent.vue';
import RichContent from '@/components/RichContent.vue';
import { useLightOnlyPage } from '@/composables/useAppearance';
import { BRAND_ICON, BRAND_NAME } from '@/lib/brand';
import { deviceHintsHeader } from '@/lib/deviceHints';
import { CONTENT_ITEM_TYPES, type SectionTarget } from '@/types/quiz';
import { flowSections, sectionPath } from '@/utils/section-flow';
import { stripRichFormatting } from '@/utils/rich-content';
import { designVariables, logoJustify, pageBackgroundStyle, useDesignCss, withDesignDefaults, type FormDesign } from '@/lib/formDesign';
import MediaLightboxModal from '@/components/MediaLightboxModal.vue';
import RespondentIdentityFields from '@/components/RespondentIdentityFields.vue';
import InterviewScoreInput from '@/components/InterviewScoreInput.vue';
import AudioPlayer from '@/components/audio/AudioPlayer.vue';
import AudioUpload from '@/components/audio/AudioUpload.vue';
import { durationLabel, formatAudioTime, type AudioClip } from '@/lib/audio';
import { formatCountdown } from '@/lib/countdown';

type Question = {
    id: number;
    title: string;
    description: string;
    type: string;
    options: string[];
    rows?: string[];
    columns?: string[];
    answer?: any;
    required: boolean;
    media?: {
        type: 'image' | 'video' | 'audio';
        url: string;
        width?: string;
        align?: 'left' | 'center' | 'right';
        caption?: string;
        /** Audio: seconds, and how many times it may be played (0 or absent: no limit). */
        duration?: number | null;
        maxPlays?: number;
    }[];
    /** The sound of each choice, in the order the student sees the choices. */
    optionAudio?: (AudioClip | null)[];
    /** Jawaban Suara: the longest recording, in seconds. */
    maxDuration?: number;
    points?: number;
    /** Going to another section, like in Google Forms (see utils/section-flow). */
    goTo?: SectionTarget;
    branching?: boolean;
    optionGoTo?: SectionTarget[];
    /** Mode pewawancara, "Skor diisi pewawancara": the maximum of each option, whose score the interviewer types. */
    scoreMaxima?: number[];
};

const props = defineProps<{
    quizForm: {
        id: number;
        slug: string;
        title: string;
        description: string;
        questions: Question[];
        settings: {
            isQuiz?: boolean;
            /** Angket berskor: no points shown per question (the scores stay on the server). */
            optionScoring?: boolean;
            collectEmail: boolean;
            showProgress: boolean;
            shuffleQuestions: boolean;
            confirmationMessage?: string;
            showSubmitAnotherResponse?: boolean;
            showResultsSummary?: boolean;
            showMadeWith?: boolean;
            questionFont?: string;
            answerFont?: string;
            themeColorClass?: string;
            backgroundColorClass?: string;
            backgroundPatternClass?: string;
            lockOnBlur?: boolean;
            timeLimit?: number;
            questionsPerPage?: string | number;
            /** Where the first section leads when the form does not start with a section item. */
            firstSectionGoTo?: SectionTarget;
            disableRespondentAutosave?: boolean;
            limitOneResponse?: boolean;
            /** Megabytes per file a student may hand in for a "File upload" question. */
            maxUploadSize?: number;
        };
        submitUrl: string;
        startUrl?: string;
        /** What a guest fills in before starting (name, class, email); empty for accounts. */
        identityFields?: string[];
        respondentClasses?: string[];
        /** Mode pewawancara: the interviewer names the candidate (name, registration number, school). */
        isInterview?: boolean;
        /** Token Ujian add-on: the token shown by the proctor is needed to start. */
        requiresExamToken?: boolean;
        /** The student's results, once the teacher shows them. */
        resultsUrl?: string;
        /** Desainer Form add-on: the exam's look (null while the add-on is off). */
        design?: Partial<FormDesign> | null;
    };
    examSummary?: {
        questionCount: number;
        requiredCount: number;
        totalPoints: number;
        timeLimitMinutes: number | null;
        /** Sections of the exam (pages, like in Google Forms); 0 without sections. */
        sectionCount?: number;
        /** Whether a section leads elsewhere than the next, by setting or by answer. */
        branches?: boolean;
    };
    session?: {
        token?: string;
        respondent_identifier?: string;
        respondent_name?: string | null;
        respondent_class?: string | null;
        respondent_number?: string | null;
        respondent_school?: string | null;
        respondent_email?: string | null;
        started_at?: string | null;
        expires_at?: string | null;
        server_time?: string;
        is_locked?: boolean;
        draft_answers?: Record<string, any> | null;
        /** Mode pewawancara: the scores typed so far, by question id and choice (kept with the draft). */
        draft_scores?: Record<string, Record<string, number>> | null;
        draft_saved_at?: string | null;
        /** The questions marked "Ragu-ragu" in this attempt (kept on the server with the draft). */
        doubtful_question_ids?: string[];
    };
    /** Attempts handed in before this one, and how many the teacher allows (null: no limit). */
    attempts?: {
        used: number;
        max: number | null;
    };
    accessRestricted?: boolean;
    restrictionTitle?: string;
    restrictionReason?: string;
    allowedCohorts?: string[];
    /** Jadwal ujian: the exam opens at this time (the page reloads then). */
    opensAt?: string | null;
    serverTime?: string;
    /** Pratinjau: the exam opened by one of the people who edit it; "Tutup pratinjau" ends it. */
    preview?: {
        openedAt: string;
        /** The opening time as the school reads it ("08:15"). */
        openedAtLabel: string;
        closeUrl: string;
        editUrl: string;
    } | null;
}>();

// The exam keeps the look its teacher designed, whatever look the student's device prefers.
useLightOnlyPage();

const answers = ref<Record<number, any>>({});

/*
 * "Ragu-ragu", as in ANBK: a student marks the questions they are not sure of, to come back to
 * them before handing in. The marks are kept on the device and with the draft on the server, and
 * handed in with the answers (the teacher's Peta Miskonsepsi tells guesses from misconceptions).
 */
const doubtsKey = `alsen_doubts_${props.quizForm.id}_${props.session?.token ?? 'tamu'}`;
const doubtfulIds = ref<string[]>(
    (() => {
        try {
            const saved = JSON.parse(localStorage.getItem(doubtsKey) || 'null');
            if (Array.isArray(saved)) {
                return saved.map(String);
            }
        } catch {
            // ignore storage access error
        }
        return (props.session?.doubtful_question_ids ?? []).map(String);
    })(),
);
/*
 * Mode pewawancara, "Skor diisi pewawancara": the interviewer types the score the candidate earns
 * for every choice made, from 0 up to the maximum of that choice (scoreMaxima), with decimals. The
 * scores are kept on the device and with the draft on the server, and handed in with the answers.
 */
const scoresKey = `alsen_scores_${props.quizForm.id}_${props.session?.token ?? 'tamu'}`;
const typedScores = ref<Record<string, Record<string, string>>>(
    (() => {
        try {
            const saved = JSON.parse(localStorage.getItem(scoresKey) || 'null');
            if (saved && typeof saved === 'object' && !Array.isArray(saved)) {
                return saved;
            }
        } catch {
            // ignore storage access error
        }
        return Object.fromEntries(
            Object.entries(props.session?.draft_scores ?? {}).map(([id, choices]) => [
                id,
                Object.fromEntries(Object.entries(choices).map(([choice, score]) => [choice, String(score).replace('.', ',')])),
            ]),
        );
    })(),
);
const email = ref('');
const displayQuestions = ref<Question[]>([]);
const isSubmitted = ref(false);
const isSubmitting = ref(false);
const submissionError = ref('');
const submissionNotice = ref('');
// autoRetry is false once the server rejected the answers (locked session, no access): only the student retries then.
const pendingSubmission = ref<{ isTimeout: boolean; autoRetry: boolean } | null>(null);
const isOnline = ref(typeof navigator !== 'undefined' ? navigator.onLine : true);
const isServerReachable = ref(true);

// Network tuning for congested school Wi-Fi: a request may be slow, but it must never hang forever.
const REQUEST_TIMEOUT_MS = 10000;
const SUBMIT_TIMEOUT_MS = 30000;
const MAX_SUBMIT_ATTEMPTS = 6;
const SERVER_DRAFT_DEBOUNCE_MS = 5000;
const SERVER_DRAFT_MIN_INTERVAL_MS = 10000;
const SERVER_DRAFT_RETRY_INTERVAL_MS = 30000;
const SERVER_PING_INTERVAL_MS = 5000;
// After a round of quick retries, a pending submission is tried again this often, for as long as the page is open.
const SUBMIT_RETRY_INTERVAL_MS = 5000;
// Browsers send at most 64 KB with requests that outlive the page (keepalive).
const KEEPALIVE_MAX_BYTES = 60000;

const wait = (ms: number) => new Promise((resolve) => setTimeout(resolve, ms));

// Exponential backoff with jitter, so a whole class reconnecting after a Wi-Fi drop does not hit the server at once.
const retryDelay = (attempt: number) => Math.min(1000 * 2 ** (attempt - 1), 8000) + Math.random() * 1000;

const isNetworkFailure = (error: any) => !error?.response;

// Server time is used for draft timestamps, so drafts from different devices compare correctly.
const serverClockOffset = props.session?.server_time ? new Date(props.session.server_time).getTime() - Date.now() : 0;
const serverNow = () => Date.now() + serverClockOffset;

let serverPingTimer: ReturnType<typeof setTimeout> | null = null;

const markServerReachable = (reachable: boolean) => {
    isServerReachable.value = reachable;
    if (reachable) {
        if (serverPingTimer) {
            clearTimeout(serverPingTimer);
            serverPingTimer = null;
        }
        return;
    }
    if (!serverPingTimer) {
        serverPingTimer = setTimeout(pingServer, SERVER_PING_INTERVAL_MS);
    }
};

const pingServer = async () => {
    serverPingTimer = null;
    try {
        await axios.get('/up', { timeout: REQUEST_TIMEOUT_MS, params: { t: Date.now() } });
        markServerReachable(true);
        onConnectionRestored();
    } catch {
        isServerReachable.value = false;
        serverPingTimer = setTimeout(pingServer, SERVER_PING_INTERVAL_MS);
    }
};

const updateOnlineStatus = () => {
    isOnline.value = navigator.onLine;
    if (isOnline.value) {
        if (serverPingTimer) {
            clearTimeout(serverPingTimer);
        }
        pingServer();
    }
};

/*
 * Connection notice: a small toast that never blocks the exam. The student keeps answering; the
 * answers stay on the device and are sent once the server is reachable again.
 */
const isConnectionLost = computed<boolean>(() => !isOnline.value || !isServerReachable.value);
const isConnectionToastCollapsed = ref(false);
const isReconnectedToastVisible = ref(false);
let reconnectedToastTimer: ReturnType<typeof setTimeout> | null = null;

watch(isConnectionLost, (lost, wasLost) => {
    if (lost) {
        isConnectionToastCollapsed.value = false;
        isReconnectedToastVisible.value = false;
        return;
    }
    if (wasLost) {
        isReconnectedToastVisible.value = true;
        if (reconnectedToastTimer) {
            clearTimeout(reconnectedToastTimer);
        }
        reconnectedToastTimer = setTimeout(() => (isReconnectedToastVisible.value = false), 4000);
    }
});

const activeLightboxMedia = ref<{ url: string; type: 'image' | 'video'; caption?: string } | null>(null);

const openLightbox = (media: any) => {
    activeLightboxMedia.value = {
        url: media.url,
        type: media.type,
        caption: media.caption ?? '',
    };
};

// Offline Auto-Save Draft Refs & Logic
const autoSaveStatus = ref<'idle' | 'saving' | 'saved'>('idle');
const draftAnswersKey = `alsen_draft_answers_${props.quizForm.id}`;
const draftEmailKey = `alsen_draft_email_${props.quizForm.id}`;
const draftSavedAtKey = `alsen_draft_saved_at_${props.quizForm.id}`;
const draftIdentityKey = `alsen_draft_identity_${props.quizForm.id}`;

/*
 * Who a guest is on a public quiz: the fields the teacher picked when publishing. Given on the
 * confirmation screen (or above a survey) and locked by the server once the exam has started.
 */
const identityFields = computed<string[]>(() => props.quizForm.identityFields ?? []);
const asksIdentity = computed<boolean>(() => identityFields.value.length > 0);
const identity = reactive({
    name: props.session?.respondent_name ?? '',
    kelas: props.session?.respondent_class ?? '',
    number: props.session?.respondent_number ?? '',
    school: props.session?.respondent_school ?? '',
});
const isInterview = computed<boolean>(() => Boolean(props.quizForm.isInterview));
const identityErrors = ref<Record<string, string>>({});
const identityLocked = ref<boolean>(
    Boolean(props.session?.respondent_name || props.session?.respondent_class || props.session?.respondent_number || props.session?.respondent_email),
);
const identityEditable = computed<boolean>(() => asksIdentity.value && !identityLocked.value);

if (props.session?.respondent_email) {
    email.value = props.session.respondent_email;
} else if (identityEditable.value) {
    try {
        const saved = JSON.parse(localStorage.getItem(draftIdentityKey) || 'null');
        identity.name = identity.name || saved?.name || '';
        identity.kelas = identity.kelas || saved?.kelas || '';
        identity.number = identity.number || saved?.number || '';
        identity.school = identity.school || saved?.school || '';
        email.value = email.value || localStorage.getItem(draftEmailKey) || '';
    } catch {
        // ignore storage access error
    }
}

watch(identity, (value) => {
    if (identityEditable.value && !isSubmitted.value) {
        try {
            localStorage.setItem(draftIdentityKey, JSON.stringify(value));
        } catch {
            // ignore storage error
        }
    }
});

const identitySummary = computed<string>(() =>
    [
        identity.name.trim(),
        identity.kelas ? `Kelas ${identity.kelas}` : '',
        identity.number.trim() ? `No. ${identity.number.trim()}` : '',
        identity.school.trim(),
        identityFields.value.includes('email') ? email.value.trim() : '',
    ]
        .filter((part) => part)
        .join(' · '),
);

const validateIdentity = (): boolean => {
    const errors: Record<string, string> = {};
    const name = identity.name.replace(/\s+/g, ' ').trim();
    const emailValue = email.value.trim();

    if (identityFields.value.includes('name')) {
        if (!name) {
            errors.name = 'Nama lengkap wajib diisi.';
        } else if (name.length < 3 || !/\p{L}/u.test(name)) {
            errors.name = 'Nama lengkap minimal 3 huruf.';
        }
    }
    if (identityFields.value.includes('class') && !identity.kelas) {
        errors.kelas = 'Pilih kelas Anda.';
    }
    if (identityFields.value.includes('email')) {
        if (!emailValue) {
            errors.email = 'Email wajib diisi.';
        } else if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(emailValue)) {
            errors.email = 'Alamat email tidak valid.';
        }
    }

    identityErrors.value = errors;
    return Object.keys(errors).length === 0;
};

/** Server validation errors of the identity fields; true when there were any. */
const applyIdentityErrors = (errors?: Record<string, string[] | string>): boolean => {
    const keys: Record<string, string> = {
        respondent_name: 'name',
        respondent_class: 'kelas',
        respondent_number: 'number',
        respondent_school: 'school',
        email: 'email',
    };
    const mapped: Record<string, string> = {};
    for (const [key, messages] of Object.entries(errors ?? {})) {
        if (keys[key]) {
            mapped[keys[key]] = Array.isArray(messages) ? messages[0] : messages;
        }
    }
    identityErrors.value = mapped;
    return Object.keys(mapped).length > 0;
};

/**
 * The first identity field with a problem, brought into view in the scrolling confirmation box with
 * the cursor in it, in the order the fields are shown.
 */
const focusIdentityProblem = () => {
    const field = ['name', 'number', 'school', 'kelas', 'email'].find((key) => identityErrors.value[key]);
    if (!field) {
        return;
    }
    nextTick(() => {
        const input = document.getElementById(`start-identity-${field === 'kelas' ? 'class' : field}`);
        input?.scrollIntoView({ block: 'center', behavior: 'smooth' });
        input?.focus({ preventScroll: true });
    });
};

const identityPayload = () => ({
    respondent_name: identity.name.trim() || null,
    respondent_class: identity.kelas || null,
    respondent_number: identity.number.trim() || null,
    respondent_school: identity.school.trim() || null,
});
let autoSaveTimeout: ReturnType<typeof setTimeout> | null = null;

const hasAnswers = (value: unknown): value is Record<number, any> => !!value && typeof value === 'object' && Object.keys(value).length > 0;

const restoreDraft = () => {
    let localAnswers: Record<number, any> | null = null;
    let localSavedAt = 0;
    try {
        const savedAnswers = localStorage.getItem(draftAnswersKey);
        if (savedAnswers) {
            const parsed = JSON.parse(savedAnswers);
            if (hasAnswers(parsed)) {
                localAnswers = parsed;
                localSavedAt = Number(localStorage.getItem(draftSavedAtKey) || 0);
            }
        }
        const savedEmail = localStorage.getItem(draftEmailKey);
        if (savedEmail && !email.value) {
            email.value = savedEmail;
        }
    } catch {
        // ignore storage access error
    }

    // The server copy wins when it is newer, e.g. after the server IP changed (new browser origin,
    // empty localStorage), after a browser crash or when the student continues on another device.
    const serverAnswers = props.session?.draft_answers;
    const serverSavedAt = props.session?.draft_saved_at ? new Date(props.session.draft_saved_at).getTime() : 0;

    if (hasAnswers(serverAnswers) && (!localAnswers || serverSavedAt > localSavedAt)) {
        answers.value = serverAnswers;
        autoSaveStatus.value = 'saved';
    } else if (localAnswers) {
        answers.value = localAnswers;
        autoSaveStatus.value = 'saved';
    }
};

// Server-side draft sync
let serverDraftTimer: ReturnType<typeof setTimeout> | null = null;
let serverDraftRetryInterval: ReturnType<typeof setInterval> | null = null;
let isSyncingServerDraft = false;
let hasUnsyncedDraft = false;
let lastServerDraftSyncAt = 0;
let isServerDraftSealed = false;
// Since when (server clock, ms) this page holds answers the server does not have, told to the server
// so the proctor's Peta Kelas shows a student whose answers do not get through. And the first
// change made while a draft was on its way, which is still unsynced once that draft arrives.
let unsyncedSince: number | null = null;
let changedDuringSyncAt: number | null = null;

const noteUnsyncedChange = () => {
    if (!canSyncDraftToServer()) {
        return;
    }
    const now = serverNow();
    unsyncedSince ??= now;
    if (isSyncingServerDraft) {
        changedDuringSyncAt ??= now;
    }
};

const canSyncDraftToServer = () =>
    !!props.session?.token && !isServerDraftSealed && !props.accessRestricted && !props.quizForm.settings?.disableRespondentAutosave;

const syncDraftToServer = async () => {
    serverDraftTimer = null;
    // While locked (also a lock the server has not heard of yet, offline) the answers of the moment
    // the student left count: nothing newer is sent.
    if (!canSyncDraftToServer() || !hasUnsyncedDraft || isSubmitted.value || isSubmitting.value || isLocked.value) {
        return;
    }
    if (isSyncingServerDraft) {
        scheduleServerDraftSync();
        return;
    }

    isSyncingServerDraft = true;
    hasUnsyncedDraft = false;
    lastServerDraftSyncAt = Date.now();
    changedDuringSyncAt = null;
    try {
        await axios.post(
            `/forms/${props.quizForm.slug}/draft`,
            {
                session_token: props.session?.token,
                respondent_identifier: respondentIdentifier,
                answers: answers.value,
                doubts: doubtfulIds.value,
                ...(hasScoreEntry.value ? { scores: scoresPayload() } : {}),
                pending_since: unsyncedSince,
            },
            { timeout: REQUEST_TIMEOUT_MS },
        );
        unsyncedSince = changedDuringSyncAt;
        markServerReachable(true);
    } catch (error: any) {
        if (error?.response?.status === 409) {
            // This attempt was already submitted: the device copy is enough from here on.
            isServerDraftSealed = true;
            unsyncedSince = null;
            return;
        }
        hasUnsyncedDraft = true;
        if (isNetworkFailure(error)) {
            markServerReachable(false);
        }
    } finally {
        isSyncingServerDraft = false;
        changedDuringSyncAt = null;
    }
};

const scheduleServerDraftSync = (delay = SERVER_DRAFT_DEBOUNCE_MS) => {
    if (!canSyncDraftToServer()) {
        return;
    }
    if (serverDraftTimer) {
        clearTimeout(serverDraftTimer);
    }
    const throttleDelay = SERVER_DRAFT_MIN_INTERVAL_MS - (Date.now() - lastServerDraftSyncAt);
    serverDraftTimer = setTimeout(syncDraftToServer, Math.max(delay, throttleDelay, 0));
};

const flushDraftWhenHidden = () => {
    if (document.visibilityState === 'hidden' && hasUnsyncedDraft) {
        lastServerDraftSyncAt = 0;
        scheduleServerDraftSync(0);
    }
};

const clearDraft = () => {
    hasUnsyncedDraft = false;
    unsyncedSince = null;
    if (serverDraftTimer) {
        clearTimeout(serverDraftTimer);
        serverDraftTimer = null;
    }
    try {
        localStorage.removeItem(draftAnswersKey);
        localStorage.removeItem(draftEmailKey);
        localStorage.removeItem(draftSavedAtKey);
        localStorage.removeItem(draftIdentityKey);
        localStorage.removeItem(doubtsKey);
        localStorage.removeItem(scoresKey);
        autoSaveStatus.value = 'idle';
    } catch {
        // ignore
    }
};

/*
 * Pratinjau: the teacher looks at the exam as a student sees it. "Tutup pratinjau" ends it on the
 * server (nothing is handed in, the next preview starts afresh) and shows when it was opened and
 * closed and how long it took.
 */
const previewOpenedAt = props.preview ? new Date(props.preview.openedAt).getTime() : 0;
const previewSeconds = ref(0);
const isClosingPreview = ref(false);
const previewCloseError = ref('');
let previewClockTimer: ReturnType<typeof setInterval> | null = null;

const updatePreviewSeconds = () => {
    previewSeconds.value = Math.max(0, Math.floor((serverNow() - previewOpenedAt) / 1000));
};

/** "4:05", or "1:02:09" after an hour. */
const previewClock = computed(() => {
    const hours = Math.floor(previewSeconds.value / 3600);
    const minutes = Math.floor((previewSeconds.value % 3600) / 60);
    const seconds = String(previewSeconds.value % 60).padStart(2, '0');

    return hours > 0 ? `${hours}:${String(minutes).padStart(2, '0')}:${seconds}` : `${minutes}:${seconds}`;
});

const closePreview = async () => {
    if (!props.preview || isClosingPreview.value) {
        return;
    }
    isClosingPreview.value = true;
    previewCloseError.value = '';

    try {
        const response = await axios.post(
            props.preview.closeUrl,
            { session_token: props.session?.token ?? '' },
            { timeout: REQUEST_TIMEOUT_MS, headers: { Accept: 'application/json' } },
        );
        // The answers of a preview are not kept: the next preview starts empty.
        clearDraft();
        // Replaced, so going back does not return to the closed preview.
        router.visit(response.data.url, { replace: true });
    } catch (error: any) {
        isClosingPreview.value = false;
        previewCloseError.value = isNetworkFailure(error)
            ? 'Server tidak terjangkau. Periksa koneksi, lalu tekan Tutup pratinjau lagi.'
            : (error.response?.data?.message || 'Pratinjau gagal ditutup. Coba lagi.');
    }
};

onMounted(() => {
    if (props.preview) {
        updatePreviewSeconds();
        previewClockTimer = setInterval(updatePreviewSeconds, 1000);
    }
});

onUnmounted(() => {
    if (previewClockTimer) {
        clearInterval(previewClockTimer);
    }
});

watch(
    answers,
    (newVal) => {
        if (isSubmitted.value) return;
        autoSaveStatus.value = 'saving';
        hasUnsyncedDraft = true;
        noteUnsyncedChange();
        scheduleServerDraftSync();
        if (autoSaveTimeout) clearTimeout(autoSaveTimeout);
        autoSaveTimeout = setTimeout(() => {
            try {
                localStorage.setItem(draftAnswersKey, JSON.stringify(newVal));
                localStorage.setItem(draftSavedAtKey, String(serverNow()));
                autoSaveStatus.value = 'saved';
            } catch {
                // ignore storage error
            }
        }, 500);
    },
    { deep: true }
);

watch(
    typedScores,
    (scores) => {
        if (isSubmitted.value) return;
        hasUnsyncedDraft = true;
        noteUnsyncedChange();
        scheduleServerDraftSync();
        try {
            localStorage.setItem(scoresKey, JSON.stringify(scores));
        } catch {
            // ignore storage error
        }
    },
    { deep: true },
);

watch(email, (newVal) => {
    if (isSubmitted.value) return;
    try {
        if (newVal) {
            localStorage.setItem(draftEmailKey, newVal);
        }
    } catch {
        // ignore
    }
});

// Anti-Cheat (Focus Lock). The server holds the lock state; the page polls it during the exam, so
// the teacher can switch the lock on or off, or unlock a student, while the exam is running. The
// change applies quietly: the student is not told, the next time they leave the page counts.
const LOCKED_POLL_MS = 4000;
const STATUS_POLL_MS = 15000;
const isLockOnBlurEnabled = ref<boolean>(Boolean(props.quizForm.settings?.lockOnBlur));
const isLocked = ref(false);
const isRequestingUnlock = ref(false);
const hasRequestedUnlock = ref(false);
const unlockError = ref('');

const getRespondentIdentifier = () => {
    if (props.session?.respondent_identifier) {
        return props.session.respondent_identifier;
    }
    let id = localStorage.getItem(`respondent_id_${props.quizForm.id}`);
    if (!id) {
        id = 'resp_' + Math.random().toString(36).substring(2, 11) + '_' + Date.now();
        // A shared tablet's storage can be full of earlier students' drafts: the exam must still open.
        try {
            localStorage.setItem(`respondent_id_${props.quizForm.id}`, id);
        } catch {
            // Kept for this page only.
        }
    }
    return id;
};
const respondentIdentifier = getRespondentIdentifier();

// Time Limiter Refs & Logic
const timeRemaining = ref(0);
const formattedTime = ref('');
let timerInterval: any = null;

/*
 * A lock the server has not confirmed yet is remembered on the device, so reloading the page or a
 * dropped Wi-Fi connection cannot skip it. Once confirmed, only the server decides.
 */
const pendingLockKey = `lock_pending_${props.quizForm.id}`;
const pendingLockValue = props.session?.token ?? respondentIdentifier;
let isLockConfirmed = true;
// Bumped by every new lock, so a status answer sent before it cannot unlock the page again.
let lockVersion = 0;
let isRefreshingLockState = false;
let lockStateTimer: ReturnType<typeof setTimeout> | null = null;
let isLockWatchActive = false;

const rememberPendingLock = () => {
    try {
        localStorage.setItem(pendingLockKey, pendingLockValue);
    } catch {
        // Storage blocked: the lock is still sent while the page stays open.
    }
};

const forgetPendingLock = () => {
    try {
        localStorage.removeItem(pendingLockKey);
        // Flag of older versions of this page, which re-locked an attempt the teacher had unlocked.
        localStorage.removeItem(`is_locked_${props.quizForm.id}`);
    } catch {
        // ignore
    }
};

const hasPendingLock = () => {
    try {
        return localStorage.getItem(pendingLockKey) === pendingLockValue;
    } catch {
        return false;
    }
};

type LockState = {
    lock_on_blur?: boolean;
    locked?: boolean;
    unlock_requested?: boolean;
    submitted?: boolean;
    // The end of the attempt on the server, which the teacher may move ("Tambah waktu"), and the server's clock.
    expires_at?: string | null;
    server_time?: string;
};

// The answers on the page when the student left, sent with the lock (also later, when it went offline).
let answersWhenLeft: Record<number, any> | null = null;

/** What a lock request carries: the attempt, and the answers on the page that count while it is locked. */
const lockPayload = () => ({
    session_token: props.session?.token ?? null,
    respondent_identifier: respondentIdentifier,
    answers: answersWhenLeft ?? answers.value,
});

const applyLockState = (state: LockState) => {
    isLockOnBlurEnabled.value = Boolean(state.lock_on_blur);

    if (state.locked) {
        isLocked.value = true;
        hasRequestedUnlock.value = Boolean(state.unlock_requested);
    } else {
        unlockQuiz();
    }
};

const refreshLockState = async () => {
    const isSendingLock = !isLockConfirmed;
    // Pages without an exam session (older links) can only send their locks.
    if (!isLockWatchActive || isRefreshingLockState || isSubmitted.value || (!isSendingLock && !props.session?.token)) {
        return;
    }
    isRefreshingLockState = true;
    const version = lockVersion;
    try {
        const response = isSendingLock
            ? await axios.post(`/forms/${props.quizForm.slug}/lock`, lockPayload(), { timeout: REQUEST_TIMEOUT_MS })
            : await axios.get(`/forms/${props.quizForm.slug}/status`, {
                  params: { session_token: props.session?.token, returning: returningAs, unsynced_since: unsyncedSince ?? 0 },
                  timeout: REQUEST_TIMEOUT_MS,
              });
        // First, so a hand-in withdrawn by extra time is not sent again when the connection is back.
        followExamEnd(response.data);
        if (!isServerReachable.value) {
            markServerReachable(true);
            onConnectionRestored();
        }
        // A newer lock happened while this request was underway; it is sent right after.
        if (version !== lockVersion) {
            return;
        }
        if (isSendingLock) {
            isLockConfirmed = true;
            forgetPendingLock();
        }
        applyLockState(response.data);
    } catch (error: any) {
        // Weak Wi-Fi: keep the current state (a lock stays on this page) and try again on the next poll.
        if (isNetworkFailure(error)) {
            markServerReachable(false);
        }
    } finally {
        isRefreshingLockState = false;
        if (version !== lockVersion) {
            void refreshLockState();
        }
    }
};

const scheduleLockStatePoll = () => {
    if (lockStateTimer) {
        clearTimeout(lockStateTimer);
        lockStateTimer = null;
    }
    if (!isLockWatchActive || isSubmitted.value || (!props.session?.token && isLockConfirmed)) {
        return;
    }
    lockStateTimer = setTimeout(
        async () => {
            await refreshLockState();
            scheduleLockStatePoll();
        },
        isLocked.value || !isLockConfirmed ? LOCKED_POLL_MS : STATUS_POLL_MS,
    );
};

const requestUnlock = async () => {
    if (isRequestingUnlock.value) {
        return;
    }
    isRequestingUnlock.value = true;
    unlockError.value = '';
    try {
        await axios.post(
            `/forms/${props.quizForm.slug}/unlock-requests`,
            {
                respondent_identifier: respondentIdentifier,
                session_token: props.session?.token ?? null,
                email: email.value || null,
            },
            { timeout: REQUEST_TIMEOUT_MS },
        );
        hasRequestedUnlock.value = true;
    } catch (err: any) {
        unlockError.value = err.response?.data?.message || 'Gagal mengirim permintaan buka kunci. Coba lagi sebentar.';
    } finally {
        isRequestingUnlock.value = false;
    }
};

const lockQuiz = () => {
    if (!isLockWatchActive || !isLockOnBlurEnabled.value || isSubmitted.value || isSubmitting.value || isLocked.value) {
        return;
    }
    // Locked on this page right away, also offline: the server hears of it once it is reachable.
    isLocked.value = true;
    answersWhenLeft = JSON.parse(JSON.stringify(answers.value));
    hasRequestedUnlock.value = false;
    unlockError.value = '';
    isLockConfirmed = false;
    lockVersion++;
    rememberPendingLock();
    void refreshLockState();
    scheduleLockStatePoll();
};

const unlockQuiz = () => {
    isLocked.value = false;
    answersWhenLeft = null;
    hasRequestedUnlock.value = false;
    unlockError.value = '';
};

let isProbingLock = false;

/**
 * The page believes the lock is off, but the teacher may have switched it on a moment ago: the
 * server decides, and locks the attempt if so.
 */
const probeLock = async () => {
    if (isProbingLock || !props.session?.token) {
        return;
    }
    isProbingLock = true;
    const version = lockVersion;
    try {
        const response = await axios.post(`/forms/${props.quizForm.slug}/lock`, lockPayload(), { timeout: REQUEST_TIMEOUT_MS });
        followExamEnd(response.data);
        if (version !== lockVersion || isSubmitted.value || isSubmitting.value) {
            return;
        }
        if (response.data?.locked) {
            // A status answer sent before this lock must not unlock the page again.
            lockVersion++;
        }
        applyLockState(response.data);
        scheduleLockStatePoll();
    } catch {
        // Weak Wi-Fi: the next poll brings the current setting.
    } finally {
        isProbingLock = false;
    }
};

/*
 * Reloading or closing the page also hides it. That alone is not leaving the exam: the server notes
 * the moment, and the page that comes back tells how it was opened. Only a reload of this tab that
 * is back within a few seconds does not count. The exam opened again after its tab was closed, or
 * brought back from the browser history (another site in the same tab), locks it like a tab switch.
 */
let isPageUnloading = false;
let isUnloadStarting = false;
let hasReportedUnload = false;

/** How this page was opened: 'reload', 'navigate', 'back_forward', or 'unknown' (old browsers). */
const navigationType = (): string => {
    try {
        const entry = performance.getEntriesByType('navigation')[0] as PerformanceNavigationTiming | undefined;
        if (entry?.type) {
            return entry.type;
        }
        const legacyType = (performance as any).navigation?.type;
        return ({ 0: 'navigate', 1: 'reload', 2: 'back_forward' } as Record<number, string>)[legacyType] ?? 'unknown';
    } catch {
        return 'unknown';
    }
};

// Told to the server with every status check, so a reload is settled as one even on slow Wi-Fi.
let returningAs: string = navigationType();

const markUnloadStarting = () => {
    isUnloadStarting = true;
    // A cancelled navigation (a download link) leaves the page open: watch normally again shortly after.
    setTimeout(() => {
        isUnloadStarting = false;
        hasReportedUnload = false;
    }, 3000);
};

const markPageUnloading = () => {
    isPageUnloading = true;
    returningAs = 'back_forward';
};

/** Brought back from the browser history: the student went to another page in this tab. */
const handlePageShow = (event: PageTransitionEvent) => {
    if (!event.persisted) {
        return;
    }
    isPageUnloading = false;
    hasReportedUnload = false;
    leaveExam();
};

const xsrfToken = () => decodeURIComponent(document.cookie.split('; ').find((cookie) => cookie.startsWith('XSRF-TOKEN='))?.split('=')[1] ?? '');

const reportUnload = () => {
    if (hasReportedUnload || !props.session?.token || isSubmitted.value) {
        return;
    }
    hasReportedUnload = true;
    sendWithKeepalive(`/forms/${props.quizForm.slug}/lock`, { session_token: props.session.token, reason: 'unload' });
};

/** Lock the attempt (on this page at once, also offline), or ask the server when the lock seems off. */
const leaveExam = () => {
    if (!isLockWatchActive || isSubmitted.value || isSubmitting.value || isLocked.value) {
        return;
    }
    if (isLockOnBlurEnabled.value) {
        lockQuiz();
    } else {
        void probeLock();
    }
};

/** The student left the exam page: another tab or app, or the screen went off. */
const handleLeave = () => {
    if (!isLockWatchActive || isSubmitted.value || isSubmitting.value || isLocked.value) {
        return;
    }
    if (isPageUnloading) {
        reportUnload();
        return;
    }
    if (isUnloadStarting) {
        // Most likely a reload, but a cancelled one (a download link) leaves this page open: still
        // here and hidden a moment later means the student left it.
        reportUnload();
        setTimeout(() => {
            if (!isPageUnloading && document.visibilityState === 'hidden') {
                leaveExam();
            }
        }, 1000);
        return;
    }
    leaveExam();
};

const handleBlur = () => {
    // Playing a video in a question moves the focus into its frame: the student is still here.
    setTimeout(() => {
        if (document.activeElement instanceof HTMLIFrameElement && document.visibilityState === 'visible') {
            return;
        }
        handleLeave();
    }, 0);
};

const handleVisibilityChange = () => {
    if (document.visibilityState === 'hidden') {
        handleLeave();
        return;
    }
    // Back on the page: pick up an unlock or a changed setting right away.
    void refreshLockState();
};

/*
 * With the tab-switch lock on, the questions cannot be copied, searched via the context menu or
 * printed while the exam runs. Typing, selecting and copying inside one's own answers still works.
 */
const isExamRunning = ref(false);
const isQuestionCopyBlocked = computed(() => isExamRunning.value && isLockOnBlurEnabled.value && !isSubmitted.value);

const isInsideAnswerField = (target: EventTarget | null) =>
    target instanceof HTMLElement && (target.closest('input, textarea, select, [contenteditable="true"]') !== null);

const blockQuestionCopy = (event: Event) => {
    if (isQuestionCopyBlocked.value && !isInsideAnswerField(event.target)) {
        event.preventDefault();
    }
};

/** Start following the lock state once the exam is running (not while the rules are read). */
const startLockWatch = () => {
    if (isLockWatchActive) {
        return;
    }
    isLockWatchActive = true;
    isExamRunning.value = true;
    window.addEventListener('beforeunload', markUnloadStarting);
    window.addEventListener('pagehide', markPageUnloading);
    window.addEventListener('pageshow', handlePageShow);
    window.addEventListener('blur', handleBlur);
    document.addEventListener('visibilitychange', handleVisibilityChange);
    ['copy', 'cut', 'contextmenu', 'dragstart'].forEach((type) => document.addEventListener(type, blockQuestionCopy));

    if (hasPendingLock()) {
        // Locked before a reload, but the server never heard of it: send it now.
        isLocked.value = true;
        isLockConfirmed = false;
    } else {
        forgetPendingLock();
        isLocked.value = Boolean(props.session?.is_locked);
    }

    // Loaded in the background (reloaded, then another tab opened while it loaded): not on the exam page.
    if (document.visibilityState === 'hidden') {
        handleLeave();
    }

    void refreshLockState();
    scheduleLockStatePoll();
};

const stopLockWatch = () => {
    isLockWatchActive = false;
    isExamRunning.value = false;
    window.removeEventListener('beforeunload', markUnloadStarting);
    window.removeEventListener('pagehide', markPageUnloading);
    window.removeEventListener('pageshow', handlePageShow);
    window.removeEventListener('blur', handleBlur);
    document.removeEventListener('visibilitychange', handleVisibilityChange);
    ['copy', 'cut', 'contextmenu', 'dragstart'].forEach((type) => document.removeEventListener(type, blockQuestionCopy));
    if (lockStateTimer) {
        clearTimeout(lockStateTimer);
        lockStateTimer = null;
    }
};

/*
 * Exam start: the questions and the timer arrive only after the student has read the rules
 * and pressed "Kerjakan Sekarang". A resumed exam (page reload) continues directly.
 */
const examStartedAt = ref<string | null>(props.session?.started_at ?? null);
const examExpiresAt = ref<string | null>(props.session?.expires_at ?? null);
let examClockOffset = serverClockOffset;
const isStartingExam = ref(false);
const startExamError = ref('');
/* Token Ujian add-on: six letters from the proctor, typed before starting. The proctor may switch
 * it on after this page was opened: the field then appears when the server asks for the token. */
const requiresExamToken = ref<boolean>(Boolean(props.quizForm.requiresExamToken));
watch(
    () => props.quizForm.requiresExamToken,
    (required) => (requiresExamToken.value = Boolean(required)),
);
const examToken = ref('');
const examTokenError = ref('');
const examTokenInput = ref<HTMLInputElement | null>(null);
const EXAM_TOKEN_LENGTH = 6;
const normalizedExamToken = computed<string>(() => examToken.value.replace(/[^a-z]/gi, '').toUpperCase());
const updateExamToken = (event: Event) => {
    const input = event.target as HTMLInputElement;
    examToken.value = input.value.replace(/[^a-z]/gi, '').toUpperCase().slice(0, EXAM_TOKEN_LENGTH);
    input.value = examToken.value;
    examTokenError.value = '';
};
const showExamTokenError = (message: string) => {
    requiresExamToken.value = true;
    examTokenError.value = message;
    nextTick(() => examTokenInput.value?.focus());
};
let hasExamBegun = false;

const hasExamStarted = computed<boolean>(() => !props.session?.token || examStartedAt.value !== null);

const isStartModalOpen = computed<boolean>(() => !props.accessRestricted && !isSubmitted.value && !hasExamStarted.value);

const startCountdown = () => {
    let endTime: number | null = null;
    let clockOffset = 0;

    if (examExpiresAt.value) {
        // Server-enforced time limit
        endTime = new Date(examExpiresAt.value).getTime();
        clockOffset = examClockOffset;
    } else {
        const timeLimit = props.quizForm.settings?.timeLimit;
        if (!timeLimit || timeLimit <= 0) {
            return;
        }
        let startTime = localStorage.getItem(`form_start_time_${props.quizForm.id}`);
        if (!startTime) {
            startTime = Date.now().toString();
            try {
                localStorage.setItem(`form_start_time_${props.quizForm.id}`, startTime);
            } catch {
                // Storage full: the time is counted from this page.
            }
        }
        endTime = parseInt(startTime) + timeLimit * 60 * 1000;
    }

    const updateTimer = () => {
        const remaining = (endTime as number) - (Date.now() + clockOffset);

        if (remaining <= 0) {
            timeRemaining.value = 0;
            formattedTime.value = formatCountdown(0);
            if (timerInterval) {
                clearInterval(timerInterval);
                timerInterval = null;
            }
            if (!isSubmitted.value && !isSubmitting.value) {
                submitOnTimeout();
            }
            return;
        }

        timeRemaining.value = remaining;
        formattedTime.value = formatCountdown(remaining);
    };

    updateTimer();
    timerInterval = setInterval(updateTimer, 1000);
};

/** Milliseconds until the attempt ends by the server's clock; 0 without an end set by the server. */
const examRemainingMs = (): number =>
    examExpiresAt.value ? Math.max(0, new Date(examExpiresAt.value).getTime() - (Date.now() + examClockOffset)) : 0;

// "Waktu ujian ditambah 10 menit": shown for a moment when the teacher gives extra time.
const extraTimeNotice = ref('');
let extraTimeNoticeTimer: ReturnType<typeof setTimeout> | null = null;

/*
 * Tambah waktu: the teacher may give extra minutes while the exam runs, for example after the server
 * was down while the timers kept running. Every status answer tells the end of the attempt; when it
 * moves, the countdown follows without a reload. A page whose time had already run out takes back
 * its hand-in and lets the student continue.
 */
const applyExamEnd = (expiresAt: string, serverTime?: string) => {
    const previousEnd = examExpiresAt.value ? new Date(examExpiresAt.value).getTime() : null;
    examExpiresAt.value = expiresAt;
    if (serverTime) {
        examClockOffset = new Date(serverTime).getTime() - Date.now();
    }
    const addedMinutes = previousEnd !== null ? Math.round((new Date(expiresAt).getTime() - previousEnd) / 60000) : 0;
    if (examRemainingMs() > 0) {
        // Answers given from now on are saved on the server again.
        isServerDraftSealed = false;
        withdrawTimeoutHandIn();
        if (addedMinutes > 0) {
            extraTimeNotice.value = `Waktu ujian ditambah ${addedMinutes} menit. Silakan lanjutkan mengerjakan.`;
            if (extraTimeNoticeTimer) {
                clearTimeout(extraTimeNoticeTimer);
            }
            extraTimeNoticeTimer = setTimeout(() => (extraTimeNotice.value = ''), 8000);
        }
    }
    if (timerInterval) {
        clearInterval(timerInterval);
        timerInterval = null;
    }
    startCountdown();
};

/** Follow the end of the attempt told by a status or lock answer. */
const followExamEnd = (state: LockState | undefined) => {
    if (!hasExamBegun || isSubmitted.value || state?.submitted || !state?.expires_at || !examExpiresAt.value) {
        return;
    }
    if (new Date(state.expires_at).getTime() !== new Date(examExpiresAt.value).getTime()) {
        applyExamEnd(state.expires_at, state.server_time);
    }
};

/** The hand-in started when the time ran out is taken back: the student has time again. */
const withdrawTimeoutHandIn = () => {
    if (!pendingSubmission.value?.isTimeout) {
        return;
    }
    pendingSubmission.value = null;
    submissionError.value = '';
    submissionNotice.value = '';
    if (submissionRetryTimer) {
        clearTimeout(submissionRetryTimer);
        submissionRetryTimer = null;
    }
    if (hasUnsyncedDraft) {
        scheduleServerDraftSync();
    }
};

const beginExam = (questions: Question[]) => {
    if (hasExamBegun) {
        return;
    }
    hasExamBegun = true;

    // The server hands out this student's questions in their order (shuffled, drawn) with the
    // choices in their order: the same on every reload and device.
    displayQuestions.value = [...questions];

    // Restore draft answers saved on this device or on the server
    restoreDraft();

    // Focus Lock (Anti-Cheat): only active while the exam is running, not while reading the rules.
    // Followed also when switched off now, as the teacher may switch it on during the exam.
    startLockWatch();

    startCountdown();
};

const startExam = async () => {
    if (isStartingExam.value || !props.quizForm.startUrl) {
        return;
    }
    const isIdentityValid = !identityEditable.value || validateIdentity();
    const isTokenTyped = !requiresExamToken.value || normalizedExamToken.value.length === EXAM_TOKEN_LENGTH;
    if (!isTokenTyped) {
        showExamTokenError(normalizedExamToken.value ? `Token terdiri dari ${EXAM_TOKEN_LENGTH} huruf.` : 'Masukkan token dari pengawas.');
    }
    if (!isIdentityValid) {
        // Said by the button too: the fields may be out of sight in the scrolling box.
        startExamError.value = isInterview.value ? 'Tulis data calon yang diwawancarai terlebih dahulu.' : 'Lengkapi identitas peserta terlebih dahulu.';
        focusIdentityProblem();
        return;
    }
    if (!isTokenTyped) {
        startExamError.value = '';
        return;
    }
    isStartingExam.value = true;
    startExamError.value = '';
    examTokenError.value = '';

    for (let attempt = 1; attempt <= MAX_SUBMIT_ATTEMPTS; attempt++) {
        try {
            const response = await axios.post(
                props.quizForm.startUrl,
                {
                    session_token: props.session?.token,
                    ...identityPayload(),
                    email: email.value.trim() || null,
                    ...(requiresExamToken.value ? { exam_token: normalizedExamToken.value } : {}),
                },
                { timeout: REQUEST_TIMEOUT_MS },
            );
            markServerReachable(true);
            if (asksIdentity.value) {
                // As stored (and tidied) by the server, which locks it from now on.
                identity.name = response.data.session.respondent_name ?? identity.name;
                identity.kelas = response.data.session.respondent_class ?? identity.kelas;
                identity.number = response.data.session.respondent_number ?? identity.number;
                identity.school = response.data.session.respondent_school ?? identity.school;
                email.value = response.data.session.respondent_email ?? email.value;
                identityLocked.value = true;
            }
            examClockOffset = new Date(response.data.session.server_time).getTime() - Date.now();
            examExpiresAt.value = response.data.session.expires_at;
            examStartedAt.value = response.data.session.started_at;
            beginExam(response.data.questions);
            isStartingExam.value = false;
            window.scrollTo({ top: 0 });
            return;
        } catch (error: any) {
            const status = error?.response?.status;
            if (status === 419) {
                await refreshCsrfToken();
                continue;
            }
            if (status === 409) {
                startExamError.value = 'Jawaban ujian ini sudah dikirim sebelumnya.';
                break;
            }
            const tokenErrors = error.response?.data?.errors?.exam_token;
            if (status === 422 && tokenErrors) {
                showExamTokenError(Array.isArray(tokenErrors) ? tokenErrors[0] : tokenErrors);
                break;
            }
            if (status === 422 && applyIdentityErrors(error.response?.data?.errors)) {
                startExamError.value = isInterview.value ? 'Periksa kembali data calon.' : 'Periksa kembali identitas Anda.';
                focusIdentityProblem();
                break;
            }
            if (status && status !== 429 && status < 500) {
                startExamError.value = error.response?.data?.message || 'Ujian belum dapat dimulai. Silakan hubungi pengawas.';
                break;
            }
            if (isNetworkFailure(error)) {
                markServerReachable(false);
            }
            if (attempt < MAX_SUBMIT_ATTEMPTS) {
                await wait(retryDelay(attempt));
            }
        }
    }

    // A wrong token is told at the token field.
    if (!startExamError.value && !examTokenError.value) {
        startExamError.value = `Server ujian belum terjangkau. Periksa koneksi Wi-Fi, lalu tekan "${startButtonLabel.value}" lagi.`;
    }
    isStartingExam.value = false;
};

const examQuestionCount = computed<number>(() => props.examSummary?.questionCount ?? props.quizForm.questions.length);

const examRequiredCount = computed<number>(() => props.examSummary?.requiredCount ?? props.quizForm.questions.filter((q) => q.required).length);

const examTimeLimitMinutes = computed<number | null>(() => {
    const minutes = props.examSummary?.timeLimitMinutes ?? props.quizForm.settings.timeLimit;
    return minutes && minutes > 0 ? minutes : null;
});

const examDurationLabel = computed<string>(() => {
    const minutes = examTimeLimitMinutes.value;
    if (!minutes) {
        return 'Tanpa batas waktu';
    }
    const hours = Math.floor(minutes / 60);
    const rest = minutes % 60;
    if (hours === 0) {
        return `${minutes} menit`;
    }
    return rest === 0 ? `${hours} jam` : `${hours} jam ${rest} menit`;
});

/* How many times the student may take the quiz, and which attempt this is. */
// Mode pewawancara has no limit: one questionnaire for every candidate.
const maxAttempts = computed<number | null>(() =>
    isInterview.value ? null : (props.attempts?.max ?? (props.quizForm.settings.limitOneResponse ? 1 : null)),
);
const attemptNumber = computed<number>(() => (props.attempts?.used ?? 0) + 1);
// After handing this attempt in: the attempts still left (null: no limit).
const attemptsLeftAfterThis = computed<number | null>(() => (maxAttempts.value === null ? null : Math.max(0, maxAttempts.value - attemptNumber.value)));

/** Mode pewawancara: the interviewer starts the interview of a candidate, not an exam of their own. */
const startButtonLabel = computed<string>(() => (isInterview.value ? 'Mulai Wawancara' : 'Kerjakan Sekarang'));

/** Rules shown before the exam starts, derived from how the teacher configured the quiz. */
const examRules = computed<string[]>(() => {
    const settings = props.quizForm.settings;
    const rules = [
        isInterview.value
            ? `Tulis data calon di atas, lalu tekan "${startButtonLabel.value}". Satu isian untuk satu calon; setelah dikirim, isian berikutnya untuk calon lain.`
            : 'Baca setiap soal dengan teliti dan kerjakan secara mandiri.',
    ];

    if (requiresExamToken.value) {
        rules.push(`Ketik token ${EXAM_TOKEN_LENGTH} huruf yang ditampilkan pengawas di kolom Token, lalu tekan "${startButtonLabel.value}". Token berganti berkala.`);
    }

    rules.push(
        examTimeLimitMinutes.value
            ? `Waktu ${examDurationLabel.value} mulai berjalan saat Anda menekan "${startButtonLabel.value}" dan tetap berjalan walau halaman ditutup. Jawaban terkirim otomatis ketika waktu habis.`
            : 'Tidak ada batas waktu. Setelah selesai, tekan "Kirim Jawaban" agar jawaban tercatat.',
    );

    // Marking answers to look at again is for students checking their own work.
    if (canMarkDoubt.value && !isInterview.value) {
        rules.push(
            'Belum yakin dengan jawaban? Tekan "Ragu-ragu" pada soal itu: nomornya menjadi kuning di panel Nomor Soal agar mudah diperiksa lagi. Tandai dengan jujur, karena guru memakainya untuk melihat bagian yang belum dipahami.',
        );
    }

    if (examRequiredCount.value > 0) {
        rules.push(`Soal bertanda * wajib dijawab (${examRequiredCount.value} soal) sebelum jawaban dapat dikirim.`);
    }

    if (isLockOnBlurEnabled.value) {
        rules.push('Jangan berpindah tab, membuka aplikasi lain, atau meminimalkan browser. Ujian akan terkunci dan hanya dapat dibuka oleh pengawas.');
    }

    if (!settings.disableRespondentAutosave) {
        rules.push('Jawaban tersimpan otomatis. Jika koneksi Wi-Fi terputus, tetap lanjutkan: jawaban dikirim begitu koneksi pulih.');
    }

    const questionsPerPage = Number(settings.questionsPerPage);
    const sectionCount = props.examSummary?.sectionCount ?? 0;
    const pageCount = sectionCount > 1 ? sectionCount : questionsPerPage > 0 ? Math.ceil(examQuestionCount.value / questionsPerPage) : 1;
    rules.push(
        sectionCount > 1 && props.examSummary?.branches
            ? `Ujian terdiri dari ${sectionCount} bagian. Bagian yang Anda kerjakan bisa berbeda sesuai jawaban Anda; soal di bagian yang terlewati tidak dihitung. Tekan "Selanjutnya" untuk ke bagian berikutnya.`
            : sectionCount > 1
            ? `Ujian terdiri dari ${sectionCount} bagian. Tekan "Selanjutnya" untuk ke bagian selanjutnya, atau gunakan panel Nomor Soal.`
            : pageCount > 1
              ? `Soal dibagi ke dalam ${pageCount} halaman. Gunakan panel Nomor Soal untuk berpindah soal.`
              : 'Gunakan panel Nomor Soal untuk melompat ke soal mana pun.',
    );

    if (maxAttempts.value === 1) {
        rules.push('Jawaban hanya dapat dikirim satu kali, jadi periksa kembali sebelum mengirim.');
    } else if (maxAttempts.value) {
        rules.push(
            `Kesempatan mengerjakan ${maxAttempts.value} kali; ini percobaan ke-${attemptNumber.value}. Jawaban dan nilai setiap percobaan tetap tersimpan.`,
        );
    }

    return rules;
});

onMounted(() => {
    window.addEventListener('online', updateOnlineStatus);
    window.addEventListener('offline', updateOnlineStatus);
    window.addEventListener('pagehide', sendPendingWorkOnPageHide);
    document.addEventListener('visibilitychange', flushDraftWhenHidden);
    serverDraftRetryInterval = setInterval(() => {
        if (hasUnsyncedDraft && !serverDraftTimer) {
            syncDraftToServer();
        }
    }, SERVER_DRAFT_RETRY_INTERVAL_MS);

    if (!props.accessRestricted && hasExamStarted.value) {
        beginExam(props.quizForm.questions);
    }
});

onUnmounted(() => {
    window.removeEventListener('online', updateOnlineStatus);
    window.removeEventListener('offline', updateOnlineStatus);
    window.removeEventListener('pagehide', sendPendingWorkOnPageHide);
    if (submissionRetryTimer) {
        clearTimeout(submissionRetryTimer);
    }
    document.removeEventListener('visibilitychange', flushDraftWhenHidden);
    if (serverDraftRetryInterval) {
        clearInterval(serverDraftRetryInterval);
    }
    if (serverDraftTimer) {
        clearTimeout(serverDraftTimer);
    }
    if (serverPingTimer) {
        clearTimeout(serverPingTimer);
    }
    stopLockWatch();
    if (timerInterval) {
        clearInterval(timerInterval);
    }
});

const getYoutubeEmbedUrl = (url: string): string | undefined => {
    if (!url) {
        return undefined;
    }
    const regExp = /^.*(youtu.be\/|v\/|u\/\w\/|embed\/|watch\?v=|\&v=)([^#\&\?]*).*/;
    const match = url.match(regExp);
    return match && match[2].length === 11 ? `https://www.youtube.com/embed/${match[2]}` : undefined;
};

const perPage = computed<number>(() => {
    const val = props.quizForm.settings?.questionsPerPage;
    if (!val || val === 'all') {
        return 0;
    }
    const parsed = parseInt(String(val), 10);
    return isNaN(parsed) || parsed <= 0 ? 0 : parsed;
});

/*
 * Pages, like in Google Forms: with sections every section is a page, its title and description on
 * top; without, the questions-per-page setting. Sections and "title and description" items are text
 * only: never numbered, answered or counted.
 */
// Desainer Form add-on: the exam's design on every part of the page.
const design = computed<FormDesign | null>(() => (props.quizForm.design ? withDesignDefaults(props.quizForm.design) : null));
const designVars = computed(() => (design.value ? designVariables(design.value) : undefined));
const themeClass = computed(() => (design.value ? 'af-accent-bg' : (props.quizForm.settings.themeColorClass ?? 'bg-indigo-600')));
useDesignCss(design);

const isContentItem = (question: Question) => CONTENT_ITEM_TYPES.includes(question.type as (typeof CONTENT_ITEM_TYPES)[number]);
const hasSections = computed<boolean>(() => displayQuestions.value.some((question) => question.type === 'Section'));

/*
 * The student's way through the sections, like in Google Forms: a section leads to the next one, to
 * another, or to the end, and a question may decide by its answer. The way follows the answers given
 * so far; only the questions on it are counted, required and sent.
 */
const sectionsOfExam = computed(() => flowSections(displayQuestions.value));
const pathKeys = computed<number[]>(() =>
    hasSections.value ? sectionPath(displayQuestions.value, props.quizForm.settings?.firstSectionGoTo, answers.value) : [],
);
const onPathIds = computed<Set<number> | null>(() => {
    if (!hasSections.value) {
        return null;
    }
    const keys = new Set(pathKeys.value);
    return new Set(sectionsOfExam.value.filter((section) => keys.has(section.key)).flatMap((section) => section.items.map((item) => item.id)));
});
const isOnPath = (question: Question): boolean => onPathIds.value === null || onPathIds.value.has(question.id);
const answerableQuestions = computed<Question[]>(() => displayQuestions.value.filter((question) => !isContentItem(question) && isOnPath(question)));
/** The answers (and "Ragu-ragu" marks) of the questions on the student's way only. */
const isScoreEntryQuestion = (question: Question): boolean => Array.isArray(question.scoreMaxima) && question.scoreMaxima.length > 0;
const hasScoreEntry = computed<boolean>(() => displayQuestions.value.some(isScoreEntryQuestion));
const typedScoreOf = (question: Question, option: string): string => typedScores.value[String(question.id)]?.[option] ?? '';
const setTypedScore = (question: Question, option: string, value: string) => {
    const id = String(question.id);
    typedScores.value = { ...typedScores.value, [id]: { ...(typedScores.value[id] ?? {}), [option]: value } };
};
/** The choices made in a question whose scores are typed, each with its maximum. */
const choicesMadeOf = (question: Question): { option: string; maximum: number }[] => {
    const answer = answers.value[question.id];
    const chosen: unknown[] = question.type === 'Checkboxes' ? (Array.isArray(answer) ? answer : []) : [answer];

    return question.options
        .map((option, index) => ({ option, maximum: question.scoreMaxima?.[index] ?? 0 }))
        .filter(({ option }) => chosen.includes(option));
};
const isTypedScoreValid = (value: string, maximum: number): boolean => {
    const text = value.trim().replace(',', '.');

    return /^\d+(\.\d+)?$/.test(text) && Number(text) <= maximum;
};
/** The typed scores of the choices made, as handed in (the server reads a decimal comma too). */
const scoresPayload = (): Record<string, Record<string, string>> =>
    Object.fromEntries(
        displayQuestions.value
            .filter(isScoreEntryQuestion)
            .map((question) => [String(question.id), Object.fromEntries(choicesMadeOf(question).map(({ option }) => [option, typedScoreOf(question, option)]))])
            .filter(([, choices]) => Object.keys(choices).length > 0),
    );

const answersOnPath = (): Record<number, any> =>
    onPathIds.value === null ? answers.value : Object.fromEntries(Object.entries(answers.value).filter(([id]) => onPathIds.value!.has(Number(id))));
const doubtsOnPath = (): string[] => (onPathIds.value === null ? doubtfulIds.value : doubtfulIds.value.filter((id) => onPathIds.value!.has(Number(id))));

const pages = computed<Question[][]>(() => {
    const items = displayQuestions.value;

    if (hasSections.value) {
        const result: Question[][] = [[]];
        for (const item of items) {
            if (item.type === 'Section' && result[result.length - 1].length > 0) {
                result.push([]);
            }
            result[result.length - 1].push(item);
        }
        return result;
    }

    if (perPage.value > 0) {
        // A "title and description" item goes with the question after it.
        const result: Question[][] = [];
        let page: Question[] = [];
        let pending: Question[] = [];
        let count = 0;
        for (const item of items) {
            if (isContentItem(item)) {
                pending.push(item);
                continue;
            }
            if (count === perPage.value) {
                result.push(page);
                page = [];
                count = 0;
            }
            page.push(...pending, item);
            pending = [];
            count++;
        }
        page.push(...pending);
        result.push(page);
        return result;
    }

    return [items];
});

const isPaginated = computed<boolean>(() => pages.value.length > 1);

const currentPage = ref(1);

const totalPages = computed<number>(() => pages.value.length);

const currentPagedQuestions = computed<Question[]>(() => pages.value[currentPage.value - 1] ?? []);

/** The pages on the student's way, in order (every page without sections). */
const pathPages = computed<number[]>(() =>
    hasSections.value
        ? pathKeys.value.map((key) => sectionsOfExam.value.findIndex((section) => section.key === key) + 1).filter((page) => page > 0)
        : Array.from({ length: pages.value.length }, (_, index) => index + 1),
);
/** Where the current page is on the way (0 is the first). */
const pathPosition = computed<number>(() => Math.max(0, pathPages.value.indexOf(currentPage.value)));
/** The last page on the way: "Kirim Jawaban" instead of "Selanjutnya". */
const isLastPageOnPath = computed<boolean>(() => pathPages.value.indexOf(currentPage.value) >= pathPages.value.length - 1);

/** The page an item is on (1 is the first). */
const pageOf = (itemId: number): number => Math.max(1, pages.value.findIndex((page) => page.some((item) => item.id === itemId)) + 1);

const totalQuestionsCount = computed<number>(() => answerableQuestions.value.length);

const isQuestionAnswered = (question: Question): boolean => {
    const ans = answers.value[question.id];
    if (ans === undefined || ans === null || ans === '') {
        return false;
    }
    if (Array.isArray(ans)) {
        return ans.length > 0;
    }
    if (typeof ans === 'object') {
        return Object.keys(ans).length > 0;
    }
    return true;
};

const totalAnsweredCount = computed<number>(() => {
    return answerableQuestions.value.filter((q) => isQuestionAnswered(q)).length;
});

const unansweredRequiredQuestions = computed<Question[]>(() => {
    return answerableQuestions.value.filter((q) => q.required && !isQuestionAnswered(q));
});

/** Mode pewawancara: questions with a choice made whose score is missing or out of range. */
const questionsMissingScores = computed<Question[]>(() =>
    answerableQuestions.value.filter(
        (question) => isScoreEntryQuestion(question) && choicesMadeOf(question).some(({ option, maximum }) => !isTypedScoreValid(typedScoreOf(question, option), maximum)),
    ),
);

/*
 * Floating question navigator. On wide screens it is docked beside the questions (left by default,
 * movable to the right) and stays in view while scrolling; on small screens it opens as a drawer
 * from a floating button. Side and open state are remembered on this device.
 */
const QUESTION_NAV_PREFERENCE_KEY = 'alsen_question_nav';
const DESKTOP_MEDIA_QUERY = '(min-width: 1024px)';

type QuestionNavSide = 'left' | 'right';

const questionNavSide = ref<QuestionNavSide>('left');
const isQuestionNavPinnedOpen = ref(true);
const isQuestionDrawerOpen = ref(false);
const isDesktopViewport = ref(true);
const activeQuestionId = ref<number | null>(null);
let desktopMediaQuery: MediaQueryList | null = null;
let questionCardObserver: IntersectionObserver | null = null;

const isQuestionNavAvailable = computed<boolean>(
    () => !props.accessRestricted && !isSubmitted.value && displayQuestions.value.length > 0,
);

const isQuestionNavOpen = computed<boolean>(() =>
    isDesktopViewport.value ? isQuestionNavPinnedOpen.value : isQuestionDrawerOpen.value,
);

const hasCountdownTimer = computed<boolean>(
    () =>
        Boolean(props.quizForm.settings.timeLimit && props.quizForm.settings.timeLimit > 0) &&
        !props.accessRestricted &&
        hasExamStarted.value &&
        !isSubmitted.value,
);

/** Keep the docked navigator below the countdown timer, which sits in the top-right corner. */
const questionNavTopClass = computed<string>(() =>
    hasCountdownTimer.value && questionNavSide.value === 'right' ? 'lg:top-28' : 'lg:top-16',
);

const loadQuestionNavPreference = () => {
    try {
        const saved = JSON.parse(localStorage.getItem(QUESTION_NAV_PREFERENCE_KEY) || '{}');
        if (saved.side === 'left' || saved.side === 'right') {
            questionNavSide.value = saved.side;
        }
        if (typeof saved.open === 'boolean') {
            isQuestionNavPinnedOpen.value = saved.open;
        }
    } catch {
        // Storage can be unavailable (private mode, blocked site data); defaults are fine.
    }
};

const saveQuestionNavPreference = () => {
    try {
        localStorage.setItem(
            QUESTION_NAV_PREFERENCE_KEY,
            JSON.stringify({ side: questionNavSide.value, open: isQuestionNavPinnedOpen.value }),
        );
    } catch {
        // Not critical: the navigator simply starts with its defaults next time.
    }
};

const setQuestionNavOpen = (open: boolean) => {
    if (isDesktopViewport.value) {
        isQuestionNavPinnedOpen.value = open;
        saveQuestionNavPreference();
        return;
    }
    isQuestionDrawerOpen.value = open;
};

const toggleQuestionNavSide = () => {
    questionNavSide.value = questionNavSide.value === 'left' ? 'right' : 'left';
    saveQuestionNavPreference();
};

const onViewportChange = (event: MediaQueryListEvent) => {
    isDesktopViewport.value = event.matches;
    isQuestionDrawerOpen.value = false;
};

const onQuestionNavKeydown = (event: KeyboardEvent) => {
    if (event.key === 'Escape' && isQuestionDrawerOpen.value) {
        isQuestionDrawerOpen.value = false;
    }
};

/** Highlight the question the student is currently reading. */
const observeQuestionCards = () => {
    questionCardObserver?.disconnect();
    if (typeof IntersectionObserver === 'undefined') {
        return;
    }

    questionCardObserver = new IntersectionObserver(
        (entries) => {
            for (const entry of entries) {
                if (entry.isIntersecting) {
                    activeQuestionId.value = Number((entry.target as HTMLElement).dataset.questionId);
                }
            }
        },
        { rootMargin: '-30% 0px -65% 0px' },
    );

    document.querySelectorAll<HTMLElement>('[data-question-id]').forEach((card) => questionCardObserver?.observe(card));
};

watch([currentPagedQuestions, isSubmitted], observeQuestionCards, { flush: 'post' });

onMounted(() => {
    loadQuestionNavPreference();
    if (typeof window.matchMedia === 'function') {
        desktopMediaQuery = window.matchMedia(DESKTOP_MEDIA_QUERY);
        isDesktopViewport.value = desktopMediaQuery.matches;
        desktopMediaQuery.addEventListener('change', onViewportChange);
    }
    window.addEventListener('keydown', onQuestionNavKeydown);
});

onUnmounted(() => {
    desktopMediaQuery?.removeEventListener('change', onViewportChange);
    window.removeEventListener('keydown', onQuestionNavKeydown);
    questionCardObserver?.disconnect();
});

const getQuestionNumber = (questionId: number): number => {
    const idx = answerableQuestions.value.findIndex((q) => q.id === questionId);
    return idx >= 0 ? idx + 1 : 1;
};

/** The numbers of the first and last question on the current page. */
const currentPageRange = computed<[number, number] | null>(() => {
    const questions = currentPagedQuestions.value.filter((question) => !isContentItem(question));
    return questions.length ? [getQuestionNumber(questions[0].id), getQuestionNumber(questions[questions.length - 1].id)] : null;
});

const scrollToQuizTop = () => {
    window.scrollTo({ top: 0, behavior: 'smooth' });
};

const nextPage = () => {
    const at = pathPages.value.indexOf(currentPage.value);
    // A page off the way (an answer just changed it) goes on to the next page that is on it.
    const next = at >= 0 ? pathPages.value[at + 1] : pathPages.value.find((page) => page > currentPage.value);
    if (next !== undefined) {
        currentPage.value = next;
        scrollToQuizTop();
    }
};

const prevPage = () => {
    const at = pathPages.value.indexOf(currentPage.value);
    const previous = at > 0 ? pathPages.value[at - 1] : [...pathPages.value].reverse().find((page) => page < currentPage.value);
    if (previous !== undefined) {
        currentPage.value = previous;
        scrollToQuizTop();
    }
};

const goToQuestion = (questionId: number) => {
    const idx = displayQuestions.value.findIndex((q) => q.id === questionId);
    if (idx < 0) {
        return;
    }

    if (isPaginated.value) {
        currentPage.value = pageOf(questionId);
    }

    activeQuestionId.value = questionId;
    isQuestionDrawerOpen.value = false;

    nextTick(() => {
        const el = document.getElementById(`question-card-${questionId}`);
        if (el) {
            el.scrollIntoView({ behavior: 'smooth', block: 'center' });
        }
    });
};

const goToFirstMissingScore = () => {
    if (questionsMissingScores.value.length > 0) {
        showSubmitConfirmModal.value = false;
        goToQuestion(questionsMissingScores.value[0].id);
    }
};

const goToFirstUnansweredRequired = () => {
    if (unansweredRequiredQuestions.value.length === 0) {
        return;
    }
    const target = unansweredRequiredQuestions.value[0];
    showSubmitConfirmModal.value = false;
    goToQuestion(target.id);
};

const canMarkDoubt = computed<boolean>(() => props.quizForm.settings.isQuiz !== false);
const isDoubtful = (question: Question) => doubtfulIds.value.includes(String(question.id));
const doubtfulQuestions = computed<Question[]>(() => answerableQuestions.value.filter((question) => isDoubtful(question)));

const toggleDoubt = (question: Question) => {
    // While locked the attempt stays as it was when the student left.
    if (isLocked.value || isSubmitted.value || isSubmitting.value) {
        return;
    }
    const id = String(question.id);
    doubtfulIds.value = isDoubtful(question) ? doubtfulIds.value.filter((doubtful) => doubtful !== id) : [...doubtfulIds.value, id];
};

watch(doubtfulIds, (ids) => {
    if (isSubmitted.value) {
        return;
    }
    try {
        localStorage.setItem(doubtsKey, JSON.stringify(ids));
    } catch {
        // ignore storage error
    }
    hasUnsyncedDraft = true;
    scheduleServerDraftSync();
});

const goToFirstDoubtful = () => {
    const target = doubtfulQuestions.value[0];
    if (!target) {
        return;
    }
    showSubmitConfirmModal.value = false;
    goToQuestion(target.id);
};

/*
 * "File upload" questions: photos of work on paper, documents. Each file goes to the server at
 * once; the answer is the list of files, saved with the draft and handed in with the answers.
 */
const ANSWER_FILE_ACCEPT = 'image/*,.jpg,.jpeg,.png,.webp,.gif,.heic,.heif,.pdf,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.odt,.ods,.odp,.txt';
const MAX_ANSWER_FILES = 5;
type AnswerFileValue = { id: string; name: string; size: number; type: string | null; duration?: number };
const maxUploadMb = computed<number>(() => {
    const limit = Number(props.quizForm.settings.maxUploadSize);
    return limit >= 1 ? Math.min(40, limit) : 10;
});
const uploadProgress = reactive<Record<string, number>>({});
const uploadErrors = reactive<Record<string, string>>({});
const filesOf = (question: Question): AnswerFileValue[] => (Array.isArray(answers.value[question.id]) ? answers.value[question.id] : []);
const isUploadingFor = (question: Question) => uploadProgress[question.id] !== undefined;
const formatFileSize = (bytes: number) => (bytes >= 1048576 ? `${(bytes / 1048576).toFixed(1)} MB` : `${Math.max(1, Math.round(bytes / 1024))} KB`);

/** Sends one file (or recording) of a question to the server; null when it did not get there. */
const sendAnswerFile = async (question: Question, file: File): Promise<AnswerFileValue | null> => {
    if (!props.session?.token) {
        return null;
    }
    const body = new FormData();
    body.append('session_token', props.session.token);
    body.append('question_id', String(question.id));
    body.append('file', file);
    uploadProgress[question.id] = 0;
    try {
        const response = await axios.post(`/forms/${props.quizForm.slug}/answer-files`, body, {
            timeout: 180000,
            onUploadProgress: (progress) => {
                if (progress.total) {
                    uploadProgress[question.id] = Math.round((progress.loaded / progress.total) * 100);
                }
            },
        });
        markServerReachable(true);

        return response.data.file as AnswerFileValue;
    } catch (error: any) {
        if (error?.response?.status === 419) {
            await refreshCsrfToken();
        }
        const data = error?.response?.data;
        uploadErrors[question.id] =
            data?.errors?.file?.[0] ??
            data?.message ??
            (isNetworkFailure(error) ? 'Belum terkirim: periksa koneksi Wi-Fi, lalu coba lagi.' : 'Belum terkirim. Coba lagi.');

        return null;
    } finally {
        delete uploadProgress[question.id];
    }
};

const uploadAnswerFiles = async (question: Question, event: Event) => {
    const input = event.target as HTMLInputElement;
    const picked = Array.from(input.files ?? []);
    input.value = '';
    if (!picked.length || isLocked.value || isSubmitted.value || !props.session?.token) {
        return;
    }
    uploadErrors[question.id] = '';

    for (const file of picked) {
        if (filesOf(question).length >= MAX_ANSWER_FILES) {
            uploadErrors[question.id] = `Paling banyak ${MAX_ANSWER_FILES} berkas per soal.`;
            break;
        }
        if (file.size > maxUploadMb.value * 1024 * 1024) {
            uploadErrors[question.id] = `${file.name} terlalu besar: paling besar ${maxUploadMb.value} MB.`;
            continue;
        }

        const sent = await sendAnswerFile(question, file);
        if (sent) {
            answers.value = { ...answers.value, [question.id]: [...filesOf(question), sent] };
        }
    }
};

/*
 * "Voice answer" questions (Jawaban Suara), like the speaking part of a TOEFL test: the student
 * records (or picks a sound file); the recording goes to the server at once, where it is
 * compressed, and is the answer. Recording again replaces it. Until the page is left the student
 * can listen to it from the device itself, without loading it again.
 */
const MAX_VOICE_MB = 20;
const voicePreviews = reactive<Record<string, string>>({});
const reRecording = reactive<Record<string, boolean>>({});
const voiceAnswerOf = (question: Question): AnswerFileValue | null => filesOf(question)[0] ?? null;

const submitVoiceAnswer = async (question: Question, file: File) => {
    if (isLocked.value || isSubmitted.value || !props.session?.token) {
        return;
    }
    uploadErrors[question.id] = '';
    if (file.size > Math.max(MAX_VOICE_MB, maxUploadMb.value) * 1024 * 1024) {
        uploadErrors[question.id] = `Rekaman terlalu besar: paling besar ${Math.max(MAX_VOICE_MB, maxUploadMb.value)} MB.`;
        return;
    }

    const sent = await sendAnswerFile(question, file);
    if (!sent) {
        return;
    }
    if (voicePreviews[question.id]) {
        URL.revokeObjectURL(voicePreviews[question.id]);
    }
    voicePreviews[question.id] = URL.createObjectURL(file);
    reRecording[question.id] = false;
    answers.value = { ...answers.value, [question.id]: [sent] };
};

onUnmounted(() => Object.values(voicePreviews).forEach((url) => URL.revokeObjectURL(url)));

/** Batas putar: counted per attempt, so a reload does not give the plays back. */
const mediaPlayKey = (question: Question, index: number) => `${props.quizForm.id}_${props.session?.token ?? 'tamu'}:${question.id}:${index}`;

const removeAnswerFile = (question: Question, fileId: string) => {
    if (isLocked.value || isSubmitted.value) {
        return;
    }
    const remaining = filesOf(question).filter((file) => file.id !== fileId);
    const next = { ...answers.value };
    if (remaining.length) {
        next[question.id] = remaining;
    } else {
        delete next[question.id];
    }
    answers.value = next;
};

const showSubmitConfirmModal = ref(false);

/* Jadwal ujian: until the exam opens the page counts down, then loads the exam. */
const opensIn = ref<number | null>(null);
const opensInLabel = computed(() => {
    if (opensIn.value === null) {
        return '';
    }
    const seconds = Math.ceil(opensIn.value / 1000);
    const days = Math.floor(seconds / 86400);
    const rest = seconds % 86400;
    const pad = (value: number) => String(value).padStart(2, '0');
    const clock = `${pad(Math.floor(rest / 3600))}:${pad(Math.floor((rest % 3600) / 60))}:${pad(rest % 60)}`;
    return days > 0 ? `${days} hari ${clock}` : clock;
});
if (props.opensAt) {
    const offset = props.serverTime ? new Date(props.serverTime).getTime() - Date.now() : 0;
    const tick = () => {
        const remaining = new Date(props.opensAt as string).getTime() - (Date.now() + offset);
        opensIn.value = Math.max(0, remaining);
        if (remaining <= 0) {
            window.location.reload();
        } else {
            setTimeout(tick, 1000);
        }
    };
    onMounted(tick);
}
const canSeeResults = computed<boolean>(() => Boolean(props.quizForm.resultsUrl && props.quizForm.settings.showResultsSummary));

const openSubmitConfirmation = () => {
    if (identityEditable.value && !validateIdentity()) {
        if (isPaginated.value) {
            currentPage.value = 1;
        }
        nextTick(() => document.getElementById('respondent-identity')?.scrollIntoView({ behavior: 'smooth', block: 'center' }));
        return;
    }

    if (!asksIdentity.value && props.quizForm.settings.collectEmail && (!email.value || !email.value.trim())) {
        validationErrors.value[0] = 'Silakan isi alamat email Anda terlebih dahulu.';
        if (isPaginated.value) {
            currentPage.value = 1;
        }
        window.scrollTo({ top: 0, behavior: 'smooth' });
        return;
    }

    validateForm();
    showSubmitConfirmModal.value = true;
};

const confirmAndSubmit = () => {
    if (unansweredRequiredQuestions.value.length > 0 || questionsMissingScores.value.length > 0) {
        return;
    }
    showSubmitConfirmModal.value = false;
    submitResponse();
};

const autoResizePublicTextarea = (event: Event) => {
    const el = event.target as HTMLTextAreaElement;
    if (!el) return;
    el.style.height = 'auto';
    el.style.height = `${Math.max(el.scrollHeight, 112)}px`;
};

const handleShiftEnterKeydown = (event: KeyboardEvent) => {
    if (event.key === 'Enter' && event.shiftKey) {
        setTimeout(() => {
            const el = event.target as HTMLTextAreaElement;
            if (el) {
                el.style.height = 'auto';
                el.style.height = `${Math.max(el.scrollHeight, 112)}px`;
            }
        }, 0);
    }
};

const progress = computed(() => {
    if (!answerableQuestions.value.length) {
        return 0;
    }
    const answeredCount = answerableQuestions.value.filter((q) => {
        const ans = answers.value[q.id];
        if (Array.isArray(ans)) {
            return ans.length > 0;
        }
        return ans !== undefined && ans !== '';
    }).length;
    return Math.round((answeredCount / answerableQuestions.value.length) * 100);
});

const toggleCheckbox = (questionId: number, option: string) => {
    if (!Array.isArray(answers.value[questionId])) {
        answers.value[questionId] = [];
    }
    const idx = answers.value[questionId].indexOf(option);
    if (idx >= 0) {
        answers.value[questionId].splice(idx, 1);
    } else {
        answers.value[questionId].push(option);
    }
};

const isCheckboxChecked = (questionId: number, option: string) => {
    return Array.isArray(answers.value[questionId]) && answers.value[questionId].includes(option);
};

const isOptionSelected = (question: Question, option: string): boolean =>
    question.type === 'Checkboxes' ? isCheckboxChecked(question.id, option) : answers.value[question.id] === option;

const isGridCellSelected = (question: Question, rowIndex: number, colIndex: number): boolean => {
    const rowAnswer = answers.value[question.id]?.[rowIndex];

    return question.type === 'Tick box grid' ? Array.isArray(rowAnswer) && rowAnswer.includes(colIndex) : rowAnswer === colIndex;
};

/** Letters shown before the choices, in the order they appear. */
const optionLetter = (index: number): string => String.fromCharCode(65 + index);

/** Teachers often type "1." before a question; the card already shows "Soal 1", so the typed number is dropped. */
const questionText = (title: string): string => (title ?? '').replace(/^\s*\d{1,3}\s*[.)]\s+/, '');

const validationErrors = ref<Record<number, string>>({});

const validateForm = (): boolean => {
    validationErrors.value = {};
    let isValid = true;

    // Only the questions on the student's way through the sections are required.
    answerableQuestions.value.forEach((q) => {
        if (!q.required) {
            return;
        }

        const ans = answers.value[q.id];

        if (q.type === 'Multiple-choice grid' || q.type === 'Tick box grid') {
            const rows = q.rows || [];
            const rowAnswers = ans || {};
            const missingRows = (rows as string[]).filter((row: string, rIndex: number) => {
                const rowAns = rowAnswers[rIndex];
                if (Array.isArray(rowAns)) {
                    return rowAns.length === 0;
                }
                return rowAns === undefined || rowAns === '';
            });

            if (missingRows.length > 0) {
                validationErrors.value[q.id] = 'Pertanyaan ini memerlukan satu tanggapan di setiap baris.';
                isValid = false;
            }
        } else if (q.type === 'Checkboxes') {
            if (!Array.isArray(ans) || ans.length === 0) {
                validationErrors.value[q.id] = 'Pertanyaan ini wajib diisi.';
                isValid = false;
            }
        } else {
            if (ans === undefined || ans === '' || ans === null) {
                validationErrors.value[q.id] = 'Pertanyaan ini wajib diisi.';
                isValid = false;
            }
        }
    });

    return isValid;
};

const selectGridAnswer = (questionId: number, rowIndex: number, colIndex: number, mode: 'single' | 'multiple') => {
    if (!answers.value[questionId] || typeof answers.value[questionId] !== 'object' || Array.isArray(answers.value[questionId])) {
        answers.value[questionId] = {};
    }
    if (mode === 'single') {
        answers.value[questionId][rowIndex] = colIndex;
    } else {
        if (!Array.isArray(answers.value[questionId][rowIndex])) {
            answers.value[questionId][rowIndex] = [];
        }
        const idx = answers.value[questionId][rowIndex].indexOf(colIndex);
        if (idx >= 0) {
            answers.value[questionId][rowIndex].splice(idx, 1);
        } else {
            answers.value[questionId][rowIndex].push(colIndex);
        }
    }
};

/**
 * Map server-side validation errors (answers.{id}) onto the question cards.
 */
const applyValidationErrors = (errors?: Record<string, string[] | string>) => {
    if (!errors) {
        return;
    }
    const mapped: Record<number, string> = {};
    for (const [key, messages] of Object.entries(errors)) {
        const message = Array.isArray(messages) ? messages[0] : messages;
        const match = key.match(/^answers\.(\d+)$/);
        if (match) {
            mapped[Number(match[1])] = message;
        } else if (key === 'email') {
            mapped[0] = message;
        }
    }
    validationErrors.value = { ...validationErrors.value, ...mapped };
};

/**
 * Reload the page in the background so the browser receives a fresh CSRF cookie (HTTP 419).
 */
const refreshCsrfToken = async () => {
    try {
        await axios.get(window.location.pathname, { timeout: REQUEST_TIMEOUT_MS, headers: { Accept: 'text/html' } });
    } catch {
        // the next attempt reports the problem
    }
};

const markSubmitted = () => {
    isSubmitted.value = true;
    pendingSubmission.value = null;
    submissionError.value = '';
    clearDraft();
    stopLockWatch();
    forgetPendingLock();
    unlockQuiz();
    localStorage.removeItem(`form_start_time_${props.quizForm.id}`);
    window.scrollTo({ top: 0, behavior: 'smooth' });
};

/**
 * Send the answers with a timeout and automatic retries. On weak Wi-Fi the answers stay on the
 * device (and in the server draft) and are sent again as soon as the server is reachable.
 */
const sendAnswers = async (isTimeout: boolean) => {
    if (isSubmitted.value || isSubmitting.value) {
        return;
    }
    isSubmitting.value = true;
    submissionError.value = '';
    pendingSubmission.value = { isTimeout, autoRetry: true };
    if (submissionRetryTimer) {
        clearTimeout(submissionRetryTimer);
        submissionRetryTimer = null;
    }
    if (serverDraftTimer) {
        clearTimeout(serverDraftTimer);
        serverDraftTimer = null;
    }

    try {
        for (let attempt = 1; attempt <= MAX_SUBMIT_ATTEMPTS; attempt++) {
            // The teacher gave extra time while this hand-in was being retried: the student continues.
            if (isTimeout && examRemainingMs() > 0) {
                withdrawTimeoutHandIn();
                return;
            }
            try {
                submitTries++;
                const response = await axios.post(props.quizForm.submitUrl, submissionPayload(isTimeout), {
                    headers: { Accept: 'application/json' },
                    timeout: SUBMIT_TIMEOUT_MS,
                });
                submissionReceipt.value = typeof response.data?.receipt === 'string' ? response.data.receipt : null;
                markServerReachable(true);
                markSubmitted();
                return;
            } catch (error: any) {
                const status: number | undefined = error?.response?.status;

                // The teacher gave extra time this page had not heard of yet: nothing was handed in.
                if (status === 409 && isTimeout && error.response.data?.extra_time && error.response.data?.expires_at) {
                    markServerReachable(true);
                    applyExamEnd(error.response.data.expires_at, error.response.data.server_time);
                    if (!pendingSubmission.value) {
                        return;
                    }
                }

                if (status === 422) {
                    pendingSubmission.value = null;
                    applyValidationErrors(error.response.data?.errors);
                    if (applyIdentityErrors(error.response.data?.errors)) {
                        identityLocked.value = false;
                    }
                    submissionError.value = error.response.data?.message || 'Masih ada jawaban yang belum valid. Periksa kembali soal yang ditandai.';
                    return;
                }

                if (status === 403 || status === 404) {
                    pendingSubmission.value = { isTimeout, autoRetry: false };
                    submissionError.value =
                        (error.response.data?.message || 'Jawaban tidak dapat dikirim.') +
                        ' Jawaban Anda tetap tersimpan. Hubungi pengawas, atau masuk ulang lalu buka kembali ujian ini.';
                    return;
                }

                if (isNetworkFailure(error)) {
                    markServerReachable(false);
                }

                if (status === 419) {
                    await refreshCsrfToken();
                }

                if (attempt === MAX_SUBMIT_ATTEMPTS) {
                    break;
                }

                submissionNotice.value = `Koneksi ke server lambat atau terputus. Mengirim ulang otomatis (percobaan ${attempt + 1} dari ${MAX_SUBMIT_ATTEMPTS})...`;
                const retryAfterSeconds = Number(error?.response?.headers?.['retry-after']);
                await wait(status === 429 && retryAfterSeconds > 0 ? retryAfterSeconds * 1000 : retryDelay(attempt));
            }
        }

        submissionError.value = isTimeout
            ? 'Waktu pengerjaan telah habis, tetapi jawaban belum terkirim karena kendala jaringan. Jawaban tetap tersimpan dan terus dikirim ulang otomatis sampai berhasil, atau klik tombol "Coba Kirim Ulang Jawaban" di bawah.'
            : 'Koneksi intranet terputus atau lambat saat mengirim jawaban. Tenang, jawaban Anda tetap tersimpan aman dan terus dikirim ulang otomatis sampai berhasil, atau klik tombol "Coba Kirim Ulang Jawaban Sekarang" di bawah.';
        scheduleSubmissionRetry();
    } finally {
        submissionNotice.value = '';
        isSubmitting.value = false;
    }
};

let submissionRetryTimer: ReturnType<typeof setTimeout> | null = null;

/** Keep trying a submission that did not get through (weak Wi-Fi, a busy or restarting server) until it does. */
const scheduleSubmissionRetry = () => {
    if (submissionRetryTimer) {
        clearTimeout(submissionRetryTimer);
    }
    submissionRetryTimer = setTimeout(() => {
        submissionRetryTimer = null;
        if (pendingSubmission.value?.autoRetry && !isSubmitted.value && !isSubmitting.value) {
            void sendAnswers(pendingSubmission.value.isTimeout);
        }
    }, SUBMIT_RETRY_INTERVAL_MS);
};

// Every try of handing in on this page, for the exam's delivery figures (a repeated one is recognised by its session).
let submitTries = 0;
// The receipt of the stored answers ("7F3A-9C21"): the student can show it if the answers are questioned.
const submissionReceipt = ref<string | null>(null);

/** The body of a submission: the same answers for every try (a repeated one is recognised by its session). */
const submissionPayload = (isTimeout: boolean) => ({
    submit_attempts: Math.max(1, submitTries),
    email: email.value || null,
    ...identityPayload(),
    answers: answersOnPath(),
    doubts: doubtsOnPath(),
    ...(hasScoreEntry.value ? { scores: scoresPayload() } : {}),
    respondent_identifier: respondentIdentifier,
    session_token: props.session?.token ?? null,
    is_timeout: isTimeout,
});

/** A request that still goes out while the page is being closed. */
const sendWithKeepalive = (url: string, body: Record<string, unknown>) => {
    const json = JSON.stringify(body);
    if (json.length > KEEPALIVE_MAX_BYTES) {
        return;
    }
    try {
        void fetch(url, {
            method: 'POST',
            keepalive: true,
            credentials: 'same-origin',
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-XSRF-TOKEN': xsrfToken(),
                'X-Device-Hints': deviceHintsHeader(),
            },
            body: json,
        }).catch(() => {});
    } catch {
        // ignore
    }
};

/*
 * The page is being closed or reloaded: a submission that has not got through yet is sent once more,
 * and answers not yet saved on the server are saved, with requests that outlive the page.
 */
const sendPendingWorkOnPageHide = () => {
    if (isSubmitted.value) {
        return;
    }
    if (pendingSubmission.value) {
        sendWithKeepalive(props.quizForm.submitUrl, submissionPayload(pendingSubmission.value.isTimeout));
        return;
    }
    if (hasUnsyncedDraft && canSyncDraftToServer() && !isLocked.value) {
        sendWithKeepalive(`/forms/${props.quizForm.slug}/draft`, {
            session_token: props.session?.token,
            respondent_identifier: respondentIdentifier,
            answers: answers.value,
        });
    }
};

const submitOnTimeout = () => sendAnswers(true);

const submitResponse = () => {
    if (isSubmitting.value) {
        return;
    }

    if (!validateForm()) {
        const firstErrorQuestion = displayQuestions.value.find((q) => validationErrors.value[q.id]);
        if (firstErrorQuestion) {
            goToQuestion(firstErrorQuestion.id);
        }
        return;
    }

    sendAnswers(false);
};

const retrySubmission = () => {
    if (pendingSubmission.value?.isTimeout) {
        sendAnswers(true);
        return;
    }
    submitResponse();
};

/**
 * Called when the server answers again after an outage: push everything that is still pending.
 */
function onConnectionRestored() {
    // A lock made while offline reaches the server first.
    void refreshLockState();
    if (pendingSubmission.value?.autoRetry && !isSubmitted.value && !isSubmitting.value) {
        sendAnswers(pendingSubmission.value.isTimeout);
        return;
    }
    if (hasUnsyncedDraft) {
        scheduleServerDraftSync(0);
    }
}

// Another response is a new attempt (its own session and, for an exam, its own timer): the page
// is opened again to get one from the server.
const submitAnotherResponse = () => {
    clearDraft();
    window.location.reload();
};
</script>

<template>
    <Head :title="quizForm.title" />

    <!-- Desainer Form add-on: the exam's design over every part of the page -->
    <div :class="design ? 'af-designed' : undefined" :style="designVars">

    <!-- Connection notice: a toast that never blocks answering (below the timer, at the bottom on large screens).
         The lock screen has its own note. -->
    <Transition
        enter-active-class="transition duration-200 ease-out"
        enter-from-class="translate-y-2 opacity-0"
        leave-active-class="transition duration-150 ease-in"
        leave-to-class="translate-y-2 opacity-0"
    >
        <div
            v-if="isConnectionLost && !isConnectionToastCollapsed && !isLocked"
            role="status"
            aria-live="polite"
            class="fixed inset-x-4 top-14 z-[110] mx-auto flex max-w-md items-start gap-3 rounded-2xl border border-amber-200 bg-white p-3.5 text-left shadow-[0_12px_32px_rgba(15,23,42,0.18)] sm:top-28 lg:bottom-6 lg:top-auto"
        >
            <div class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-amber-50 text-amber-600">
                <WifiOff class="h-5 w-5" />
            </div>
            <div class="min-w-0 flex-1">
                <p class="text-sm font-black text-slate-900">{{ isOnline ? 'Server ujian tidak terjangkau' : 'Koneksi terputus' }}</p>
                <p class="mt-0.5 text-xs leading-relaxed text-slate-600">
                    Tetap kerjakan soal. Jawaban tersimpan di perangkat ini dan dikirim otomatis begitu koneksi pulih.
                </p>
            </div>
            <button
                type="button"
                class="rounded-lg p-1 text-slate-400 transition hover:bg-slate-100 hover:text-slate-600"
                aria-label="Kecilkan pemberitahuan"
                @click="isConnectionToastCollapsed = true"
            >
                <X class="h-4 w-4" />
            </button>
        </div>
    </Transition>
    <button
        v-if="isConnectionLost && isConnectionToastCollapsed && !isLocked"
        type="button"
        class="fixed left-1/2 top-14 z-[110] inline-flex -translate-x-1/2 items-center gap-1.5 rounded-full bg-amber-500 px-3 py-1.5 text-xs font-bold text-white shadow-lg sm:top-28 lg:bottom-6 lg:top-auto"
        @click="isConnectionToastCollapsed = false"
    >
        <WifiOff class="h-3.5 w-3.5" /> Offline
    </button>
    <Transition
        enter-active-class="transition duration-200 ease-out"
        enter-from-class="translate-y-2 opacity-0"
        leave-active-class="transition duration-300 ease-in"
        leave-to-class="translate-y-2 opacity-0"
    >
        <div
            v-if="isReconnectedToastVisible && !isConnectionLost"
            role="status"
            aria-live="polite"
            class="fixed inset-x-4 top-14 z-[110] mx-auto flex max-w-md items-center gap-3 rounded-2xl border border-emerald-200 bg-white p-3.5 text-left shadow-[0_12px_32px_rgba(15,23,42,0.18)] sm:top-28 lg:bottom-6 lg:top-auto"
        >
            <div class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-emerald-50 text-emerald-600">
                <Wifi class="h-5 w-5" />
            </div>
            <p class="text-sm font-bold text-slate-900">Koneksi tersambung kembali. Jawaban dikirim ke server.</p>
        </div>
    </Transition>

    <!-- Tambah waktu: the teacher gave extra time, the countdown already shows it -->
    <Transition
        enter-active-class="transition duration-200 ease-out"
        enter-from-class="translate-y-2 opacity-0"
        leave-active-class="transition duration-150 ease-in"
        leave-to-class="translate-y-2 opacity-0"
    >
        <div
            v-if="extraTimeNotice"
            role="status"
            aria-live="polite"
            class="fixed inset-x-4 top-14 z-[110] mx-auto flex max-w-md items-center gap-3 rounded-2xl border border-indigo-200 bg-white p-3.5 text-left shadow-[0_12px_32px_rgba(15,23,42,0.18)] sm:top-28 lg:bottom-6 lg:top-auto"
        >
            <div class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-indigo-50 text-indigo-600">
                <Clock class="h-5 w-5" />
            </div>
            <p class="text-sm font-bold text-slate-900">{{ extraTimeNotice }}</p>
        </div>
    </Transition>

    <!-- Countdown timer: a slim bar across the top on phones, a floating card on larger screens -->
    <div
        v-if="hasCountdownTimer"
        role="timer"
        aria-label="Sisa waktu ujian"
        class="fixed inset-x-0 top-0 z-40 flex h-12 items-center justify-center gap-2 border-b border-slate-200/80 bg-white/95 px-4 shadow-sm backdrop-blur-md transition-all sm:inset-x-auto sm:right-8 sm:top-8 sm:h-auto sm:gap-3 sm:rounded-2xl sm:border sm:bg-white/70 sm:px-4 sm:py-3 sm:shadow-lg"
        :class="{ 'animate-pulse border-red-200 bg-red-50/90 text-red-600': timeRemaining < 60000 }"
    >
        <Clock class="h-5 w-5" :class="{ 'text-red-500 animate-spin': timeRemaining < 60000, 'text-indigo-600': timeRemaining >= 60000 }" />
        <div class="flex items-baseline gap-2 sm:block">
            <span
                class="text-[11px] font-extrabold uppercase tracking-wider text-slate-400 sm:block sm:text-[10px]"
                :class="{ 'text-red-400': timeRemaining < 60000 }"
                >Sisa Waktu</span
            >
            <span class="whitespace-nowrap text-base font-black leading-none tabular-nums sm:block sm:text-lg" data-testid="countdown">{{ formattedTime }}</span>
        </div>
    </div>

    <!-- Pratinjau: the teacher's preview, closed from here at any time (also over the rules and the lock screen).
         On phones above the Nomor Soal button, on large screens on the side away from the number panel. -->
    <div
        v-if="preview && !accessRestricted && !(isQuestionDrawerOpen && !isDesktopViewport)"
        :class="[
            'fixed z-[105] flex max-w-[calc(100vw-2rem)] flex-col gap-1.5',
            isQuestionNavAvailable ? 'bottom-20 lg:bottom-4' : 'bottom-4',
            isQuestionNavAvailable && questionNavSide === 'left' ? 'right-4 items-end' : 'left-4 items-start',
        ]"
        data-testid="preview-bar"
    >
        <p
            v-if="previewCloseError"
            class="max-w-xs rounded-2xl border border-rose-200 bg-white px-3.5 py-2 text-xs font-semibold text-rose-700 shadow-lg"
            role="alert"
        >
            {{ previewCloseError }}
        </p>
        <div class="flex items-center gap-2.5 rounded-full border border-indigo-200 bg-white/95 py-1.5 pl-3.5 pr-1.5 shadow-lg backdrop-blur">
            <Eye class="h-4 w-4 shrink-0 text-indigo-600" />
            <div class="min-w-0 leading-tight">
                <p class="text-[10px] font-extrabold uppercase tracking-wider text-indigo-700">Pratinjau</p>
                <p class="whitespace-nowrap text-xs font-semibold tabular-nums text-slate-600" :title="`Dibuka pukul ${preview.openedAtLabel}`">
                    <span class="hidden sm:inline">Dibuka {{ preview.openedAtLabel }} · </span><span data-testid="preview-clock">{{ previewClock }}</span>
                </p>
            </div>
            <button
                type="button"
                class="inline-flex shrink-0 items-center gap-1.5 rounded-full bg-slate-900 px-3.5 py-2 text-xs font-bold text-white shadow-sm transition hover:bg-slate-800 active:scale-95 disabled:cursor-wait disabled:opacity-70"
                :disabled="isClosingPreview"
                data-testid="close-preview"
                @click="closePreview"
            >
                <LoaderCircle v-if="isClosingPreview" class="h-3.5 w-3.5 animate-spin" />
                <X v-else class="h-3.5 w-3.5" />
                <span>{{ isClosingPreview ? 'Menutup...' : 'Tutup pratinjau' }}</span>
            </button>
        </div>
    </div>

    <!-- Progress bar at the top of the page if enabled -->
    <div v-if="quizForm.settings.showProgress" class="fixed left-0 right-0 top-0 z-50 h-2 bg-slate-100">
        <div
            :class="['af-progress h-full transition-all duration-300', themeClass]"
            :style="{ width: `${progress}%` }"
        ></div>
    </div>

    <main
        :class="[
            'af-page min-h-screen px-4 py-8 text-slate-900 transition-all duration-300 sm:px-6',
            design ? '' : (quizForm.settings.backgroundColorClass ?? 'bg-violet-50'),
            design?.backgroundImage ? '' : (quizForm.settings.backgroundPatternClass ?? 'pattern-none'),
            isQuestionNavAvailable ? 'pb-24 lg:pb-8' : '',
            // Room for the timer bar across the top on phones.
            hasCountdownTimer ? 'pt-16 sm:pt-8' : '',
            // Questions cannot be selected or printed while the tab-switch lock is on.
            isQuestionCopyBlocked ? 'select-none print:hidden' : '',
            isQuestionNavAvailable && isQuestionNavPinnedOpen ? (questionNavSide === 'left' ? 'lg:pl-72' : 'lg:pr-72') : '',
        ]"
        :style="design ? pageBackgroundStyle(design) : undefined"
    >
        <!-- Access Restricted State (Cohort Restriction) -->
        <template v-if="accessRestricted">
        <img v-if="design?.headerImage" :src="design.headerImage" alt="" class="af-header-image mx-auto mt-8 max-w-xl" />
        <section class="af-card mx-auto max-w-xl rounded-3xl border border-amber-200 bg-white shadow-xl overflow-hidden my-8">
            <div class="h-3 bg-amber-500"></div>
            <div class="p-6 sm:p-8 text-center">
                <div class="mx-auto flex h-16 w-16 items-center justify-center rounded-3xl bg-amber-50 text-amber-600 mb-4 ring-8 ring-amber-50">
                    <ShieldAlert class="h-8 w-8" />
                </div>
                <h1 class="text-2xl font-black text-slate-900">{{ restrictionTitle || 'Akses Formulir Dibatasi' }}</h1>
                <p class="mt-2 text-sm text-slate-600 leading-relaxed">
                    {{ restrictionReason || 'Formulir ini hanya dapat diakses oleh siswa yang terdaftar dalam kelompok tertentu.' }}
                </p>
                <p v-if="opensIn !== null" class="mt-4 font-mono text-3xl font-black tabular-nums text-slate-900" aria-live="polite" data-testid="opens-in">
                    {{ opensInLabel }}
                </p>
                <p v-if="opensIn !== null" class="mt-1 text-xs text-slate-500">Halaman ini terbuka sendiri saat ujian dimulai.</p>

                <div v-if="allowedCohorts && allowedCohorts.length > 0" class="mt-5 rounded-2xl bg-slate-50 p-4 border border-slate-200/80 text-left">
                    <span class="text-xs font-bold uppercase tracking-wider text-slate-500 block mb-2">
                        Kelompok yang Diizinkan:
                    </span>
                    <div class="flex flex-wrap gap-2">
                        <span
                            v-for="name in allowedCohorts"
                            :key="name"
                            class="inline-flex items-center gap-1.5 rounded-xl bg-indigo-50 border border-indigo-200 px-3 py-1 text-xs font-bold text-indigo-700"
                        >
                            <Users class="h-3.5 w-3.5" />
                            <span>{{ name }}</span>
                        </span>
                    </div>
                </div>

                <div class="mt-6 flex flex-col sm:flex-row items-center justify-center gap-3">
                    <a
                        v-if="canSeeResults"
                        :href="quizForm.resultsUrl"
                        class="w-full sm:w-auto inline-flex items-center justify-center gap-2 rounded-xl bg-indigo-600 px-5 py-2.5 text-xs font-bold text-white shadow-sm hover:bg-indigo-700 transition"
                    >
                        <ListChecks class="h-4 w-4" />
                        <span>Lihat Hasil</span>
                    </a>
                    <Link
                        :href="route('dashboard')"
                        class="w-full sm:w-auto inline-flex items-center justify-center gap-2 rounded-xl bg-slate-900 px-5 py-2.5 text-xs font-bold text-white shadow-sm hover:bg-slate-800 transition"
                    >
                        <ArrowLeft class="h-4 w-4" />
                        <span>Kembali ke Beranda</span>
                    </Link>
                </div>
            </div>
        </section>
        </template>

        <template v-else-if="isSubmitted">
        <img v-if="design?.headerImage" :src="design.headerImage" alt="" class="af-header-image mx-auto mb-4 max-w-3xl" />
        <section class="af-card af-header mx-auto max-w-3xl rounded-3xl border border-slate-200 bg-white shadow-sm">
            <div :class="['af-header-bar h-3 rounded-t-3xl transition-all duration-300', themeClass]"></div>
            <div class="p-6 sm:p-8">
                <div v-if="design?.logo" class="mb-4 flex" :style="{ justifyContent: logoJustify(design) }">
                    <img :src="design.logo" alt="Logo" class="af-logo" />
                </div>
                <h1 :class="['text-2xl font-semibold leading-tight sm:text-3xl', design ? 'af-title' : '']" :style="design ? undefined : { fontFamily: quizForm.settings.questionFont ?? 'inherit' }">
                    {{ quizForm.settings.confirmationMessage ?? 'Jawaban Anda sudah tercatat.' }}
                </h1>
                <p
                    v-if="submissionReceipt"
                    class="mt-4 inline-flex flex-wrap items-center gap-x-2 gap-y-1 rounded-2xl border border-dashed border-emerald-300 bg-emerald-50 px-4 py-2 text-sm text-emerald-900"
                    data-testid="submission-receipt"
                >
                    Bukti kirim <strong class="select-all font-mono text-base tracking-wider">{{ submissionReceipt }}</strong>
                    <span class="text-xs text-emerald-800">Catat atau foto kode ini: guru dapat mencocokkannya dengan jawaban yang tersimpan.</span>
                </p>
                <a
                    v-if="canSeeResults"
                    :href="quizForm.resultsUrl"
                    class="mt-6 inline-flex items-center gap-2 rounded-2xl bg-indigo-600 px-5 py-3 font-bold text-white shadow-sm transition hover:bg-indigo-700"
                >
                    <ListChecks class="h-4 w-4" /> Lihat Hasil
                </a>
                <button
                    v-if="isInterview || ((quizForm.settings.showSubmitAnotherResponse ?? true) && attemptsLeftAfterThis !== 0)"
                    type="button"
                    class="mt-6 rounded-2xl border border-slate-300 px-5 py-3 font-bold text-slate-700 transition hover:bg-slate-50"
                    @click="submitAnotherResponse"
                >
                    {{
                        isInterview
                            ? 'Isi untuk calon berikutnya'
                            : attemptsLeftAfterThis === null
                              ? 'Kirim jawaban lagi'
                              : `Kerjakan lagi (sisa ${attemptsLeftAfterThis} kesempatan)`
                    }}
                </button>
                <p v-else-if="maxAttempts !== null && maxAttempts > 1" class="mt-4 text-sm font-semibold text-slate-500">
                    Semua {{ maxAttempts }} kesempatan mengerjakan sudah dipakai.
                </p>
            </div>
        </section>
        <p v-if="quizForm.settings.showMadeWith ?? true" class="af-made-with mx-auto mt-5 flex max-w-3xl items-center justify-center gap-2 text-xs font-semibold text-slate-500" data-testid="made-with">
            <img :src="BRAND_ICON" alt="" width="20" height="20" class="h-5 w-5" />
            <span>Dibuat dengan {{ BRAND_NAME }}</span>
        </p>
        </template>

        <template v-else>
            <img v-if="design?.headerImage" :src="design.headerImage" alt="" class="af-header-image mx-auto mb-4 max-w-3xl" data-testid="design-header-image" />
            <section class="af-card af-header mx-auto max-w-3xl rounded-3xl border border-slate-200 bg-white shadow-sm">
                <div :class="['af-header-bar h-3 rounded-t-3xl transition-all duration-300', themeClass]"></div>
                <div class="p-5 sm:p-8">
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div class="min-w-0 basis-full sm:basis-0 sm:flex-1">
                            <div
                                v-if="isPaginated && currentPagedQuestions[0]?.type !== 'Section'"
                                class="mb-2.5 inline-flex items-center gap-2 rounded-full bg-indigo-50 border border-indigo-100 px-3 py-1 text-xs font-bold text-indigo-700"
                            >
                                <span>Bagian {{ currentPage }} dari {{ totalPages }}</span>
                            </div>
                            <div v-if="design?.logo" class="mb-3 flex" :style="{ justifyContent: logoJustify(design) }">
                                <img :src="design.logo" alt="Logo" class="af-logo" />
                            </div>
                            <h1
                                :class="['text-2xl font-semibold leading-tight sm:text-3xl', design ? 'af-title' : '']"
                                :style="design ? undefined : { fontFamily: quizForm.settings.questionFont ?? 'inherit' }"
                            >
                                <RichContent :content="quizForm.title" />
                            </h1>
                        </div>
                        <div
                            v-if="autoSaveStatus !== 'idle'"
                            class="order-first inline-flex items-center gap-1.5 rounded-full border border-slate-200 bg-slate-50 px-3 py-1 text-xs text-slate-500 sm:order-none"
                        >
                            <span v-if="autoSaveStatus === 'saving'" class="inline-flex items-center gap-1.5 text-amber-600 font-medium">
                                <span class="h-1.5 w-1.5 rounded-full bg-amber-500 animate-ping"></span>
                                Menyimpan draf...
                            </span>
                            <span v-else-if="autoSaveStatus === 'saved'" class="inline-flex items-center gap-1 text-emerald-600 font-medium">
                                <CheckCircle2 class="h-3.5 w-3.5 text-emerald-500" />
                                Draf tersimpan otomatis
                            </span>
                        </div>
                    </div>
                    <CollapsibleContent v-if="quizForm.description && (!isPaginated || currentPage === 1)" class="mt-3" data-testid="form-description">
                        <RichContent
                            :content="quizForm.description"
                            lists
                            as="p"
                            class="af-description text-slate-500"
                            :style="{ fontFamily: quizForm.settings.answerFont ?? 'inherit' }"
                        />
                    </CollapsibleContent>
                </div>
            </section>

            <!-- Who is taking the exam (a guest on a public quiz) -->
            <div
                v-if="hasExamStarted && asksIdentity && !identityEditable"
                class="mx-auto mt-4 flex max-w-3xl items-center gap-2 rounded-2xl border border-slate-200 bg-white px-4 py-2.5 text-sm text-slate-600 shadow-sm"
            >
                <UserRound class="h-4 w-4 shrink-0 text-indigo-600" />
                <span class="min-w-0 truncate"
                    >{{ isInterview ? 'Calon' : 'Peserta' }}: <strong class="text-slate-900">{{ identitySummary }}</strong></span
                >
            </div>
            <section
                v-if="hasExamStarted && identityEditable && (!isPaginated || currentPage === 1)"
                id="respondent-identity"
                class="mx-auto mt-4 max-w-3xl rounded-3xl border border-slate-200 bg-white p-6 shadow-sm"
            >
                <h2 class="flex items-center gap-2 text-base font-semibold text-slate-900">
                    <UserRound class="h-5 w-5 text-indigo-600" />
                    {{ isInterview ? 'Data Calon' : 'Identitas Peserta' }}
                </h2>
                <p class="mt-1 text-sm text-slate-500">
                    {{ isInterview ? 'Tulis data calon yang diwawancarai sebelum mengirim.' : 'Isi sebelum mengirim jawaban.' }}
                </p>
                <RespondentIdentityFields
                    v-model:name="identity.name"
                    v-model:kelas="identity.kelas"
                    v-model:email="email"
                    v-model:number="identity.number"
                    v-model:school="identity.school"
                    :interview="isInterview"
                    :fields="identityFields"
                    :classes="quizForm.respondentClasses ?? []"
                    :errors="identityErrors"
                    id-prefix="form-identity"
                    class="mt-4"
                />
            </section>

            <!-- Email Collection Card (accounts; guests give their email with their identity) -->
            <section v-if="hasExamStarted && quizForm.settings.collectEmail && !asksIdentity && (!isPaginated || currentPage === 1)" class="mx-auto mt-4 max-w-3xl rounded-3xl border border-slate-200 bg-white p-6 shadow-sm">
                <label class="block">
                    <span class="text-base font-semibold text-slate-900">Email <span class="text-red-500">*</span></span>
                    <input
                        v-model="email"
                        type="email"
                        required
                        placeholder="Masukkan alamat email Anda"
                        class="mt-3 w-full rounded-2xl border border-slate-300 px-4 py-3 text-slate-800 outline-none focus:border-indigo-500"
                    />
                </label>
            </section>

            <section v-if="hasExamStarted" class="mx-auto mt-5 max-w-3xl space-y-4">
                <template v-for="question in currentPagedQuestions" :key="question.id">
                <!-- A section (page title) or a "title and description": text only, like in Google Forms -->
                <section
                    v-if="isContentItem(question)"
                    class="af-card af-section overflow-hidden rounded-3xl border border-slate-200 bg-white shadow-sm"
                    data-testid="content-item"
                >
                    <div v-if="question.type === 'Section'" :class="['af-header-bar h-2', themeClass]"></div>
                    <div class="p-5 sm:p-6">
                        <p v-if="question.type === 'Section'" class="text-xs font-bold uppercase tracking-wider text-indigo-700">
                            Bagian {{ pageOf(question.id) }} dari {{ totalPages }}
                        </p>
                        <h2
                            v-if="question.title"
                            :class="['font-semibold leading-snug text-slate-900', question.type === 'Section' ? 'mt-1 text-xl sm:text-2xl' : 'text-lg']"
                            :style="{ fontFamily: quizForm.settings.questionFont ?? 'inherit' }"
                        >
                            <RichContent :content="question.title" />
                        </h2>
                        <RichContent
                            v-if="question.description"
                            :content="question.description"
                            as="p"
                            class="mt-2 whitespace-pre-line text-sm leading-relaxed text-slate-600"
                        />
                    </div>
                </section>
                <article
                    v-else
                    :id="`question-card-${question.id}`"
                    :data-question-id="question.id"
                    :class="[
                        'af-card af-question rounded-3xl border bg-white p-4 shadow-sm transition-all duration-300 sm:p-6',
                        validationErrors[question.id] ? 'border-red-400 bg-red-50/5 ring-2 ring-red-100' : 'border-slate-200'
                    ]"
                >
                    <!-- Number, points and "wajib" above the question, so the question text gets the full width on phones -->
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="inline-flex items-center justify-center rounded-xl bg-slate-100 px-2.5 py-1 text-xs font-bold text-slate-700">
                            Soal {{ getQuestionNumber(question.id) }}
                        </span>
                        <span
                            v-if="quizForm.settings.isQuiz !== false && !quizForm.settings.optionScoring && question.points"
                            class="rounded-full bg-indigo-50 px-2 py-0.5 text-xs font-bold text-indigo-700"
                        >
                            {{ question.points }} Poin
                        </span>
                        <span v-if="question.required" class="text-xs font-bold text-red-500">* Wajib</span>
                        <button
                            v-if="canMarkDoubt"
                            type="button"
                            :aria-pressed="isDoubtful(question)"
                            :disabled="isLocked"
                            :class="[
                                'ml-auto inline-flex items-center gap-1.5 rounded-xl border px-2.5 py-1 text-xs font-bold transition disabled:opacity-50',
                                isDoubtful(question)
                                    ? 'border-amber-300 bg-amber-100 text-amber-800'
                                    : 'border-slate-200 bg-white text-slate-500 hover:border-amber-300 hover:text-amber-700',
                            ]"
                            @click="toggleDoubt(question)"
                        >
                            <Flag :class="['h-3.5 w-3.5', isDoubtful(question) ? 'fill-current' : '']" />
                            Ragu-ragu
                        </button>
                    </div>
                    <h2
                        class="af-question-title mt-3 text-[17px] font-medium leading-relaxed text-slate-900 sm:text-lg"
                        :style="{ fontFamily: quizForm.settings.questionFont ?? 'inherit' }"
                    >
                        <RichContent :content="questionText(question.title)" />
                    </h2>
                    
                    <div v-if="validationErrors[question.id]" class="mt-2 text-xs font-bold text-red-600 flex items-center gap-1.5 animate-in fade-in duration-150">
                        <span class="block h-1.5 w-1.5 rounded-full bg-red-600"></span>
                        {{ validationErrors[question.id] }}
                    </div>

                    <RichContent
                        v-if="question.description"
                        :content="question.description"
                        as="p"
                        class="mt-2 text-sm text-slate-500"
                        :style="{ fontFamily: quizForm.settings.answerFont ?? 'inherit' }"
                    />

                    <!-- Media elements rendering -->
                    <div v-if="question.media && question.media.length" class="mt-4 space-y-4">
                        <div
                            v-for="(media, idx) in question.media"
                            :key="idx"
                            class="flex w-full"
                            :class="{
                                'justify-start': media.align === 'left',
                                'justify-center': !media.align || media.align === 'center',
                                'justify-end': media.align === 'right',
                            }"
                        >
                            <!-- Audio: loads only when played; with a limit, like a TOEFL listening test -->
                            <div v-if="media.type === 'audio' && media.url" class="w-full" data-testid="question-audio">
                                <AudioPlayer
                                    :src="media.url"
                                    :duration="media.duration"
                                    :max-plays="media.maxPlays ?? 0"
                                    :play-key="mediaPlayKey(question, idx)"
                                    :label="media.caption || `audio soal ${getQuestionNumber(question.id)}`"
                                />
                                <p v-if="media.caption || (media.maxPlays ?? 0) > 0" class="mt-1.5 px-1 text-xs text-slate-500">
                                    <span v-if="media.caption" class="italic">{{ media.caption }}</span>
                                    <span v-if="media.caption && (media.maxPlays ?? 0) > 0"> · </span>
                                    <span v-if="(media.maxPlays ?? 0) > 0" class="font-semibold text-amber-700"
                                        >Audio hanya bisa diputar {{ media.maxPlays }}×. Dengarkan baik-baik.</span
                                    >
                                </p>
                            </div>
                            <div
                                v-else-if="media.type !== 'audio'"
                                class="overflow-hidden rounded-2xl border border-slate-200 bg-slate-50 transition-all duration-200 hover:shadow-md"
                                :style="{ width: media.width ?? '100%', maxWidth: '100%' }"
                            >
                                <div
                                    v-if="media.type === 'image' && media.url"
                                    class="group relative cursor-pointer"
                                    @click="openLightbox(media)"
                                >
                                    <img
                                        :src="media.url"
                                        class="max-h-[550px] w-full object-contain p-2 transition-transform duration-200 group-hover:scale-[1.01]"
                                        loading="lazy"
                                    />
                                    <span
                                        class="pointer-events-none absolute right-2 top-2 inline-flex items-center gap-1 rounded-full bg-white/90 px-2.5 py-1 text-[11px] font-bold text-slate-700 shadow sm:hidden"
                                    >
                                        <ZoomIn class="h-3.5 w-3.5 text-indigo-600" />
                                        Perbesar
                                    </span>
                                    <div
                                        class="absolute inset-0 hidden items-center justify-center bg-slate-900/30 opacity-0 backdrop-blur-[1px] transition duration-200 group-hover:opacity-100 sm:flex"
                                    >
                                        <span class="inline-flex items-center gap-1.5 rounded-full bg-white/95 px-4 py-2 text-xs font-bold text-slate-800 shadow-lg">
                                            <ZoomIn class="h-4 w-4 text-indigo-600" />
                                            Klik untuk Layar Penuh & Zoom
                                        </span>
                                    </div>
                                    <p
                                        v-if="media.caption"
                                        class="border-t border-slate-100 bg-white px-3 py-2 text-center text-xs italic text-slate-500"
                                    >
                                        {{ media.caption }}
                                    </p>
                                </div>

                                <div
                                    v-else-if="media.type === 'video' && media.url && getYoutubeEmbedUrl(media.url)"
                                    class="relative"
                                >
                                    <iframe
                                        :src="getYoutubeEmbedUrl(media.url)"
                                        class="aspect-video w-full"
                                        frameborder="0"
                                        allowfullscreen
                                    ></iframe>
                                    <div class="flex items-center justify-between border-t border-slate-200 bg-white px-3 py-1.5 text-xs text-slate-600">
                                        <span class="truncate italic">{{ media.caption || 'Video Soal' }}</span>
                                        <button
                                            type="button"
                                            class="inline-flex items-center gap-1 rounded-md px-2 py-1 font-medium text-indigo-600 hover:bg-indigo-50"
                                            @click="openLightbox(media)"
                                        >
                                            <Maximize2 class="h-3.5 w-3.5" />
                                            Layar Penuh
                                        </button>
                                    </div>
                                </div>

                                <div
                                    v-else-if="media.type === 'video' && media.url"
                                    class="relative"
                                >
                                    <video
                                        :src="media.url"
                                        controls
                                        preload="metadata"
                                        class="max-h-[500px] w-full bg-slate-950"
                                    ></video>
                                    <div class="flex items-center justify-between border-t border-slate-200 bg-white px-3 py-1.5 text-xs text-slate-600">
                                        <span class="truncate italic">{{ media.caption || 'Video Soal' }}</span>
                                        <button
                                            type="button"
                                            class="inline-flex items-center gap-1 rounded-md px-2 py-1 font-medium text-indigo-600 hover:bg-indigo-50"
                                            @click="openLightbox(media)"
                                        >
                                            <Maximize2 class="h-3.5 w-3.5" />
                                            Layar Penuh
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <input
                        v-if="question.type === 'Short answer'"
                        v-model="answers[question.id]"
                        type="text"
                        class="mt-4 w-full rounded-2xl border border-slate-300 bg-slate-50/50 px-4 py-3 text-slate-800 outline-none focus:border-indigo-500 sm:mt-5"
                        placeholder="Jawaban singkat Anda"
                    />
                    <textarea
                        v-else-if="question.type === 'Paragraph'"
                        v-model="answers[question.id]"
                        class="mt-4 min-h-28 w-full resize-none overflow-hidden rounded-2xl border border-slate-300 bg-slate-50/50 px-4 py-3 text-slate-800 outline-none focus:border-indigo-500 sm:mt-5"
                        placeholder="Jawaban panjang Anda"
                        @input="autoResizePublicTextarea($event)"
                        @keydown="handleShiftEnterKeydown($event)"
                    ></textarea>
                    <div v-else-if="question.type === 'Drop-down'" class="mt-4 sm:mt-5">
                        <select
                            :value="answers[question.id] ?? ''"
                            class="w-full rounded-2xl border border-slate-300 bg-white px-4 py-3 text-slate-800 outline-none focus:border-indigo-500"
                            @change="answers[question.id] = ($event.target as HTMLSelectElement).value"
                        >
                            <option value="" disabled>Pilih jawaban</option>
                            <option v-for="(option, optionIndex) in question.options" :key="option" :value="option">
                                {{ stripRichFormatting(option) }}{{ isScoreEntryQuestion(question) ? ` (maks. ${question.scoreMaxima?.[optionIndex] ?? 0})` : '' }}
                            </option>
                        </select>
                        <!-- Skor diisi pewawancara: the score of the choice made -->
                        <InterviewScoreInput
                            v-for="choice in isScoreEntryQuestion(question) ? choicesMadeOf(question) : []"
                            :key="`score-${question.id}-${choice.option}`"
                            :model-value="typedScoreOf(question, choice.option)"
                            :maximum="choice.maximum"
                            :label="`Skor ${stripRichFormatting(question.title)}: ${stripRichFormatting(choice.option)}`"
                            @update:model-value="setTypedScore(question, choice.option, $event)"
                        />
                    </div>
                    <div
                        v-else-if="question.type === 'Linear scale'"
                        class="mt-4 flex flex-wrap items-center justify-center gap-2 rounded-2xl bg-slate-50 p-3 sm:mt-5 sm:justify-between sm:p-4"
                    >
                        <button
                            v-for="option in question.options"
                            :key="option"
                            type="button"
                            :class="[
                                'flex h-10 w-10 items-center justify-center rounded-full border text-sm font-bold transition sm:h-11 sm:w-11',
                                answers[question.id] === option
                                    ? 'border-indigo-600 bg-indigo-600 text-white shadow-sm'
                                    : 'border-slate-300 bg-white text-slate-700 hover:border-indigo-400',
                            ]"
                            @click="answers[question.id] = option"
                        >
                            {{ option }}
                        </button>
                    </div>
                    <div v-else-if="question.type === 'Rating'" class="mt-4 flex flex-wrap gap-2 rounded-2xl bg-slate-50 p-3 sm:mt-5 sm:gap-3 sm:p-4">
                        <button
                            v-for="option in question.options"
                            :key="option"
                            type="button"
                            :class="[
                                'transition',
                                Number(answers[question.id]) >= Number(option) ? 'text-amber-400' : 'text-slate-300 hover:text-amber-300',
                            ]"
                            @click="answers[question.id] = option"
                        >
                            <Star class="h-9 w-9 fill-current sm:h-10 sm:w-10" />
                        </button>
                    </div>
                    
                    <!-- Grid Question Types Rendering -->
                    <div v-else-if="['Multiple-choice grid', 'Tick box grid'].includes(question.type)" class="mt-4 sm:mt-5">
                        <!-- Phones: one card per row with its choices as buttons, instead of a wide table -->
                        <div class="space-y-3 sm:hidden">
                            <div
                                v-for="(row, rIndex) in question.rows"
                                :key="`grid-card-${question.id}-${rIndex}`"
                                class="rounded-2xl border border-slate-200 bg-slate-50/60 p-3"
                            >
                                <RichContent :content="row" class="block text-[15px] font-semibold leading-snug text-slate-800" />
                                <div class="mt-2.5 flex flex-wrap gap-2" :role="question.type === 'Tick box grid' ? 'group' : 'radiogroup'">
                                    <button
                                        v-for="(col, cIndex) in question.columns"
                                        :key="`grid-card-${question.id}-${rIndex}-${cIndex}`"
                                        type="button"
                                        :role="question.type === 'Tick box grid' ? 'checkbox' : 'radio'"
                                        :aria-checked="isGridCellSelected(question, rIndex, cIndex)"
                                        :class="[
                                            'inline-flex min-h-10 items-center gap-1.5 rounded-xl border px-3 py-2 text-left text-sm font-semibold transition',
                                            isGridCellSelected(question, rIndex, cIndex)
                                                ? 'border-indigo-600 bg-indigo-600 text-white shadow-sm'
                                                : 'border-slate-300 bg-white text-slate-700 hover:border-indigo-400',
                                        ]"
                                        @click="
                                            selectGridAnswer(question.id, rIndex, cIndex, question.type === 'Tick box grid' ? 'multiple' : 'single')
                                        "
                                    >
                                        <Check v-if="isGridCellSelected(question, rIndex, cIndex)" class="h-4 w-4 shrink-0" />
                                        <RichContent :content="col" />
                                    </button>
                                </div>
                            </div>
                        </div>

                        <div class="hidden overflow-x-auto rounded-2xl border border-slate-200 bg-slate-50/50 sm:block">
                            <table class="w-full border-collapse text-left text-sm">
                                <thead>
                                    <tr class="border-b border-slate-200 bg-slate-100">
                                        <th class="p-3.5 font-bold text-slate-700">Baris / Kolom</th>
                                        <th v-for="col in question.columns" :key="col" class="p-3.5 text-center font-bold text-slate-700">
                                            <RichContent :content="col" />
                                        </th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr
                                        v-for="(row, rIndex) in question.rows"
                                        :key="row"
                                        class="border-slate-150 border-b transition-colors last:border-0 hover:bg-slate-50/70"
                                    >
                                        <td class="p-3.5 font-semibold text-slate-800">
                                            <RichContent :content="row" />
                                        </td>
                                        <td v-for="(col, cIndex) in question.columns" :key="col" class="p-3.5 text-center">
                                            <label class="inline-flex cursor-pointer items-center justify-center">
                                                <input
                                                    :type="question.type === 'Tick box grid' ? 'checkbox' : 'radio'"
                                                    :name="`question-grid-row-${question.id}-${rIndex}`"
                                                    :checked="
                                                        question.type === 'Tick box grid'
                                                            ? answers[question.id]?.[rIndex]?.includes(cIndex)
                                                            : answers[question.id]?.[rIndex] === cIndex
                                                    "
                                                    class="h-5 w-5 cursor-pointer accent-indigo-600"
                                                    @change="
                                                        selectGridAnswer(
                                                            question.id,
                                                            rIndex,
                                                            cIndex,
                                                            question.type === 'Tick box grid' ? 'multiple' : 'single',
                                                        )
                                                    "
                                                />
                                            </label>
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <div v-else-if="question.options?.length" class="mt-4 space-y-2.5 sm:mt-5 sm:space-y-3">
                        <template v-for="(option, optionIndex) in question.options" :key="option">
                        <label
                            :class="[
                                'af-option flex cursor-pointer items-start gap-3 rounded-2xl border px-3.5 py-3 transition has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-indigo-300 sm:px-4',
                                isOptionSelected(question, option) ? 'border-indigo-500 bg-indigo-50/70' : 'border-slate-200 hover:bg-slate-50',
                            ]"
                            :style="{ fontFamily: quizForm.settings.answerFont ?? 'inherit' }"
                        >
                            <input
                                :type="question.type === 'Checkboxes' ? 'checkbox' : 'radio'"
                                :name="`question-${question.id}`"
                                :checked="isOptionSelected(question, option)"
                                class="sr-only"
                                @change="question.type === 'Checkboxes' ? toggleCheckbox(question.id, option) : (answers[question.id] = option)"
                            />
                            <span
                                aria-hidden="true"
                                :class="[
                                    'flex h-7 w-7 shrink-0 items-center justify-center text-xs font-bold transition',
                                    question.type === 'Checkboxes' ? 'rounded-lg' : 'rounded-full',
                                    isOptionSelected(question, option)
                                        ? 'bg-indigo-600 text-white shadow-sm'
                                        : 'border border-slate-300 bg-white text-slate-600',
                                ]"
                            >
                                <Check v-if="question.type === 'Checkboxes' && isOptionSelected(question, option)" class="h-4 w-4" />
                                <template v-else>{{ optionLetter(optionIndex) }}</template>
                            </span>
                            <RichContent :content="option" class="af-option-text min-w-0 flex-1 pt-0.5 text-[15px] leading-relaxed text-slate-800 sm:text-base" />
                            <!-- The sound of the choice: playing it does not choose it -->
                            <span v-if="question.optionAudio?.[optionIndex]?.url" class="shrink-0" @click.prevent.stop>
                                <AudioPlayer
                                    compact
                                    :src="question.optionAudio[optionIndex]!.url"
                                    :duration="question.optionAudio[optionIndex]!.duration"
                                    :label="`pilihan ${optionLetter(optionIndex)}`"
                                />
                            </span>
                            <span
                                v-if="isScoreEntryQuestion(question)"
                                class="shrink-0 rounded-full bg-slate-100 px-2.5 py-1 text-xs font-bold text-slate-600"
                                >maks. {{ (question.scoreMaxima?.[optionIndex] ?? 0).toLocaleString('id-ID') }}</span
                            >
                        </label>
                        <!-- Skor diisi pewawancara: the score of this choice, once it is made -->
                        <InterviewScoreInput
                            v-if="isScoreEntryQuestion(question) && isOptionSelected(question, option)"
                            class="ml-10"
                            :model-value="typedScoreOf(question, option)"
                            :maximum="question.scoreMaxima?.[optionIndex] ?? 0"
                            :label="`Skor ${stripRichFormatting(question.title)}: ${stripRichFormatting(option)}`"
                            @update:model-value="setTypedScore(question, option, $event)"
                        />
                        </template>
                    </div>
                    <input
                        v-else-if="question.type === 'Date'"
                        v-model="answers[question.id]"
                        type="date"
                        class="mt-4 w-full rounded-2xl border border-slate-300 px-4 py-3 text-slate-800 outline-none focus:border-indigo-500 sm:mt-5 sm:w-auto"
                    />
                    <input
                        v-else-if="question.type === 'Time'"
                        v-model="answers[question.id]"
                        type="time"
                        class="mt-4 w-full rounded-2xl border border-slate-300 px-4 py-3 text-slate-800 outline-none focus:border-indigo-500 sm:mt-5 sm:w-auto"
                    />
                    <div v-else-if="question.type === 'Voice answer'" class="mt-4 space-y-3 sm:mt-5" data-testid="voice-answer">
                        <div
                            v-if="voiceAnswerOf(question) && !reRecording[question.id]"
                            class="space-y-2.5 rounded-2xl border border-emerald-200 bg-emerald-50/60 p-3.5"
                        >
                            <p class="flex items-center gap-2 text-sm font-bold text-emerald-800">
                                <CheckCircle2 class="h-4 w-4" />
                                Jawaban suara terkirim{{ voiceAnswerOf(question)?.duration ? ` · ${formatAudioTime(voiceAnswerOf(question)?.duration)}` : '' }}
                            </p>
                            <AudioPlayer
                                v-if="voicePreviews[question.id]"
                                :src="voicePreviews[question.id]"
                                :duration="voiceAnswerOf(question)?.duration"
                                label="rekaman jawaban Anda"
                            />
                            <button
                                type="button"
                                class="inline-flex items-center gap-1.5 rounded-full border border-slate-300 bg-white px-3.5 py-2 text-xs font-bold text-slate-700 transition hover:border-rose-400 hover:text-rose-700 disabled:opacity-50"
                                :disabled="isLocked"
                                @click="reRecording[question.id] = true"
                            >
                                <Mic class="h-3.5 w-3.5" />
                                Ganti suara
                            </button>
                        </div>
                        <div v-else class="rounded-2xl border-2 border-dashed border-rose-200 bg-rose-50/30 p-4">
                            <p class="mb-3 text-sm text-slate-600">
                                Jawab dengan suara Anda<template v-if="question.maxDuration">, paling lama {{ durationLabel(question.maxDuration) }}</template>.
                                Rekam jawaban dengan aplikasi perekam suara di HP, lalu tekan Upload suara dan pilih file rekamannya.
                            </p>
                            <AudioUpload
                                :max-seconds="question.maxDuration ?? null"
                                :busy="isUploadingFor(question)"
                                :progress="uploadProgress[question.id] ?? null"
                                :error="uploadErrors[question.id]"
                                :disabled="isLocked"
                                @picked="submitVoiceAnswer(question, $event)"
                            />
                            <button
                                v-if="voiceAnswerOf(question)"
                                type="button"
                                class="mt-3 text-xs font-bold text-slate-500 underline-offset-2 hover:underline"
                                @click="reRecording[question.id] = false"
                            >
                                Batal, pakai suara sebelumnya
                            </button>
                        </div>
                    </div>
                    <div v-else-if="question.type === 'File upload'" class="mt-4 sm:mt-5">
                        <label
                            :class="[
                                'flex flex-col items-center gap-1.5 rounded-2xl border-2 border-dashed px-4 py-6 text-center transition',
                                isLocked || isUploadingFor(question) || filesOf(question).length >= MAX_ANSWER_FILES
                                    ? 'cursor-not-allowed border-slate-200 bg-slate-50 opacity-70'
                                    : 'cursor-pointer border-indigo-200 bg-indigo-50/40 hover:border-indigo-400',
                            ]"
                        >
                            <Upload class="h-6 w-6 text-indigo-500" />
                            <span class="text-sm font-bold text-indigo-700">
                                {{ isUploadingFor(question) ? `Mengirim berkas... ${uploadProgress[question.id]}%` : 'Pilih berkas atau ambil foto' }}
                            </span>
                            <span class="text-xs text-slate-500">Foto, PDF, Word, Excel atau PowerPoint · maks. {{ maxUploadMb }} MB per berkas · {{ MAX_ANSWER_FILES }} berkas</span>
                            <input
                                type="file"
                                class="sr-only"
                                multiple
                                :accept="ANSWER_FILE_ACCEPT"
                                :disabled="isLocked || isUploadingFor(question) || filesOf(question).length >= MAX_ANSWER_FILES"
                                :aria-label="`Unggah berkas untuk soal ${getQuestionNumber(question.id)}`"
                                @change="uploadAnswerFiles(question, $event)"
                            />
                        </label>
                        <ul v-if="filesOf(question).length" class="mt-3 space-y-2">
                            <li v-for="file in filesOf(question)" :key="file.id" class="flex items-center gap-3 rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm">
                                <FileText class="h-4 w-4 shrink-0 text-slate-400" />
                                <span class="min-w-0 flex-1 truncate font-semibold text-slate-800">{{ file.name }}</span>
                                <span class="shrink-0 text-xs text-slate-400">{{ formatFileSize(file.size) }}</span>
                                <button
                                    type="button"
                                    class="shrink-0 rounded-lg px-2 py-1 text-xs font-bold text-rose-600 hover:bg-rose-50 disabled:opacity-50"
                                    :disabled="isLocked"
                                    @click="removeAnswerFile(question, file.id)"
                                >
                                    Hapus
                                </button>
                            </li>
                        </ul>
                        <p v-if="uploadErrors[question.id]" class="mt-2 text-sm font-semibold text-rose-700" role="alert">{{ uploadErrors[question.id] }}</p>
                    </div>
                    <div v-else class="mt-5 rounded-2xl border border-dashed border-slate-300 p-4 text-sm text-slate-500">Area jawaban</div>
                </article>
                </template>

                <!-- Automatic retry progress -->
                <div v-if="submissionNotice" class="rounded-2xl border border-amber-200 bg-amber-50 p-4 text-sm font-semibold text-amber-800">
                    {{ submissionNotice }}
                </div>

                <!-- Submission / Timeout Error Alert -->
                <div v-if="submissionError" class="rounded-2xl border border-red-200 bg-red-50 p-4 text-sm text-red-700 space-y-3">
                    <p class="font-semibold">{{ submissionError }}</p>
                    <div class="flex flex-wrap gap-2">
                        <button
                            type="button"
                            class="inline-flex items-center gap-1.5 rounded-xl bg-red-600 px-4 py-2 text-xs font-bold text-white transition hover:bg-red-700 disabled:opacity-60"
                            :disabled="isSubmitting"
                            @click="retrySubmission"
                        >
                            <RefreshCw class="h-3.5 w-3.5" />
                            <span>Coba Kirim Ulang Jawaban Sekarang</span>
                        </button>
                    </div>
                </div>

                <!-- Navigation Controls: Prev, Next, Submit -->
                <div class="pt-4 flex flex-col sm:flex-row items-center justify-between gap-4">
                    <!-- Tombol Sebelumnya jika terpaginasi -->
                    <button
                        v-if="isPaginated"
                        type="button"
                        :disabled="pathPosition <= 0 || isSubmitting"
                        class="w-full sm:w-auto inline-flex items-center justify-center gap-2 rounded-2xl border border-slate-300 bg-white px-6 py-3.5 text-sm font-bold text-slate-700 shadow-sm transition hover:bg-slate-50 disabled:cursor-not-allowed disabled:opacity-40"
                        @click="prevPage"
                    >
                        <ChevronLeft class="h-4 w-4" />
                        <span>Sebelumnya</span>
                    </button>
                    <div v-else></div>

                    <!-- Indikator Halaman -->
                    <div v-if="isPaginated" class="text-center">
                        <span class="af-on-page text-xs font-bold uppercase tracking-wider text-slate-400 block">Halaman {{ pathPosition + 1 }} dari {{ pathPages.length }}</span>
                        <span v-if="currentPageRange" class="af-on-page text-xs font-semibold text-slate-600 mt-0.5 block">
                            Soal {{ currentPageRange[0] }}{{ currentPageRange[1] !== currentPageRange[0] ? ` - ${currentPageRange[1]}` : '' }} dari {{ totalQuestionsCount }}
                        </span>
                    </div>

                    <!-- Tombol Selanjutnya atau Kirim Jawaban -->
                    <div class="w-full sm:w-auto">
                        <button
                            v-if="isPaginated && !isLastPageOnPath"
                            type="button"
                            :disabled="isSubmitting"
                            :class="[
                                'af-button w-full sm:w-auto inline-flex items-center justify-center gap-2 rounded-2xl px-7 py-3.5 font-bold text-white shadow-sm transition-all duration-300 hover:brightness-95 disabled:cursor-not-allowed disabled:opacity-60',
                                themeClass,
                            ]"
                            @click="nextPage"
                        >
                            <span>Selanjutnya</span>
                            <ChevronRight class="h-4 w-4" />
                        </button>

                        <button
                            v-else
                            type="button"
                            :disabled="isSubmitting"
                            :class="[
                                'af-button w-full sm:w-auto inline-flex items-center justify-center gap-2 rounded-2xl px-7 py-3.5 font-bold text-white shadow-md transition-all duration-300 hover:brightness-95 disabled:cursor-not-allowed disabled:opacity-60',
                                themeClass,
                            ]"
                            @click="openSubmitConfirmation"
                        >
                            <Send class="h-4 w-4" />
                            <span>{{ isSubmitting ? 'Mengirim...' : 'Kirim Jawaban' }}</span>
                        </button>
                    </div>
                </div>
            </section>
        </template>
    </main>

    <!-- Floating question navigator (Daftar Nomor Soal) -->
    <template v-if="isQuestionNavAvailable">
        <button
            v-show="!isQuestionNavOpen"
            type="button"
            :class="[
                'fixed bottom-4 z-40 inline-flex items-center gap-2 rounded-full border border-slate-200 bg-white/95 px-4 py-3 text-xs font-bold text-slate-700 shadow-lg backdrop-blur transition hover:border-indigo-300 hover:text-indigo-700 lg:bottom-auto',
                questionNavTopClass,
                questionNavSide === 'left' ? 'left-4' : 'right-4',
            ]"
            :aria-expanded="false"
            aria-controls="question-navigator"
            title="Tampilkan daftar nomor soal"
            @click="setQuestionNavOpen(true)"
        >
            <LayoutGrid class="h-4 w-4 text-indigo-600" />
            <span>Nomor Soal</span>
            <span class="rounded-full bg-slate-100 px-2 py-0.5 tabular-nums text-slate-600">{{ totalAnsweredCount }}/{{ totalQuestionsCount }}</span>
        </button>

        <div
            v-if="isQuestionDrawerOpen && !isDesktopViewport"
            class="fixed inset-0 z-[60] bg-slate-900/40 backdrop-blur-[1px]"
            @click="setQuestionNavOpen(false)"
        ></div>

        <aside
            v-show="isQuestionNavOpen"
            id="question-navigator"
            aria-label="Daftar nomor soal"
            :class="[
                'af-nav fixed inset-y-0 z-[60] flex w-72 max-w-[85vw] flex-col bg-white shadow-2xl lg:inset-y-auto lg:z-30 lg:max-h-[calc(100vh-8rem)] lg:w-64 lg:max-w-none lg:rounded-3xl lg:border lg:border-slate-200 lg:shadow-lg',
                questionNavTopClass,
                questionNavSide === 'left' ? 'left-0 rounded-r-3xl lg:left-4' : 'right-0 rounded-l-3xl lg:right-4',
            ]"
        >
            <div class="flex items-center justify-between gap-2 border-b border-slate-100 px-4 py-3">
                <div class="flex min-w-0 items-center gap-2">
                    <LayoutGrid class="h-4 w-4 shrink-0 text-indigo-600" />
                    <span class="truncate text-xs font-bold uppercase tracking-wider text-slate-700">Nomor Soal</span>
                </div>
                <div class="flex items-center gap-1">
                    <button
                        type="button"
                        class="rounded-lg p-1.5 text-slate-500 transition hover:bg-slate-100 hover:text-indigo-700"
                        :title="questionNavSide === 'left' ? 'Pindah ke kanan' : 'Pindah ke kiri'"
                        :aria-label="questionNavSide === 'left' ? 'Pindah ke kanan' : 'Pindah ke kiri'"
                        @click="toggleQuestionNavSide"
                    >
                        <ArrowLeftRight class="h-4 w-4" />
                    </button>
                    <button
                        type="button"
                        class="rounded-lg p-1.5 text-slate-500 transition hover:bg-slate-100 hover:text-indigo-700"
                        title="Sembunyikan"
                        aria-label="Sembunyikan daftar nomor soal"
                        @click="setQuestionNavOpen(false)"
                    >
                        <PanelLeftClose v-if="questionNavSide === 'left'" class="h-4 w-4" />
                        <PanelRightClose v-else class="h-4 w-4" />
                    </button>
                </div>
            </div>

            <div class="px-4 pt-3">
                <div class="flex items-center justify-between text-xs font-semibold text-slate-600">
                    <span>{{ totalAnsweredCount }} dari {{ totalQuestionsCount }} terjawab</span>
                    <span v-if="isPaginated" class="text-slate-400">Hal. {{ pathPosition + 1 }}/{{ pathPages.length }}</span>
                </div>
                <div class="mt-2 h-1.5 w-full overflow-hidden rounded-full bg-slate-100">
                    <div
                        class="h-full rounded-full transition-all duration-300"
                        :class="totalAnsweredCount === totalQuestionsCount ? 'bg-emerald-500' : 'bg-indigo-600'"
                        :style="{ width: `${(totalAnsweredCount / totalQuestionsCount) * 100}%` }"
                    ></div>
                </div>
            </div>

            <div class="min-h-0 flex-1 overflow-y-auto px-3 py-3">
                <div class="grid grid-cols-5 gap-1.5 p-1">
                    <button
                        v-for="(q, idx) in answerableQuestions"
                        :key="q.id"
                        type="button"
                        :class="[
                            'relative flex aspect-square w-full items-center justify-center rounded-xl text-xs font-bold tabular-nums transition',
                            isDoubtful(q)
                                ? 'bg-amber-400 text-amber-950 hover:bg-amber-500'
                                : isQuestionAnswered(q)
                                  ? 'bg-emerald-500 text-white hover:bg-emerald-600'
                                  : 'bg-slate-100 text-slate-700 hover:bg-slate-200',
                            activeQuestionId === q.id ? 'ring-2 ring-indigo-600' : '',
                        ]"
                        :title="`Soal ${idx + 1}: ${isQuestionAnswered(q) ? 'Sudah Dijawab' : (q.required ? 'Belum Dijawab (Wajib)' : 'Belum Dijawab')}${isDoubtful(q) ? ' · Ragu-ragu' : ''}`"
                        :aria-current="activeQuestionId === q.id ? 'step' : undefined"
                        @click="goToQuestion(q.id)"
                    >
                        <span>{{ idx + 1 }}</span>
                        <span
                            v-if="q.required && !isQuestionAnswered(q)"
                            class="absolute right-0.5 top-0.5 h-2 w-2 rounded-full bg-red-500 ring-2 ring-white"
                        ></span>
                    </button>
                </div>
            </div>

            <div class="flex flex-wrap gap-x-3 gap-y-1.5 border-t border-slate-100 px-4 py-3 text-[11px] text-slate-500">
                <span class="inline-flex items-center gap-1.5">
                    <span class="h-3 w-3 rounded-md bg-emerald-500"></span>
                    <span>Dijawab</span>
                </span>
                <span class="inline-flex items-center gap-1.5">
                    <span class="h-3 w-3 rounded-md bg-slate-200"></span>
                    <span>Belum</span>
                </span>
                <span v-if="canMarkDoubt" class="inline-flex items-center gap-1.5">
                    <span class="h-3 w-3 rounded-md bg-amber-400"></span>
                    <span>Ragu-ragu</span>
                </span>
                <span class="inline-flex items-center gap-1.5">
                    <span class="h-2 w-2 rounded-full bg-red-500"></span>
                    <span>Wajib</span>
                </span>
                <span class="inline-flex items-center gap-1.5">
                    <span class="h-3 w-3 rounded-md ring-2 ring-inset ring-indigo-600"></span>
                    <span>Sedang dibaca</span>
                </span>
            </div>
        </aside>
    </template>

    <!--
        Exam start confirmation: rules, number of questions and duration. The box keeps a space above
        and below it on every screen; its content scrolls inside it, with the buttons always in view.
    -->
    <div
        v-if="isStartModalOpen"
        class="fixed inset-0 z-[80] flex items-center justify-center bg-slate-950/60 px-3 py-4 backdrop-blur-sm sm:px-6 sm:py-10"
        data-testid="exam-start-overlay"
    >
        <section
            role="dialog"
            aria-modal="true"
            aria-labelledby="exam-start-title"
            class="af-card af-header flex max-h-full w-full max-w-3xl flex-col overflow-hidden rounded-3xl border border-slate-200 bg-white shadow-2xl"
        >
            <div class="min-h-0 flex-1 overflow-y-auto overscroll-contain" data-testid="exam-start-body">
                <img v-if="design?.headerImage" :src="design.headerImage" alt="" class="af-header-image af-header-image-inset" />
                <div :class="['h-3', themeClass]"></div>
                <!-- A column, so the candidate's data comes first in Mode pewawancara and after the rules otherwise. -->
                <div class="flex flex-col p-6 sm:p-8">
                    <span
                        class="inline-flex items-center gap-1.5 self-start rounded-full border border-indigo-100 bg-indigo-50 px-3 py-1 text-xs font-bold text-indigo-700"
                    >
                        <ScrollText class="h-3.5 w-3.5" />
                        {{ isInterview ? 'Konfirmasi Wawancara' : 'Konfirmasi Ujian' }}
                    </span>
                    <div v-if="design?.logo" class="mt-4 flex" :style="{ justifyContent: logoJustify(design) }">
                        <img :src="design.logo" alt="Logo" class="af-logo" />
                    </div>
                    <h1
                        id="exam-start-title"
                        :class="['mt-3 text-2xl font-black leading-tight text-slate-900 sm:text-3xl', design ? 'af-title' : '']"
                        :style="design ? undefined : { fontFamily: quizForm.settings.questionFont ?? 'inherit' }"
                    >
                        <RichContent :content="quizForm.title" />
                    </h1>
                    <CollapsibleContent v-if="quizForm.description" :collapsed-height="100" class="mt-2">
                        <RichContent :content="quizForm.description" as="p" lists class="text-sm text-slate-500" />
                    </CollapsibleContent>

                    <!-- Mode pewawancara: the candidate is named first, in sight when the box opens. -->
                    <div
                        v-if="identityEditable"
                        :class="['rounded-2xl border border-indigo-100 bg-indigo-50/40 p-4 sm:p-5', isInterview ? 'mt-5' : 'order-1 mt-6']"
                        data-testid="exam-start-identity"
                    >
                        <h2 class="flex items-center gap-2 text-xs font-bold uppercase tracking-wider text-indigo-700">
                            <UserRound class="h-4 w-4" />
                            {{ isInterview ? 'Data Calon yang Diwawancarai' : 'Identitas Peserta' }}
                        </h2>
                        <p class="mt-1 text-xs text-slate-500">
                            {{
                                isInterview
                                    ? 'Satu isian untuk satu calon. Data ini tidak dapat diubah setelah wawancara dimulai.'
                                    : 'Isi dengan benar. Data ini tidak dapat diubah setelah ujian dimulai.'
                            }}
                        </p>
                        <RespondentIdentityFields
                            v-model:name="identity.name"
                            v-model:kelas="identity.kelas"
                            v-model:email="email"
                            v-model:number="identity.number"
                            v-model:school="identity.school"
                            :interview="isInterview"
                            :fields="identityFields"
                            :classes="quizForm.respondentClasses ?? []"
                            :errors="identityErrors"
                            id-prefix="start-identity"
                            class="mt-4"
                        />
                    </div>

                    <div class="mt-5 grid grid-cols-2 gap-3">
                        <div class="rounded-2xl border border-slate-200 bg-slate-50 p-4">
                            <div class="flex items-center gap-2 text-xs font-bold uppercase tracking-wider text-slate-500">
                                <ListChecks class="h-4 w-4 text-indigo-600" />
                                Jumlah Soal
                            </div>
                            <p class="mt-1.5 text-2xl font-black text-slate-900">{{ examQuestionCount }} <span class="text-sm font-bold text-slate-500">soal</span></p>
                            <p v-if="examRequiredCount > 0" class="mt-0.5 text-xs text-slate-500">{{ examRequiredCount }} soal wajib dijawab</p>
                        </div>
                        <div class="rounded-2xl border border-slate-200 bg-slate-50 p-4">
                            <div class="flex items-center gap-2 text-xs font-bold uppercase tracking-wider text-slate-500">
                                <Clock class="h-4 w-4 text-indigo-600" />
                                Durasi
                            </div>
                            <p class="mt-1.5 text-2xl font-black text-slate-900">{{ examDurationLabel }}</p>
                            <p v-if="examTimeLimitMinutes" class="mt-0.5 text-xs text-slate-500">Dihitung sejak tombol mulai ditekan</p>
                        </div>
                    </div>

                    <div class="mt-6">
                        <h2 class="text-xs font-bold uppercase tracking-wider text-slate-500">{{ isInterview ? 'Petunjuk' : 'Aturan Mengerjakan' }}</h2>
                        <ol class="mt-3 space-y-2.5">
                            <li v-for="(rule, index) in examRules" :key="index" class="flex items-start gap-3 text-sm leading-relaxed text-slate-700">
                                <span class="mt-0.5 flex h-5 w-5 shrink-0 items-center justify-center rounded-full bg-indigo-100 text-[11px] font-black text-indigo-700">
                                    {{ index + 1 }}
                                </span>
                                <span>{{ rule }}</span>
                            </li>
                        </ol>
                    </div>

                    <div v-if="requiresExamToken" class="order-2 mt-6 rounded-2xl border border-amber-200 bg-amber-50/50 p-4 sm:p-5">
                        <label for="exam-token" class="flex items-center gap-2 text-xs font-bold uppercase tracking-wider text-amber-800">
                            <KeyRound class="h-4 w-4" />
                            Token Ujian
                        </label>
                        <p class="mt-1 text-xs text-slate-600">Minta token kepada pengawas. Huruf besar atau kecil sama saja.</p>
                        <input
                            id="exam-token"
                            ref="examTokenInput"
                            :value="examToken"
                            type="text"
                            inputmode="text"
                            autocomplete="off"
                            autocapitalize="characters"
                            autocorrect="off"
                            spellcheck="false"
                            :maxlength="EXAM_TOKEN_LENGTH"
                            placeholder="••••••"
                            :aria-invalid="Boolean(examTokenError)"
                            :aria-describedby="examTokenError ? 'exam-token-error' : undefined"
                            :class="[
                                'mt-3 w-full rounded-2xl border-2 bg-white px-4 py-3 text-center font-mono text-3xl font-black uppercase tracking-[0.5em] text-slate-900 outline-none transition placeholder:text-slate-300 focus:ring-4 sm:max-w-xs',
                                examTokenError ? 'border-red-400 focus:ring-red-100' : 'border-amber-300 focus:border-amber-500 focus:ring-amber-100',
                            ]"
                            @input="updateExamToken"
                            @keydown.enter.prevent="startExam"
                        />
                        <p v-if="examTokenError" id="exam-token-error" class="mt-2 flex items-start gap-1.5 text-sm font-semibold text-red-700" role="alert">
                            <AlertCircle class="mt-0.5 h-4 w-4 shrink-0" />
                            {{ examTokenError }}
                        </p>
                    </div>
                </div>
            </div>

            <div class="shrink-0 border-t border-slate-100 px-6 py-4 sm:px-8" data-testid="exam-start-actions">
                <div v-if="startExamError" class="mb-3 flex items-start gap-2 rounded-2xl border border-red-200 bg-red-50 p-3.5 text-sm font-semibold text-red-700">
                    <AlertCircle class="mt-0.5 h-4 w-4 shrink-0" />
                    <span>{{ startExamError }}</span>
                </div>

                <div class="flex flex-col-reverse gap-3 sm:flex-row sm:items-center sm:justify-end">
                    <Link
                        v-if="$page.props.auth?.user"
                        :href="route('dashboard')"
                        class="inline-flex w-full items-center justify-center gap-2 rounded-2xl border border-slate-300 px-5 py-3 text-sm font-bold text-slate-700 transition hover:bg-slate-50 sm:w-auto"
                    >
                        <ArrowLeft class="h-4 w-4" />
                        Kembali
                    </Link>
                    <button
                        type="button"
                        :disabled="isStartingExam"
                        :class="[
                            'af-button inline-flex w-full items-center justify-center gap-2 rounded-2xl px-7 py-3.5 text-sm font-bold text-white shadow-md transition hover:brightness-95 disabled:cursor-wait disabled:opacity-70 sm:w-auto',
                            themeClass,
                        ]"
                        @click="startExam"
                    >
                        <RefreshCw v-if="isStartingExam" class="h-4 w-4 animate-spin" />
                        <Play v-else class="h-4 w-4 fill-current" />
                        <span>{{ isStartingExam ? (isInterview ? 'Memulai wawancara...' : 'Memulai ujian...') : startButtonLabel }}</span>
                    </button>
                </div>
            </div>
        </section>
    </div>

    <!-- Fullscreen Media Lightbox Modal with Zoom In/Out -->
    <MediaLightboxModal
        :show="!!activeLightboxMedia"
        :media="activeLightboxMedia"
        @close="activeLightboxMedia = null"
    />

    <!-- Modal Konfirmasi Kirim Jawaban -->
    <div
        v-if="showSubmitConfirmModal"
        class="fixed inset-0 z-[90] flex items-center justify-center bg-slate-950/60 p-4 backdrop-blur-sm animate-in fade-in duration-200"
    >
        <div class="w-full max-w-lg rounded-3xl border border-slate-200 bg-white p-6 sm:p-8 shadow-2xl transition-all">
            <div class="flex items-center justify-between pb-4 border-b border-slate-100">
                <div class="flex items-center gap-3">
                    <div class="flex h-11 w-11 items-center justify-center rounded-2xl bg-indigo-50 text-indigo-600">
                        <Send class="h-5 w-5" />
                    </div>
                    <div>
                        <h3 class="text-lg font-bold text-slate-900">Konfirmasi Pengiriman Jawaban</h3>
                        <p class="text-xs text-slate-500">Periksa kembali jawaban Anda sebelum dikirim</p>
                    </div>
                </div>
            </div>

            <!-- Stats & Progress Summary -->
            <div class="mt-5 rounded-2xl bg-slate-50 p-4 border border-slate-200/80">
                <div class="flex items-center justify-between text-sm font-bold text-slate-800">
                    <span>Status Pengerjaan</span>
                    <span :class="totalAnsweredCount === totalQuestionsCount ? 'text-emerald-600' : 'text-indigo-600'">
                        {{ totalAnsweredCount }} dari {{ totalQuestionsCount }} Soal Terjawab
                    </span>
                </div>
                <div class="mt-2.5 h-2.5 w-full overflow-hidden rounded-full bg-slate-200">
                    <div
                        class="h-full rounded-full transition-all duration-300"
                        :class="totalAnsweredCount === totalQuestionsCount ? 'bg-emerald-500' : 'bg-indigo-600'"
                        :style="{ width: `${progress}%` }"
                    ></div>
                </div>
            </div>

            <!-- Mode pewawancara: a choice made without its score (or out of range) -->
            <div
                v-if="questionsMissingScores.length > 0"
                class="mt-4 rounded-2xl border border-amber-200 bg-amber-50/80 p-4 text-xs text-amber-900"
                data-testid="missing-scores"
            >
                <div class="flex items-start gap-2.5 text-sm font-bold text-amber-800">
                    <AlertCircle class="h-5 w-5 shrink-0 text-amber-600" />
                    <span>Ada {{ questionsMissingScores.length }} soal yang skornya belum diisi atau di luar rentang.</span>
                </div>
                <p class="mt-1.5 pl-7 leading-relaxed text-amber-800">Setiap pilihan yang dipilih perlu skor 0 sampai skor maksimalnya.</p>
                <div class="mt-3 pl-7">
                    <button
                        type="button"
                        class="inline-flex items-center gap-1.5 rounded-xl bg-amber-600 px-3.5 py-1.5 text-xs font-bold text-white transition hover:bg-amber-700"
                        @click="goToFirstMissingScore"
                    >
                        Isi skornya
                    </button>
                </div>
            </div>

            <!-- Warning if Unanswered Required Questions Exist -->
            <div
                v-if="unansweredRequiredQuestions.length > 0"
                class="mt-4 rounded-2xl border border-red-200 bg-red-50/80 p-4 text-xs text-red-800"
            >
                <div class="flex items-start gap-2.5 font-bold text-red-700 text-sm">
                    <AlertCircle class="h-5 w-5 shrink-0 text-red-600" />
                    <span>Ada {{ unansweredRequiredQuestions.length }} soal wajib (*) yang belum dijawab!</span>
                </div>
                <p class="mt-1.5 pl-7 text-xs text-red-600 leading-relaxed">
                    Anda harus menyelesaikan seluruh soal wajib sebelum dapat mengirimkan jawaban ujian ini.
                </p>
                <div class="mt-3 pl-7">
                    <button
                        type="button"
                        class="inline-flex items-center gap-1.5 rounded-xl bg-red-600 px-3.5 py-1.5 text-xs font-bold text-white hover:bg-red-700 transition"
                        @click="goToFirstUnansweredRequired"
                    >
                        <span>Menuju Soal Belum Terjawab</span>
                        <ChevronRight class="h-3.5 w-3.5" />
                    </button>
                </div>
            </div>

            <!-- Notice if all required answered, but some optional questions unanswered -->
            <div
                v-else-if="totalAnsweredCount < totalQuestionsCount"
                class="mt-4 rounded-2xl border border-amber-200 bg-amber-50/80 p-4 text-xs text-amber-800"
            >
                <div class="flex items-start gap-2.5 font-bold text-amber-700 text-sm">
                    <AlertCircle class="h-5 w-5 shrink-0 text-amber-600" />
                    <span>Masih ada {{ totalQuestionsCount - totalAnsweredCount }} soal belum dijawab.</span>
                </div>
                <p class="mt-1.5 pl-7 text-xs text-amber-700 leading-relaxed">
                    Semua soal wajib sudah terisi, namun masih ada soal opsional yang kosong. Apakah Anda yakin ingin langsung mengumpulkan?
                </p>
            </div>

            <!-- Complete check message if all answered (and every typed score is filled) -->
            <div
                v-else-if="questionsMissingScores.length === 0"
                class="mt-4 rounded-2xl border border-emerald-200 bg-emerald-50/80 p-4 text-xs text-emerald-800"
            >
                <div class="flex items-center gap-2 font-bold text-emerald-700 text-sm">
                    <CheckCircle2 class="h-5 w-5 text-emerald-600" />
                    <span>Luar biasa! Seluruh soal sudah selesai dijawab.</span>
                </div>
                <p class="mt-1 text-xs text-emerald-700 pl-7">
                    Pastikan Anda sudah yakin dengan semua pilihan jawaban sebelum mengirim.
                </p>
            </div>

            <!-- Questions still marked "Ragu-ragu" -->
            <div v-if="doubtfulQuestions.length" class="mt-3 rounded-2xl border border-amber-200 bg-amber-50/80 p-4 text-xs text-amber-900">
                <div class="flex items-start gap-2.5 text-sm font-bold text-amber-800">
                    <Flag class="h-5 w-5 shrink-0 fill-current text-amber-500" />
                    <span>
                        {{ doubtfulQuestions.length }} soal masih ditandai ragu-ragu: nomor
                        {{ doubtfulQuestions.map((question) => getQuestionNumber(question.id)).join(', ') }}.
                    </span>
                </div>
                <p class="mt-1.5 pl-7 leading-relaxed text-amber-800">Periksa lagi bila masih ada waktu. Jika dikirim sekarang, jawabannya terkirim apa adanya.</p>
                <div class="mt-3 pl-7">
                    <button
                        type="button"
                        class="inline-flex items-center gap-1.5 rounded-xl bg-amber-500 px-3.5 py-1.5 text-xs font-bold text-amber-950 transition hover:bg-amber-400"
                        @click="goToFirstDoubtful"
                    >
                        <span>Periksa Soal Ragu-ragu</span>
                        <ChevronRight class="h-3.5 w-3.5" />
                    </button>
                </div>
            </div>

            <!-- Action Buttons -->
            <div class="mt-6 flex flex-col-reverse sm:flex-row items-center justify-end gap-3 pt-4 border-t border-slate-100">
                <button
                    type="button"
                    class="w-full sm:w-auto rounded-2xl border border-slate-300 px-5 py-3 text-xs font-bold text-slate-700 hover:bg-slate-50 transition"
                    @click="showSubmitConfirmModal = false"
                >
                    Periksa Kembali
                </button>
                <button
                    type="button"
                    :disabled="isSubmitting || unansweredRequiredQuestions.length > 0 || questionsMissingScores.length > 0"
                    :class="[
                        'af-button w-full sm:w-auto inline-flex items-center justify-center gap-2 rounded-2xl px-6 py-3 text-xs font-bold text-white shadow-md transition-all duration-300',
                        themeClass,
                        'hover:brightness-95 disabled:cursor-not-allowed disabled:opacity-50',
                    ]"
                    @click="confirmAndSubmit"
                >
                    <Send class="h-3.5 w-3.5" />
                    <span>{{ isSubmitting ? 'Mengirim...' : 'Ya, Kirim Jawaban Sekarang' }}</span>
                </button>
            </div>
        </div>
    </div>

    <!--
        Locked: like a page of the form itself (its background, a white card under the theme colour),
        saying in a few words what happened, that the answers are safe, and the one thing to do.
    -->
    <div
        v-if="isLocked && !isSubmitted"
        role="alertdialog"
        aria-modal="true"
        aria-labelledby="lock-title"
        aria-describedby="lock-status"
        :class="[
            'af-page fixed inset-0 z-[100] flex items-start justify-center overflow-y-auto px-4 py-10 sm:items-center',
            design ? '' : (quizForm.settings.backgroundColorClass ?? 'bg-violet-50'),
        ]"
        :style="design ? pageBackgroundStyle(design) : undefined"
        data-testid="lock-screen"
    >
        <div class="w-full max-w-[640px] space-y-3">
            <section class="af-card overflow-hidden rounded-lg border border-slate-200 bg-white shadow-sm">
                <div :class="['af-header-bar h-2.5', themeClass]"></div>
                <div class="px-6 pb-6 pt-5 sm:px-8">
                    <p class="truncate text-sm text-slate-500">{{ quizForm.title }}</p>
                    <div class="mt-4 flex items-center gap-3">
                        <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-full bg-rose-50 text-rose-600">
                            <Lock class="h-5 w-5" />
                        </span>
                        <h2 id="lock-title" class="text-2xl text-slate-900 sm:text-[28px]">Ujian terkunci</h2>
                    </div>
                    <p class="mt-3 text-[15px] leading-relaxed text-slate-700">Anda keluar dari halaman ujian. Jawaban Anda tetap aman.</p>
                </div>

                <div id="lock-status" class="border-t border-slate-200 px-6 py-5 sm:px-8" aria-live="polite">
                    <p v-if="isSubmitting" class="flex items-center gap-2.5 text-sm font-medium text-slate-700">
                        <RefreshCw class="h-4 w-4 animate-spin text-slate-500" />
                        Waktu habis. Jawaban sedang dikirim…
                    </p>
                    <div v-else-if="hasRequestedUnlock" class="flex items-start gap-3">
                        <RefreshCw class="mt-0.5 h-4 w-4 shrink-0 animate-spin text-slate-500" />
                        <p class="text-sm text-slate-700">
                            <span class="block font-medium">Menunggu pengawas membuka kunci</span>
                            <span class="text-slate-500">Halaman ini terbuka sendiri.</span>
                        </p>
                    </div>
                    <p v-else-if="isConnectionLost" class="flex items-start gap-2.5 text-sm text-amber-800">
                        <WifiOff class="mt-0.5 h-4 w-4 shrink-0" />
                        Tidak ada koneksi. Pengawas diberi tahu begitu tersambung lagi.
                    </p>
                    <div v-else class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                        <p class="text-sm text-slate-500">Pengawas yang membuka kunci ujian Anda.</p>
                        <button
                            type="button"
                            :class="[
                                'af-button inline-flex items-center justify-center gap-2 rounded-md px-6 py-2.5 text-sm font-medium text-white shadow-sm transition hover:brightness-95 disabled:opacity-60',
                                themeClass,
                            ]"
                            :disabled="isRequestingUnlock"
                            data-testid="request-unlock"
                            @click="requestUnlock"
                        >
                            <RefreshCw v-if="isRequestingUnlock" class="h-4 w-4 animate-spin" />
                            Minta dibuka
                        </button>
                    </div>

                    <p v-if="unlockError || submissionError" class="mt-3 text-sm text-rose-700" role="alert">
                        {{ unlockError || submissionError }}
                    </p>
                </div>
            </section>

            <section
                v-if="hasCountdownTimer && timeRemaining > 0 && !isSubmitting"
                class="af-card flex items-center justify-between gap-4 rounded-lg border border-slate-200 bg-white px-6 py-4 sm:px-8"
            >
                <span class="flex items-center gap-2.5 text-sm text-slate-600" title="Jawaban terkirim otomatis bila waktu habis">
                    <Clock class="h-4 w-4 shrink-0 text-slate-400" />
                    Sisa waktu
                </span>
                <span class="shrink-0 whitespace-nowrap text-lg font-medium tabular-nums text-slate-900 sm:text-xl">{{ formattedTime }}</span>
            </section>
        </div>
    </div>
    </div>
</template>

<style scoped>
.pattern-none {
    background-image: none;
}
.pattern-dots {
    background-image: radial-gradient(rgba(99, 102, 241, 0.15) 1.5px, transparent 1.5px);
    background-size: 20px 20px;
}
.pattern-grid {
    background-image:
        linear-gradient(rgba(99, 102, 241, 0.08) 1px, transparent 1px), linear-gradient(90deg, rgba(99, 102, 241, 0.08) 1px, transparent 1px);
    background-size: 20px 20px;
}
.pattern-diagonal {
    background-image: repeating-linear-gradient(45deg, rgba(99, 102, 241, 0.05) 0px, rgba(99, 102, 241, 0.05) 2px, transparent 2px, transparent 10px);
}
.pattern-waves {
    background-image:
        radial-gradient(
            circle at 100% 150%,
            transparent 24%,
            rgba(99, 102, 241, 0.06) 24%,
            rgba(99, 102, 241, 0.06) 28%,
            transparent 28%,
            transparent
        ),
        radial-gradient(circle at 0% 150%, transparent 24%, rgba(99, 102, 241, 0.06) 24%, rgba(99, 102, 241, 0.06) 28%, transparent 28%, transparent);
    background-size: 20px 20px;
}
.pattern-zigzag {
    background-image:
        linear-gradient(135deg, rgba(99, 102, 241, 0.05) 25%, transparent 25%),
        linear-gradient(225deg, rgba(99, 102, 241, 0.05) 25%, transparent 25%), linear-gradient(45deg, rgba(99, 102, 241, 0.05) 25%, transparent 25%),
        linear-gradient(315deg, rgba(99, 102, 241, 0.05) 25%, transparent 25%);
    background-position:
        10px 0,
        10px 0,
        0 0,
        0 0;
    background-size: 20px 20px;
    background-repeat: repeat;
}
.pattern-hexagons {
    background-image:
        radial-gradient(circle at 50% 50%, rgba(99, 102, 241, 0.06) 10%, transparent 10%),
        radial-gradient(circle at 0% 0%, rgba(99, 102, 241, 0.06) 10%, transparent 10%),
        radial-gradient(circle at 100% 0%, rgba(99, 102, 241, 0.06) 10%, transparent 10%),
        radial-gradient(circle at 100% 100%, rgba(99, 102, 241, 0.06) 10%, transparent 10%),
        radial-gradient(circle at 0% 100%, rgba(99, 102, 241, 0.06) 10%, transparent 10%);
    background-size: 30px 30px;
}
.pattern-blueprint {
    background-image:
        linear-gradient(rgba(255, 255, 255, 0.2) 1px, transparent 1px), linear-gradient(90deg, rgba(255, 255, 255, 0.2) 1px, transparent 1px);
    background-size: 20px 20px;
}
.pattern-bubbles {
    background-image:
        radial-gradient(circle, rgba(99, 102, 241, 0.04) 20%, transparent 20%), radial-gradient(circle, rgba(99, 102, 241, 0.05) 15%, transparent 15%);
    background-size: 40px 40px;
    background-position:
        0 0,
        20px 20px;
}
.pattern-triangles {
    background-image:
        linear-gradient(
            30deg,
            rgba(99, 102, 241, 0.04) 12%,
            transparent 12.5%,
            transparent 87%,
            rgba(99, 102, 241, 0.04) 87.5%,
            rgba(99, 102, 241, 0.04)
        ),
        linear-gradient(
            150deg,
            rgba(99, 102, 241, 0.04) 12%,
            transparent 12.5%,
            transparent 87%,
            rgba(99, 102, 241, 0.04) 87.5%,
            rgba(99, 102, 241, 0.04)
        ),
        linear-gradient(
            270deg,
            rgba(99, 102, 241, 0.04) 25%,
            transparent 25.5%,
            transparent 74%,
            rgba(99, 102, 241, 0.04) 74.5%,
            rgba(99, 102, 241, 0.04)
        );
    background-size: 30px 52px;
}
</style>
