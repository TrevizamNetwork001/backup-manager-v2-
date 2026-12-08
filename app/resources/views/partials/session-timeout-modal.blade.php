<dialog
    id="session-timeout-modal"
    class="session-timeout-overlay"
    data-session-lifetime-seconds="{{ config('session.lifetime') * 60 }}"
>
    <div class="session-timeout-box" role="alertdialog" aria-modal="true" aria-labelledby="session-timeout-title" aria-describedby="session-timeout-desc">
        <div class="session-timeout-icon" aria-hidden="true">!</div>
        <h2 id="session-timeout-title">Sessão quase expirando!</h2>
        <p id="session-timeout-desc">
            Você está inativo há algum tempo. Por segurança, sua sessão será encerrada em
            <strong id="session-timeout-countdown">60</strong> segundos.
        </p>
        <div class="session-timeout-actions">
            <button type="button" id="session-timeout-stay" class="btn btn--primary">Continuar Conectado</button>
            <button type="button" id="session-timeout-leave" class="btn btn--danger">Sair Agora</button>
        </div>
    </div>
</dialog>

<style>
    .session-timeout-overlay {
        position: fixed; inset: 0; z-index: 9999;
        width: 100%; height: 100%; max-width: none; max-height: none;
        margin: 0; border: 0; box-sizing: border-box;
        background: rgba(15, 18, 26, .55);
        display: flex; align-items: center; justify-content: center;
        padding: 1rem;
    }
    .session-timeout-overlay:not([open]) { display: none; }
    .session-timeout-overlay::backdrop { background: transparent; }
    .session-timeout-box {
        background: var(--color-surface, #fff);
        color: var(--color-text, #1a1a1a);
        border-radius: 12px;
        max-width: 420px; width: 100%;
        padding: 2rem 1.75rem 1.75rem;
        text-align: center;
        box-shadow: 0 20px 60px rgba(0, 0, 0, .35);
    }
    .session-timeout-icon {
        width: 56px; height: 56px; margin: 0 auto 1rem;
        border: 2px solid var(--color-warning, #f5a623);
        color: var(--color-warning, #f5a623);
        border-radius: 50%;
        display: flex; align-items: center; justify-content: center;
        font-size: 1.75rem; font-weight: 700;
    }
    .session-timeout-box h2 { margin: 0 0 .75rem; font-size: 1.25rem; }
    .session-timeout-box p { margin: 0 0 1.5rem; color: var(--color-text-muted, #6b7280); line-height: 1.5; }
    .session-timeout-actions { display: flex; gap: .75rem; justify-content: center; flex-wrap: wrap; }
</style>

<script>
(() => {
    const overlay = document.getElementById('session-timeout-modal');
    if (!overlay) return;

    const lifetimeSeconds = parseInt(overlay.dataset.sessionLifetimeSeconds, 10) || 7200;
    // Warn 60s before expiry, but never more than half the lifetime (keeps short
    // SESSION_LIFETIME values, e.g. in staging, from warning immediately on load).
    const warningSeconds = Math.max(10, Math.min(60, Math.floor(lifetimeSeconds / 2)));
    const countdownEl = document.getElementById('session-timeout-countdown');
    const stayButton = document.getElementById('session-timeout-stay');
    const leaveButton = document.getElementById('session-timeout-leave');
    const logoutForm = document.getElementById('logout-form');
    const keepAliveUrl = '{{ route('session.keep-alive') }}';
    const loginUrl = '{{ route('login') }}';
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content;

    let inactivityTimer = null;
    let countdownTimer = null;
    let warningShown = false;
    let lastActivityAt = Date.now();
    let lastServerContactAt = Date.now();
    let lastKeepAliveAttemptAt = Date.now();
    let keepAlivePending = false;
    let loggingOut = false;
    let logoutStartedAt = 0;

    function expiryAt() {
        return Math.min(lastActivityAt, lastServerContactAt) + lifetimeSeconds * 1000;
    }

    function forceLogout() {
        const redirectToLogin = () => window.location.replace(loginUrl);
        if (loggingOut) {
            if (Date.now() - logoutStartedAt >= 5000) redirectToLogin();
            return;
        }
        loggingOut = true;
        logoutStartedAt = Date.now();
        if (!logoutForm) {
            redirectToLogin();
            return;
        }
        const fallback = window.setTimeout(redirectToLogin, 5000);
        fetch(logoutForm.action, {
            method: 'POST',
            headers: { 'X-CSRF-TOKEN': csrfToken, 'Accept': 'application/json' },
            credentials: 'same-origin',
        }).then(
            () => { window.clearTimeout(fallback); redirectToLogin(); },
            () => { window.clearTimeout(fallback); redirectToLogin(); },
        );
    }

    function updateCountdown() {
        const remaining = Math.max(0, Math.ceil((expiryAt() - Date.now()) / 1000));
        countdownEl.textContent = remaining;
        if (remaining === 0) {
            window.clearInterval(countdownTimer);
            forceLogout();
        }
    }

    function showWarning() {
        if (warningShown) return;
        warningShown = true;
        overlay.showModal();
        updateCountdown();
        countdownTimer = window.setInterval(updateCountdown, 1000);
    }

    function scheduleWarning() {
        window.clearTimeout(inactivityTimer);
        const warningAt = expiryAt() - warningSeconds * 1000;
        inactivityTimer = window.setTimeout(showWarning, Math.max(0, warningAt - Date.now()));
    }

    function checkExpiry() {
        if (loggingOut) {
            forceLogout();
            return;
        }
        if (Date.now() >= expiryAt()) {
            forceLogout();
        } else if (Date.now() >= expiryAt() - warningSeconds * 1000) {
            showWarning();
        }
    }

    async function keepAlive() {
        if (keepAlivePending) return false;
        keepAlivePending = true;
        lastKeepAliveAttemptAt = Date.now();
        try {
            const response = await fetch(keepAliveUrl, {
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': csrfToken, 'Accept': 'application/json' },
                credentials: 'same-origin',
            });
            if (response.status !== 204) {
                forceLogout();
                return false;
            }
            lastServerContactAt = Date.now();
            return true;
        } catch (e) {
            return false;
        } finally {
            keepAlivePending = false;
            if (!warningShown) scheduleWarning();
        }
    }

    stayButton.addEventListener('click', async () => {
        if (!await keepAlive()) return;
        window.clearInterval(countdownTimer);
        overlay.close();
        warningShown = false;
        lastActivityAt = Date.now();
        scheduleWarning();
    });

    leaveButton.addEventListener('click', forceLogout);
    overlay.addEventListener('cancel', event => event.preventDefault());

    ['mousemove', 'keydown', 'click', 'scroll', 'touchstart'].forEach(evt => {
        document.addEventListener(evt, () => {
            checkExpiry();
            if (loggingOut || warningShown || Date.now() - lastActivityAt < 1000) return;
            lastActivityAt = Date.now();
            if (Date.now() - lastKeepAliveAttemptAt >= 5 * 60 * 1000) keepAlive();
            scheduleWarning();
        }, { passive: true });
    });

    document.addEventListener('visibilitychange', () => {
        if (document.hidden) return;
        checkExpiry();
    });

    window.addEventListener('focus', checkExpiry);
    window.addEventListener('pageshow', checkExpiry);
    window.setInterval(checkExpiry, 15000);

    scheduleWarning();
})();
</script>
