<script setup lang="ts">
import BrandMark from '@/components/BrandMark.vue';
import { BRAND_NAME } from '@/lib/brand';
import { copyText } from '@/lib/clipboard';
import AccountMenu from '@/components/AccountMenu.vue';
import OnlineAddressMenu from '@/components/OnlineAddressMenu.vue';
import FormCardPreview from '@/components/FormCardPreview.vue';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Popover, PopoverContent, PopoverTrigger } from '@/components/ui/popover';
import { useToast } from '@/composables/useToast';
import { formTemplates } from '@/constants/dashboard';
import type { QuizFolder, RecentForm } from '@/types/quiz';
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import axios from 'axios';
import {
    AArrowDown,
    Award,
    BookOpen,
    ChartColumn,
    Check,
    ChevronRight,
    Clipboard,
    ClipboardList,
    Coins,
    ExternalLink,
    FilePenLine,
    Folder,
    FolderInput,
    FolderOpen,
    FolderPlus,
    GraduationCap,
    Grid3X3,
    Heart,
    HelpCircle,
    History,
    Info,
    Key,
    LayoutDashboard,
    Library,
    List,
    LogOut,
    MessageSquare,
    MoreVertical,
    PencilLine,
    PlusCircle,
    RotateCcw,
    Search,
    Settings,
    Shield,
    Sheet,
    Sparkles,
    Trash2,
    Users,
    Wallet,
    X,
} from 'lucide-vue-next';
import { computed, nextTick, ref, type Ref } from 'vue';

type FolderModalMode = 'create' | 'rename' | 'delete';
type FormDeleteMode = 'trash' | 'force';

const props = defineProps<{
    recentForms: RecentForm[];
    folders: QuizFolder[];
    createFolderUrl: string;
    stats?: {
        totalForms: number;
        publishedForms: number;
        totalResponses: number;
        pendingUnlocks: number;
    };
    studentStats?: {
        totalAssigned: number;
        completed: number;
        pending: number;
        className: string;
    };
    /** Rekap Kuis add-on installed: its tile shows in the apps menu. */
    quizRecapEnabled?: boolean;
}>();

const page = usePage<any>();
const user = computed(() => page.props.auth?.user);
const isStudent = computed(() => {
    const u = user.value;
    if (!u) return false;
    return u.role === 'siswa' || u.role === 'murid' || (!u.is_admin && u.role !== 'guru' && !!u.nis);
});

const dashboardStats = computed(
    () =>
        props.stats ?? {
            totalForms: props.recentForms.filter((f) => !f.isTrashed).length,
            publishedForms: props.recentForms.filter((f) => f.isPublished && !f.isTrashed).length,
            totalResponses: 0,
            pendingUnlocks: 0,
        },
);

const showTemplateHint = ref(false);
const searchQuery = ref('');
const viewMode = ref<'grid' | 'list'>('grid');
const statusFilter = ref<'all' | 'published' | 'draft' | 'trash' | 'pending' | 'completed'>('all');
const folderFilter = ref<number | ''>('');
const sortDirection = ref<'desc' | 'asc'>('desc');
const isTemplateGalleryOpen = ref(true);
const activeMenuId = ref<number | null>(null);
/** The form card whose details (the i in its corner) are open. */
const activeInfoId = ref<number | null>(null);
const activeFolderMenuId = ref<number | null>(null);
/**
 * One menu (or details) of the cards open at a time. A menu still closing, such as the one left by
 * Escape or by a click on the next ⋮, only clears itself, so it never shuts the one just opened.
 */
function oneOpenAtATime(openId: Ref<number | null>): (id: number, isOpen: boolean) => void {
    return (id, isOpen) => {
        if (isOpen) {
            openId.value = id;
        } else if (openId.value === id) {
            openId.value = null;
        }
    };
}
const setFormMenuOpen = oneOpenAtATime(activeMenuId);
const setFormInfoOpen = oneOpenAtATime(activeInfoId);
const setFolderMenuOpen = oneOpenAtATime(activeFolderMenuId);
const menuItemClass = 'cursor-pointer gap-3 rounded-xl px-3 py-2 font-semibold text-slate-700 focus:bg-slate-100 focus:text-slate-900';
const dangerMenuItemClass = 'cursor-pointer gap-3 rounded-xl px-3 py-2 font-semibold text-red-600 focus:bg-red-50 focus:text-red-700';
const draggedFormId = ref<number | null>(null);
const activeDropFolderId = ref<number | null>(null);
const isHomeDropActive = ref(false);
const { toastMessage, showToast } = useToast();
const folderModalMode = ref<FolderModalMode | null>(null);
const selectedFolder = ref<QuizFolder | null>(null);
const folderNameInput = ref('');
const folderNameError = ref('');
const folderNameField = ref<HTMLInputElement | null>(null);
/** Pindahkan ke folder: the form, and where it goes: a folder, out of its folder ('none'), or a new folder ('new'). */
const formToMove = ref<RecentForm | null>(null);
const moveTarget = ref<number | 'none' | 'new' | null>(null);
const newFolderName = ref('');
const newFolderField = ref<HTMLInputElement | null>(null);
const isMovingForm = ref(false);
const moveError = ref('');
const moveDialog = ref<HTMLElement | null>(null);
const formDeleteMode = ref<FormDeleteMode | null>(null);
const selectedForm = ref<RecentForm | null>(null);
const formDeleteConfirmation = ref('');
/** Ganti nama: the card whose exam is being renamed, from its ⋮ menu. */
const formToRename = ref<RecentForm | null>(null);
const formRenameInput = ref('');
const formRenameError = ref('');
const isRenamingForm = ref(false);
const formRenameField = ref<HTMLInputElement | null>(null);
const normalizedSearchQuery = computed(() => searchQuery.value.trim().toLowerCase());
const folders = computed(() => props.folders);
/** A colleague's exam shared with you keeps its owner's folder, which is not one of yours to open. */
const ownFolderIds = computed(() => new Set(folders.value.map((folder) => folder.id)));
const filteredRecentForms = computed(() => {
    const filtered = props.recentForms.filter((form) => {
        const matchesSearch =
            !normalizedSearchQuery.value ||
            [form.title, form.description, form.updatedLabel, form.folder ?? '', form.ownerName ?? ''].some((value) =>
                value.toLowerCase().includes(normalizedSearchQuery.value),
            );

        if (isStudent.value) {
            const matchesStudentStatus =
                statusFilter.value === 'all' ||
                (statusFilter.value === 'pending' && !form.hasSubmitted) ||
                (statusFilter.value === 'completed' && form.hasSubmitted);

            return matchesSearch && matchesStudentStatus;
        }

        const matchesStatus =
            (statusFilter.value === 'all' && !form.isTrashed) ||
            (statusFilter.value === 'published' && form.isPublished && !form.isTrashed) ||
            (statusFilter.value === 'draft' && !form.isPublished && !form.isTrashed) ||
            (statusFilter.value === 'trash' && form.isTrashed);
        const matchesFolder = statusFilter.value === 'trash' || !folderFilter.value || (form.folderId === folderFilter.value && !form.isTrashed);

        return matchesSearch && matchesStatus && matchesFolder;
    });

    return [...filtered].sort((first, second) => {
        const firstTime = new Date(first.updatedAt).getTime();
        const secondTime = new Date(second.updatedAt).getTime();

        return sortDirection.value === 'desc' ? secondTime - firstTime : firstTime - secondTime;
    });
});

const visibleTemplates = computed(() => (isTemplateGalleryOpen.value ? formTemplates : formTemplates.slice(0, 3)));
const statusFilterLabel = computed(() => {
    if (isStudent.value) {
        if (statusFilter.value === 'pending') {
            return 'Belum Dikerjakan';
        }
        if (statusFilter.value === 'completed') {
            return 'Sudah Dikerjakan';
        }

        return 'Semua Formulir';
    }

    if (statusFilter.value === 'published') {
        return 'Terbit';
    }

    if (statusFilter.value === 'draft') {
        return 'Draf';
    }

    if (statusFilter.value === 'trash') {
        return 'Sampah';
    }

    return 'Semua formulir';
});
const activeFolderFilter = computed(() => folders.value.find((folder) => folder.id === folderFilter.value) ?? null);
/** Folders whose name matches the search, like the forms. */
const visibleFolders = computed(() =>
    normalizedSearchQuery.value ? folders.value.filter((folder) => folder.name.toLowerCase().includes(normalizedSearchQuery.value)) : folders.value,
);
/** The folders sit above the forms on Beranda: not inside a folder, in Sampah, or for a search no folder matches. */
const showFolders = computed(
    () => !isStudent.value && statusFilter.value !== 'trash' && !activeFolderFilter.value && (!normalizedSearchQuery.value || visibleFolders.value.length > 0),
);
const draggedForm = computed(() => props.recentForms.find((form) => form.id === draggedFormId.value) ?? null);
const canMoveForm = computed(() => {
    const form = formToMove.value;
    const target = moveTarget.value;

    if (!form || target === null || isMovingForm.value) {
        return false;
    }
    if (target === 'new') {
        return newFolderName.value.trim() !== '';
    }
    if (target === 'none') {
        return Boolean(form.folderId);
    }

    return target !== form.folderId;
});

function copyPublicUrl(form: RecentForm): void {
    copyText(form.publicUrl).then((isCopied) => showToast(isCopied ? 'Tautan publik disalin' : 'Browser tidak mengizinkan copy otomatis'));
    activeMenuId.value = null;
}

/** A menu item that opened a dialog leaves the focus there, not on the ⋮ the menu came from. */
function keepDialogFocus(event: Event): void {
    if (folderModalMode.value || formDeleteMode.value || formToRename.value || formToMove.value) {
        event.preventDefault();
    }
}

function openRenameFormModal(form: RecentForm): void {
    activeMenuId.value = null;
    formToRename.value = form;
    formRenameInput.value = form.title;
    formRenameError.value = '';
    // The name ready to type over, as in a file manager.
    nextTick(() => {
        formRenameField.value?.focus();
        formRenameField.value?.select();
    });
}

function closeRenameFormModal(): void {
    formToRename.value = null;
    formRenameInput.value = '';
    formRenameError.value = '';
}

/** Only the title changes: the link of the exam stays, so links already shared keep working. */
function submitRenameFormModal(): void {
    const form = formToRename.value;
    const title = formRenameInput.value.trim();

    if (!form || !title || isRenamingForm.value) {
        return;
    }
    if (title === form.title) {
        closeRenameFormModal();

        return;
    }

    isRenamingForm.value = true;
    formRenameError.value = '';
    router.patch(
        form.renameUrl,
        { title },
        {
            preserveScroll: true,
            onSuccess: () => {
                closeRenameFormModal();
                showToast('Nama ujian diganti');
            },
            onError: (errors) => {
                formRenameError.value = errors.title ?? 'Nama ujian belum bisa diganti. Coba lagi.';
            },
            onFinish: () => {
                isRenamingForm.value = false;
            },
        },
    );
}

function duplicateForm(form: RecentForm): void {
    activeMenuId.value = null;
    router.post(form.duplicateUrl);
}

function openFolder(folder: QuizFolder): void {
    folderFilter.value = folder.id;
    searchQuery.value = '';
}

/** The name field ready to type in (over the old name when renaming). */
function focusFolderNameField(): void {
    nextTick(() => {
        folderNameField.value?.focus();
        folderNameField.value?.select();
    });
}

function openCreateFolderModal(): void {
    selectedFolder.value = null;
    folderNameInput.value = '';
    folderNameError.value = '';
    folderModalMode.value = 'create';
    focusFolderNameField();
}

function openRenameFolderModal(folder: QuizFolder): void {
    activeFolderMenuId.value = null;
    selectedFolder.value = folder;
    folderNameInput.value = folder.name;
    folderNameError.value = '';
    folderModalMode.value = 'rename';
    focusFolderNameField();
}

function openDeleteFolderModal(folder: QuizFolder): void {
    activeFolderMenuId.value = null;
    selectedFolder.value = folder;
    folderNameInput.value = folder.name;
    folderNameError.value = '';
    folderModalMode.value = 'delete';
}

function closeFolderModal(): void {
    folderModalMode.value = null;
    selectedFolder.value = null;
    folderNameInput.value = '';
    folderNameError.value = '';
}

function showFolderNameError(errors: Record<string, string>): void {
    folderNameError.value = errors.name ?? 'Folder belum bisa disimpan. Coba lagi.';
}

function submitFolderModal(): void {
    if (folderModalMode.value === 'create') {
        const name = folderNameInput.value.trim();

        if (!name) {
            return;
        }

        router.post(
            props.createFolderUrl,
            { name },
            {
                preserveScroll: true,
                onSuccess: () => {
                    closeFolderModal();
                    showToast('Folder dibuat');
                },
                onError: showFolderNameError,
            },
        );

        return;
    }

    if (folderModalMode.value === 'rename' && selectedFolder.value) {
        const name = folderNameInput.value.trim();

        if (!name) {
            return;
        }

        router.patch(
            selectedFolder.value.updateUrl,
            { name },
            {
                preserveScroll: true,
                onSuccess: () => {
                    closeFolderModal();
                    showToast('Nama folder diganti');
                },
                onError: showFolderNameError,
            },
        );

        return;
    }

    if (folderModalMode.value === 'delete' && selectedFolder.value) {
        router.delete(selectedFolder.value.deleteUrl, {
            preserveScroll: true,
            onSuccess: () => {
                if (folderFilter.value === selectedFolder.value?.id) {
                    folderFilter.value = '';
                }

                closeFolderModal();
                showToast('Folder dihapus');
            },
        });
    }
}

function openMoveDialog(form: RecentForm): void {
    activeMenuId.value = null;
    formToMove.value = form;
    moveTarget.value = null;
    newFolderName.value = '';
    moveError.value = '';
    // The keyboard starts on the first folder it can pick, so Escape and the arrows work at once.
    nextTick(() => {
        const dialog = moveDialog.value;
        (dialog?.querySelector<HTMLElement>('[role="radio"]:not([disabled])') ?? dialog?.querySelector<HTMLElement>('form button'))?.focus();
    });
}

function closeMoveDialog(): void {
    const movedFormId = formToMove.value?.id;

    formToMove.value = null;
    moveTarget.value = null;
    newFolderName.value = '';
    moveError.value = '';
    // Back on the ⋮ the dialog came from, when the card is still on the page.
    nextTick(() => document.querySelector<HTMLElement>(`[data-form-menu-trigger="${movedFormId}"]`)?.focus());
}

function chooseNewFolder(): void {
    moveTarget.value = 'new';
    nextTick(() => newFolderField.value?.focus());
}

/** Into a folder, out of its folder, or into a new folder made with the name typed. */
function submitMoveDialog(): void {
    const form = formToMove.value;
    const target = moveTarget.value;

    if (!form || target === null || !canMoveForm.value) {
        return;
    }

    const folderName =
        target === 'new' ? newFolderName.value.trim() : target === 'none' ? null : (folders.value.find((folder) => folder.id === target)?.name ?? null);

    isMovingForm.value = true;
    moveError.value = '';
    router.patch(form.moveFolderUrl, target === 'new' ? { folder: folderName } : { folder_id: target === 'none' ? null : target }, {
        preserveScroll: true,
        onSuccess: () => {
            // A dialog opened for another form while this one was on its way stays open.
            if (formToMove.value?.id === form.id) {
                closeMoveDialog();
            }
            showToast(folderName ? `Dipindahkan ke ${folderName}` : 'Dikeluarkan dari folder');
        },
        onError: (errors) => {
            // Most likely the folder was deleted in another tab: say so and show the folders as they are now.
            moveError.value = Object.values(errors)[0] ?? 'Formulir belum bisa dipindahkan. Coba lagi.';
            moveTarget.value = null;
            router.reload({ only: ['folders'] });
        },
        onFinish: () => {
            isMovingForm.value = false;
        },
    });
}

function removeFromFolder(form: RecentForm): void {
    activeMenuId.value = null;

    if (!form.folderId) {
        return;
    }

    router.patch(
        form.moveFolderUrl,
        { folder_id: null },
        {
            preserveScroll: true,
            onSuccess: () => showToast('Formulir dikeluarkan dari folder'),
        },
    );
}

