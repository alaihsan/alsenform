import {
    Activity,
    BookOpen,
    ClipboardList,
    Clock,
    Eye,
    FileSpreadsheet,
    FileText,
    FolderOpen,
    Headphones,
    History,
    KeyRound,
    Layers,
    LayoutGrid,
    Library,
    Lock,
    Mic,
    Play,
    Puzzle,
    Settings,
    Shield,
    Sparkles,
    UploadCloud,
    UserRound,
    Users,
    Wifi,
} from 'lucide-vue-next';
import type { Component } from 'vue';

/*
 * The Panduan, written as short articles: what a feature is for, the steps with a picture of the screen,
 * and a tip. Text marks **bold** with two asterisks. Pictures are in public/images/panduan.
 */

export interface GuideImage {
    src: string;
    alt: string;
    caption: string;
}

/** Ready-made pieces of an article that are more than text (a table, the Word template guide...). */
export type GuideWidget = 'arabic-shortcuts' | 'katex-table' | 'docx-guide' | 'addon-list' | 'score-formula';

/** One part of an article: a heading with any of a paragraph, steps, a list, a picture and a tip. */
export interface GuideBlock {
    heading?: string;
    text?: string;
    steps?: string[];
    bullets?: string[];
    /** Short titled items, such as the colours of the question panel. */
    items?: { title: string; text: string }[];
    image?: GuideImage;
    tip?: string;
    warning?: string;
    widget?: GuideWidget;
}

export type GuideCategoryId = 'mulai' | 'soal' | 'ujian' | 'hasil' | 'kelola' | 'siswa-akun' | 'siswa-ujian';

export interface GuideCategory {
    id: GuideCategoryId;
    title: string;
    description: string;
}

export interface GuideArticle {
    id: string;
    title: string;
    summary: string;
    category: GuideCategoryId;
    icon: Component;
    /** The picture on its card and at the top of the article. */
    cover?: string;
    /** Other words people search with. */
    keywords?: string[];
    /** Only for admins (the server pages). */
    adminOnly?: boolean;
    /** A button at the end that opens the page the article is about (a Ziggy route name). */
    action?: { label: string; route: string };
    /** Articles to read next, before the others of the same category. */
    related?: string[];
    blocks: GuideBlock[];
}

const image = (name: string, alt: string, caption: string): GuideImage => ({ src: `/images/panduan/${name}.webp`, alt, caption });

export const teacherCategories: GuideCategory[] = [
    { id: 'mulai', title: 'Mulai di sini', description: 'Dari formulir kosong sampai tautan ujian di tangan siswa.' },
    { id: 'soal', title: 'Menulis soal', description: 'Tipe soal, rumus, teks Arab, audio, Bank Soal dan impor.' },
    { id: 'ujian', title: 'Saat ujian berlangsung', description: 'Mengawasi kelas, membuka kunci dan menambah waktu.' },
    { id: 'hasil', title: 'Hasil & nilai', description: 'Rekap nilai, penilaian esai, bukti kirim dan laporan.' },
    { id: 'kelola', title: 'Kelola sekolah & akun', description: 'Siswa, kelompok, add-on, profil dan server.' },
];

export const studentCategories: GuideCategory[] = [
    { id: 'siswa-akun', title: 'Akun', description: 'Masuk, password dan profil.' },
    { id: 'siswa-ujian', title: 'Mengerjakan ujian', description: 'Dari membuka ujian sampai jawaban terkirim.' },
];

