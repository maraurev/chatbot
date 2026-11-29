// Tailwind 3 para el panel (se compila con el ejecutable standalone, sin Node).
// Compilar:  tailwindcss -c resources/panel/tailwind.config.js -i resources/panel/panel.css -o public/css/panel.css --minify
const v = (name) => `rgb(var(--${name}) / <alpha-value>)`;

module.exports = {
    darkMode: 'class',
    content: [
        './resources/views/**/*.blade.php',
        './app/**/*.php',
        './public/js/live.js',
    ],
    theme: {
        extend: {
            fontFamily: {
                sans: ['"Schibsted Grotesk"', 'ui-sans-serif', 'system-ui', 'sans-serif'],
            },
            colors: {
                canvas: v('canvas'),
                surface: v('surface'),
                raised: v('raised'),
                line: v('line'),
                ink: v('ink'),
                muted: v('muted'),
                brand: { DEFAULT: v('brand'), ink: v('brand-ink'), soft: v('brand-soft') },
                pool: { DEFAULT: v('pool'), soft: v('pool-soft') },
                danger: { DEFAULT: v('danger'), soft: v('danger-soft') },
                chat: { DEFAULT: v('chat'), in: v('bubble-in'), out: v('bubble-out'), agent: v('bubble-agent') },
            },
            borderColor: { DEFAULT: v('line') },
            borderRadius: { panel: '14px', control: '10px' },
            boxShadow: {
                pop: '0 12px 32px -12px rgb(var(--shadow) / 0.35), 0 2px 6px -2px rgb(var(--shadow) / 0.15)',
            },
        },
    },
};
