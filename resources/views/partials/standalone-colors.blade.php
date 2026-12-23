{{-- The colours of the pages that stand on their own (error pages, installer), without the app's
     stylesheet: light, dark and warm, as resources/css/app.css has them. For use inside <style>. --}}
:root {
    color-scheme: light;
    --page: #f5f4ff;
    --surface: #fff;
    --header-border: #f1f5f9;
    --card-border: #eef2ff;
    --card-lip: #e0e7ff;
    --text: #0f172a;
    --text-soft: #475569;
    --muted: #64748b;
    --faint: #94a3b8;
    --primary: #4f46e5;
    --primary-hover: #4338ca;
    --primary-lip: #3730a3;
    --focus: #6366f1;
    --secondary-border: #e2e8f0;
    --secondary-text: #334155;
    --secondary-hover: #f8fafc;
    --reference-bg: #f8fafc;
    --reference-border: #cbd5e1;
    --detail-bg: #fffbeb;
    --detail-border: #fde68a;
    --detail-text: #78350f;
    --detail-strong: #b45309;
    --indigo-bg: #eef2ff; --indigo-fg: #4f46e5; --indigo-lip: #c7d2fe; --indigo-code: #6366f1;
    --amber-bg: #fffbeb; --amber-fg: #d97706; --amber-lip: #fde68a;
    --sky-bg: #f0f9ff; --sky-fg: #0284c7; --sky-lip: #bae6fd;
    --rose-bg: #fff1f2; --rose-fg: #e11d48; --rose-lip: #fecdd3;
}
:root.dark {
    color-scheme: dark;
    --page: #111317;
    --surface: #191c22;
    --header-border: #252930;
    --card-border: #252930;
    --card-lip: #0b0d10;
    --text: #e9ecf1;
    --text-soft: #b3bac4;
    --muted: #9ba3af;
    --faint: #8a93a1;
    --focus: #818cf8;
    --secondary-border: #2f343c;
    --secondary-text: #c9cfd7;
    --secondary-hover: #1d2026;
    --reference-bg: #1d2026;
    --reference-border: #3c424c;
    --detail-bg: #2e2818;
    --detail-border: #5c4a1c;
    --detail-text: #fde68a;
    --detail-strong: #fbbf24;
    --indigo-bg: #282b4b; --indigo-fg: #818cf8; --indigo-lip: #2f3260; --indigo-code: #818cf8;
    --amber-bg: #33291a; --amber-fg: #fbbf24; --amber-lip: #4a3a1c;
    --sky-bg: #172b3a; --sky-fg: #38bdf8; --sky-lip: #1c3a50;
    --rose-bg: #3a1d26; --rose-fg: #fb7185; --rose-lip: #52253a;
}
:root[data-theme="warm"] {
    --page: #f3f1ea;
    --surface: #fdfcf8;
    --header-border: #efece3;
    --card-border: #efece3;
    --card-lip: #e4e0d5;
    --text: #24221e;
    --text-soft: #45413a;
    --muted: #716b5f;
    --faint: #9f998b;
    --primary: #b5583a;
    --primary-hover: #984a2e;
    --primary-lip: #7b3d27;
    --focus: #cc6b47;
    --secondary-border: #e4e0d5;
    --secondary-text: #45413a;
    --secondary-hover: #f6f4ee;
    --reference-bg: #f6f4ee;
    --reference-border: #cfc9bb;
    --indigo-bg: #fbf3ee; --indigo-fg: #b5583a; --indigo-lip: #efc7b3; --indigo-code: #cc6b47;
}
:root[data-theme="warm"].dark {
    --page: #262624;
    --surface: #2f2e2b;
    --header-border: #3c3b37;
    --card-border: #3c3b37;
    --card-lip: #1c1b19;
    --text: #f0eee7;
    --text-soft: #bfbbb1;
    --muted: #aaa69c;
    --faint: #98948b;
    --primary-lip: #643323;
    --focus: #da8463;
    --secondary-border: #46443f;
    --secondary-text: #d2cec5;
    --secondary-hover: #353431;
    --reference-bg: #353431;
    --reference-border: #55534d;
    --indigo-bg: #43362f; --indigo-fg: #da8463; --indigo-lip: #5e4033; --indigo-code: #da8463;
}
