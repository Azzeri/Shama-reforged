/*
 * Keyboard: --keyboard-inset holds the height the on-screen keyboard covers
 * (visualViewport), so bottom sheets and dialogs can sit above it instead of
 * behind it; --visible-height is what is left above the keyboard, so a sheet
 * lifted above it is also shortened to fit (html.keyboard-open meanwhile).
 *
 * window.primeKeyboard(): call it in the tap handler of a button that makes
 * Livewire render a text field (e.g. "Note"). iOS only opens the keyboard
 * for a focus inside the tap itself, and the field arrives after the server
 * round trip — so an invisible stand-in field takes the focus right away and
 * hands it over (keyboard stays up) once the real one focuses itself.
 *
 * Share: window.shareOrCopy({ title, text, url }) opens the iOS share sheet,
 * or copies to the clipboard where there is none; a short toast confirms.
 */
const root = document.documentElement;

const updateKeyboardInset = () => {
    const viewport = window.visualViewport;

    if (! viewport) {
        return;
    }

    const covered = Math.max(0, window.innerHeight - viewport.height - viewport.offsetTop);
    root.style.setProperty('--keyboard-inset', `${Math.round(covered)}px`);
    root.style.setProperty('--visible-height', `${Math.round(viewport.height)}px`);
    root.classList.toggle('keyboard-open', covered > 80);
};

window.visualViewport?.addEventListener('resize', updateKeyboardInset);
window.visualViewport?.addEventListener('scroll', updateKeyboardInset);

// A field focused inside a sheet scrolls into view once the keyboard is up.
document.addEventListener('focusin', (event) => {
    if (event.target.matches?.('input, textarea, select') && event.target.closest('[data-sheet-panel], dialog')) {
        setTimeout(() => event.target.scrollIntoView({ block: 'center', behavior: 'smooth' }), 300);
    }
});

window.primeKeyboard = () => {
    const proxy = document.createElement('input');
    proxy.type = 'text';
    proxy.setAttribute('aria-hidden', 'true');
    proxy.tabIndex = -1;
    proxy.style.cssText = 'position:fixed;top:0;left:0;width:1px;height:1px;opacity:0;font-size:16px;border:0;padding:0;';
    document.body.appendChild(proxy);
    proxy.focus({ preventScroll: true });

    const cleanup = () => {
        document.removeEventListener('focusin', handOver);
        proxy.remove();
    };
    const handOver = (event) => event.target !== proxy && cleanup();

    document.addEventListener('focusin', handOver);
    setTimeout(cleanup, 3000);
};

const toast = (text) => {
    const el = document.createElement('div');
    el.className = 'native-toast';
    el.setAttribute('role', 'status');
    el.textContent = text;
    document.body.appendChild(el);
    setTimeout(() => el.classList.add('is-hiding'), 1600);
    setTimeout(() => el.remove(), 2000);
};

window.nativeToast = toast;

window.shareOrCopy = async ({ title, text, url }) => {
    if (navigator.share) {
        try {
            await navigator.share({ title, text, url });
        } catch {
            // the user closed the share sheet
        }

        return;
    }

    try {
        await navigator.clipboard.writeText([text ?? title, url].filter(Boolean).join('\n'));
        toast(document.documentElement.lang === 'pl' ? 'Skopiowano' : 'Copied');
    } catch {
        // clipboard unavailable — nothing else to do
    }
};