function startDraggingForm(form: RecentForm, event: DragEvent): void {
    if (form.isTrashed) {
        return;
    }

    draggedFormId.value = form.id;
    event.dataTransfer?.setData('text/plain', String(form.id));
    if (event.dataTransfer) {
        event.dataTransfer.effectAllowed = 'move';
    }
}

function dropFormIntoFolder(folder: QuizFolder): void {
    const formId = draggedFormId.value;
    activeDropFolderId.value = null;
    draggedFormId.value = null;

    if (!formId) {
        return;
    }

    const form = props.recentForms.find((candidate) => candidate.id === formId);

    if (!form || form.isTrashed || form.folderId === folder.id) {
        return;
    }

    router.patch(
        form.moveFolderUrl,
        { folder_id: folder.id },
        {
            preserveScroll: true,
            onSuccess: () => showToast(`Dipindahkan ke ${folder.name}`),
        },
    );
}

function dropFormOutOfFolder(): void {
    const formId = draggedFormId.value;
    isHomeDropActive.value = false;
    activeDropFolderId.value = null;
    draggedFormId.value = null;

    if (!formId) {
        return;
    }

    const form = props.recentForms.find((candidate) => candidate.id === formId);

    if (!form || form.isTrashed || !form.folderId) {
        return;
    }

    router.patch(
        form.moveFolderUrl,
        { folder_id: null },
        {
            preserveScroll: true,
            onSuccess: () => showToast('Formulir dikeluarkan dari folder'),
        },
    );
}

function endDraggingForm(): void {
    draggedFormId.value = null;
    activeDropFolderId.value = null;
    isHomeDropActive.value = false;
}

function deleteForm(form: RecentForm): void {
    activeMenuId.value = null;
    selectedForm.value = form;
    formDeleteMode.value = 'trash';
    formDeleteConfirmation.value = '';
}

function restoreForm(form: RecentForm): void {
    activeMenuId.value = null;

    router.patch(
        form.restoreUrl,
        {},
        {
            preserveScroll: true,
            onSuccess: () => showToast('Formulir dipulihkan'),
        },
    );
}

function forceDeleteForm(form: RecentForm): void {
    activeMenuId.value = null;
    selectedForm.value = form;
    formDeleteMode.value = 'force';
    formDeleteConfirmation.value = '';
}

function closeFormDeleteModal(): void {
    selectedForm.value = null;
    formDeleteMode.value = null;
    formDeleteConfirmation.value = '';
}

function submitFormDeleteModal(): void {
    if (!selectedForm.value || formDeleteConfirmation.value !== selectedForm.value.title) {
        return;
    }

    const form = selectedForm.value;
    const isForceDelete = formDeleteMode.value === 'force';

    router.delete(isForceDelete ? form.forceDeleteUrl : form.deleteUrl, {
        preserveScroll: true,
        onSuccess: () => {
            closeFormDeleteModal();
            showToast(isForceDelete ? 'Formulir dihapus permanen' : 'Formulir dipindahkan ke Sampah');
        },
    });
}

function toggleSortDirection(): void {
    sortDirection.value = sortDirection.value === 'desc' ? 'asc' : 'desc';
}

function leaveCollaboration(form: RecentForm): void {
    activeMenuId.value = null;
    if (!user.value?.id) {
        return;
    }

    if (!window.confirm(`Yakin ingin keluar dari kolaborasi formulir "${form.title}"?`)) {
        return;
    }

    router.delete(
        route('forms.collaborators.destroy', {
            quizForm: form.id,
            user: user.value.id,
        }),
        {
            preserveScroll: true,
            onSuccess: () => showToast('Anda telah keluar dari kolaborasi formulir'),
            onError: () => showToast('Gagal keluar dari kolaborasi formulir'),
        },
    );
}

function goHome(): void {
    folderFilter.value = '';
    statusFilter.value = 'all';
    searchQuery.value = '';
}

// ==========================================
// DEVELOPER SUPPORT & PROFILE SETTINGS LOGIC
// ==========================================

// Modals reactive states
const isProfileModalOpen = ref(false);
const profileModalTab = ref<'profile' | 'password'>('profile');

const isSuggestionModalOpen = ref(false);
const suggestionForm = useForm({
    subject: '',
    message: '',
});

const isDonationModalOpen = ref(false);

// Donation flow states
const donorName = ref('');
const donationAmount = ref(10000);
const customAmount = ref('');
const donationMessage = ref('');
const activeDonation = ref<any>(null);
const donationSuccessDetails = ref<any>(null);
const isConfettiActive = ref(false);
const confettiCanvasRef = ref<HTMLCanvasElement | null>(null);

// Developer panel stats and logs
const devStats = ref({
    total_received: 0,
    total_withdrawn: 0,
    balance: 0,
    supporters: [] as any[],
    withdrawals: [] as any[],
    suggestions: [] as any[],
});

const isAdminModalOpen = ref(false);
const adminModalTab = ref<'finance' | 'suggestions'>('finance');

// Developer withdrawal form
const withdrawalForm = useForm({
    amount: '',
    bank_name: 'BCA',
    account_number: '',
    account_name: '',
});

// Profile & Password forms
const profileForm = useForm({
    name: '',
    email: '',
});

const passwordForm = useForm({
    current_password: '',
    password: '',
    password_confirmation: '',
});

function openPasswordModal(): void {
    passwordForm.reset();
    passwordForm.clearErrors();
    profileModalTab.value = 'password';
    isProfileModalOpen.value = true;
}

function fetchDevStats(): void {
    axios
        .get(route('support.stats'))
        .then((response) => {
            devStats.value = response.data;
        })
        .catch((err) => {
            console.error('Gagal mengambil statistik developer:', err);
        });
}

function submitProfileForm(): void {
    profileForm.patch(route('profile.update'), {
        preserveScroll: true,
        onSuccess: () => {
            showToast('Profil berhasil diperbarui!');
            isProfileModalOpen.value = false;
        },
    });
}

function submitPasswordForm(): void {
    passwordForm.put(route('password.update'), {
        preserveScroll: true,
        onSuccess: () => {
            showToast('Password berhasil diperbarui!');
            passwordForm.reset();
            isProfileModalOpen.value = false;
        },
        onError: () => {
            passwordForm.reset('password', 'password_confirmation');
        },
    });
}

function submitSuggestion(): void {
    suggestionForm.post(route('support.suggestion'), {
        preserveScroll: true,
        onSuccess: () => {
            showToast('Saran & masukan Anda berhasil terkirim!');
            suggestionForm.reset();
            isSuggestionModalOpen.value = false;
        },
    });
}

function submitDonation(): void {
    const finalAmount = donationAmount.value === 0 ? parseInt(customAmount.value) : donationAmount.value;
    if (!finalAmount || finalAmount < 1000) {
        showToast('Nominal donasi minimal Rp 1.000');
        return;
    }

    axios
        .post(route('support.donate'), {
            donor_name: donorName.value,
            amount: finalAmount,
            message: donationMessage.value,
        })
        .then((response) => {
            if (response.data?.success) {
                activeDonation.value = response.data.donation;
            } else {
                showToast('Gagal memproses donasi. Silakan coba lagi.');
            }
        })
        .catch(() => {
            showToast('Terjadi kesalahan. Silakan coba lagi.');
        });
}

function confirmDonationPayment(): void {
    if (!activeDonation.value) return;

    axios
        .post(route('support.confirm-donation', { donation: activeDonation.value.id }))
        .then((response) => {
            if (response.data?.success) {
                donationSuccessDetails.value = response.data.donation;
                activeDonation.value = null;
                showToast('Pembayaran Donasi Berhasil! Terima kasih.');
                triggerConfetti();
                fetchDevStats();
            }
        })
        .catch(() => {
            showToast('Konfirmasi gagal. Silakan coba lagi.');
        });
}

function submitWithdrawal(): void {
    const amountVal = parseInt(withdrawalForm.amount);
    if (!amountVal || amountVal < 5000) {
        showToast('Nominal penarikan minimal Rp 5.000');
        return;
    }
    if (amountVal > devStats.value.balance) {
        showToast('Saldo Anda tidak mencukupi.');
        return;
    }

    withdrawalForm.post(route('support.withdraw'), {
        preserveScroll: true,
        onSuccess: () => {
            showToast('Penarikan saldo berhasil diproses!');
            withdrawalForm.reset('amount');
            fetchDevStats();
        },
        onError: (errs) => {
            if (errs.amount) {
                showToast(errs.amount);
            }
        },
    });
}

function numberFormat(value: number | string): string {
    if (!value) return '0';
    return Number(value).toLocaleString('id-ID');
}

// Confetti animation using Canvas
let confettiStopFn: (() => void) | null = null;
function triggerConfetti(): void {
    isConfettiActive.value = true;
    setTimeout(() => {
        if (confettiCanvasRef.value) {
            const canvas = confettiCanvasRef.value;
            const ctx = canvas.getContext('2d');
            if (!ctx) return;
            canvas.width = canvas.parentElement?.clientWidth || window.innerWidth;
            canvas.height = canvas.parentElement?.clientHeight || 600;

            const particles: any[] = [];
            const colors = ['#f43f5e', '#3b82f6', '#10b981', '#f59e0b', '#8b5cf6', '#ec4899'];

            for (let i = 0; i < 120; i++) {
                particles.push({
                    x: Math.random() * canvas.width,
                    y: Math.random() * canvas.height - canvas.height,
                    r: Math.random() * 5 + 3,
                    d: Math.random() * canvas.height,
                    color: colors[Math.floor(Math.random() * colors.length)],
                    tilt: Math.random() * 10 - 5,
                    tiltAngleIncremental: Math.random() * 0.07 + 0.02,
                    tiltAngle: 0,
                });
            }

            let animationFrameId: number;
            function draw() {
                if (!ctx) return;
                ctx.clearRect(0, 0, canvas.width, canvas.height);
                let active = false;
                particles.forEach((p, idx) => {
                    p.tiltAngle += p.tiltAngleIncremental;
                    p.y += (Math.cos(p.d) + 3 + p.r / 2) / 2;
                    p.x += Math.sin(p.tiltAngle);
                    p.tilt = Math.sin(p.tiltAngle - idx / 3) * 15;

                    if (p.y < canvas.height) {
                        active = true;
                    }

                    ctx.beginPath();
                    ctx.lineWidth = p.r;
                    ctx.strokeStyle = p.color;
                    ctx.moveTo(p.x + p.tilt + p.r / 2, p.y);
                    ctx.lineTo(p.x + p.tilt, p.y + p.tilt + p.r / 2);
                    ctx.stroke();
                });

                if (active && isConfettiActive.value) {
                    animationFrameId = requestAnimationFrame(draw);
                } else {
                    isConfettiActive.value = false;
                }
            }

            draw();
            confettiStopFn = () => {
                cancelAnimationFrame(animationFrameId);
                isConfettiActive.value = false;
            };
        }
    }, 100);
}

function closeDonationModal(): void {
    if (confettiStopFn) {
        confettiStopFn();
        confettiStopFn = null;
    }
    isConfettiActive.value = false;
    isDonationModalOpen.value = false;
}
</script>