export const teacherArticles: GuideArticle[] = [
    {
        id: 'getting-started',
        title: 'Membuat dan membagikan ujian pertama',
        summary: 'Empat langkah dari Beranda: buat formulir, tulis soal dan kuncinya, atur ujian, lalu terbitkan dan bagikan tautannya.',
        category: 'mulai',
        icon: Sparkles,
        cover: image(
            'beranda',
            'Beranda guru dengan baris templat, folder dan kartu formulir',
            'Beranda: templat di atas, folder, lalu formulir terbaru.',
        ).src,
        keywords: ['mulai', 'baru', 'templat', 'template', 'terbit', 'publish', 'bagikan', 'tautan', 'link', 'online', 'kolaborasi', 'ganti nama'],
        action: { label: 'Buka Beranda', route: 'dashboard' },
        related: ['question-editor', 'exam-settings', 'preview-exam'],
        blocks: [
            {
                text: 'Semua pekerjaan dimulai dari **Beranda**. Di bagian atas ada baris **Buat formulir baru**, di bawahnya folder Anda, lalu kartu-kartu formulir yang terakhir diubah.',
                image: image(
                    'beranda',
                    'Beranda guru dengan baris templat, folder dan kartu formulir',
                    'Beranda: templat di atas, folder, lalu formulir terbaru.',
                ),
            },
            {
                heading: '1. Buat formulir',
                steps: [
                    'Klik **Formulir kosong** untuk mulai dari nol, atau pilih templat seperti **Pilihan Ganda (PTS/PAS)**, **PAI & Bahasa Arab** atau **Matematika & Eksakta**.',
                    'Editor langsung terbuka. Klik judul **Formulir tanpa judul** dan ganti dengan nama ujian, misalnya "PTS IPA Kelas 8".',
                    'Perubahan tersimpan sendiri. Tidak ada tombol Simpan yang perlu diingat.',
                ],
            },
            {
                heading: '2. Tulis soal dan kuncinya',
                text: 'Ketik pertanyaan, isi pilihan jawaban, lalu tandai jawaban yang benar dan poinnya. Panduan lengkapnya ada di artikel **Editor soal dan tipe pertanyaan**.',
            },
            {
                heading: '3. Atur ujian',
                text: 'Buka tab **Pengaturan** untuk memilih siapa pesertanya, lama waktu, jadwal, kesempatan mengerjakan, dan apakah nilai ditampilkan ke siswa. Pengaman seperti kunci saat pindah tab ada di tab **Keamanan & Kunci**.',
            },
            {
                heading: '4. Coba, terbitkan, bagikan',
                steps: [
                    'Klik ikon mata (**Pratinjau**) untuk mencoba ujian persis seperti siswa.',
                    'Klik **Terbit**. Bila peserta belum dipilih, Falcon Forms mengingatkan Anda dulu.',
                    'Salin tautannya dan bagikan ke siswa, atau biarkan ujian tampil sendiri di Beranda siswa yang dituju.',
                ],
                tip: 'Siswa di luar jaringan sekolah? Saat server bisa dibuka lewat internet, lencana hijau **Online** muncul di bilah atas. Klik untuk menyalin alamatnya. Alamat ini berganti setiap server dijalankan ulang, jadi selalu salin yang terbaru.',
            },
            {
                heading: 'Hal kecil yang sering dicari',
                items: [
                    {
                        title: 'Ganti nama ujian',
                        text: 'Di Beranda, klik ⋮ pada kartu › Ganti nama. Tautan ujian tidak berubah, jadi tautan yang sudah dibagikan tetap bisa dibuka.',
                    },
                    { title: 'Duplikat', text: 'Klik ⋮ › Duplikat untuk membuat salinan, misalnya untuk kelas paralel.' },
                    {
                        title: 'Kolaborasi',
                        text: 'Undang rekan guru untuk ikut mengedit lewat ikon orang (+) Undang kolaborator di editor. Ujian itu lalu tampil di Beranda rekan Anda.',
                    },
                    {
                        title: 'Terhapus tidak sengaja',
                        text: 'Formulir yang dihapus masuk Sampah. Pilih "Sampah" di saringan Beranda, lalu ⋮ › Pulihkan.',
                    },
                ],
            },
        ],
    },
    {
        id: 'folders',
        title: 'Merapikan formulir dengan folder',
        summary:
            'Kelompokkan formulir per kelas, mapel atau semester. Buka folder seperti di pengelola berkas, pindahkan formulir dengan memilih foldernya.',
        category: 'mulai',
        icon: FolderOpen,
        cover: '/images/panduan/folder.webp',
        keywords: ['folder', 'map', 'kelompok', 'rapikan', 'pindah', 'arsip', 'seret', 'drag'],
        action: { label: 'Buka Beranda', route: 'dashboard' },
        blocks: [
            {
                text: 'Folder tampil di Beranda, tepat di atas daftar formulir. Setiap kotak folder menunjukkan nama dan jumlah formulir di dalamnya. Formulir yang ada di folder tetap tampil di **Formulir terbaru**, dengan nama foldernya di bawah judul.',
                image: image('folder', 'Baris folder di Beranda', 'Baris folder: klik untuk membuka, ⋮ untuk mengganti nama atau menghapus.'),
            },
            {
                heading: 'Membuat folder',
                steps: [
                    'Klik kotak bergaris putus-putus **Folder baru**.',
                    'Ketik namanya, misalnya **Kelas 7**, **PTS Ganjil** atau **Arsip 2025**, lalu klik **Buat folder**.',
                ],
                tip: 'Nama folder tidak boleh sama dengan folder Anda yang lain. Bila sudah ada, Falcon Forms memberi tahu langsung di bawah kolom nama.',
            },
            {
                heading: 'Memindahkan formulir ke folder',
                steps: [
                    'Klik ⋮ pada kartu formulir, lalu **Pindahkan ke folder**.',
                    'Pilih folder tujuan dari daftar. Folder tempat formulir itu berada ditandai **Folder saat ini**.',
                    'Belum ada foldernya? Klik **Folder baru**, ketik namanya, dan formulir langsung masuk ke folder baru itu.',
                    'Klik **Pindahkan**.',
                ],
                image: image('folder-pindah', 'Jendela Pindahkan ke folder', 'Pilih folder dari daftar, lalu klik Pindahkan.'),
            },
            {
                heading: 'Cara cepat: seret',
                text: 'Di komputer, seret kartu formulir dan lepas di atas sebuah folder. Folder yang bisa dituju diberi garis hijau selama Anda menyeret. Untuk mengeluarkan formulir dari folder, seret kartunya ke kotak **Lepas di sini untuk mengeluarkan dari folder** yang muncul di atas daftar.',
            },
            {
                heading: 'Membuka, mengganti nama, menghapus',
                items: [
                    {
                        title: 'Membuka folder',
                        text: 'Klik kotak foldernya. Di atas daftar tampil "Semua formulir › Nama folder"; klik Semua formulir untuk kembali.',
                    },
                    { title: 'Ganti nama', text: 'Klik ⋮ pada folder › Ganti nama. Semua formulir di dalamnya ikut pindah ke nama baru.' },
                    {
                        title: 'Hapus folder',
                        text: 'Klik ⋮ › Hapus folder. Hanya foldernya yang hilang: formulir di dalamnya tetap ada di Semua formulir.',
                    },
                    {
                        title: 'Keluarkan satu formulir',
                        text: 'Klik ⋮ pada kartu › Keluarkan dari folder, atau pilih Tanpa folder di jendela Pindahkan ke folder.',
                    },
                ],
            },
        ],
    },
    {
        id: 'exam-settings',
        title: 'Mengatur peserta, waktu, dan nilai ujian',
        summary: 'Tab Pengaturan dibagi lima bagian yang bisa dibuka-tutup: Peserta, Jenis & penilaian, Waktu & kesempatan, Tampilan, dan Lanjutan.',
        category: 'mulai',
        icon: Settings,
        cover: '/images/panduan/pengaturan.webp',
        keywords: [
            'pengaturan',
            'peserta',
            'umum',
            'kelompok',
            'kelas',
            'durasi',
            'waktu',
            'jadwal',
            'kkm',
            'acak',
            'kesempatan',
            'nilai',
            'hasil',
            'draf',
        ],
        related: ['proctoring-anti-cheat', 'preview-exam'],
        blocks: [
            {
                text: 'Setiap bagian di tab **Pengaturan** tertutup dan menampilkan ringkasannya, misalnya "Tanpa batas waktu" atau "soal diacak". Klik sebuah bagian untuk membukanya. Bagian yang perlu perhatian ditulis dengan warna oranye.',
                image: image('pengaturan', 'Tab Pengaturan dengan lima bagian tertutup', 'Tab Pengaturan: setiap bagian menampilkan ringkasannya.'),
            },
            {
                heading: 'Peserta: wajib dipilih sebelum terbit',
                text: 'Ujian baru belum punya peserta. Pilih salah satu:',
                items: [
                    { title: 'Umum', text: 'Semua siswa dapat mengerjakan. Bisa tampil di Beranda siswa, atau hanya bisa dibuka lewat tautan.' },
                    {
                        title: 'Kelompok tertentu',
                        text: 'Hanya siswa di kelompok yang Anda centang, misalnya 8A dan 8B. Ujian tampil di Beranda mereka saja.',
                    },
                ],
                warning:
                    'Selama peserta belum dipilih, ujian tidak bisa diterbitkan. Klik Terbit dan Falcon Forms menunjukkan bagian yang perlu diisi; menyimpan sebagai draf tetap boleh.',
            },
            {
                heading: 'Jenis & penilaian',
                text: 'Pilih jenisnya: **Ujian dinilai**, **Angket berskor**, **Angket wawancara**, atau **Formulir tanpa nilai**. Untuk yang bernilai, tentukan apa yang dilihat siswa setelah mengirim: nilai saja, nilai beserta pembahasan, atau tidak sama sekali.',
            },
            {
                heading: 'Waktu & kesempatan',
                bullets: [
                    '**Batas waktu** dalam menit. Waktu siswa mulai berjalan saat ia menekan Kerjakan Sekarang.',
                    '**Jadwal** buka dan tutup. Sebelum dibuka siswa melihat hitung mundur; setelah ditutup tidak ada percobaan baru.',
                    '**Kesempatan mengerjakan**: satu kali, beberapa kali, atau boleh mengulang.',
                ],
            },
            {
                heading: 'Tampilan dan Lanjutan',
                bullets: [
                    '**Tampilan**: semua soal di satu halaman atau per bagian, acak urutan soal dan pilihan, serta **Soal acak per siswa** yang mengundi sebagian soal untuk tiap siswa.',
                    '**Lanjutan**: poin bawaan untuk soal baru, batas ukuran berkas unggahan, dan simpan otomatis jawaban siswa.',
                ],
                tip: 'Kunci saat pindah tab, Peta Kelas dan buka kunci ada di tab Keamanan & Kunci. Lihat artikel Mengawasi ujian dan membuka kunci siswa.',
            },
        ],
    },
    {
        id: 'preview-exam',
        title: 'Mencoba ujian lewat pratinjau',
        summary: 'Lihat dan kerjakan ujian persis seperti siswa. Selama tidak menekan Kirim Jawaban, jawaban Anda tidak tercatat.',
        category: 'mulai',
        icon: Eye,
        cover: '/images/panduan/pratinjau.webp',
        keywords: ['pratinjau', 'preview', 'coba', 'tes', 'lihat seperti siswa'],
        related: ['exam-settings', 'proctoring-anti-cheat'],
        blocks: [
            {
                steps: [
                    'Klik ikon mata (**Pratinjau**) di kanan atas editor. Ujian terbuka di tab baru, lengkap dengan aturan, waktu, kunci pindah tab dan audio.',
                    'Di pojok bawah tampil bar **Pratinjau · Dibuka 08:15 · 4:05**: jam pratinjau dibuka dan lama berjalan.',
                    'Selesai mencoba, klik **Tutup pratinjau**. Halaman Pratinjau ditutup menampilkan jam dibuka, jam ditutup, dan durasinya.',
                ],
                image: image(
                    'pratinjau',
                    'Halaman konfirmasi ujian dengan bar pratinjau di pojok kiri bawah',
                    'Pratinjau: halaman yang sama dengan yang dilihat siswa, ditambah bar Pratinjau di pojok.',
                ),
            },
            {
                heading: 'Yang perlu diketahui',
                bullets: [
                    'Jawaban pratinjau tidak dikirim, dan pratinjau berikutnya mulai dari kosong.',
                    'Pemilik ujian, kolaborator dan admin bisa membuka pratinjau kapan saja: tidak terikat jadwal, batas kesempatan, atau token.',
                    'Bila Anda menekan Kirim Jawaban saat pratinjau, jawaban itu tercatat di tab Jawaban seperti jawaban siswa.',
                    'Setiap pratinjau yang ditutup tercatat di Laporan Aktivitas. Pratinjau yang ditinggal tanpa ditutup selesai sendiri setelah 6 jam.',
                ],
            },
        ],
    },
    {
        id: 'question-editor',
        title: 'Editor soal dan tipe pertanyaan',
        summary: 'Semua tipe soal, bagian dan lompat bagian, memindah soal, format teks, kunci jawaban, dan cara nilai dihitung.',
        category: 'soal',
        icon: ClipboardList,
        cover: '/images/panduan/editor-soal.webp',
        keywords: [
            'soal',
            'pertanyaan',
            'pilihan ganda',
            'kotak centang',
            'esai',
            'uraian',
            'isian',
            'kisi',
            'grid',
            'drop-down',
            'skala',
            'bagian',
            'section',
            'poin',
            'kunci',
            'nilai',
            'skor',
        ],
        related: ['math-katex', 'audio-listening', 'question-bank'],
        blocks: [
            {
                text: 'Klik sebuah soal untuk mengeditnya. Bilah alat di samping kanan menambah soal baru, judul, gambar, video, audio, bagian, dan **Impor soal**.',
                image: image(
                    'editor-soal',
                    'Editor soal dengan bilah alat di kanan',
                    'Soal yang sedang diedit diberi garis biru di kiri; pratinjau rumus tampil di bawahnya.',
                ),
            },
            {
                heading: 'Tipe soal',
                items: [
                    { title: 'Pilihan Ganda', text: 'Satu jawaban benar dari beberapa pilihan. Dinilai otomatis.' },
                    { title: 'Kotak Centang', text: 'Siswa boleh memilih lebih dari satu jawaban. Dinilai otomatis.' },
                    {
                        title: 'Jawaban Singkat & Paragraf',
                        text: 'Isian dan uraian. Isian dengan kunci dinilai otomatis; uraian dinilai guru di tab Jawaban.',
                    },
                    { title: 'Kisi Pilihan Ganda & Kotak Centang', text: 'Baris dan kolom, cocok untuk menjodohkan atau angket.' },
                    { title: 'Drop-down', text: 'Pilihan dalam daftar ringkas, dinilai otomatis.' },
                    { title: 'Skala, Rating, Tanggal & Waktu', text: 'Untuk angket dan survei.' },
                    { title: 'Unggah Berkas', text: 'Siswa mengirim foto, PDF, Word, Excel atau PowerPoint. Dinilai guru.' },
                    { title: 'Jawaban Suara', text: 'Siswa meng-upload rekaman suara. Lihat artikel Soal audio & jawaban suara.' },
                ],
            },
            {
                heading: 'Bagian dan petunjuk',
                text: '**Bagian** membagi ujian menjadi beberapa halaman dengan tombol Berikutnya dan Kembali. Setelah sebuah bagian, atau berdasarkan jawaban soal Pilihan Ganda dan Drop-down, siswa bisa diarahkan ke bagian lain. **Judul dan deskripsi** menyisipkan teks petunjuk di antara soal tanpa perlu dijawab.',
            },
            {
                heading: 'Menyusun soal',
                bullets: [
                    '**Memindah soal**: tahan ikon ⋮ pada soal, lalu seret ke tempat baru. Bisa juga di layar sentuh.',
                    '**Format teks**: pilih teks untuk menebalkan, memiringkan, menggarisbawahi, atau memberi warna spidol.',
                    '**Media**: gambar, video dan audio ditambahkan dari bilah alat ke soal yang sedang aktif.',
                    '**Urungkan**: panah kembali di bilah atas membatalkan perubahan terakhir.',
                ],
            },
            {
                heading: 'Poin dan nilai',
                text: 'Setiap soal bernilai **1 poin** bila tidak diubah. Nilai akhir siswa selalu 0 sampai 100:',
                widget: 'score-formula',
            },
        ],
    },
    {
        id: 'question-bank',
        title: 'Bank Soal: memakai lagi soal lama',
        summary: 'Setiap soal yang Anda tulis tersimpan di Bank Soal. Beri label, cari, lalu pakai lagi di ujian lain dalam beberapa klik.',
        category: 'soal',
        icon: Library,
        cover: '/images/panduan/bank-soal.webp',
        keywords: ['bank soal', 'pakai lagi', 'reuse', 'label', 'mapel', 'bab', 'kesulitan', 'arsip', 'cari soal'],
        action: { label: 'Buka Bank Soal', route: 'question-bank.page' },
        blocks: [
            {
                text: 'Anda tidak perlu menyimpan apa pun: soal yang ditulis di ujian mana pun otomatis masuk **Bank Soal**. Soal yang sama di beberapa ujian hanya tampil sekali. Buka dari menu akun (foto di kanan atas) › **Bank Soal**.',
                image: image(
                    'bank-soal',
                    'Halaman Bank Soal dengan pencarian, saringan dan daftar soal',
                    'Bank Soal: cari, saring, lalu klik Lihat untuk membuka soal lengkap dengan kuncinya.',
                ),
            },
            {
                heading: 'Mencari soal',
                bullets: [
                    'Ketik kata dari soal atau pilihan jawabannya di kotak pencarian.',
                    'Saring menurut kesulitan, mapel, kelas, bab/TP, tipe soal, atau ujian asalnya.',
                    'Klik **Lihat** untuk membuka soal lengkap. Kunci jawaban ditandai centang hijau, dan rumus tampil rapi.',
                ],
            },
            {
                heading: 'Memberi label',
                text: 'Klik **Label** pada soal untuk mengisi mapel, kelas, bab dan tingkat kesulitan. Label ikut terbawa saat soal dipakai lagi, dan tidak pernah terlihat oleh siswa.',
            },
            {
                heading: 'Memakai lagi di ujian',
                steps: [
                    'Di editor ujian, klik **Impor soal** › **Bank Soal**.',
                    'Centang soal yang ingin dipakai. Soal yang sudah ada di ujian ini ditandai.',
                    'Klik tambahkan. Soal masuk dengan urutan yang Anda centang, lengkap dengan kunci dan poinnya.',
                ],
                tip: 'Bisa juga dari halaman Bank Soal: centang beberapa soal lalu buat ujian baru langsung dari soal-soal itu.',
            },
            {
                heading: 'Arsip',
                text: 'Soal yang tidak dipakai lagi bisa diarsipkan agar daftar tetap rapi. Buka tab **Arsip** untuk melihat atau mengembalikannya.',
            },
        ],
    },
    {
        id: 'math-katex',
        title: 'Menulis rumus Matematika & IPA',
        summary: 'Apit rumus dengan tanda dolar, tulis kimia dengan \\ce{...}, atau klik rumus jadi dari add-on Rumus Matematika dan Rumus IPA.',
        category: 'soal',
        icon: Layers,
        keywords: ['rumus', 'matematika', 'katex', 'latex', 'pecahan', 'akar', 'kimia', 'fisika', 'persamaan', 'dolar'],
        related: ['addons', 'question-editor'],
        blocks: [
            {
                text: 'Tulis rumus di antara dua tanda dolar, misalnya `$\\frac{3}{4}$`. Di editor, rumus tampil sebagai kode dengan **pratinjau rumus** di bawahnya; siswa, Bank Soal dan Riwayat jawaban menampilkan rumus yang sudah jadi.',
            },
            {
                heading: 'Contoh yang sering dipakai',
                widget: 'katex-table',
            },
            {
                heading: 'Katalog rumus siap klik',
                text: 'Pasang add-on **Rumus Matematika** (aljabar, trigonometri, kalkulus, matriks, statistika, dan lainnya) atau **Rumus IPA** (Fisika, Kimia, Biologi, lengkap dengan satuan). Tombolnya muncul di bilah alat setiap soal; klik rumus untuk menyisipkannya.',
                tip: 'Rumus yang sudah ada di soal tetap tampil walaupun add-on dilepas.',
            },
        ],
    },
    {
        id: 'arabic-quran',
        title: "Menulis Bahasa Arab & ayat Al-Qur'an",
        summary: 'Font Mushaf Madinah, tulisan kanan ke kiri, dan tabel tombol keyboard untuk harakat.',
        category: 'soal',
        icon: BookOpen,
        keywords: ['arab', 'quran', "qur'an", 'harakat', 'rtl', 'mushaf', 'madinah', 'amiri', 'pai', 'keyboard'],
        related: ['addons', 'question-editor'],
        blocks: [
            {
                text: 'Soal yang isinya sebagian besar huruf Arab otomatis ditulis dari kanan ke kiri dengan font **Amiri Quran** (khas Mushaf Madinah) atau **Scheherazade New**.',
            },
            {
                heading: 'Mengatur arah tulisan sendiri',
                text: 'Pasang add-on **Teks Arab (RTL)**. Tombol **RTL** lalu muncul di bilah alat setiap soal dan berwarna hijau saat aktif. Teks Arab tetap tampil dengan font Mushaf untuk siswa walaupun add-on dilepas.',
            },
            {
                heading: 'Tombol keyboard untuk harakat (keyboard Arab Windows)',
                widget: 'arabic-shortcuts',
            },
        ],
    },
    {
        id: 'audio-listening',
        title: 'Soal audio & jawaban suara',
        summary: 'Soal listening dan speaking seperti TOEFL: audio soal, batas putar, pilihan bersuara, dan tipe soal Jawaban Suara.',
        category: 'soal',
        icon: Mic,
        keywords: ['audio', 'suara', 'listening', 'speaking', 'toefl', 'mp3', 'rekaman', 'batas putar'],
        blocks: [
            {
                heading: 'Menambah audio ke soal',
                steps: [
                    'Pilih soalnya, lalu klik **Tambah audio** (ikon not balok) di bilah alat.',
                    'Klik **Upload suara soal** dan pilih berkasnya: MP3, M4A, WAV, OGG, WebM atau rekaman HP, paling besar 40 MB.',
                    'Pilih **batas putar**: Bebas, 1×, 2× atau 3×. Menjeda lalu melanjutkan tidak dihitung, dan audio yang dibatasi tidak bisa digeser.',
                ],
            },
            {
                heading: 'Suara pada pilihan jawaban',
                text: 'Pada Pilihan Ganda dan Kotak Centang, klik ikon not balok di samping pilihan lalu **Upload**. Saat urutan pilihan diacak, suaranya ikut pindah. Menekan tombol putar tidak memilih jawaban.',
            },
            {
                heading: 'Tipe soal Jawaban Suara',
                text: 'Siswa merekam jawabannya dengan aplikasi perekam di HP, lalu meng-upload berkasnya. Atur lama rekaman paling lama, dari 30 detik sampai 5 menit atau tanpa batas. Dengarkan dan nilai di tab **Jawaban** › **Nilai esai & isian**.',
                tip: 'Semua suara dikompres otomatis menjadi MP3 kecil (rekaman WAV 1,4 MB menjadi sekitar 66 KB) dan baru dimuat saat diputar, jadi Wi-Fi kelas tetap ringan.',
                warning:
                    'Merekam langsung di halaman butuh alamat https yang tidak dimiliki server sekolah. Karena itu suara selalu dikirim lewat tombol Upload.',
            },
        ],
    },
    {
        id: 'docx-import',
        title: 'Import soal dari Word (.docx)',
        summary: 'Tulis soal di Word dengan aturan sederhana, lalu impor sekaligus. Ada templat berisi contoh 15 tipe soal.',
        category: 'soal',
        icon: FileText,
        cover: '/images/panduan/import-soal.webp',
        keywords: ['word', 'docx', 'impor', 'import', 'templat', 'template', 'unggah soal', 'kunci'],
        related: ['examview-import', 'question-bank'],
        blocks: [
            {
                steps: [
                    'Unduh templat Word di bawah.',
                    'Ganti contohnya dengan soal Anda, ikuti aturannya.',
                    'Di editor, klik **Impor soal** › **Word (.docx)** dan pilih berkasnya.',
                    'Soal langsung masuk ke ujian. Bila ada yang perlu diperiksa, misalnya kunci yang tidak cocok, muncul catatan untuk soal itu.',
                ],
                image: image(
                    'import-soal',
                    'Jendela Import Soal di editor',
                    'Jendela Import Soal: ExamView (.zip), Moodle (.xml), Word (.docx) dan Bank Soal.',
                ),
            },
            {
                heading: 'Aturan dan contoh setiap tipe soal',
                widget: 'docx-guide',
            },
        ],
    },
    {
        id: 'examview-import',
        title: 'Import soal ExamView / Blackboard (ZIP)',
        summary: 'Pindahkan bank soal ExamView lengkap dengan gambar dan kuncinya lewat ekspor Blackboard.',
        category: 'soal',
        icon: UploadCloud,
        keywords: ['examview', 'blackboard', 'zip', 'impor', 'import'],
        related: ['docx-import', 'question-bank'],
        blocks: [
            {
                heading: 'Di aplikasi ExamView',
                steps: [
                    'Buka bank soal di **ExamView Test Generator**.',
                    'Klik **File › Export › Blackboard 6.0-7.0** (atau Blackboard 7.1-9.0).',
                    'Simpan sebagai berkas **.zip**.',
                ],
            },
            {
                heading: 'Di Falcon Forms',
                steps: [
                    'Buka editor ujian, klik **Impor soal** › **ExamView (.zip)**.',
                    'Pilih berkas ZIP tadi. Soal, kunci jawaban dan gambar diagram ikut masuk.',
                ],
                tip: 'Dari Moodle? Ekspor bank soal dengan pilihan Moodle XML format, lalu pilih tab Moodle (.xml).',
            },
        ],
    },
    {
        id: 'proctoring-anti-cheat',
        title: 'Mengawasi ujian dan membuka kunci siswa',
        summary:
            'Tab Keamanan & Kunci: kunci saat pindah tab, Peta Kelas, buka kunci, tambah waktu, token, dan apa yang dilihat siswa saat terkunci.',
        category: 'ujian',
        icon: Shield,
        cover: '/images/panduan/keamanan.webp',
        keywords: [
            'keamanan',
            'kunci',
            'terkunci',
            'pindah tab',
            'curang',
            'anti-curang',
            'peta kelas',
            'buka kunci',
            'tambah waktu',
            'token',
            'pengawas',
        ],
        related: ['student-locked', 'answer-history'],
        blocks: [
            {
                text: 'Semua alat pengawasan ada di tab **Keamanan & Kunci** pada editor ujian.',
                image: image(
                    'keamanan',
                    'Tab Keamanan & Kunci dengan Peta Kelas dan daftar siswa terkunci',
                    'Tab Keamanan & Kunci: Peta Kelas di atas, daftar siswa terkunci di bawah.',
                ),
            },
            {
                heading: 'Kunci saat siswa pindah tab',
                text: 'Bila aktif, siswa yang pindah tab, membuka aplikasi lain, atau me-minimize browser langsung terkunci, juga saat offline. Memuat ulang halaman dalam beberapa detik tidak mengunci. Mematikan pengaman ini membuka semua siswa yang sedang terkunci.',
            },
            {
                heading: 'Yang dilihat siswa',
                text: 'Layar siswa berganti menjadi kartu sederhana: "Ujian terkunci", jaminan bahwa jawabannya aman, satu tombol **Minta dibuka**, dan sisa waktunya. Setelah dibuka, halaman siswa terbuka sendiri.',
                image: image(
                    'siswa-terkunci',
                    'Layar siswa saat ujian terkunci',
                    'Layar siswa yang terkunci: satu tombol Minta dibuka dan sisa waktu.',
                ),
            },
            {
                heading: 'Membuka kunci',
                steps: [
                    'Siswa yang terkunci muncul di daftar **Keamanan & Buka Kunci**, walau belum menekan Minta dibuka.',
                    'Klik **Buka Kunci** pada siswa itu, atau **Buka Semua**.',
                ],
                tip: 'Riwayat pindah tab setiap siswa tetap tercatat, jadi Anda bisa melihat siapa yang berulang kali keluar.',
            },
            {
                heading: 'Alat lain selama ujian',
                items: [
                    {
                        title: 'Peta Kelas',
                        text: 'Semua siswa sekilas, diperbarui tiap 5 detik: Terkunci, Keluar halaman, Terputus, Mengerjakan, Selesai, lengkap dengan soal terjawab dan sisa waktu. Siswa yang perlu dilihat tampil paling depan.',
                    },
                    {
                        title: 'Tambah Waktu',
                        text: 'Beri tambahan menit ke semua siswa yang sedang mengerjakan, misalnya setelah listrik padam. Layar siswa langsung menampilkan sisa waktu baru.',
                    },
                    {
                        title: 'Token Ujian (add-on)',
                        text: 'Siswa baru bisa mulai setelah mengetik token 6 huruf dari pengawas. Token berganti tiap 15 menit dan bisa ditampilkan layar penuh untuk proyektor.',
                    },
                ],
            },
        ],
    },
    {
        id: 'results-gradebook',
        title: 'Membaca rekap nilai dan menilai esai',
        summary: 'Tab Jawaban: rekapitulasi nilai, menilai uraian dan jawaban suara, dan unduh laporan Excel.',
        category: 'hasil',
        icon: FileSpreadsheet,
        cover: '/images/panduan/jawaban.webp',
        keywords: ['nilai', 'rekap', 'jawaban', 'esai', 'uraian', 'excel', 'unduh', 'gradebook', 'skor'],
        related: ['answer-history', 'activity-report'],
        blocks: [
            {
                text: 'Buka tab **Jawaban** di editor. Angka di samping nama tab menunjukkan jumlah jawaban yang masuk.',
                image: image(
                    'jawaban',
                    'Tab Jawaban dengan ringkasan dan tombol Unduh Laporan',
                    'Tab Jawaban: ringkasan di atas, rekap nilai di bawahnya.',
                ),
            },
            {
                heading: 'Rekapitulasi Nilai Siswa',
                bullets: [
                    '**Cari** nama, NIS, kelas, atau kode bukti kirim.',
                    '**A–Z**: saring siswa menurut huruf awal nama.',
                    '**Urutkan** dengan klik judul kolom; klik lagi untuk membalik.',
                    '**Baris per halaman**: 10, 50, 100 atau Semua. Pilihan ini diingat di perangkat Anda.',
                    '**Status**: Selesai, Terlambat, Otomatis (waktu habis dan jawaban tersimpan dikirim sistem), atau Timeout.',
                ],
            },
            {
                heading: 'Menilai uraian, berkas, dan suara',
                text: 'Klik **Nilai esai & isian**, lalu nilai soal demi soal. Sebelum dinilai, nilai siswa ditandai "sementara".',
            },
            {
                heading: 'Unduh laporan',
                text: 'Klik **Unduh Laporan (Excel)** untuk buku nilai yang siap dicetak atau diserahkan ke wali kelas.',
                tip: 'Analisis Butir Soal, Filter Cerdas, Remedial & Pengayaan dan Peta Miskonsepsi tersedia sebagai add-on.',
            },
        ],
    },
    {
        id: 'answer-history',
        title: 'Bukti kirim & riwayat jawaban siswa',
        summary: 'Saat siswa berkata "jawaban saya hilang": cocokkan kode bukti kirimnya dan lihat salinan jawabannya selama ujian.',
        category: 'hasil',
        icon: History,
        cover: '/images/panduan/riwayat-jawaban.webp',
        keywords: ['bukti kirim', 'kode', 'riwayat', 'salinan', 'jawaban hilang', 'receipt', 'snapshot'],
        related: ['results-gradebook', 'student-submit'],
        blocks: [
            {
                text: 'Setelah mengirim, siswa mendapat kode **Bukti kirim** seperti `7F3A-9C21`. Kode yang sama tampil di kolom Waktu Selesai pada rekap nilai.',
            },
            {
                heading: 'Membuka riwayat jawaban',
                steps: [
                    'Di tab **Jawaban**, klik kode bukti kirim siswa (atau **Riwayat**).',
                    'Lihat baris paling atas: **cocok dengan yang dikirim** berarti jawaban tersimpan sama persis dengan saat dikirim.',
                    'Di bawahnya ada urutan waktu salinan otomatis selama ujian (setiap 5 menit) dan jumlah soal yang sudah terjawab.',
                    'Klik sebuah baris untuk melihat jawabannya, termasuk rumus yang tampil rapi.',
                ],
                image: image(
                    'riwayat-jawaban',
                    'Jendela riwayat jawaban dengan bukti kirim dan urutan waktu',
                    'Riwayat jawaban: bukti kirim di atas, salinan selama ujian di bawahnya.',
                ),
            },
            {
                heading: 'Tanda yang perlu diperhatikan',
                bullets: [
                    '**Jawaban diubah setelah dikirim** (perisai merah): jawaban tersimpan tidak lagi sama dengan yang dikirim siswa.',
                    '**N× percobaan kirim**: koneksi siswa lemah saat mengirim, tetapi jawabannya akhirnya sampai.',
                    '**Jeda simpan terlama** berwarna oranye: ada waktu lebih dari 30 detik jawaban siswa belum sampai ke server.',
                ],
            },
        ],
    },
    {
        id: 'activity-report',
        title: 'Laporan Aktivitas',
        summary: 'Siapa masuk, mulai ujian, mengirim jawaban, diberi tambah waktu, dan menutup pratinjau, lengkap dengan jam dan perangkatnya.',
        category: 'hasil',
        icon: Activity,
        cover: '/images/panduan/laporan.webp',
        keywords: ['laporan', 'aktivitas', 'login', 'log', 'perangkat', 'ip', 'browser'],
        action: { label: 'Buka Laporan Aktivitas', route: 'reports.index' },
        related: ['answer-history'],
        blocks: [
            {
                text: 'Buka dari menu akun (foto di kanan atas) › **Laporan**. Setiap baris mencatat waktu, pengguna, aktivitas, perangkat, browser dan alamat IP.',
                image: image('laporan', 'Halaman Laporan Aktivitas', 'Laporan Aktivitas: saring tanggal dan aktivitas, lalu unduh Excel.'),
            },
            {
                bullets: ['Saring menurut tanggal, aktivitas, kelas atau ujian.', 'Klik **Unduh Excel** untuk menyimpan laporannya.'],
                tip: 'Laporan berguna saat siswa berkata sudah mengirim: lihat apakah ada aktivitas Kirim Jawaban atas namanya.',
            },
        ],
    },
    {
        id: 'students-cohort',
        title: 'Siswa, kelas & kelompok',
        summary: 'Masukkan data siswa dari Excel, atur password bawaan, dan buat kelompok agar ujian sampai ke kelas yang tepat.',
        category: 'kelola',
        icon: Users,
        cover: '/images/panduan/siswa.webp',
        keywords: ['siswa', 'murid', 'kelas', 'kelompok', 'cohort', 'rombel', 'excel', 'csv', 'impor siswa', 'password', 'nis'],
        action: { label: 'Buka Kelompok & Kelas', route: 'cohorts.index' },
        related: ['exam-settings', 'student-login'],
        blocks: [
            {
                heading: 'Data siswa',
                steps: [
                    'Buka menu akun (foto di kanan atas) › **Pengguna**.',
                    'Klik **Impor Siswa**, lalu tempel data dari Excel atau Google Sheets (NIS, nama, kelas), atau unggah berkas templatnya.',
                    'Password bawaan siswa adalah **6 digit terakhir NIS/NISN**. Siswa bisa menggantinya sendiri, dan Anda bisa mengembalikannya lewat Ganti Password Siswa.',
                ],
                image: image('siswa', 'Halaman data siswa', 'Data siswa: jumlah, kelas, dan password bawaan.'),
            },
            {
                heading: 'Kelompok',
                text: 'Di menu akun › **Kelompok & Kelas**, kelompokkan siswa per rombel, misalnya 8A, 8B, 8C. Kelompok inilah yang Anda pilih di Pengaturan › Peserta saat ujian hanya untuk kelas tertentu.',
                image: image('kelompok', 'Halaman Kelompok & Kelas', 'Kelompok & Kelas: satu kartu per kelompok dengan jumlah siswanya.'),
            },
            {
                tip: 'Siswa tidak bisa menghapus akunnya sendiri, agar riwayat nilai dan ujiannya tetap utuh.',
            },
        ],
    },
    {
        id: 'addons',
        title: 'Memasang add-on',
        summary: 'Fitur tambahan yang dipasang sesuai kebutuhan: Analisis Butir Soal, Token Ujian, Remedial & Pengayaan, dan lainnya.',
        category: 'kelola',
        icon: Puzzle,
        cover: '/images/panduan/addon.webp',
        keywords: ['add-on', 'addon', 'plugin', 'fitur tambahan', 'pasang', 'analisis butir', 'token', 'remedial'],
        action: { label: 'Buka halaman Add-on', route: 'addons.index' },
        blocks: [
            {
                text: 'Buka menu akun › **Add-on**, lalu klik **Pasang** pada fitur yang Anda butuhkan. Add-on yang terpasang bisa dimatikan untuk ujian tertentu dari editor tanpa dilepas.',
                image: image('addon', 'Halaman Add-on dengan kartu tiap fitur', 'Halaman Add-on: tiap kartu menjelaskan gunanya dan tombol Pasang.'),
            },
            {
                heading: 'Daftar add-on',
                widget: 'addon-list',
            },
        ],
    },
    {
        id: 'profile-settings',
        title: 'Profil & keamanan akun',
        summary: 'Foto profil, data guru, password, perangkat yang sedang masuk, dan cadangan soal Anda.',
        category: 'kelola',
        icon: KeyRound,
        cover: '/images/panduan/profil.webp',
        keywords: ['profil', 'akun', 'password', 'foto', 'avatar', 'nip', 'sesi', 'perangkat', 'backup', 'cadangan'],
        action: { label: 'Buka Profil', route: 'profile.edit' },
        blocks: [
            {
                text: 'Buka menu akun (foto atau ikon di kanan atas) › **Profil**.',
                image: image('profil', 'Halaman Pengaturan profil', 'Pengaturan › Profil.'),
            },
            {
                items: [
                    { title: 'Foto profil', text: 'Klik Pilih Foto Baru (JPG, PNG atau WebP), lalu simpan.' },
                    { title: 'Data guru', text: 'Lengkapi NIP, mata pelajaran, dan asal sekolah.' },
                    { title: 'Password', text: 'Ganti di menu Password.' },
                    { title: 'Perangkat lain', text: 'Lupa keluar di komputer lab? Klik Keluar dari Perangkat Lain dan masukkan password Anda.' },
                    { title: 'Cadangan soal', text: 'Unduh semua soal Anda sebagai berkas .json.' },
                ],
            },
        ],
    },
    {
        id: 'server-address',
        title: 'Alamat server: IP lokal & domain',
        summary: 'Untuk admin: alamat yang dibagikan di sekolah, dan membuka server dari internet dengan domain sendiri.',
        category: 'kelola',
        icon: Wifi,
        adminOnly: true,
        keywords: ['alamat', 'ip', 'domain', 'internet', 'online', 'https', 'cloudflare', 'tunnel', 'router', 'admin'],
        action: { label: 'Buka Alamat Server', route: 'server-address.edit' },
        blocks: [
            {
                heading: 'Di sekolah',
                text: 'Pengaturan › **Alamat Server** menampilkan alamat IP server. Alamat ini selalu terbuka untuk perangkat di Wi-Fi atau jaringan sekolah, juga saat internet mati. Kunci IP-nya di router (DHCP Reservation) agar tidak berganti.',
            },
            {
                heading: 'Dari internet',
                text: 'Pilih salah satu bila siswa atau guru perlu membuka dari rumah.',
                items: [
                    {
                        title: 'Domain lewat Cloudflare Tunnel',
                        text: 'Untuk internet sekolah atau rumah. Tidak perlu IP publik dan tidak perlu mengatur router. Tempel perintah dari Cloudflare, tokennya diambil otomatis.',
                    },
                    {
                        title: 'Domain langsung ke server ini',
                        text: 'Untuk server dengan IP publik. Arahkan domain (catatan DNS jenis A) ke IP itu, lalu HTTPS dibuat otomatis.',
                    },
                ],
            },
            {
                heading: 'Sudah terbuka?',
                text: 'Setelah disimpan, server membuka domain Anda sendiri dan memastikan yang menjawab benar server ini. Langkah yang belum beres diberi tanda silang beserta cara membereskannya.',
                tip: 'Domain langsung kadang tidak terbuka dari dalam sekolah karena router tidak bisa membuka alamat publiknya sendiri. Di sekolah, pakai alamat IP.',
            },
        ],
    },
    {
        id: 'server-health',
        title: 'Kesehatan server & catatan galat',
        summary: 'Untuk admin: periksa server sebelum ujian dan baca galat yang terjadi beserta sarannya.',
        category: 'kelola',
        icon: Wifi,
        adminOnly: true,
        keywords: ['server', 'kesehatan', 'galat', 'error', 'backup', 'database', 'admin'],
        action: { label: 'Buka Kesehatan Server', route: 'server-health.index' },
        blocks: [
            {
                heading: 'Kesehatan Server',
                text: 'Menu akun › **Kesehatan Server** memeriksa database, siswa yang sedang mengerjakan, backup database dan berkas, struktur database, tampilan (build) dan CI. Halaman diperbarui sendiri tiap 10 detik. Setiap pemeriksaan yang bermasalah disertai langkah perbaikannya.',
                tip: 'Buka halaman ini sebelum ujian dimulai, terutama setelah server dinyalakan ulang atau diperbarui.',
            },
            {
                heading: 'Galat Server',
                text: 'Dari Kesehatan Server, buka **Galat Server**. Halaman ini mengumpulkan kesalahan yang terjadi: apa yang terjadi, siapa yang terkena, dan saran penanganannya. Tandai galat yang sudah ditangani agar daftar tetap bersih.',
            },
        ],
    },
];

