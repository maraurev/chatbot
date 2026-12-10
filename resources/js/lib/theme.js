export function currentTheme() {
    try { return localStorage.getItem('theme') || 'system'; } catch { return 'system'; }
}

export function setTheme(t) {
    try { localStorage.setItem('theme', t); } catch {}
    const dark = t === 'dark' || (t === 'system' && matchMedia('(prefers-color-scheme: dark)').matches);
    document.documentElement.classList.toggle('dark', dark);
}
