/**
 * The public site's design tokens — "Dark, sharp, gold." (Claude Design
 * project 966a8fa4, Design System v1).
 *
 * The palette REPLACES Tailwind's rather than extending it. A class like
 * `bg-red-500` should not exist here at all: the design has eleven colours,
 * and a twelfth sneaking in through a default is how a site drifts off its
 * own brand one hotfix at a time.
 *
 * Only the public site is built from this. The dashboard and the barber
 * portal have their own stylesheets and are not scanned.
 *
 * CommonJS (.cjs) because package.json declares "type": "module".
 *
 * Build:  npm run build:css   (see scripts/build-frontend.mjs)
 * The output is committed. deploy.sh never runs Node.
 */
module.exports = {
    content: [
        './resources/views/frontend/**/*.blade.php',
        './resources/views/errors/**/*.blade.php',
        './public/frontend_assets/js/**/*.js',
    ],
    theme: {
        // The design's breakpoint is 860px, and the booking page's is 960px.
        screens: {
            sm: '560px',
            md: '860px',
            lg: '960px',
            xl: '1280px',
        },
        colors: {
            transparent: 'transparent',
            current: 'currentColor',
            inherit: 'inherit',
            ink: {
                DEFAULT: '#111110', // --bg, the page
                deep: '#0C0C0B',    // --bg-deep, alternate bands
            },
            surface: {
                DEFAULT: '#1A1917', // cards
                2: '#23211E',       // selected
            },
            line: {
                DEFAULT: '#2E2B26', // borders
                strong: '#4A463E',  // tags, dotted leaders
            },
            paper: {
                DEFAULT: '#F2EEE6', // --text, 16.3:1 on ink
                muted: '#A8A296',   // 7.4:1
                dim: '#6E695F',     // disabled only — never body copy
            },
            gold: {
                DEFAULT: '#C8A25A', // 7.6:1 on ink
                hover: '#E0BE78',
            },
            danger: {
                DEFAULT: '#E0705A',
                bg: '#2A1A16',
            },
            ok: '#7FB58A',
        },
        fontFamily: {
            display: ['"League Gothic"', 'Impact', '"Arial Narrow"', 'sans-serif'],
            sans: ['"Hanken Grotesk"', 'ui-sans-serif', 'system-ui', '-apple-system', '"Segoe UI"', 'sans-serif'],
        },
        // 2px everywhere; circles only for step markers and radios.
        borderRadius: {
            none: '0',
            DEFAULT: '2px',
            full: '9999px',
        },
        extend: {
            fontSize: {
                'display-xl': ['clamp(60px, 12vw, 176px)', { lineHeight: '.86' }],
                'display-l': ['clamp(56px, 8vw, 112px)', { lineHeight: '.9' }],
                'display-m': ['48px', { lineHeight: '1' }],
                'display-s': ['32px', { lineHeight: '1' }],
                price: ['28px', { lineHeight: '1' }],
                'body-l': ['19px', { lineHeight: '1.5' }],
                body: ['17px', { lineHeight: '1.6' }],
                label: ['13px', { lineHeight: '1.4' }],
            },
            letterSpacing: {
                eyebrow: '.24em',
                tag: '.16em',
                label: '.14em',
            },
            spacing: {
                // Page gutter, 16px on a phone to 48px on a desk.
                gutter: 'clamp(16px, 4vw, 48px)',
                // Section padding, 64px to 128px.
                section: 'clamp(64px, 10vw, 128px)',
                header: '72px',
            },
            maxWidth: {
                content: '1280px',
                prose: '880px',
            },
            height: {
                btn: '56px',
                'btn-sm': '48px',
            },
            minHeight: {
                tap: '48px',
            },
            keyframes: {
                marquee: { to: { transform: 'translateX(-50%)' } },
                toast: {
                    '0%': { opacity: '0', transform: 'translate(-50%, -8px)' },
                    '10%, 90%': { opacity: '1', transform: 'translate(-50%, 0)' },
                    '100%': { opacity: '0', transform: 'translate(-50%, -8px)' },
                },
            },
            animation: {
                marquee: 'marquee 28s linear infinite',
            },
        },
    },
    plugins: [],
};