export const studentArticles: GuideArticle[] = [
    {
        id: 'student-login',
        title: 'Masuk & password pertama',
        summary: 'Masuk dengan NIS dan password dari admin.',
        category: 'siswa-akun',
        icon: KeyRound,
        keywords: ['login', 'masuk', 'password', 'nis', 'lupa'],
        blocks: [
            { text: 'Akun Anda dibuat oleh admin. Gunakan NIS/NISN sebagai nama pengguna.' },
            {
                items: [
                    { title: 'Masuk', text: 'Ketik NIS/NISN dan password dari admin, lalu tekan Masuk. Anda langsung masuk ke Beranda.' },
                    {
                        title: 'Ganti password',
                        text: 'Bila ingin, buat password pribadi (minimal 8 karakter) di menu Password pada Pengaturan Akun.',
                    },
                    { title: 'Lupa password', text: 'Minta guru atau admin mereset password ke password bawaan.' },
                ],
                tip: 'Jangan beri tahu password Anda kepada teman, dan selalu keluar (Logout) setelah memakai komputer lab bersama.',
            },
        ],
    },
    {
        id: 'student-start-exam',
        title: 'Memulai ujian',
        summary: 'Membuka ujian dari Beranda, membaca aturannya, dan mulai mengerjakan.',
        category: 'siswa-ujian',
        icon: Play,
        cover: '/images/panduan/siswa-beranda.webp',
        keywords: ['mulai', 'kerjakan', 'token', 'jadwal', 'ujian belum dibuka'],
        action: { label: 'Buka Beranda', route: 'dashboard' },
        related: ['student-answering', 'student-submit'],
        blocks: [
            {
                text: 'Semua ujian untuk kelas Anda tampil di Beranda, pada bagian **Daftar Ujian**.',
                image: image('siswa-beranda', 'Beranda siswa dengan daftar ujian', 'Beranda siswa: tekan Kerjakan pada kartu ujian.'),
            },
            {
                steps: [
                    'Tekan **Kerjakan** pada kartu ujian yang berstatus Belum Dikerjakan.',
                    'Baca jendela konfirmasi: nama ujian, jumlah soal, durasi, dan aturan mengerjakan.',
                    'Tekan **Kerjakan Sekarang**. Waktu baru mulai berjalan setelah tombol ini ditekan.',
                ],
                image: image(
                    'siswa-mulai',
                    'Jendela konfirmasi sebelum ujian dimulai',
                    'Konfirmasi ujian: baca aturannya, lalu tekan Kerjakan Sekarang.',
                ),
            },
            {
                items: [
                    {
                        title: 'Token Ujian',
                        text: 'Bila pengawas memakai token, ketik token 6 huruf dari pengawas di layar konfirmasi. Token berganti tiap 15 menit, jadi minta yang terbaru bila ditolak.',
                    },
                    { title: 'Ujian belum dibuka', text: 'Ujian terjadwal menampilkan hitung mundur. Halaman terbuka sendiri saat waktunya tiba.' },
                ],
                tip: 'Halaman tidak sengaja tertutup? Buka ujian yang sama lagi: ujian berlanjut dan jawaban Anda tetap ada.',
            },
        ],
    },
    {
        id: 'student-answering',
        title: 'Menjawab & panel nomor soal',
        summary: 'Berpindah soal, arti warna nomor, tanda Ragu-ragu, dan memperbesar gambar.',
        category: 'siswa-ujian',
        icon: LayoutGrid,
        cover: '/images/panduan/siswa-ujian.webp',
        keywords: ['nomor soal', 'panel', 'ragu-ragu', 'warna', 'gambar', 'pindah soal'],
        blocks: [
            {
                text: 'Panel **Nomor Soal** selalu terlihat di samping soal. Di HP, buka lewat tombol Nomor Soal di pojok bawah.',
                image: image(
                    'siswa-ujian',
                    'Halaman ujian dengan panel nomor soal di kiri',
                    'Halaman ujian: panel nomor soal di kiri, sisa waktu di kanan atas.',
                ),
            },
            {
                items: [
                    { title: 'Pindah soal', text: 'Klik nomor pada panel untuk langsung menuju soal itu.' },
                    {
                        title: 'Arti warna',
                        text: 'Hijau sudah dijawab, abu-abu belum, kuning ditandai Ragu-ragu, titik merah soal wajib, bingkai biru soal yang sedang dibaca.',
                    },
                    {
                        title: 'Ragu-ragu',
                        text: 'Belum yakin? Tekan Ragu-ragu agar nomornya kuning dan mudah diperiksa lagi. Tandai dengan jujur: guru memakainya untuk melihat materi yang belum dipahami.',
                    },
                    { title: 'Gambar soal', text: 'Klik gambar untuk melihatnya layar penuh.' },
                ],
            },
        ],
    },
    {
        id: 'student-audio',
        title: 'Soal audio & jawaban suara',
        summary: 'Memutar audio soal, batas putar, pilihan bersuara, dan meng-upload jawaban suara.',
        category: 'siswa-ujian',
        icon: Headphones,
        keywords: ['audio', 'suara', 'listening', 'rekaman', 'upload suara'],
        blocks: [
            {
                items: [
                    {
                        title: 'Memutar audio',
                        text: 'Tekan tombol putar pada soal; tekan lagi untuk jeda. Melanjutkan audio yang dijeda tidak dihitung sebagai putar baru.',
                    },
                    {
                        title: 'Batas putar',
                        text: 'Sebagian audio hanya bisa diputar 1 sampai 3 kali dan tidak bisa digeser. Sisa putar tampil di samping audio.',
                    },
                    {
                        title: 'Pilihan bersuara',
                        text: 'Tombol putar kecil pada pilihan hanya memutar suaranya. Pilih jawaban dengan menekan teks pilihannya.',
                    },
                    {
                        title: 'Jawaban suara',
                        text: 'Rekam dulu dengan aplikasi perekam di HP atau laptop, lalu tekan Upload suara. Tekan Ganti suara untuk mengirim rekaman lain.',
                    },
                ],
                tip: 'Pakai earphone agar suara soal jelas dan tidak mengganggu teman.',
            },
        ],
    },
    {
        id: 'student-connection',
        title: 'Simpan otomatis & koneksi terputus',
        summary: 'Jawaban tersimpan otomatis walau Wi-Fi lemah atau terputus.',
        category: 'siswa-ujian',
        icon: Wifi,
        keywords: ['wifi', 'koneksi', 'internet', 'terputus', 'offline', 'simpan', 'lambat'],
        blocks: [
            {
                text: 'Setiap jawaban disimpan di perangkat Anda dan dikirim ke server ujian.',
                items: [
                    {
                        title: 'Wi-Fi terputus',
                        text: 'Muncul pemberitahuan kecil "Koneksi terputus". Lanjutkan saja: jawaban aman dan terkirim sendiri begitu koneksi pulih.',
                    },
                    {
                        title: 'Halaman lambat',
                        text: 'Buka halaman Cek Koneksi (tautan di halaman login). Tes 10 detiknya menunjukkan masalahnya di server, Wi-Fi, atau perangkat.',
                    },
                    {
                        title: 'Perangkat mati',
                        text: 'Masuk dengan akun Anda di komputer lain dan buka ujian yang sama. Jawaban yang sudah tersimpan di server dipulihkan.',
                    },
                ],
                warning: 'Jangan menghapus data browser selama ujian berlangsung.',
            },
        ],
    },
    {
        id: 'student-submit',
        title: 'Waktu & mengirim jawaban',
        summary: 'Sisa waktu, mengirim jawaban, kode bukti kirim, dan saat waktu habis.',
        category: 'siswa-ujian',
        icon: Clock,
        keywords: ['kirim', 'submit', 'waktu habis', 'bukti kirim', 'kode', 'hasil', 'nilai'],
        blocks: [
            { text: 'Sisa waktu tampil di kanan atas dan menghitung mundur sejak Anda menekan Kerjakan Sekarang.' },
            {
                steps: [
                    'Tekan **Kirim Jawaban** di bawah soal terakhir.',
                    'Periksa ringkasannya. Bila ada soal wajib yang belum dijawab, tekan **Menuju Soal Belum Terjawab**.',
                    'Tekan **Ya, Kirim Jawaban Sekarang**.',
                    'Catat atau foto kode **Bukti kirim** yang muncul, misalnya 7F3A-9C21.',
                ],
            },
            {
                items: [
                    { title: 'Waktu habis', text: 'Jawaban yang sudah diisi terkirim otomatis.' },
                    {
                        title: 'Hasil & kesempatan lagi',
                        text: 'Bila guru menampilkan hasil, tombol Lihat Hasil muncul. Bila ada kesempatan lagi, tombol Kerjakan lagi menampilkan sisanya.',
                    },
                ],
                tip: 'Pada sebagian ujian jawaban hanya bisa dikirim sekali, jadi periksa lagi sebelum mengirim.',
            },
        ],
    },
    {
        id: 'student-locked',
        title: 'Ujian terkunci',
        summary: 'Mengapa ujian bisa terkunci dan cara membukanya lagi.',
        category: 'siswa-ujian',
        icon: Lock,
        cover: '/images/panduan/siswa-terkunci.webp',
        keywords: ['terkunci', 'kunci', 'minta dibuka', 'pindah tab', 'locked'],
        related: ['student-connection', 'student-submit'],
        blocks: [
            {
                text: 'Pada ujian dengan pengaman, pindah tab, membuka aplikasi lain, atau meminimalkan browser langsung mengunci ujian.',
                image: image('siswa-terkunci', 'Layar ujian terkunci', 'Layar terkunci: tekan Minta dibuka, lalu tunggu pengawas.'),
            },
            {
                steps: [
                    'Tekan **Minta dibuka**. Nama Anda sudah muncul di daftar pengawas; tombol ini memberi tahu bahwa Anda menunggu.',
                    'Tunggu. Setelah pengawas membuka kunci, halaman terbuka sendiri dan Anda bisa melanjutkan.',
                ],
                items: [
                    {
                        title: 'Jawaban tetap aman',
                        text: 'Jawaban tidak hilang, tetapi waktu tetap berjalan. Bila waktu habis sebelum dibuka, jawaban terkirim otomatis.',
                    },
                    { title: 'Memuat ulang', text: 'Refresh halaman ujian tidak mengunci, asalkan halaman terbuka lagi dalam beberapa detik.' },
                ],
            },
        ],
    },
    {
        id: 'student-profile',
        title: 'Profil & ganti password',
        summary: 'Mengganti foto profil dan password lewat menu akun.',
        category: 'siswa-akun',
        icon: UserRound,
        keywords: ['profil', 'foto', 'password', 'akun'],
        action: { label: 'Buka Profil', route: 'profile.edit' },
        blocks: [
            {
                text: 'Buka menu akun (foto atau ikon di kanan atas) › Profile.',
                items: [
                    { title: 'Foto profil', text: 'Tekan Pilih Foto Baru (JPG, PNG atau WebP, maksimal 2 MB), lalu Simpan Profil.' },
                    { title: 'Ganti password', text: 'Pilih menu Password di Pengaturan Akun.' },
                    { title: 'Data dari admin', text: 'NIS dan kelas diatur admin. Hubungi wali kelas bila ada data yang salah.' },
                ],
            },
        ],
    },
];

