import defaultTheme from 'tailwindcss/defaultTheme';

/** @type {import('tailwindcss').Config} */
export default {
    content: [
        './vendor/laravel/framework/src/Illuminate/Pagination/resources/views/*.blade.php',
        './storage/framework/views/*.php',
        './resources/**/*.blade.php',
        './resources/**/*.js',
    ],
    theme: {
        extend: {
            fontFamily: {
                sans: ['Inter', ...defaultTheme.fontFamily.sans],
            },
            /* every colour points at a CSS variable in resources/css/app.css so
               html[data-theme="dark"] flips the whole UI without a second palette */
            colors: {
                ink: 'var(--ink)',
                muted: 'var(--muted)',
                faint: 'var(--faint)',
                rule: 'var(--rule)',
                surface: 'var(--surface)',
                card: 'var(--card)',
                bg: 'var(--bg)',
                brand: {
                    DEFAULT: 'var(--blue)',
                    deep: 'var(--blue-deep)',
                    tint: 'var(--blue-tint)',
                    tint2: 'var(--blue-tint2)',
                    line: 'var(--blue-line)',
                },
                onblue: 'var(--on-blue)',
                ok: 'var(--ok)',
                warn: 'var(--warn)',
                bad: 'var(--bad)',
            },
            borderRadius: {
                card: '16px',
            },
            boxShadow: {
                /* the mockup's `.mdlg .mbox` lift — the one depth the app raises
                   a dialog by, so a panel and the page under it never disagree */
                pop: '0 24px 64px rgba(16,35,58,.30)',
                soft: '0 4px 14px rgba(0,112,192,.07)',
            },
        },
    },
    plugins: [],
};