<template>
    <Head title="Beranda" />

    <main class="min-h-screen bg-white text-slate-900">
        <header class="sticky top-0 z-30 border-b border-slate-100 bg-white">
            <div class="flex h-14 items-center gap-3 px-4 sm:px-6">
                <BrandMark name-as="h1" class="shrink-0" />

                <label class="mx-auto hidden h-10 w-full max-w-2xl items-center gap-3 rounded-full bg-slate-100 px-4 text-slate-500 md:flex">
                    <Search class="h-4 w-4" />
                    <input
                        v-model="searchQuery"
                        type="search"
                        class="w-full border-0 bg-transparent text-sm font-medium text-slate-700 outline-none placeholder:text-slate-500"
                        placeholder="Cari formulir atau ujian"
                    />
                </label>

                <div class="ml-auto flex items-center gap-2">
                    <!-- Admins and teachers: the address on the internet, always the current one -->
                    <OnlineAddressMenu />
                    <DropdownMenu>
                        <DropdownMenuTrigger :as-child="true">
                            <button
                                type="button"
                                aria-label="Menu aplikasi"
                                class="flex h-9 w-9 items-center justify-center rounded-full text-slate-600 transition hover:bg-slate-100 hover:text-slate-900 focus:outline-none focus:ring-2 focus:ring-emerald-500 focus:ring-offset-2"
                            >
                                <Grid3X3 class="h-5 w-5" />
                            </button>
                        </DropdownMenuTrigger>
                        <DropdownMenuContent
                            align="end"
                            class="backdrop-blur-xs z-50 mt-1.5 w-[min(20rem,calc(100vw-2rem))] rounded-2xl border border-slate-200/90 bg-white/95 p-3.5 shadow-xl"
                        >
                            <!-- Header Mini Title -->
                            <div class="mb-1.5 flex items-center justify-between border-b border-slate-100 px-2 pb-2.5">
                                <span class="flex items-center gap-1.5 text-xs font-bold text-slate-800">
                                    <Grid3X3 class="h-3.5 w-3.5 text-slate-500" />
                                    Aplikasi & Pintasan
                                </span>
                                <span class="text-[10px] font-semibold uppercase tracking-wider text-slate-400">{{ BRAND_NAME }}</span>
                            </div>

                            <!-- 3-Column App Tiles Grid -->
                            <div class="grid grid-cols-3 gap-2">
                                <!-- 1. Dashboard -->
                                <DropdownMenuItem :as-child="true" class="cursor-pointer p-0 focus:bg-transparent">
                                    <Link
                                        :href="route('dashboard')"
                                        class="group flex flex-col items-center justify-center rounded-xl p-2.5 text-center transition-all hover:bg-slate-100/80"
                                    >
                                        <div
                                            class="shadow-xs flex h-11 w-11 items-center justify-center rounded-2xl bg-emerald-50 text-emerald-600 transition-all group-hover:bg-emerald-600 group-hover:text-white"
                                        >
                                            <LayoutDashboard class="h-5 w-5" />
                                        </div>
                                        <span class="mt-1.5 text-[11px] font-semibold leading-tight text-slate-700 group-hover:text-slate-900"
                                            >Beranda</span
                                        >
                                    </Link>
                                </DropdownMenuItem>

                                <!-- 2. Buat Kuis (Guru / Admin) -->
                                <DropdownMenuItem
                                    v-if="user?.is_admin || user?.role === 'guru'"
                                    :as-child="true"
                                    class="cursor-pointer p-0 focus:bg-transparent"
                                >
                                    <Link
                                        :href="route('forms.create')"
                                        class="group flex flex-col items-center justify-center rounded-xl p-2.5 text-center transition-all hover:bg-slate-100/80"
                                    >
                                        <div
                                            class="shadow-xs flex h-11 w-11 items-center justify-center rounded-2xl bg-blue-50 text-blue-600 transition-all group-hover:bg-blue-600 group-hover:text-white"
                                        >
                                            <PlusCircle class="h-5 w-5" />
                                        </div>
                                        <span class="mt-1.5 text-[11px] font-semibold leading-tight text-slate-700 group-hover:text-slate-900"
                                            >Buat Formulir</span
                                        >
                                    </Link>
                                </DropdownMenuItem>

                                <!-- 3. Template Galeri -->
                                <DropdownMenuItem v-if="!isStudent" class="cursor-pointer p-0 focus:bg-transparent" @select="isTemplateGalleryOpen = true">
                                    <button
                                        type="button"
                                        class="group flex w-full flex-col items-center justify-center rounded-xl p-2.5 text-center transition-all hover:bg-slate-100/80"
                                    >
                                        <div
                                            class="shadow-xs flex h-11 w-11 items-center justify-center rounded-2xl bg-indigo-50 text-indigo-600 transition-all group-hover:bg-indigo-600 group-hover:text-white"
                                        >
                                            <ClipboardList class="h-5 w-5" />
                                        </div>
                                        <span class="mt-1.5 text-[11px] font-semibold leading-tight text-slate-700 group-hover:text-slate-900"
                                            >Templat</span
                                        >
                                    </button>
                                </DropdownMenuItem>

                                <!-- 4. Cohort & Kelas (Guru / Admin) -->
                                <DropdownMenuItem
                                    v-if="user?.is_admin || user?.role === 'guru'"
                                    :as-child="true"
                                    class="cursor-pointer p-0 focus:bg-transparent"
                                >
                                    <Link
                                        :href="route('cohorts.index')"
                                        class="group flex flex-col items-center justify-center rounded-xl p-2.5 text-center transition-all hover:bg-slate-100/80"
                                    >
                                        <div
                                            class="shadow-xs flex h-11 w-11 items-center justify-center rounded-2xl bg-purple-50 text-purple-600 transition-all group-hover:bg-purple-600 group-hover:text-white"
                                        >
                                            <BookOpen class="h-5 w-5" />
                                        </div>
                                        <span class="mt-1.5 text-[11px] font-semibold leading-tight text-slate-700 group-hover:text-slate-900"
                                            >Kelompok</span
                                        >
                                    </Link>
                                </DropdownMenuItem>

                                <!-- Laporan aktivitas login & ujian (Guru / Admin) -->
                                <DropdownMenuItem
                                    v-if="user?.is_admin || user?.role === 'guru'"
                                    :as-child="true"
                                    class="cursor-pointer p-0 focus:bg-transparent"
                                >
                                    <Link
                                        :href="route('reports.index')"
                                        class="group flex flex-col items-center justify-center rounded-xl p-2.5 text-center transition-all hover:bg-slate-100/80"
                                    >
                                        <div
                                            class="shadow-xs flex h-11 w-11 items-center justify-center rounded-2xl bg-rose-50 text-rose-600 transition-all group-hover:bg-rose-600 group-hover:text-white"
                                        >
                                            <ChartColumn class="h-5 w-5" />
                                        </div>
                                        <span class="mt-1.5 text-[11px] font-semibold leading-tight text-slate-700 group-hover:text-slate-900"
                                            >Laporan</span
                                        >
                                    </Link>
                                </DropdownMenuItem>

                                <!-- Rekap Kuis: add-on, only while it is installed (Guru / Admin) -->
                                <DropdownMenuItem v-if="quizRecapEnabled && !isStudent" :as-child="true" class="cursor-pointer p-0 focus:bg-transparent">
                                    <Link
                                        :href="route('quiz-recap.index')"
                                        class="group flex flex-col items-center justify-center rounded-xl p-2.5 text-center transition-all hover:bg-slate-100/80"
                                        data-testid="quiz-recap-tile"
                                    >
                                        <div
                                            class="shadow-xs flex h-11 w-11 items-center justify-center rounded-2xl bg-violet-50 text-violet-600 transition-all group-hover:bg-violet-600 group-hover:text-white"
                                        >
                                            <Sheet class="h-5 w-5" />
                                        </div>
                                        <span class="mt-1.5 text-[11px] font-semibold leading-tight text-slate-700 group-hover:text-slate-900"
                                            >Rekap Kuis</span
                                        >
                                    </Link>
                                </DropdownMenuItem>

                                <!-- Bank soal: semua soal yang pernah ditulis guru (Guru / Admin) -->
                                <DropdownMenuItem
                                    v-if="user?.is_admin || user?.role === 'guru'"
                                    :as-child="true"
                                    class="cursor-pointer p-0 focus:bg-transparent"
                                >
                                    <Link
                                        :href="route('question-bank.page')"
                                        class="group flex flex-col items-center justify-center rounded-xl p-2.5 text-center transition-all hover:bg-slate-100/80"
                                    >
                                        <div
                                            class="shadow-xs flex h-11 w-11 items-center justify-center rounded-2xl bg-amber-50 text-amber-600 transition-all group-hover:bg-amber-600 group-hover:text-white"
                                        >
                                            <Library class="h-5 w-5" />
                                        </div>
                                        <span class="mt-1.5 text-[11px] font-semibold leading-tight text-slate-700 group-hover:text-slate-900"
                                            >Bank Soal</span
                                        >
                                    </Link>
                                </DropdownMenuItem>

                                <!-- 5. Data Pengguna / Siswa (Admin / Guru) -->
                                <DropdownMenuItem v-if="user?.is_admin" :as-child="true" class="cursor-pointer p-0 focus:bg-transparent">
                                    <Link
                                        :href="route('users.index')"
                                        class="group flex flex-col items-center justify-center rounded-xl p-2.5 text-center transition-all hover:bg-slate-100/80"
                                    >
                                        <div
                                            class="shadow-xs flex h-11 w-11 items-center justify-center rounded-2xl bg-teal-50 text-teal-600 transition-all group-hover:bg-teal-600 group-hover:text-white"
                                        >
                                            <Users class="h-5 w-5" />
                                        </div>
                                        <span class="mt-1.5 text-[11px] font-semibold leading-tight text-slate-700 group-hover:text-slate-900"
                                            >Pengguna</span
                                        >
                                    </Link>
                                </DropdownMenuItem>
                                <DropdownMenuItem v-else-if="user?.role === 'guru'" :as-child="true" class="cursor-pointer p-0 focus:bg-transparent">
                                    <Link
                                        :href="route('students.index')"
                                        class="group flex flex-col items-center justify-center rounded-xl p-2.5 text-center transition-all hover:bg-slate-100/80"
                                    >
                                        <div
                                            class="shadow-xs flex h-11 w-11 items-center justify-center rounded-2xl bg-teal-50 text-teal-600 transition-all group-hover:bg-teal-600 group-hover:text-white"
                                        >
                                            <GraduationCap class="h-5 w-5" />
                                        </div>
                                        <span class="mt-1.5 text-[11px] font-semibold leading-tight text-slate-700 group-hover:text-slate-900"
                                            >Data Siswa</span
                                        >
                                    </Link>
                                </DropdownMenuItem>

                                <!-- 6. Panduan Aplikasi (Help Center) -->
                                <DropdownMenuItem :as-child="true" class="cursor-pointer p-0 focus:bg-transparent">
                                    <Link
                                        :href="route('help')"
                                        class="group flex flex-col items-center justify-center rounded-xl p-2.5 text-center transition-all hover:bg-slate-100/80"
                                    >
                                        <div
                                            class="shadow-xs flex h-11 w-11 items-center justify-center rounded-2xl bg-amber-50 text-amber-600 transition-all group-hover:bg-amber-600 group-hover:text-white"
                                        >
                                            <HelpCircle class="h-5 w-5" />
                                        </div>
                                        <span class="mt-1.5 text-[11px] font-semibold leading-tight text-slate-700 group-hover:text-slate-900"
                                            >Panduan</span
                                        >
                                    </Link>
                                </DropdownMenuItem>

                                <!-- 8. Pengaturan Profil & Kuis -->
                                <DropdownMenuItem :as-child="true" class="cursor-pointer p-0 focus:bg-transparent">
                                    <Link
                                        :href="route('profile.edit')"
                                        class="group flex flex-col items-center justify-center rounded-xl p-2.5 text-center transition-all hover:bg-slate-100/80"
                                    >
                                        <div
                                            class="shadow-xs flex h-11 w-11 items-center justify-center rounded-2xl bg-slate-100 text-slate-700 transition-all group-hover:bg-slate-700 group-hover:text-white"
                                        >
                                            <Settings class="h-5 w-5" />
                                        </div>
                                        <span class="mt-1.5 text-[11px] font-semibold leading-tight text-slate-700 group-hover:text-slate-900"
                                            >Pengaturan</span
                                        >
                                    </Link>
                                </DropdownMenuItem>
                            </div>

                            <!-- Footer Shortcut to Help Center -->
                            <div class="mt-2.5 border-t border-slate-100 pt-2 text-center">
                                <Link
                                    :href="route('help')"
                                    class="inline-flex items-center gap-1.5 text-[11px] font-semibold text-emerald-700 transition hover:text-emerald-800"
                                >
                                    <Sparkles class="h-3 w-3" />
                                    Pusat Bantuan & Panduan &rarr;
                                </Link>
                            </div>
                        </DropdownMenuContent>
                    </DropdownMenu>
                    <AccountMenu>
                        <DropdownMenuItem
                            class="flex w-full cursor-pointer items-center gap-2.5 rounded-lg px-2.5 py-2 text-sm font-medium text-slate-700 transition-colors hover:bg-slate-100 hover:text-slate-900"
                            @select="openPasswordModal"
                        >
                            <Key class="h-4 w-4 text-slate-500" />
                            <span>Ubah Password</span>
                        </DropdownMenuItem>
                        <DropdownMenuItem :as-child="true">
                            <Link :href="route('help')" class="flex w-full cursor-pointer items-center gap-2.5 rounded-lg px-2.5 py-2 text-sm font-medium text-slate-700 transition-colors hover:bg-slate-100 hover:text-slate-900">
                                <HelpCircle class="h-4 w-4 text-slate-500" />
                                <span>Panduan</span>
                            </Link>
                        </DropdownMenuItem>
                    </AccountMenu>
                </div>
            </div>
        </header>

        <section v-if="!isStudent" class="bg-slate-100/80">
            <div class="mx-auto max-w-[1180px] px-4 py-4 sm:px-6">
                <label class="mb-4 flex h-10 items-center gap-3 rounded-full bg-white px-4 text-slate-500 shadow-sm md:hidden">
                    <Search class="h-5 w-5" />
                    <input
                        v-model="searchQuery"
                        type="search"
                        class="w-full border-0 bg-transparent text-base font-medium text-slate-700 outline-none placeholder:text-slate-500"
                        placeholder="Cari formulir atau ujian"
                    />
                </label>

                <div class="mb-4 flex items-center justify-between gap-4">
                    <h2 class="text-base font-semibold">Buat formulir baru</h2>
                    <div class="hidden items-center gap-4 text-sm font-semibold text-slate-700 md:flex">
                        <button
                            type="button"
                            aria-label="Buka atau tutup galeri templat"
                            class="flex items-center gap-2 hover:text-emerald-700"
                            @click="isTemplateGalleryOpen = !isTemplateGalleryOpen"
                        >
                            Galeri templat
                            <AArrowDown :class="['h-5 w-5 transition-transform', isTemplateGalleryOpen ? 'rotate-180' : '']" />
                        </button>
                        <span class="h-9 border-l border-slate-300"></span>
                        <button
                            type="button"
                            aria-label="Opsi templat"
                            class="rounded-full p-1 hover:bg-white"
                            @click="showToast('Pilih templat untuk membuat formulir baru')"
                        >
                            <MoreVertical class="h-6 w-6" />
                        </button>
                    </div>
                </div>

                <div class="flex gap-4 overflow-x-auto pb-1">
                    <a
                        v-for="template in visibleTemplates"
                        :key="template.title"
                        :href="route('forms.create', { template: template.slug })"
                        target="_blank"
                        rel="noopener noreferrer"
                        class="group w-32 shrink-0 text-left sm:w-36"
                    >
                        <div
                            :class="[
                                'flex aspect-[4/3] items-center justify-center overflow-hidden rounded-xl border border-slate-300 transition group-hover:border-emerald-500 group-hover:shadow-md',
                                template.color,
                            ]"
                        >
                            <div v-if="template.theme === 'blank'" class="relative h-12 w-12">
                                <span class="absolute left-1/2 top-0 h-full w-3 -translate-x-1/2 bg-emerald-500"></span>
                                <span class="absolute left-0 top-1/2 h-3 w-full -translate-y-1/2 bg-amber-400"></span>
                                <span class="absolute right-0 top-1/2 h-3 w-1/2 -translate-y-1/2 bg-blue-500"></span>
                                <span class="absolute left-1/2 top-0 h-1/2 w-3 -translate-x-1/2 bg-red-500"></span>
                            </div>
                            <div v-else class="w-3/5 overflow-hidden rounded-xl border border-slate-200/80 bg-white shadow-sm">
                                <div :class="['flex h-5 items-center px-2 sm:h-6', template.stripe || 'bg-indigo-600']">
                                    <span class="h-1.5 w-1/2 rounded-full bg-white/70"></span>
                                </div>
                                <div class="space-y-1.5 p-2 sm:p-2.5">
                                    <div class="h-2 w-3/4 rounded-full bg-slate-300"></div>
                                    <div class="flex items-center gap-1">
                                        <span class="h-1.5 w-1.5 rounded-full border border-slate-400"></span>
                                        <div class="h-1.5 flex-1 rounded-full bg-slate-100"></div>
                                    </div>
                                    <div class="flex items-center gap-1">
                                        <span class="h-1.5 w-1.5 rounded-full border border-slate-400"></span>
                                        <div class="h-1.5 flex-1 rounded-full bg-slate-100"></div>
                                    </div>
                                    <div class="flex items-center gap-1">
                                        <span class="h-1.5 w-1.5 rounded-full border border-slate-400"></span>
                                        <div class="h-1.5 flex-1 rounded-full bg-slate-100"></div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <p class="mt-1.5 truncate text-xs font-semibold text-slate-900 sm:text-sm" :title="template.title">{{ template.title }}</p>
                    </a>
                </div>
            </div>
        </section>

        <!-- QUICK STATS BAR -->
        <section v-if="!searchQuery.trim()" class="mx-auto max-w-[1180px] px-4 pb-1 pt-5 sm:px-6">
            <!-- Student Stats Bar -->
            <div v-if="isStudent" class="grid grid-cols-2 gap-3 sm:grid-cols-4">
                <!-- Stat 1: Total Kuis -->
                <div
                    class="shadow-xs flex items-center gap-3.5 rounded-2xl border border-slate-200/80 bg-white p-3.5 transition hover:border-slate-300"
                >
                    <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-indigo-50 text-indigo-600">
                        <ClipboardList class="h-5 w-5" />
                    </div>
                    <div class="min-w-0">
                        <p class="truncate text-xs font-medium text-slate-500">Total Ujian</p>
                        <p class="text-lg font-bold leading-tight text-slate-800">{{ studentStats?.totalAssigned ?? recentForms.length }}</p>
                    </div>
                </div>

                <!-- Stat 2: Sudah Dikerjakan -->
                <div
                    class="shadow-xs flex items-center gap-3.5 rounded-2xl border border-slate-200/80 bg-white p-3.5 transition hover:border-slate-300"
                >
                    <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-emerald-50 text-emerald-600">
                        <Award class="h-5 w-5" />
                    </div>
                    <div class="min-w-0">
                        <p class="truncate text-xs font-medium text-slate-500">Sudah Dikerjakan</p>
                        <p class="text-lg font-bold leading-tight text-emerald-600">{{ studentStats?.completed ?? 0 }}</p>
                    </div>
                </div>

                <!-- Stat 3: Belum Dikerjakan -->
                <div
                    class="shadow-xs flex items-center gap-3.5 rounded-2xl border border-slate-200/80 bg-white p-3.5 transition hover:border-slate-300"
                >
                    <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-amber-50 text-amber-600">
                        <FilePenLine class="h-5 w-5" />
                    </div>
                    <div class="min-w-0">
                        <p class="truncate text-xs font-medium text-slate-500">Belum Dikerjakan</p>
                        <p class="text-lg font-bold leading-tight text-amber-600">{{ studentStats?.pending ?? 0 }}</p>
                    </div>
                </div>

                <!-- Stat 4: Kelas Siswa -->
                <div
                    class="shadow-xs flex items-center gap-3.5 rounded-2xl border border-slate-200/80 bg-white p-3.5 transition hover:border-slate-300"
                >
                    <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-blue-50 text-blue-600">
                        <GraduationCap class="h-5 w-5" />
                    </div>
                    <div class="min-w-0">
                        <p class="truncate text-xs font-medium text-slate-500">Kelas Siswa</p>
                        <p class="truncate text-lg font-bold leading-tight text-slate-800">{{ studentStats?.className || user?.kelas || 'Siswa' }}</p>
                    </div>
                </div>
            </div>

            <!-- Teacher / Admin Stats Bar -->
            <div v-else class="grid grid-cols-2 gap-3 sm:grid-cols-4">
                <!-- Stat 1: Total Kuis -->
                <div
                    class="shadow-xs flex items-center gap-3.5 rounded-2xl border border-slate-200/80 bg-white p-3.5 transition hover:border-slate-300"
                >
                    <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-indigo-50 text-indigo-600">
                        <ClipboardList class="h-5 w-5" />
                    </div>
                    <div class="min-w-0">
                        <p class="truncate text-xs font-medium text-slate-500">Total Bank Soal</p>
                        <p class="text-lg font-bold leading-tight text-slate-800">{{ dashboardStats.totalForms }}</p>
                    </div>
                </div>

                <!-- Stat 2: Ujian Aktif (Published) -->
                <div
                    class="shadow-xs flex items-center gap-3.5 rounded-2xl border border-slate-200/80 bg-white p-3.5 transition hover:border-slate-300"
                >
                    <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-emerald-50 text-emerald-600">
                        <Award class="h-5 w-5" />
                    </div>
                    <div class="min-w-0">
                        <p class="truncate text-xs font-medium text-slate-500">Ujian Aktif</p>
                        <p class="text-lg font-bold leading-tight text-slate-800">{{ dashboardStats.publishedForms }}</p>
                    </div>
                </div>

                <!-- Stat 3: Jawaban Siswa -->
                <div
                    class="shadow-xs flex items-center gap-3.5 rounded-2xl border border-slate-200/80 bg-white p-3.5 transition hover:border-slate-300"
                >
                    <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-blue-50 text-blue-600">
                        <Users class="h-5 w-5" />
                    </div>
                    <div class="min-w-0">
                        <p class="truncate text-xs font-medium text-slate-500">Jawaban Siswa</p>
                        <p class="text-lg font-bold leading-tight text-slate-800">{{ dashboardStats.totalResponses }}</p>
                    </div>
                </div>

                <!-- Stat 4: Permintaan Buka Kunci (Unlock) -->
                <div
                    :class="[
                        'shadow-xs flex items-center gap-3.5 rounded-2xl border p-3.5 transition',
                        dashboardStats.pendingUnlocks > 0
                            ? 'animate-pulse border-red-200 bg-red-50/70 text-red-900'
                            : 'border-slate-200/80 bg-white hover:border-slate-300',
                    ]"
                >
                    <div
                        :class="[
                            'flex h-10 w-10 shrink-0 items-center justify-center rounded-xl',
                            dashboardStats.pendingUnlocks > 0 ? 'bg-red-100 text-red-600' : 'bg-slate-100 text-slate-600',
                        ]"
                    >
                        <Shield class="h-5 w-5" />
                    </div>
                    <div class="min-w-0">
                        <p class="truncate text-xs font-medium text-slate-500">Perlu Buka Kunci</p>
                        <p
                            :class="[
                                'text-lg font-bold leading-tight',
                                dashboardStats.pendingUnlocks > 0 ? 'font-black text-red-600' : 'text-slate-800',
                            ]"
                        >
                            {{ dashboardStats.pendingUnlocks }} Siswa
                        </p>
                    </div>
                </div>
            </div>
        </section>

        <section class="mx-auto max-w-[1180px] px-4 py-6 sm:px-6">
            <!-- Folders, like a file manager: open one to see its forms, drop a form on one to move it there. -->
            <div v-if="showFolders" class="mb-8" data-testid="folder-list">
                <div class="mb-3 flex items-baseline justify-between gap-3">
                    <h2 class="text-base font-semibold">Folder</h2>
                    <p v-if="folders.length" class="hidden text-xs text-slate-500 sm:block">Klik untuk membuka · seret formulir ke folder untuk memindahkannya</p>
                </div>
                <div class="grid grid-cols-2 gap-2.5 sm:gap-3 md:grid-cols-3 lg:grid-cols-4">
                    <div
                        v-for="folder in visibleFolders"
                        :key="folder.id"
                        data-testid="folder-tile"
                        :class="[
                            'flex h-16 min-w-0 items-center rounded-xl border pr-1.5 transition',
                            activeDropFolderId === folder.id
                                ? 'border-emerald-500 bg-emerald-50 ring-2 ring-emerald-200'
                                : draggedFormId
                                  ? 'border-dashed border-emerald-300 bg-white'
                                  : 'border-slate-200 bg-white hover:border-slate-300 hover:bg-slate-50',
                        ]"
                        @dragover.prevent="activeDropFolderId = folder.id"
                        @dragleave="activeDropFolderId = null"
                        @drop.prevent="dropFormIntoFolder(folder)"
                    >
                        <button
                            type="button"
                            class="flex h-full min-w-0 flex-1 items-center gap-2.5 rounded-l-xl pl-3 text-left focus:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-emerald-500 sm:gap-3 sm:pl-4"
                            @click="openFolder(folder)"
                        >
                            <component
                                :is="activeDropFolderId === folder.id ? FolderOpen : Folder"
                                class="h-6 w-6 shrink-0 fill-emerald-100 text-emerald-600"
                                aria-hidden="true"
                            />
                            <span class="min-w-0">
                                <span class="block truncate text-sm font-semibold text-slate-800">{{ folder.name }}</span>
                                <span class="block text-xs text-slate-500">{{ folder.formsCount ? `${folder.formsCount} formulir` : 'Kosong' }}</span>
                            </span>
                        </button>
                        <DropdownMenu
                            :open="activeFolderMenuId === folder.id"
                            :modal="false"
                            @update:open="(isOpen: boolean) => setFolderMenuOpen(folder.id, isOpen)"
                        >
                            <DropdownMenuTrigger :as-child="true">
                                <button
                                    type="button"
                                    :aria-label="`Opsi folder ${folder.name}`"
                                    class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full text-slate-500 hover:bg-slate-100 hover:text-slate-800 data-[state=open]:bg-slate-100 data-[state=open]:text-slate-800"
                                >
                                    <MoreVertical class="h-5 w-5" />
                                </button>
                            </DropdownMenuTrigger>
                            <DropdownMenuContent
                                align="end"
                                :collision-padding="12"
                                class="max-h-[var(--radix-dropdown-menu-content-available-height)] w-44 overflow-y-auto overscroll-contain rounded-2xl border-slate-200 bg-white p-2 shadow-xl"
                                @close-auto-focus="keepDialogFocus"
                            >
                                <DropdownMenuItem :class="menuItemClass" @select="openRenameFolderModal(folder)">
                                    <PencilLine class="h-4 w-4" />
                                    Ganti nama
                                </DropdownMenuItem>
                                <DropdownMenuItem :class="dangerMenuItemClass" @select="openDeleteFolderModal(folder)">
                                    <Trash2 class="h-4 w-4" />
                                    Hapus folder
                                </DropdownMenuItem>
                            </DropdownMenuContent>
                        </DropdownMenu>
                    </div>
                    <button
                        v-if="!normalizedSearchQuery"
                        type="button"
                        data-testid="new-folder"
                        class="flex h-16 items-center gap-2.5 rounded-xl border border-dashed border-slate-300 px-3 text-sm sm:gap-3 sm:px-4 font-semibold text-slate-600 transition hover:border-emerald-400 hover:bg-emerald-50 hover:text-emerald-700"
                        @click="openCreateFolderModal"
                    >
                        <FolderPlus class="h-5 w-5" />
                        Folder baru
                    </button>
                </div>
                <p v-if="!folders.length" class="mt-2 text-xs text-slate-500">Kelompokkan formulir per kelas, mapel, atau semester.</p>
            </div>

            <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
                <div class="min-w-0">
                    <!-- Inside a folder: where you are, the way back, and what the folder can do. -->
                    <nav v-if="activeFolderFilter" aria-label="Lokasi" class="flex min-w-0 items-center gap-1 text-base font-semibold" data-testid="folder-breadcrumb">
                        <button
                            type="button"
                            class="shrink-0 rounded-md px-1 py-0.5 text-slate-500 hover:bg-slate-100 hover:text-slate-900"
                            @click="folderFilter = ''"
                        >
                            Semua formulir
                        </button>
                        <ChevronRight class="h-4 w-4 shrink-0 text-slate-400" aria-hidden="true" />
                        <span class="flex min-w-0 items-center gap-1.5 px-1 text-slate-900" aria-current="page">
                            <FolderOpen class="h-5 w-5 shrink-0 fill-emerald-100 text-emerald-600" aria-hidden="true" />
                            <span class="truncate">{{ activeFolderFilter.name }}</span>
                        </span>
                        <DropdownMenu
                            :open="activeFolderMenuId === activeFolderFilter.id"
                            :modal="false"
                            @update:open="(isOpen: boolean) => setFolderMenuOpen(activeFolderFilter!.id, isOpen)"
                        >
                            <DropdownMenuTrigger :as-child="true">
                                <button
                                    type="button"
                                    :aria-label="`Opsi folder ${activeFolderFilter.name}`"
                                    class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full text-slate-500 hover:bg-slate-100 hover:text-slate-800 data-[state=open]:bg-slate-100"
                                >
                                    <MoreVertical class="h-5 w-5" />
                                </button>
                            </DropdownMenuTrigger>
                            <DropdownMenuContent
                                align="start"
                                :collision-padding="12"
                                class="max-h-[var(--radix-dropdown-menu-content-available-height)] w-44 overflow-y-auto overscroll-contain rounded-2xl border-slate-200 bg-white p-2 shadow-xl"
                                @close-auto-focus="keepDialogFocus"
                            >
                                <DropdownMenuItem :class="menuItemClass" @select="openRenameFolderModal(activeFolderFilter!)">
                                    <PencilLine class="h-4 w-4" />
                                    Ganti nama
                                </DropdownMenuItem>
                                <DropdownMenuItem :class="dangerMenuItemClass" @select="openDeleteFolderModal(activeFolderFilter!)">
                                    <Trash2 class="h-4 w-4" />
                                    Hapus folder
                                </DropdownMenuItem>
                            </DropdownMenuContent>
                        </DropdownMenu>
                    </nav>
                    <h2 v-else class="text-base font-semibold">
                        {{ isStudent ? 'Daftar Ujian' : 'Formulir terbaru' }}
                        <span v-if="filteredRecentForms.length" class="text-xs font-normal text-slate-500">({{ filteredRecentForms.length }})</span>
                    </h2>
                    <p v-if="searchQuery.trim()" class="mt-1 text-sm font-medium text-slate-500">
                        Menampilkan hasil pencarian: <span class="text-slate-800">"{{ searchQuery.trim() }}"</span>
                    </p>
                    <p v-else-if="isStudent" class="mt-0.5 text-xs text-slate-500">Pilih ujian di bawah ini untuk mulai mengerjakan</p>
                </div>
                <div class="flex flex-wrap items-center gap-2 text-slate-600">
                    <select
                        v-if="isStudent"
                        v-model="statusFilter"
                        class="h-9 rounded-full border border-slate-200 bg-white py-1.5 pl-3 pr-8 text-xs font-semibold text-slate-700 shadow-sm focus:border-emerald-500 focus:ring-emerald-500"
                        aria-label="Filter formulir"
                    >
                        <option value="all">Semua Formulir</option>
                        <option value="pending">Belum Dikerjakan</option>
                        <option value="completed">Sudah Dikerjakan</option>
                    </select>
                    <select
                        v-else
                        v-model="statusFilter"
                        class="h-9 rounded-full border border-slate-200 bg-white py-1.5 pl-3 pr-8 text-xs font-semibold text-slate-700 shadow-sm focus:border-emerald-500 focus:ring-emerald-500"
                        aria-label="Saring formulir"
                    >
                        <option value="all">Semua formulir</option>
                        <option value="published">Terbit</option>
                        <option value="draft">Draf</option>
                        <option value="trash">Sampah</option>
                    </select>
                    <button
                        type="button"
                        :aria-label="viewMode === 'grid' ? 'Tampilkan sebagai daftar' : 'Tampilkan sebagai kisi'"
                        class="rounded-full p-1.5 hover:bg-slate-100"
                        @click="viewMode = viewMode === 'grid' ? 'list' : 'grid'"
                    >
                        <List v-if="viewMode === 'grid'" class="h-6 w-6" />
                        <Grid3X3 v-else class="h-6 w-6" />
                    </button>
                    <button
                        type="button"
                        :aria-label="sortDirection === 'desc' ? 'Urutkan dari yang terlama' : 'Urutkan dari yang terbaru'"
                        class="rounded-full p-1.5 hover:bg-slate-100"
                        @click="toggleSortDirection"
                    >
                        <AArrowDown :class="['h-6 w-6 transition-transform', sortDirection === 'asc' ? 'rotate-180' : '']" />
                    </button>
                </div>
            </div>

            <div
                v-if="!activeFolderFilter && (statusFilter !== 'all' || searchQuery.trim())"
                class="mb-4 flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-slate-200 bg-slate-50 px-4 py-3"
            >
                <div class="flex min-w-0 items-center gap-2 text-sm font-semibold text-slate-600">
                    <button type="button" class="text-emerald-700 hover:text-emerald-800" @click="goHome">Beranda</button>
                    <ChevronRight class="h-4 w-4 shrink-0 text-slate-400" aria-hidden="true" />
                    <span class="min-w-0 truncate text-slate-900">{{ searchQuery.trim() ? 'Hasil pencarian' : statusFilterLabel }}</span>
                </div>
                <button
                    type="button"
                    class="rounded-full border border-slate-200 bg-white px-3 py-1.5 text-xs font-bold text-slate-700 hover:bg-slate-100"
                    @click="goHome"
                >
                    Kembali ke Beranda
                </button>
            </div>

            <!-- While a form of a folder is dragged: drop it here to take it out of its folder. -->
            <div
                v-if="draggedForm?.folderId"
                :class="[
                    'mb-4 flex items-center gap-3 rounded-2xl border-2 border-dashed px-4 py-3 text-sm font-semibold transition',
                    isHomeDropActive ? 'border-emerald-500 bg-emerald-50 text-emerald-800' : 'border-slate-300 bg-white text-slate-600',
                ]"
                data-testid="folder-drop-out"
                @dragover.prevent="isHomeDropActive = true"
                @dragleave="isHomeDropActive = false"
                @drop.prevent="dropFormOutOfFolder"
            >
                <FolderInput class="h-5 w-5 shrink-0 rotate-180" aria-hidden="true" />
                Lepas di sini untuk mengeluarkan dari folder {{ draggedForm.folder }}
            </div>

            <div
                v-if="filteredRecentForms.length"
                :class="[viewMode === 'grid' ? 'grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4' : 'flex flex-col gap-2']"
            >
                <!-- A card: the preview, the whole title, the status and the menu; the rest behind the i in its top right corner. -->
                <article
                    v-for="form in filteredRecentForms"
                    :key="form.id"
                    :draggable="!isStudent && !form.isTrashed"
                    data-testid="form-card"
                    :class="[
                        'relative flex min-w-0 rounded-xl border border-slate-300 bg-white transition hover:-translate-y-0.5 hover:shadow-lg',
                        viewMode === 'list' ? 'items-stretch' : 'flex-col',
                        !isStudent && !form.isTrashed ? 'cursor-grab active:cursor-grabbing' : '',
                    ]"
                    @dragstart="!isStudent && startDraggingForm(form, $event)"
                    @dragend="!isStudent && endDraggingForm()"
                >
                    <!-- For Student: Click card to OPEN / TAKE QUIZ -->
                    <a
                        v-if="isStudent"
                        :href="form.publicUrl"
                        target="_blank"
                        rel="noopener noreferrer"
                        :class="[viewMode === 'list' ? 'flex w-36 shrink-0 overflow-hidden rounded-l-[11px]' : 'block cursor-pointer overflow-hidden rounded-t-[11px]']"
                    >
                        <FormCardPreview :form="form" :view-mode="viewMode" />
                    </a>
                    <!-- For Teacher: Click card to EDIT -->
                    <Link
                        v-else-if="!form.isTrashed"
                        :href="form.editUrl"
                        :class="[viewMode === 'list' ? 'flex w-36 shrink-0 overflow-hidden rounded-l-[11px]' : 'block overflow-hidden rounded-t-[11px]']"
                    >
                        <FormCardPreview :form="form" :view-mode="viewMode" />
                    </Link>
                    <div v-else :class="[viewMode === 'list' ? 'flex w-36 shrink-0 overflow-hidden rounded-l-[11px]' : 'block overflow-hidden rounded-t-[11px]']">
                        <FormCardPreview :form="form" :view-mode="viewMode" />
                    </div>

                    <!-- Teacher: the details of the form, behind the i in the top right corner -->
                    <Popover
                        v-if="!isStudent && !form.isTrashed"
                        :open="activeInfoId === form.id"
                        @update:open="(isOpen: boolean) => setFormInfoOpen(form.id, isOpen)"
                    >
                        <PopoverTrigger :as-child="true">
                            <!-- Named by its hidden text, not aria-label: the tooltips of this page would pin it in place. -->
                            <button
                                type="button"
                                title="Informasi formulir"
                                data-testid="form-info-button"
                                class="absolute right-2 top-2 z-10 flex h-8 w-8 items-center justify-center rounded-full border border-slate-200 bg-white/95 text-slate-600 shadow-sm transition hover:bg-white hover:text-slate-900 focus:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500 data-[state=open]:border-slate-900 data-[state=open]:bg-slate-900 data-[state=open]:text-white"
                            >
                                <Info class="h-4 w-4" />
                                <span class="sr-only">Informasi formulir</span>
                            </button>
                        </PopoverTrigger>
                        <PopoverContent
                            align="end"
                            :side-offset="6"
                            :collision-padding="12"
                            data-testid="form-info"
                            class="max-h-[var(--radix-popover-content-available-height)] w-[min(18rem,calc(100vw-1.5rem))] overflow-y-auto overscroll-contain rounded-2xl border-slate-200 bg-white p-4 text-slate-700 shadow-xl"
                        >
                            <p class="text-[11px] font-bold uppercase tracking-wider text-slate-500">Informasi formulir</p>
                            <dl class="mt-3 space-y-2 text-sm">
                                <div class="flex items-center justify-between gap-3">
                                    <dt class="text-slate-500">Jumlah soal</dt>
                                    <dd class="font-semibold text-slate-900">{{ form.questionsCount ?? 0 }} soal</dd>
                                </div>
                                <div class="flex items-center justify-between gap-3">
                                    <dt class="text-slate-500">Hanya tautan</dt>
                                    <dd :class="['font-semibold', form.linkOnly ? 'text-amber-700' : 'text-slate-900']">{{ form.linkOnly ? 'Ya' : 'Tidak' }}</dd>
                                </div>
                                <p v-if="form.linkOnly" class="text-xs leading-relaxed text-slate-500">
                                    Tidak tampil di Beranda siswa; hanya bisa dibuka lewat tautan.
                                </p>
                                <div v-if="form.isCollaborator" class="flex items-center justify-between gap-3">
                                    <dt class="text-slate-500">Kolaborasi</dt>
                                    <dd class="font-semibold text-indigo-700">Anda kolaborator</dd>
                                </div>
                                <div v-if="form.updatedLabel" class="flex items-center justify-between gap-3">
                                    <dt class="text-slate-500">Diperbarui</dt>
                                    <dd class="font-semibold text-slate-900">{{ form.updatedLabel }}</dd>
                                </div>
                            </dl>
                            <div class="mt-4 border-t border-slate-100 pt-3">
                                <p class="text-[11px] font-bold uppercase tracking-wider text-slate-500">Tautan publik</p>
                                <a
                                    :href="form.publicUrl"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    class="mt-1.5 block break-all rounded-lg bg-slate-50 px-2.5 py-2 font-mono text-[11px] leading-relaxed text-slate-700 hover:bg-slate-100 hover:text-emerald-700"
                                    >{{ form.publicUrl }}</a
                                >
                                <div class="mt-2 grid grid-cols-2 gap-2">
                                    <button
                                        type="button"
                                        class="inline-flex items-center justify-center gap-1.5 rounded-lg border border-slate-200 px-3 py-1.5 text-xs font-bold text-slate-700 transition hover:bg-slate-50"
                                        @click="copyPublicUrl(form)"
                                    >
                                        <Clipboard class="h-3.5 w-3.5" />
                                        Salin
                                    </button>
                                    <a
                                        :href="form.publicUrl"
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        class="inline-flex items-center justify-center gap-1.5 rounded-lg bg-emerald-600 px-3 py-1.5 text-xs font-bold text-white transition hover:bg-emerald-700"
                                    >
                                        <ExternalLink class="h-3.5 w-3.5" />
                                        Buka
                                    </a>
                                </div>
                            </div>
                        </PopoverContent>
                    </Popover>

                    <div
                        :class="[
                            'flex min-w-0 flex-1 flex-col gap-3 p-3',
                            viewMode === 'list' ? 'border-l border-slate-200' : 'border-t border-slate-200',
                        ]"
                    >
                        <div :class="['min-w-0', viewMode === 'list' && !isStudent && !form.isTrashed ? 'pr-10' : '']">
                            <!-- Title for Student -->
                            <a v-if="isStudent" :href="form.publicUrl" target="_blank" rel="noopener noreferrer" class="block min-w-0">
                                <h3
                                    class="break-words text-sm font-semibold leading-snug text-slate-800 hover:text-indigo-600"
                                    data-testid="form-title"
                                    dir="auto"
                                >
                                    {{ form.title }}
                                </h3>
                            </a>
                            <!-- Title for Teacher -->
                            <Link v-else-if="!form.isTrashed" :href="form.editUrl" class="block min-w-0">
                                <h3
                                    class="break-words text-sm font-semibold leading-snug text-slate-800 hover:text-emerald-700"
                                    data-testid="form-title"
                                    dir="auto"
                                >
                                    {{ form.title }}
                                </h3>
                            </Link>
                            <h3 v-else class="min-w-0 break-words text-sm font-semibold leading-snug text-slate-500" data-testid="form-title" dir="auto">
                                {{ form.title }}
                            </h3>

                            <!-- Teacher, on Beranda: the folder the form is in, a click away. -->
                            <button
                                v-if="!isStudent && form.folderId && ownFolderIds.has(form.folderId) && !form.isTrashed && !activeFolderFilter"
                                type="button"
                                class="mt-1 inline-flex max-w-full items-center gap-1 rounded text-[11px] font-medium text-slate-500 hover:text-emerald-700"
                                :title="`Buka folder ${form.folder}`"
                                data-testid="form-folder"
                                @click="folderFilter = form.folderId ?? ''"
                            >
                                <Folder class="h-3 w-3 shrink-0" aria-hidden="true" />
                                <span class="truncate">{{ form.folder }}</span>
                            </button>

                            <!-- Student: done or not, under the title -->
                            <div v-if="isStudent" class="mt-1.5 flex flex-wrap gap-1.5">
                                <span
                                    v-if="form.hasSubmitted"
                                    class="rounded-full border border-emerald-200 bg-emerald-50 px-2 py-0.5 text-[10px] font-bold text-emerald-700"
                                >
                                    Sudah Dikerjakan
                                </span>
                                <span v-else class="rounded-full border border-amber-200 bg-amber-50 px-2 py-0.5 text-[10px] font-bold text-amber-700">
                                    Belum Dikerjakan
                                </span>
                            </div>
                        </div>

                        <div class="mt-auto flex min-w-0 items-center justify-between gap-2 text-xs font-medium text-slate-500">
                            <div class="flex min-w-0 items-center gap-1.5">
                                <span :class="['flex h-5 w-5 shrink-0 items-center justify-center rounded-md text-white', form.accent]">
                                    <ClipboardList class="h-3.5 w-3.5" />
                                </span>
                                <span v-if="isStudent && form.scheduleLabel" class="truncate text-[11px] font-bold text-amber-700">
                                    {{ form.scheduleLabel }}
                                </span>
                                <span v-else-if="isStudent && form.ownerName" class="truncate text-[11px] font-semibold text-slate-600">
                                    Guru: {{ form.ownerName }}
                                </span>
                                <span v-else class="truncate text-[11px]">
                                    {{ form.updatedLabel ?? '' }}
                                </span>
                            </div>

                            <!-- Action button for Student -->
                            <div v-if="isStudent" class="flex shrink-0 items-center gap-1.5">
                                <a
                                    v-if="form.resultsUrl"
                                    :href="form.resultsUrl"
                                    class="shadow-xs inline-flex items-center gap-1 rounded-lg bg-indigo-600 px-2.5 py-1 text-xs font-bold text-white transition hover:bg-indigo-700"
                                >
                                    Lihat Hasil
                                </a>
                                <a
                                    :href="form.publicUrl"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    :class="[
                                        'shadow-xs inline-flex items-center gap-1.5 rounded-lg px-2.5 py-1 text-xs font-bold transition',
                                        form.hasSubmitted ? 'bg-slate-100 text-slate-700 hover:bg-slate-200' : 'bg-indigo-600 text-white hover:bg-indigo-700',
                                    ]"
                                >
                                    <ExternalLink class="h-3.5 w-3.5" />
                                    {{ form.hasSubmitted ? 'Lihat Soal' : 'Kerjakan' }}
                                </a>
                            </div>

                            <!-- Teacher: the status, then the menu -->
                            <div v-else class="flex shrink-0 items-center gap-1">
                                <span
                                    data-testid="form-status"
                                    :class="[
                                        'rounded-full px-2 py-0.5 text-[10px] font-bold uppercase tracking-wider',
                                        form.isTrashed
                                            ? 'border border-slate-200 bg-slate-100 text-slate-600'
                                            : form.isPublished
                                              ? 'border border-emerald-200 bg-emerald-50 text-emerald-700'
                                              : 'border border-amber-200 bg-amber-50 text-amber-700',
                                    ]"
                                >
                                    {{ form.isTrashed ? 'Sampah' : form.isPublished ? 'Terbit' : 'Draf' }}
                                </span>
                                <DropdownMenu
                                    :open="activeMenuId === form.id"
                                    :modal="false"
                                    @update:open="(isOpen: boolean) => setFormMenuOpen(form.id, isOpen)"
                                >
                                    <DropdownMenuTrigger :as-child="true">
                                        <button
                                            type="button"
                                            aria-label="Opsi formulir"
                                            data-testid="form-menu-button"
                                            :data-form-menu-trigger="form.id"
                                            class="flex h-8 w-8 items-center justify-center rounded-full text-slate-500 transition hover:bg-slate-100 hover:text-slate-900 data-[state=open]:bg-slate-100 data-[state=open]:text-slate-900"
                                        >
                                            <MoreVertical class="h-5 w-5" />
                                        </button>
                                    </DropdownMenuTrigger>
                                    <DropdownMenuContent
                                        align="end"
                                        :collision-padding="12"
                                        class="max-h-[var(--radix-dropdown-menu-content-available-height)] w-52 overflow-y-auto overscroll-contain rounded-2xl border-slate-200 bg-white p-2 shadow-xl"
                                        @close-auto-focus="keepDialogFocus"
                                    >
                                        <template v-if="!form.isTrashed">
                                            <DropdownMenuItem :as-child="true" :class="menuItemClass">
                                                <Link :href="form.editUrl">
                                                    <FilePenLine class="h-4 w-4" />
                                                    Edit
                                                </Link>
                                            </DropdownMenuItem>
                                            <DropdownMenuItem :class="menuItemClass" data-testid="form-rename" @select="openRenameFormModal(form)">
                                                <PencilLine class="h-4 w-4" />
                                                Ganti nama
                                            </DropdownMenuItem>
                                            <DropdownMenuItem :as-child="true" :class="menuItemClass">
                                                <a :href="form.publicUrl" target="_blank" rel="noopener noreferrer">
                                                    <ExternalLink class="h-4 w-4" />
                                                    Buka tautan publik
                                                </a>
                                            </DropdownMenuItem>
                                            <DropdownMenuItem :class="menuItemClass" @select="copyPublicUrl(form)">
                                                <Clipboard class="h-4 w-4" />
                                                Salin tautan
                                            </DropdownMenuItem>
                                            <DropdownMenuItem :class="menuItemClass" @select="duplicateForm(form)">
                                                <ClipboardList class="h-4 w-4" />
                                                Duplikat
                                            </DropdownMenuItem>
                                            <DropdownMenuItem :class="menuItemClass" data-testid="form-move" @select="openMoveDialog(form)">
                                                <FolderInput class="h-4 w-4" />
                                                Pindahkan ke folder
                                            </DropdownMenuItem>
                                            <DropdownMenuItem v-if="form.folderId" :class="menuItemClass" @select="removeFromFolder(form)">
                                                <X class="h-4 w-4" />
                                                Keluarkan dari folder
                                            </DropdownMenuItem>
                                            <DropdownMenuItem v-if="!form.isCollaborator" :class="dangerMenuItemClass" @select="deleteForm(form)">
                                                <Trash2 class="h-4 w-4" />
                                                Hapus
                                            </DropdownMenuItem>
                                            <DropdownMenuItem
                                                v-else
                                                class="cursor-pointer gap-3 rounded-xl px-3 py-2 font-semibold text-amber-600 focus:bg-amber-50 focus:text-amber-700"
                                                @select="leaveCollaboration(form)"
                                            >
                                                <LogOut class="h-4 w-4" />
                                                Keluar Kolaborasi
                                            </DropdownMenuItem>
                                        </template>
                                        <template v-else>
                                            <DropdownMenuItem :class="menuItemClass" @select="restoreForm(form)">
                                                <RotateCcw class="h-4 w-4" />
                                                Pulihkan
                                            </DropdownMenuItem>
                                            <DropdownMenuItem :class="dangerMenuItemClass" @select="forceDeleteForm(form)">
                                                <Trash2 class="h-4 w-4" />
                                                Hapus permanen
                                            </DropdownMenuItem>
                                        </template>
                                    </DropdownMenuContent>
                                </DropdownMenu>
                            </div>
                        </div>
                    </div>
                </article>
            </div>

            <div
                v-else-if="activeFolderFilter && !searchQuery.trim() && statusFilter === 'all'"
                class="rounded-3xl border border-dashed border-slate-300 bg-slate-50 px-6 py-12 text-center"
                data-testid="folder-empty"
            >
                <FolderOpen class="mx-auto h-10 w-10 fill-emerald-50 text-emerald-500" />
                <h3 class="mt-4 text-lg font-semibold text-slate-700">Folder ini masih kosong</h3>
                <p class="mx-auto mt-2 max-w-md text-sm text-slate-500">
                    Di <span class="font-semibold text-slate-700">Semua formulir</span>, buka menu ⋮ pada formulir lalu pilih
                    <span class="font-semibold text-slate-700">Pindahkan ke folder</span>, atau seret kartunya ke folder ini.
                </p>
                <button
                    type="button"
                    class="mt-5 rounded-full bg-slate-900 px-4 py-2 text-sm font-bold text-white hover:bg-slate-700"
                    @click="folderFilter = ''"
                >
                    Lihat semua formulir
                </button>
            </div>

            <div v-else class="rounded-3xl border border-dashed border-slate-300 bg-slate-50 px-6 py-12 text-center">
                <ClipboardList class="mx-auto h-10 w-10 text-slate-400" />
                <h3 class="mt-4 text-lg font-semibold text-slate-700">
                    {{
                        searchQuery.trim()
                            ? isStudent
                                ? `Formulir "${searchQuery.trim()}" tidak ditemukan`
                                : `Formulir "${searchQuery.trim()}" tidak tersedia`
                            : isStudent
                              ? 'Belum ada ujian yang ditugaskan'
                              : 'Belum ada formulir'
                    }}
                </h3>
                <p class="mt-2 text-sm text-slate-500">
                    {{
                        searchQuery.trim()
                            ? isStudent
                                ? 'Coba gunakan kata kunci pencarian lain.'
                                : 'Coba kata kunci lain atau buat formulir baru dari templat.'
                            : isStudent
                              ? 'Saat guru menugaskan atau menerbitkan ujian untuk kelas Anda, ujian akan muncul di sini untuk dikerjakan.'
                              : statusFilter === 'all'
                                ? 'Buat formulir kosong atau mulai dari templat. Formulir Anda akan muncul di sini.'
                                : `Tidak ada formulir dengan status ${statusFilterLabel}.`
                    }}
                </p>
            </div>
        </section>

        <div v-if="toastMessage" class="fixed bottom-7 right-7 z-50 rounded-full bg-slate-900 px-4 py-3 text-sm font-bold text-white shadow-xl">
            {{ toastMessage }}
        </div>

        <div
            v-if="folderModalMode"
            class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/35 px-4"
            data-testid="folder-modal"
            @click.self="closeFolderModal"
            @keydown.esc="closeFolderModal"
        >
            <section class="w-full max-w-sm rounded-2xl border border-slate-200 bg-white p-5 shadow-2xl" role="dialog" aria-labelledby="folder-modal-title">
                <div class="mb-4 flex items-start justify-between gap-4">
                    <div class="flex min-w-0 items-center gap-3">
                        <span
                            :class="[
                                'flex h-10 w-10 shrink-0 items-center justify-center rounded-full',
                                folderModalMode === 'delete' ? 'bg-red-50 text-red-600' : 'bg-emerald-50 text-emerald-600',
                            ]"
                        >
                            <Trash2 v-if="folderModalMode === 'delete'" class="h-5 w-5" />
                            <FolderPlus v-else-if="folderModalMode === 'create'" class="h-5 w-5" />
                            <PencilLine v-else class="h-5 w-5" />
                        </span>
                        <h2 id="folder-modal-title" class="text-lg font-semibold text-slate-900">
                            {{ folderModalMode === 'create' ? 'Folder baru' : folderModalMode === 'rename' ? 'Ganti nama folder' : 'Hapus folder?' }}
                        </h2>
                    </div>
                    <button type="button" aria-label="Tutup" class="rounded-full p-1 text-slate-500 hover:bg-slate-100" @click="closeFolderModal">
                        <X class="h-5 w-5" />
                    </button>
                </div>

                <form class="space-y-4" @submit.prevent="submitFolderModal">
                    <div v-if="folderModalMode !== 'delete'">
                        <input
                            ref="folderNameField"
                            v-model="folderNameInput"
                            type="text"
                            maxlength="80"
                            aria-label="Nama folder"
                            :aria-invalid="Boolean(folderNameError)"
                            :class="[
                                'h-11 w-full rounded-xl border px-3 text-sm outline-none focus:ring-2',
                                folderNameError
                                    ? 'border-red-300 focus:border-red-500 focus:ring-red-100'
                                    : 'border-slate-300 focus:border-emerald-500 focus:ring-emerald-100',
                            ]"
                            placeholder="Nama folder"
                            @input="folderNameError = ''"
                        />
                        <p v-if="folderNameError" class="mt-1.5 text-xs font-semibold text-red-600" role="alert">{{ folderNameError }}</p>
                        <p v-else-if="folderModalMode === 'create'" class="mt-1.5 text-xs text-slate-500">Misalnya Kelas 7, PTS Ganjil, atau Arsip 2025.</p>
                    </div>

                    <p v-else class="text-sm leading-relaxed text-slate-600">
                        Folder <span class="font-semibold text-slate-900">{{ selectedFolder?.name }}</span> akan dihapus.
                        <template v-if="selectedFolder?.formsCount">
                            {{ selectedFolder.formsCount }} formulir di dalamnya tidak ikut terhapus dan tetap ada di Semua formulir.
                        </template>
                        <template v-else>Folder ini kosong.</template>
                    </p>

                    <div class="flex justify-end gap-2">
                        <button type="button" class="rounded-full px-4 py-2 text-sm font-bold text-slate-600 hover:bg-slate-100" @click="closeFolderModal">
                            Batal
                        </button>
                        <button
                            type="submit"
                            :disabled="folderModalMode !== 'delete' && !folderNameInput.trim()"
                            :class="[
                                'rounded-full px-4 py-2 text-sm font-bold text-white disabled:cursor-not-allowed disabled:opacity-40',
                                folderModalMode === 'delete' ? 'bg-red-600 hover:bg-red-700' : 'bg-emerald-600 hover:bg-emerald-700',
                            ]"
                        >
                            {{ folderModalMode === 'delete' ? 'Hapus folder' : folderModalMode === 'rename' ? 'Simpan' : 'Buat folder' }}
                        </button>
                    </div>
                </form>
            </section>
        </div>

        <!-- Pindahkan ke folder: pick a folder from the list (or make one), then move. -->
        <div
            v-if="formToMove"
            class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/35 px-4"
            data-testid="move-folder-modal"
            @click.self="closeMoveDialog"
            @keydown.esc="closeMoveDialog"
        >
            <section
                ref="moveDialog"
                class="flex max-h-[85vh] w-full max-w-sm flex-col rounded-2xl border border-slate-200 bg-white shadow-2xl"
                role="dialog"
                aria-modal="true"
                aria-labelledby="move-folder-title"
            >
                <div class="flex items-start justify-between gap-4 px-5 pb-3 pt-5">
                    <div class="min-w-0">
                        <h2 id="move-folder-title" class="text-lg font-semibold text-slate-900">Pindahkan ke folder</h2>
                        <p class="mt-0.5 truncate text-sm text-slate-500" :title="formToMove.title">{{ formToMove.title }}</p>
                    </div>
                    <button type="button" aria-label="Tutup" class="rounded-full p-1 text-slate-500 hover:bg-slate-100" @click="closeMoveDialog">
                        <X class="h-5 w-5" />
                    </button>
                </div>

                <form class="flex min-h-0 flex-1 flex-col" @submit.prevent="submitMoveDialog">
                    <div class="min-h-0 flex-1 overflow-y-auto px-3" role="radiogroup" aria-label="Folder tujuan">
                        <button
                            v-for="folder in folders"
                            :key="folder.id"
                            type="button"
                            role="radio"
                            :aria-checked="moveTarget === folder.id"
                            :disabled="folder.id === formToMove.folderId"
                            :class="[
                                'flex w-full items-center gap-3 rounded-xl px-3 py-2.5 text-left transition',
                                moveTarget === folder.id ? 'bg-emerald-50 ring-1 ring-emerald-300' : 'hover:bg-slate-50',
                                folder.id === formToMove.folderId ? 'cursor-default' : '',
                            ]"
                            @click="moveTarget = folder.id"
                        >
                            <Folder class="h-5 w-5 shrink-0 fill-emerald-100 text-emerald-600" aria-hidden="true" />
                            <span class="min-w-0 flex-1">
                                <span class="block truncate text-sm font-semibold text-slate-800">{{ folder.name }}</span>
                                <span class="block text-xs text-slate-500">
                                    {{ folder.id === formToMove.folderId ? 'Folder saat ini' : folder.formsCount ? `${folder.formsCount} formulir` : 'Kosong' }}
                                </span>
                            </span>
                            <Check v-if="moveTarget === folder.id" class="h-4 w-4 shrink-0 text-emerald-600" aria-hidden="true" />
                        </button>

                        <button
                            v-if="formToMove.folderId"
                            type="button"
                            role="radio"
                            :aria-checked="moveTarget === 'none'"
                            :class="[
                                'flex w-full items-center gap-3 rounded-xl px-3 py-2.5 text-left transition',
                                moveTarget === 'none' ? 'bg-emerald-50 ring-1 ring-emerald-300' : 'hover:bg-slate-50',
                            ]"
                            @click="moveTarget = 'none'"
                        >
                            <ClipboardList class="h-5 w-5 shrink-0 text-slate-500" aria-hidden="true" />
                            <span class="min-w-0 flex-1">
                                <span class="block text-sm font-semibold text-slate-800">Tanpa folder</span>
                                <span class="block text-xs text-slate-500">Keluarkan dari {{ formToMove.folder }}</span>
                            </span>
                            <Check v-if="moveTarget === 'none'" class="h-4 w-4 shrink-0 text-emerald-600" aria-hidden="true" />
                        </button>

                        <div v-if="moveTarget === 'new'" class="flex items-center gap-3 rounded-xl bg-emerald-50 px-3 py-2 ring-1 ring-emerald-300">
                            <FolderPlus class="h-5 w-5 shrink-0 text-emerald-600" aria-hidden="true" />
                            <input
                                ref="newFolderField"
                                v-model="newFolderName"
                                type="text"
                                maxlength="80"
                                aria-label="Nama folder baru"
                                placeholder="Nama folder baru"
                                class="h-9 min-w-0 flex-1 rounded-lg border border-emerald-200 bg-white px-2.5 text-sm outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-100"
                            />
                        </div>
                        <button
                            v-else
                            type="button"
                            class="flex w-full items-center gap-3 rounded-xl px-3 py-2.5 text-left text-sm font-semibold text-emerald-700 transition hover:bg-emerald-50"
                            @click="chooseNewFolder"
                        >
                            <FolderPlus class="h-5 w-5 shrink-0" aria-hidden="true" />
                            Folder baru
                        </button>
                    </div>

                    <p v-if="moveError" class="px-5 pt-3 text-sm font-medium text-rose-600" role="alert" data-testid="move-folder-error">{{ moveError }}</p>
                    <div class="flex justify-end gap-2 border-t border-slate-100 px-5 py-4">
                        <button type="button" class="rounded-full px-4 py-2 text-sm font-bold text-slate-600 hover:bg-slate-100" @click="closeMoveDialog">
                            Batal
                        </button>
                        <button
                            type="submit"
                            :disabled="!canMoveForm"
                            data-testid="move-folder-submit"
                            class="rounded-full bg-emerald-600 px-4 py-2 text-sm font-bold text-white hover:bg-emerald-700 disabled:cursor-not-allowed disabled:opacity-40"
                        >
                            Pindahkan
                        </button>
                    </div>
                </form>
            </section>
        </div>

        <div v-if="formToRename" class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/35 px-4" data-testid="form-rename-modal">
            <section class="w-full max-w-md rounded-2xl border border-slate-200 bg-white p-5 shadow-2xl" role="dialog" aria-labelledby="form-rename-title">
                <div class="mb-4 flex items-start justify-between gap-4">
                    <div>
                        <h2 id="form-rename-title" class="text-lg font-semibold text-slate-900">Ganti nama ujian</h2>
                        <p class="mt-1 text-sm text-slate-500">Tautan ujian tidak berubah, jadi tautan yang sudah dibagikan tetap bisa dibuka.</p>
                    </div>
                    <button type="button" aria-label="Tutup" class="rounded-full p-1 text-slate-500 hover:bg-slate-100" @click="closeRenameFormModal">
                        <X class="h-5 w-5" />
                    </button>
                </div>

                <form class="space-y-4" @submit.prevent="submitRenameFormModal">
                    <label class="block">
                        <span class="text-sm font-semibold text-slate-700">Nama ujian</span>
                        <input
                            ref="formRenameField"
                            v-model="formRenameInput"
                            type="text"
                            maxlength="255"
                            class="mt-2 h-11 w-full rounded-xl border border-slate-300 px-3 text-sm outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-100"
                            placeholder="Mis. Ulangan Harian Bab 1"
                            data-testid="form-rename-input"
                            @keydown.esc="closeRenameFormModal"
                        />
                    </label>
                    <p v-if="formRenameError" class="text-sm font-semibold text-red-600" role="alert">{{ formRenameError }}</p>

                    <div class="flex justify-end gap-2">
                        <button
                            type="button"
                            class="rounded-full px-4 py-2 text-sm font-bold text-slate-600 hover:bg-slate-100"
                            @click="closeRenameFormModal"
                        >
                            Batal
                        </button>
                        <button
                            type="submit"
                            :disabled="!formRenameInput.trim() || isRenamingForm"
                            class="rounded-full bg-emerald-600 px-4 py-2 text-sm font-bold text-white hover:bg-emerald-700 disabled:cursor-not-allowed disabled:opacity-40"
                            data-testid="form-rename-save"
                        >
                            {{ isRenamingForm ? 'Menyimpan...' : 'Simpan' }}
                        </button>
                    </div>
                </form>
            </section>
        </div>

        <div v-if="formDeleteMode && selectedForm" class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/35 px-4">
            <section class="w-full max-w-md rounded-2xl border border-slate-200 bg-white p-5 shadow-2xl">
                <div class="mb-4 flex items-start justify-between gap-4">
                    <div>
                        <h2 class="text-lg font-semibold text-slate-900">
                            {{ formDeleteMode === 'force' ? 'Hapus permanen formulir' : 'Pindahkan formulir ke Sampah' }}
                        </h2>
                        <p class="mt-1 text-sm text-slate-500">
                            {{
                                formDeleteMode === 'force'
                                    ? 'Aksi ini menghapus formulir dari database dan tidak bisa dipulihkan.'
                                    : 'Formulir masih bisa dipulihkan dari filter Sampah.'
                            }}
                        </p>
                    </div>
                    <button type="button" class="rounded-full p-1 text-slate-500 hover:bg-slate-100" @click="closeFormDeleteModal">
                        <X class="h-5 w-5" />
                    </button>
                </div>

                <form class="space-y-4" @submit.prevent="submitFormDeleteModal">
                    <label class="block">
                        <span class="text-sm font-semibold text-slate-700">Ketik nama formulir untuk konfirmasi</span>
                        <span class="mt-1 block rounded-lg bg-red-50 px-3 py-2 text-sm font-bold text-red-700">{{ selectedForm.title }}</span>
                        <input
                            v-model="formDeleteConfirmation"
                            type="text"
                            class="mt-2 h-11 w-full rounded-xl border border-red-200 px-3 text-sm outline-none focus:border-red-500 focus:ring-2 focus:ring-red-100"
                            placeholder="Ketik persis nama formulir"
                        />
                    </label>

                    <div class="flex justify-end gap-2">
                        <button
                            type="button"
                            class="rounded-full px-4 py-2 text-sm font-bold text-slate-600 hover:bg-slate-100"
                            @click="closeFormDeleteModal"
                        >
                            Batal
                        </button>
                        <button
                            type="submit"
                            :disabled="formDeleteConfirmation !== selectedForm.title"
                            class="rounded-full bg-red-600 px-4 py-2 text-sm font-bold text-white hover:bg-red-700 disabled:cursor-not-allowed disabled:opacity-40"
                        >
                            {{ formDeleteMode === 'force' ? 'Hapus permanen' : 'Pindahkan ke Sampah' }}
                        </button>
                    </div>
                </form>
            </section>
        </div>

        <transition
            enter-active-class="transition ease-out duration-200"
            enter-from-class="opacity-0 translate-y-2"
            leave-active-class="transition ease-in duration-150"
            leave-to-class="opacity-0 translate-y-2"
        >
            <div
                v-if="showTemplateHint"
                class="backdrop-blur-xs fixed bottom-6 right-6 z-40 hidden items-center gap-2.5 rounded-2xl border border-slate-200/90 bg-white/95 px-4 py-2.5 text-xs font-semibold text-slate-700 shadow-lg lg:flex"
            >
                <div class="flex h-6 w-6 items-center justify-center rounded-lg bg-emerald-50 text-emerald-600">
                    <Sparkles class="h-3.5 w-3.5" />
                </div>
                <span>Templat formulir akan dibuka pada tab peramban baru</span>
                <button
                    type="button"
                    @click="showTemplateHint = false"
                    class="ml-1 rounded-md p-1 text-slate-400 hover:bg-slate-100 hover:text-slate-600"
                    title="Tutup pemberitahuan"
                >
                    <X class="h-3.5 w-3.5" />
                </button>
            </div>
        </transition>

        <!-- MODAL UBAH PROFIL & PASSWORD -->
        <div v-if="isProfileModalOpen" class="backdrop-blur-xs fixed inset-0 z-50 flex items-center justify-center bg-slate-950/40 px-4">
            <section class="w-full max-w-md rounded-2xl border border-slate-200 bg-white p-5 shadow-2xl duration-150 animate-in fade-in zoom-in-95">
                <div class="mb-4 flex items-start justify-between gap-4">
                    <div>
                        <h2 class="text-lg font-bold text-slate-900">Pengaturan Akun</h2>
                        <p class="mt-1 text-xs text-slate-500">Perbarui informasi profil atau ganti password akun Anda.</p>
                    </div>
                    <button
                        type="button"
                        class="rounded-full p-1 text-slate-400 hover:bg-slate-100 hover:text-slate-700"
                        @click="isProfileModalOpen = false"
                    >
                        <X class="h-5 w-5" />
                    </button>
                </div>

                <!-- Tab Selector -->
                <div class="mb-5 flex border-b border-slate-100">
                    <button
                        type="button"
                        @click="profileModalTab = 'profile'"
                        :class="[
                            'flex-1 border-b-2 pb-3 text-sm font-bold transition-all',
                            profileModalTab === 'profile'
                                ? 'border-indigo-600 text-indigo-600'
                                : 'border-transparent text-slate-500 hover:text-slate-700',
                        ]"
                    >
                        Profil
                    </button>
                    <button
                        type="button"
                        @click="profileModalTab = 'password'"
                        :class="[
                            'flex-1 border-b-2 pb-3 text-sm font-bold transition-all',
                            profileModalTab === 'password'
                                ? 'border-indigo-600 text-indigo-600'
                                : 'border-transparent text-slate-500 hover:text-slate-700',
                        ]"
                    >
                        Password
                    </button>
                </div>

                <!-- Tab 1: Profile Form -->
                <form v-if="profileModalTab === 'profile'" class="space-y-4" @submit.prevent="submitProfileForm">
                    <div class="space-y-1.5 text-left">
                        <label class="text-xs font-bold text-slate-700">Nama Lengkap</label>
                        <input
                            v-model="profileForm.name"
                            type="text"
                            class="h-10 w-full rounded-xl border border-slate-200 px-3.5 text-sm outline-none focus:border-indigo-500 focus:ring-2 focus:ring-indigo-100"
                            required
                        />
                        <span v-if="profileForm.errors.name" class="text-xs font-semibold text-red-500">{{ profileForm.errors.name }}</span>
                    </div>

                    <div class="space-y-1.5 text-left">
                        <label class="text-xs font-bold text-slate-700">Alamat Email</label>
                        <input
                            v-model="profileForm.email"
                            type="email"
                            class="h-10 w-full rounded-xl border border-slate-200 px-3.5 text-sm outline-none focus:border-indigo-500 focus:ring-2 focus:ring-indigo-100"
                            required
                        />
                        <span v-if="profileForm.errors.email" class="text-xs font-semibold text-red-500">{{ profileForm.errors.email }}</span>
                    </div>

                    <div class="flex justify-end gap-2 pt-2">
                        <button
                            type="button"
                            class="rounded-xl px-4 py-2 text-xs font-bold text-slate-600 hover:bg-slate-100"
                            @click="isProfileModalOpen = false"
                        >
                            Batal
                        </button>
                        <button
                            type="submit"
                            :disabled="profileForm.processing"
                            class="rounded-xl bg-indigo-600 px-5 py-2 text-xs font-bold text-white hover:bg-indigo-700 disabled:opacity-50"
                        >
                            Simpan Perubahan
                        </button>
                    </div>
                </form>

                <!-- Tab 2: Password Form -->
                <form v-if="profileModalTab === 'password'" class="space-y-4" @submit.prevent="submitPasswordForm">
                    <div class="space-y-1.5 text-left">
                        <label class="text-xs font-bold text-slate-700">Password Saat Ini</label>
                        <input
                            v-model="passwordForm.current_password"
                            type="password"
                            class="h-10 w-full rounded-xl border border-slate-200 px-3.5 text-sm outline-none focus:border-indigo-500 focus:ring-2 focus:ring-indigo-100"
                            required
                        />
                        <span v-if="passwordForm.errors.current_password" class="text-xs font-semibold text-red-500">{{
                            passwordForm.errors.current_password
                        }}</span>
                    </div>

                    <div class="space-y-1.5 text-left">
                        <label class="text-xs font-bold text-slate-700">Password Baru</label>
                        <input
                            v-model="passwordForm.password"
                            type="password"
                            class="h-10 w-full rounded-xl border border-slate-200 px-3.5 text-sm outline-none focus:border-indigo-500 focus:ring-2 focus:ring-indigo-100"
                            required
                        />
                        <span v-if="passwordForm.errors.password" class="text-xs font-semibold text-red-500">{{ passwordForm.errors.password }}</span>
                    </div>

                    <div class="space-y-1.5 text-left">
                        <label class="text-xs font-bold text-slate-700">Konfirmasi Password Baru</label>
                        <input
                            v-model="passwordForm.password_confirmation"
                            type="password"
                            class="h-10 w-full rounded-xl border border-slate-200 px-3.5 text-sm outline-none focus:border-indigo-500 focus:ring-2 focus:ring-indigo-100"
                            required
                        />
                        <span v-if="passwordForm.errors.password_confirmation" class="text-xs font-semibold text-red-500">{{
                            passwordForm.errors.password_confirmation
                        }}</span>
                    </div>

                    <div class="flex justify-end gap-2 pt-2">
                        <button
                            type="button"
                            class="rounded-xl px-4 py-2 text-xs font-bold text-slate-600 hover:bg-slate-100"
                            @click="isProfileModalOpen = false"
                        >
                            Batal
                        </button>
                        <button
                            type="submit"
                            :disabled="passwordForm.processing"
                            class="rounded-xl bg-indigo-600 px-5 py-2 text-xs font-bold text-white hover:bg-indigo-700 disabled:opacity-50"
                        >
                            Ganti Password
                        </button>
                    </div>
                </form>
            </section>
        </div>

        <!-- MODAL SARAN & MASUKAN -->
        <div v-if="isSuggestionModalOpen" class="backdrop-blur-xs fixed inset-0 z-50 flex items-center justify-center bg-slate-950/40 px-4">
            <section class="w-full max-w-md rounded-2xl border border-slate-200 bg-white p-5 shadow-2xl duration-150 animate-in fade-in zoom-in-95">
                <div class="mb-4 flex items-start justify-between gap-4">
                    <div class="flex items-center gap-2.5">
                        <div class="rounded-xl bg-emerald-50 p-2 text-emerald-600">
                            <MessageSquare class="h-5 w-5" />
                        </div>
                        <div>
                            <h2 class="text-lg font-bold text-slate-900">Saran & Masukan</h2>
                            <p class="mt-0.5 text-xs text-slate-500">Kirim feedback Anda untuk membantu kami menjadi lebih baik.</p>
                        </div>
                    </div>
                    <button
                        type="button"
                        class="rounded-full p-1 text-slate-400 hover:bg-slate-100 hover:text-slate-700"
                        @click="isSuggestionModalOpen = false"
                    >
                        <X class="h-5 w-5" />
                    </button>
                </div>

                <form class="space-y-4 text-left" @submit.prevent="submitSuggestion">
                    <div class="space-y-1.5">
                        <label class="text-xs font-bold text-slate-700">Subjek / Topik</label>
                        <input
                            v-model="suggestionForm.subject"
                            type="text"
                            class="h-10 w-full rounded-xl border border-slate-200 px-3.5 text-sm outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-100"
                            placeholder="Mis. Masukan Fitur Baru"
                            required
                        />
                        <span v-if="suggestionForm.errors.subject" class="text-xs font-semibold text-red-500">{{
                            suggestionForm.errors.subject
                        }}</span>
                    </div>

                    <div class="space-y-1.5">
                        <label class="text-xs font-bold text-slate-700">Detail Saran & Feedback</label>
                        <textarea
                            v-model="suggestionForm.message"
                            rows="4"
                            class="w-full animate-none resize-none rounded-xl border border-slate-200 p-3 text-sm outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-100"
                            placeholder="Tuliskan ide, masukan, atau kritik membangun Anda..."
                            required
                        ></textarea>
                        <span v-if="suggestionForm.errors.message" class="text-xs font-semibold text-red-500">{{
                            suggestionForm.errors.message
                        }}</span>
                    </div>

                    <div class="flex justify-end gap-2 pt-2">
                        <button
                            type="button"
                            class="rounded-xl px-4 py-2 text-xs font-bold text-slate-600 hover:bg-slate-100"
                            @click="isSuggestionModalOpen = false"
                        >
                            Batal
                        </button>
                        <button
                            type="submit"
                            :disabled="suggestionForm.processing"
                            class="rounded-xl bg-emerald-600 px-5 py-2 text-xs font-bold text-white hover:bg-emerald-700 disabled:opacity-50"
                        >
                            Kirim Masukan
                        </button>
                    </div>
                </form>
            </section>
        </div>

        <!-- MODAL DUKUNGAN DEVELOPER (DONASI) -->
        <div v-if="isDonationModalOpen" class="backdrop-blur-xs fixed inset-0 z-50 flex items-center justify-center bg-slate-950/40 px-4">
            <section
                class="relative w-full max-w-lg overflow-hidden rounded-3xl border border-slate-200 bg-white shadow-2xl duration-150 animate-in fade-in zoom-in-95"
            >
                <!-- Canvas for confetti -->
                <canvas v-if="isConfettiActive" ref="confettiCanvasRef" class="pointer-events-none absolute inset-0 z-50 h-full w-full"></canvas>

                <!-- Modal Header -->
                <div class="flex items-center justify-between border-b border-slate-100 bg-slate-50/50 p-5">
                    <div class="flex items-center gap-2.5">
                        <div class="rounded-xl bg-pink-50 p-2 text-pink-600">
                            <Heart class="h-5 w-5 fill-pink-500" />
                        </div>
                        <div>
                            <h2 class="text-lg font-extrabold text-slate-900">Dukung Developer</h2>
                            <p class="text-xs text-slate-500">Dukung keberlanjutan dan pengembangan Falcon Forms.</p>
                        </div>
                    </div>
                    <button
                        type="button"
                        class="z-10 rounded-full p-1 text-slate-400 hover:bg-slate-100 hover:text-slate-700"
                        @click="closeDonationModal"
                    >
                        <X class="h-5 w-5" />
                    </button>
                </div>

                <!-- Modal Body Scrollable -->
                <div class="max-h-[65vh] overflow-y-auto bg-white p-6 text-left">
                    <!-- VIEW A: PAYMENT SUCCESS CARD -->
                    <div v-if="donationSuccessDetails" class="space-y-4 py-6 text-center duration-300 animate-in fade-in slide-in-from-bottom-4">
                        <div class="mx-auto flex h-14 w-14 items-center justify-center rounded-full bg-emerald-100 text-emerald-600 shadow-inner">
                            <Award class="h-8 w-8" />
                        </div>
                        <div class="space-y-1">
                            <h3 class="text-xl font-black text-slate-900">Terima Kasih, {{ donationSuccessDetails.donor_name }}!</h3>
                            <p class="text-sm text-slate-500">
                                Donasi Anda sebesar
                                <span class="font-extrabold text-emerald-600">Rp {{ numberFormat(donationSuccessDetails.amount) }}</span> telah sukses
                                kami terima.
                            </p>
                        </div>
                        <div class="mx-auto max-w-sm space-y-2 rounded-2xl border border-indigo-100 bg-indigo-50/50 p-4 text-left">
                            <div class="text-[10px] font-extrabold uppercase tracking-wider text-indigo-500">Pesan Dukungan Anda:</div>
                            <p class="text-xs font-medium italic text-indigo-950">
                                "{{ donationSuccessDetails.message || 'Dukungan tanpa pesan.' }}"
                            </p>
                        </div>
                        <p class="text-center text-xs font-semibold text-slate-400">
                            Dukungan Anda sangat berarti untuk memelihara server dan terus merilis fitur-fitur baru.
                        </p>
                        <div class="flex justify-center pt-4">
                            <button
                                type="button"
                                class="rounded-full bg-slate-900 px-6 py-2.5 text-xs font-bold text-white transition-colors hover:bg-slate-800"
                                @click="donationSuccessDetails = null"
                            >
                                Donasi Lagi
                            </button>
                        </div>
                    </div>

                    <!-- VIEW B: QRIS SCREEN -->
                    <div v-else-if="activeDonation" class="space-y-5 duration-200 animate-in fade-in zoom-in-95">
                        <div class="rounded-2xl border border-pink-100 bg-pink-50/50 p-4 text-center">
                            <div class="text-xs font-bold text-pink-700">QRIS Pembayaran</div>
                            <div class="mt-1 text-2xl font-black text-slate-900">Rp {{ numberFormat(activeDonation.amount) }}</div>
                            <div class="mt-0.5 text-[10px] font-semibold text-slate-500">Ref: {{ activeDonation.payment_reference }}</div>
                        </div>

                        <!-- Mock QRIS QR Code -->
                        <div
                            class="mx-auto flex max-w-[200px] flex-col items-center justify-center space-y-2 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm"
                        >
                            <!-- QRIS Logo mock -->
                            <div
                                class="flex w-full items-center justify-center gap-1 border-b border-slate-100 pb-1 text-[10px] font-black text-slate-800"
                            >
                                <span class="font-black text-red-500">Q</span>
                                <span class="font-black text-indigo-500">R</span>
                                <span class="font-black text-amber-500">I</span>
                                <span class="font-black text-teal-500">S</span>
                                <span class="ml-1 text-[8px] font-bold text-slate-400">Merchant</span>
                            </div>
                            <!-- Mock dynamic QR representation -->
                            <div class="relative flex h-36 w-36 items-center justify-center rounded-lg border border-slate-100 bg-slate-50 p-1">
                                <svg viewBox="0 0 100 100" class="h-full w-full fill-current text-slate-800 opacity-90">
                                    <rect x="0" y="0" width="25" height="25" />
                                    <rect x="3" y="3" width="19" height="19" fill="white" />
                                    <rect x="7" y="7" width="11" height="11" />
                                    <rect x="75" y="0" width="25" height="25" />
                                    <rect x="78" y="3" width="19" height="19" fill="white" />
                                    <rect x="82" y="7" width="11" height="11" />
                                    <rect x="0" y="75" width="25" height="25" />
                                    <rect x="3" y="78" width="19" height="19" fill="white" />
                                    <rect x="7" y="82" width="11" height="11" />
                                    <rect x="35" y="5" width="8" height="8" />
                                    <rect x="50" y="0" width="12" height="6" />
                                    <rect x="40" y="20" width="6" height="14" />
                                    <rect x="5" y="35" width="12" height="12" />
                                    <rect x="25" y="45" width="20" height="8" />
                                    <rect x="60" y="30" width="25" height="12" />
                                    <rect x="85" y="45" width="10" height="18" />
                                    <rect x="35" y="65" width="15" height="15" />
                                    <rect x="55" y="75" width="12" height="18" />
                                    <rect x="70" y="65" width="8" height="8" />
                                    <rect x="30" y="85" width="25" height="10" />
                                    <rect x="80" y="85" width="15" height="12" />
                                </svg>
                                <div
                                    class="absolute inset-0 flex items-center justify-center bg-gradient-to-tr from-transparent via-white/5 to-transparent"
                                >
                                    <div
                                        class="shadow-xs flex h-6 w-6 items-center justify-center rounded-md border border-slate-100 bg-white text-[8px] font-black text-pink-600"
                                    >
                                        AL
                                    </div>
                                </div>
                            </div>
                            <div class="text-[8px] font-extrabold text-slate-400">FALCON FORMS DEV SUPPORT</div>
                        </div>

                        <div class="mx-auto max-w-sm text-center text-xs leading-relaxed text-slate-500">
                            Scan QRIS di atas dengan aplikasi pembayaran Anda. Setelah melakukan pembayaran, klik tombol simulasi di bawah untuk
                            verifikasi pembayaran secara instan.
                        </div>

                        <div class="flex justify-end gap-2 border-t border-slate-100 pt-2">
                            <button
                                type="button"
                                class="rounded-xl px-4 py-2 text-xs font-bold text-slate-600 hover:bg-slate-100"
                                @click="activeDonation = null"
                            >
                                Kembali
                            </button>
                            <button
                                type="button"
                                class="flex items-center gap-1.5 rounded-xl bg-emerald-600 px-5 py-2.5 text-xs font-extrabold text-white shadow-md transition-colors hover:bg-emerald-700"
                                @click="confirmDonationPayment"
                            >
                                <Coins class="h-4 w-4" />
                                Simulasikan Bayar Sukses
                            </button>
                        </div>
                    </div>

                    <!-- VIEW C: INPUT DONATION FORM -->
                    <div v-else class="space-y-5 duration-200 animate-in fade-in">
                        <div class="rounded-2xl bg-gradient-to-br from-pink-500 via-purple-500 to-indigo-600 p-5 text-white shadow-md">
                            <div class="text-xs font-bold uppercase tracking-widest opacity-80">Dukung Developer</div>
                            <p class="mt-2 text-[10px] font-medium leading-relaxed opacity-90">
                                Bantuan donasi Anda digunakan untuk biaya operasional hosting, domain kustom, serta kelancaran pemeliharaan aplikasi
                                Falcon Forms.
                            </p>
                        </div>

                        <form class="space-y-4" @submit.prevent="submitDonation">
                            <div class="space-y-1.5">
                                <label class="text-xs font-bold text-slate-700">Nama Donatur</label>
                                <input
                                    v-model="donorName"
                                    type="text"
                                    class="h-10 w-full rounded-xl border border-slate-200 px-3.5 text-sm outline-none focus:border-pink-500 focus:ring-2 focus:ring-pink-100"
                                    placeholder="Tuliskan nama Anda"
                                    required
                                />
                            </div>

                            <div class="space-y-1.5">
                                <label class="text-xs font-bold text-slate-700">Nominal Donasi</label>
                                <!-- Preset Grid -->
                                <div class="mb-2 grid grid-cols-4 gap-2">
                                    <button
                                        type="button"
                                        v-for="amt in [10000, 25000, 50000, 100000]"
                                        :key="amt"
                                        @click="
                                            donationAmount = amt;
                                            customAmount = '';
                                        "
                                        :class="[
                                            'h-9 rounded-xl border text-xs font-bold transition-all',
                                            donationAmount === amt
                                                ? 'border-pink-500 bg-pink-50 text-pink-600 ring-2 ring-pink-100'
                                                : 'border-slate-200 bg-white text-slate-700 hover:bg-slate-50',
                                        ]"
                                    >
                                        Rp {{ numberFormat(amt) }}
                                    </button>
                                    <button
                                        type="button"
                                        @click="donationAmount = 0"
                                        :class="[
                                            'col-span-4 h-9 rounded-xl border text-xs font-bold transition-all',
                                            donationAmount === 0
                                                ? 'border-pink-500 bg-pink-50 text-pink-600 ring-2 ring-pink-100'
                                                : 'border-slate-200 bg-white text-slate-700 hover:bg-slate-50',
                                        ]"
                                    >
                                        Masukkan Nominal Lain
                                    </button>
                                </div>
                                <div v-if="donationAmount === 0" class="relative">
                                    <span class="absolute left-3.5 top-2 text-sm font-bold text-slate-400">Rp</span>
                                    <input
                                        v-model="customAmount"
                                        type="number"
                                        min="1000"
                                        class="h-10 w-full rounded-xl border border-slate-200 pl-10 pr-3.5 text-sm outline-none focus:border-pink-500 focus:ring-2 focus:ring-pink-100"
                                        placeholder="Min. Rp 1.000"
                                        required
                                    />
                                </div>
                            </div>

                            <div class="space-y-1.5">
                                <label class="text-xs font-bold text-slate-700">Pesan Dukungan (Opsional)</label>
                                <input
                                    v-model="donationMessage"
                                    type="text"
                                    class="h-10 w-full rounded-xl border border-slate-200 px-3.5 text-sm outline-none focus:border-pink-500 focus:ring-2 focus:ring-pink-100"
                                    placeholder="Pesan untuk Developer (Mis. Semangat bang!)"
                                />
                            </div>

                            <div class="flex justify-end gap-2 pt-2">
                                <button
                                    type="button"
                                    class="rounded-xl px-4 py-2 text-xs font-bold text-slate-600 hover:bg-slate-100"
                                    @click="isDonationModalOpen = false"
                                >
                                    Batal
                                </button>
                                <button
                                    type="submit"
                                    class="rounded-xl bg-pink-600 px-5 py-2 text-xs font-extrabold text-white shadow-md transition-colors hover:bg-pink-700"
                                >
                                    Lanjut ke QRIS
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            </section>
        </div>

        <!-- MODAL PANEL ADMIN (DONASI & SARAN) - KHUSUS SUPERADMIN -->
        <div v-if="isAdminModalOpen" class="backdrop-blur-xs fixed inset-0 z-50 flex items-center justify-center bg-slate-950/40 px-4">
            <section
                class="w-full max-w-3xl overflow-hidden rounded-3xl border border-slate-200 bg-white shadow-2xl duration-150 animate-in fade-in zoom-in-95"
            >
                <!-- Modal Header -->
                <div class="flex items-center justify-between border-b border-slate-100 bg-slate-50/50 p-5">
                    <div class="flex items-center gap-2.5">
                        <div class="rounded-xl bg-indigo-50 p-2 text-indigo-600">
                            <Shield class="h-5 w-5" />
                        </div>
                        <div>
                            <h2 class="text-lg font-extrabold text-slate-900">Panel Administrator</h2>
                            <p class="text-xs text-slate-500">Kelola keuangan donasi dan tinjau saran masukan dari pengguna.</p>
                        </div>
                    </div>
                    <button
                        type="button"
                        class="rounded-full p-1 text-slate-400 hover:bg-slate-100 hover:text-slate-700"
                        @click="isAdminModalOpen = false"
                    >
                        <X class="h-5 w-5" />
                    </button>
                </div>

                <!-- Tabs -->
                <div class="flex border-b border-slate-100 bg-white px-5">
                    <button
                        type="button"
                        @click="adminModalTab = 'finance'"
                        :class="[
                            'mr-6 flex items-center gap-1.5 border-b-2 py-3.5 text-xs font-extrabold transition-all',
                            adminModalTab === 'finance'
                                ? 'border-indigo-600 text-indigo-600'
                                : 'border-transparent text-slate-500 hover:text-slate-700',
                        ]"
                    >
                        <Wallet class="h-3.5 w-3.5" />
                        Keuangan & Penarikan
                    </button>
                    <button
                        type="button"
                        @click="adminModalTab = 'suggestions'"
                        :class="[
                            'flex items-center gap-1.5 border-b-2 py-3.5 text-xs font-extrabold transition-all',
                            adminModalTab === 'suggestions'
                                ? 'border-indigo-600 text-indigo-600'
                                : 'border-transparent text-slate-500 hover:text-slate-700',
                        ]"
                    >
                        <MessageSquare class="h-3.5 w-3.5" />
                        Saran & Masukan ({{ devStats.suggestions?.length || 0 }})
                    </button>
                </div>

                <!-- Scrollable Body -->
                <div class="max-h-[60vh] overflow-y-auto bg-white p-6 text-left">
                    <!-- TAB 1: FINANCE -->
                    <div v-if="adminModalTab === 'finance'" class="space-y-6">
                        <!-- Stats Cards -->
                        <div class="grid grid-cols-3 gap-4 text-center">
                            <div class="rounded-2xl border border-slate-100 bg-slate-50/50 p-4">
                                <div class="text-[10px] font-bold uppercase tracking-wider text-slate-500">Total Masuk</div>
                                <div class="mt-1 text-base font-extrabold text-slate-800">Rp {{ numberFormat(devStats.total_received) }}</div>
                            </div>
                            <div class="rounded-2xl border border-slate-100 bg-slate-50/50 p-4">
                                <div class="text-[10px] font-bold uppercase tracking-wider text-slate-500">Telah Ditarik</div>
                                <div class="mt-1 text-base font-extrabold text-slate-800">Rp {{ numberFormat(devStats.total_withdrawn) }}</div>
                            </div>
                            <div class="rounded-2xl border border-indigo-100 bg-indigo-50/30 p-4">
                                <div class="text-[10px] font-bold uppercase tracking-wider text-indigo-700">Saldo Tersedia</div>
                                <div class="mt-1 text-base font-black text-indigo-700">Rp {{ numberFormat(devStats.balance) }}</div>
                            </div>
                        </div>

                        <!-- Tarik Saldo Form -->
                        <section class="space-y-3 rounded-2xl border border-slate-100 bg-slate-50/30 p-4">
                            <h3 class="flex items-center gap-1.5 text-xs font-extrabold text-slate-800">
                                <Coins class="h-4 w-4 text-indigo-500" />
                                Formulir Pencairan Saldo
                            </h3>

                            <form class="space-y-3" @submit.prevent="submitWithdrawal">
                                <div class="grid grid-cols-2 gap-3">
                                    <div class="space-y-1">
                                        <label class="block text-left text-[10px] font-bold text-slate-700">Bank / E-Wallet</label>
                                        <select
                                            v-model="withdrawalForm.bank_name"
                                            class="h-9 w-full rounded-xl border border-slate-200 bg-white px-2 text-xs outline-none focus:border-indigo-500"
                                            required
                                        >
                                            <option value="BCA">BCA</option>
                                            <option value="Mandiri">Mandiri</option>
                                            <option value="BRI">BRI</option>
                                            <option value="BNI">BNI</option>
                                            <option value="OVO">OVO</option>
                                            <option value="GoPay">GoPay</option>
                                            <option value="Dana">Dana</option>
                                            <option value="LinkAja">LinkAja</option>
                                        </select>
                                    </div>
                                    <div class="space-y-1">
                                        <label class="block text-left text-[10px] font-bold text-slate-700">Nominal Penarikan (Rp)</label>
                                        <input
                                            v-model="withdrawalForm.amount"
                                            type="number"
                                            min="5000"
                                            :max="devStats.balance"
                                            class="h-9 w-full rounded-xl border border-slate-200 px-3 text-xs outline-none focus:border-indigo-500"
                                            placeholder="Min. Rp 5.000"
                                            required
                                        />
                                    </div>
                                </div>
                                <div class="grid grid-cols-2 gap-3">
                                    <div class="space-y-1">
                                        <label class="block text-left text-[10px] font-bold text-slate-700">Nomor Rekening / No. HP</label>
                                        <input
                                            v-model="withdrawalForm.account_number"
                                            type="text"
                                            class="h-9 w-full rounded-xl border border-slate-200 px-3 text-xs outline-none focus:border-indigo-500"
                                            placeholder="Mis. 8010293021"
                                            required
                                        />
                                    </div>
                                    <div class="space-y-1">
                                        <label class="block text-left text-[10px] font-bold text-slate-700">Nama Pemilik Rekening</label>
                                        <input
                                            v-model="withdrawalForm.account_name"
                                            type="text"
                                            class="h-9 w-full rounded-xl border border-slate-200 px-3 text-xs outline-none focus:border-indigo-500"
                                            placeholder="Mis. John Doe"
                                            required
                                        />
                                    </div>
                                </div>

                                <div class="flex justify-end pt-1">
                                    <button
                                        type="submit"
                                        :disabled="withdrawalForm.processing || devStats.balance < 5000"
                                        class="rounded-xl bg-slate-900 px-4 py-2 text-xs font-bold text-white transition-colors hover:bg-slate-800 disabled:opacity-40"
                                    >
                                        Tarik Saldo Sekarang
                                    </button>
                                </div>
                            </form>
                        </section>

                        <!-- Supporters & Withdrawal Logs -->
                        <div class="grid grid-cols-2 gap-4 border-t border-slate-100 pt-4">
                            <!-- Supporters log -->
                            <div class="space-y-2">
                                <h4 class="flex items-center gap-1 text-xs font-extrabold text-slate-800">
                                    <Heart class="h-3.5 w-3.5 text-pink-500" />
                                    Donatur Terbaru
                                </h4>
                                <div class="max-h-48 space-y-2 overflow-y-auto pr-1">
                                    <div v-if="devStats.supporters?.length === 0" class="py-3 text-center text-[10px] font-semibold text-slate-400">
                                        Belum ada donatur.
                                    </div>
                                    <div
                                        v-for="sup in devStats.supporters"
                                        :key="sup.id"
                                        class="rounded-xl border border-slate-100 bg-slate-50 p-2.5 text-[10px]"
                                    >
                                        <div class="flex justify-between font-bold text-slate-800">
                                            <span>{{ sup.donor_name }}</span>
                                            <span class="flex items-center text-pink-600">Rp {{ numberFormat(sup.amount) }}</span>
                                        </div>
                                        <p v-if="sup.message" class="mt-1 italic leading-normal text-slate-500">"{{ sup.message }}"</p>
                                    </div>
                                </div>
                            </div>

                            <!-- Withdrawal logs -->
                            <div class="space-y-2">
                                <h4 class="flex items-center gap-1 text-xs font-extrabold text-slate-800">
                                    <History class="h-3.5 w-3.5 text-indigo-500" />
                                    Riwayat Penarikan
                                </h4>
                                <div class="max-h-48 space-y-2 overflow-y-auto pr-1">
                                    <div v-if="devStats.withdrawals?.length === 0" class="py-3 text-center text-[10px] font-semibold text-slate-400">
                                        Belum ada riwayat penarikan.
                                    </div>
                                    <div
                                        v-for="wd in devStats.withdrawals"
                                        :key="wd.id"
                                        class="flex items-center justify-between rounded-xl border border-slate-100 bg-slate-50 p-2.5 text-[10px]"
                                    >
                                        <div class="text-left">
                                            <span class="block font-bold text-slate-800">{{ wd.bank_name }} - {{ wd.account_number }}</span>
                                            <span class="mt-0.5 block text-[8px] text-slate-400">{{ wd.account_name }}</span>
                                        </div>
                                        <span class="font-extrabold text-slate-700">-Rp {{ numberFormat(wd.amount) }}</span>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- TAB 2: SUGGESTIONS -->
                    <div v-if="adminModalTab === 'suggestions'" class="space-y-4">
                        <div
                            v-if="devStats.suggestions?.length === 0"
                            class="rounded-2xl border border-dashed border-slate-200 bg-slate-50/50 py-8 text-center text-xs font-semibold text-slate-400"
                        >
                            Belum ada saran & masukan dari user.
                        </div>
                        <div v-else class="space-y-3">
                            <div
                                v-for="sug in devStats.suggestions"
                                :key="sug.id"
                                class="rounded-2xl border border-slate-100 bg-slate-50/60 p-4 transition hover:bg-slate-50"
                            >
                                <div class="flex items-start justify-between gap-4">
                                    <div>
                                        <h4 class="text-sm font-bold text-slate-900">{{ sug.subject }}</h4>
                                        <div class="mt-1 flex items-center gap-2 text-[10px] font-semibold text-slate-500">
                                            <span class="font-bold text-indigo-600">{{ sug.user?.name }}</span>
                                            <span>({{ sug.user?.email }})</span>
                                            <span class="text-slate-300">•</span>
                                            <span>{{
                                                new Date(sug.created_at).toLocaleDateString('id-ID', {
                                                    day: 'numeric',
                                                    month: 'short',
                                                    year: 'numeric',
                                                    hour: '2-digit',
                                                    minute: '2-digit',
                                                })
                                            }}</span>
                                        </div>
                                    </div>
                                </div>
                                <p
                                    class="mt-3 whitespace-pre-wrap rounded-xl border border-slate-100 bg-white p-3 text-xs leading-relaxed text-slate-600"
                                >
                                    {{ sug.message }}
                                </p>
                            </div>
                        </div>
                    </div>
                </div>
            </section>
        </div>
    </main>
</template>

<style scoped>
button[aria-label],
.with-tooltip {
    position: relative;
}

button[aria-label]::after,
.with-tooltip::after {
    content: attr(aria-label);
    pointer-events: none;
    position: absolute;
    left: 50%;
    top: calc(100% + 8px);
    z-index: 60;
    max-width: 180px;
    transform: translateX(-50%);
    white-space: nowrap;
    border-radius: 8px;
    /* A dark tooltip on light looks, a light one on dark looks (palette.js). */
    background: rgb(var(--c-slate-900));
    padding: 6px 8px;
    font-size: 11px;
    font-weight: 700;
    line-height: 1;
    color: rgb(var(--t-inverse));
    box-shadow: 0 10px 25px rgb(15 23 42 / 18%);
    /* Only rendered while shown: a hidden tooltip near the screen edge would widen the page on phones. */
    display: none;
}

button[aria-label]:focus-visible::after,
.with-tooltip:focus-visible::after {
    display: block;
}

@media (hover: hover) {
    button[aria-label]:hover::after,
    .with-tooltip:hover::after {
        display: block;
    }
}
</style>