/** The add-ons, as the Add-on page names them (App\Support\Addon). */
/** The examples in "Menulis rumus Matematika & IPA". */
export const mathExamples: { label: string; code: string }[] = [
    { label: 'Pecahan', code: '$\\frac{a}{b}$' },
    { label: 'Akar', code: '$\\sqrt{x^2 + y^2}$' },
    { label: 'Pangkat & indeks bawah', code: '$x^2 + y_1$' },
    { label: 'Kali & bagi', code: '$5 \\times 4 \\div 2$' },
    { label: 'Integral', code: '$\\int_{0}^{\\infty} f(x)\\,dx$' },
    { label: 'Reaksi kimia', code: '$\\ce{2H2 + O2 -> 2H2O}$' },
    { label: 'Kesetimbangan & ion', code: '$\\ce{NH3 + H2O <=> NH4+ + OH-}$' },
    { label: 'Besaran dengan satuan', code: '$g = 9{,}8\\ \\mathrm{m/s^{2}}$' },
];

/** The harakat keys of the Windows Arabic keyboard, in "Menulis Bahasa Arab & ayat Al-Qur'an". */
export const arabicShortcuts: { name: string; mark: string; keys: string }[] = [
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

/** How the score is worked out, under the formula in "Editor soal dan tipe pertanyaan". */
export const scoreFormula = 'Nilai = poin diperoleh ÷ total poin soal yang dinilai × 100';
export const scoreNotes: string[] = [
    'Contoh: 20 soal masing-masing 1 poin, 15 benar → nilai **75**.',
    'Poin tiap soal bisa diganti. Poin bawaan untuk soal baru diatur di Pengaturan › Lanjutan.',
    'Uraian, unggah berkas dan jawaban suara dinilai guru. Sebelum dinilai, nilai siswa ditandai "sementara".',
    'Soal tanpa kunci (misalnya survei) tidak ikut dihitung.',
    'Kunci yang diperbaiki langsung memperbarui nilai semua siswa.',
];

export const addonGuide: { name: string; text: string }[] = [
    { name: 'Analisis Butir Soal', text: 'Tingkat kesukaran, daya pembeda dan pengecoh tiap soal, dengan saran Dipakai, Revisi atau Ganti.' },
    { name: 'Token Ujian', text: 'Siswa baru bisa mulai setelah mengetik token 6 huruf dari pengawas; token berganti setiap 15 menit.' },
    {
        name: 'Remedial & Pengayaan',
        text: 'Daftar siswa di bawah KKM/KKTP tersusun otomatis; ujian remedial dan pengayaan dibuat dalam beberapa klik.',
    },
    { name: 'Peta Miskonsepsi', text: 'Membedakan siswa yang menebak, yang belum paham, dan yang yakin pada konsep keliru, dari tombol Ragu-ragu.' },
    { name: 'Desainer Formulir', text: 'Tema siap pakai, warna, huruf, gambar header dan logo sekolah untuk halaman ujian.' },
    { name: 'Rekap Kuis', text: 'Nilai semua kuis Anda dalam satu tabel per kelas, siap diunduh sebagai Excel.' },
    { name: 'Filter Cerdas', text: 'Hasil ujian dalam mode seperti Excel: cari, saring dan urutkan kolom apa saja, termasuk jawaban setiap soal.' },
    {
        name: 'Rumus Matematika & Rumus IPA',
        text: 'Katalog rumus LaTeX untuk Matematika, Fisika, Kimia dan Biologi; klik untuk menyisipkan ke soal.',
    },
    { name: 'Teks Arab (RTL)', text: "Tombol RTL di bilah alat soal untuk menulis soal berbahasa Arab dan ayat Al-Qur'an dari kanan ke kiri." },
    {
        name: 'Ekspor Soal ke Word',
        text: 'Unduh soal ujian sebagai berkas Word (.docx) berformat templat Import Soal, lengkap dengan kunci dan poin.',
    },
];

/** All the words of an article, for the search. */
export function articleText(article: GuideArticle): string {
    const parts: string[] = [article.title, article.summary, ...(article.keywords ?? [])];

    for (const block of article.blocks) {
        parts.push(
            block.heading ?? '',
            block.text ?? '',
            ...(block.steps ?? []),
            ...(block.bullets ?? []),
            ...(block.items ?? []).flatMap((item) => [item.title, item.text]),
            block.image?.caption ?? '',
            block.tip ?? '',
            block.warning ?? '',
        );
        if (block.widget === 'addon-list') {
            parts.push(...addonGuide.flatMap((addon) => [addon.name, addon.text]));
        }
        if (block.widget === 'katex-table') {
            parts.push(...mathExamples.map((example) => example.label));
        }
        if (block.widget === 'arabic-shortcuts') {
            parts.push(...arabicShortcuts.flatMap((shortcut) => [shortcut.name, shortcut.keys]));
        }
        if (block.widget === 'score-formula') {
            parts.push(scoreFormula, ...scoreNotes);
        }
    }

    return parts.join(' ').replace(/\*\*/g, '');
}

/** Minutes to read, at about 150 words a minute, with a minute for the pictures. */
export function readingMinutes(article: GuideArticle): number {
    const words = articleText(article).split(/\s+/).filter(Boolean).length;
    const pictures = article.blocks.filter((block) => block.image).length;

    return Math.max(1, Math.round(words / 150 + pictures * 0.25));
}
