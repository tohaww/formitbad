@auth
<script>
(function () {
    const TIMEOUT_MS = {{ max(60, (int) config('session.lifetime', 60) * 60) * 1000 }};
    const KEEP_ALIVE_INTERVAL_MS = 60 * 1000;
    const CHECK_INTERVAL_MS = 5 * 1000;
    const ACTIVITY_THROTTLE_MS = 2000;

    const SESSION_NONCE = @json(session('auth_session_nonce', ''));
    const LOGOUT_URL = @json(route('logout.get', ['reason' => 'timeout']));
    const LOGIN_URL = @json(route('login'));
    const KEEP_ALIVE_URL = @json(route('session.keep_alive'));
    const CSRF_TOKEN = @json(csrf_token());

    const KEY_ACTIVITY = 'itbadform_last_activity';
    const KEY_NONCE = 'itbadform_session_nonce';
    const KEY_LOGGED_OUT = 'itbadform_logged_out_nonce';

    let lastActivity = Date.now();
    let lastStorageWrite = 0;
    let hasUnpingedActivity = false;
    let isLoggingOut = false;

    function safeStorageGet(key) {
        try {
            return window.localStorage.getItem(key);
        } catch (e) {
            return null;
        }
    }

    function safeStorageSet(key, value) {
        try {
            window.localStorage.setItem(key, value);
        } catch (e) {
            // Ignore storage errors in restricted contexts
        }
    }

    function safeStorageRemove(key) {
        try {
            window.localStorage.removeItem(key);
        } catch (e) {
            // Ignore storage errors in restricted contexts
        }
    }

    function initSessionTracking() {
        const now = Date.now();
        lastActivity = now;

        if (SESSION_NONCE) {
            safeStorageSet(KEY_NONCE, SESSION_NONCE);
            safeStorageRemove(KEY_LOGGED_OUT);
        }
        safeStorageSet(KEY_ACTIVITY, String(now));
    }

    function getSharedLastActivity() {
        const storedNonce = safeStorageGet(KEY_NONCE);
        if (SESSION_NONCE && storedNonce === SESSION_NONCE) {
            const storedTs = parseInt(safeStorageGet(KEY_ACTIVITY) || '0', 10);
            if (!Number.isNaN(storedTs) && storedTs > lastActivity) {
                lastActivity = storedTs;
            }
        }
        return lastActivity;
    }

    function triggerAutoLogout(targetUrl) {
        if (isLoggingOut) return;
        isLoggingOut = true;

        if (SESSION_NONCE) {
            safeStorageSet(KEY_LOGGED_OUT, SESSION_NONCE);
        }
        safeStorageRemove(KEY_ACTIVITY);
        safeStorageRemove(KEY_NONCE);

        window.location.replace(targetUrl || LOGOUT_URL);
    }

    function checkTimeout() {
        if (isLoggingOut) return;

        if (SESSION_NONCE && safeStorageGet(KEY_LOGGED_OUT) === SESSION_NONCE) {
            triggerAutoLogout(LOGIN_URL);
            return;
        }

        const elapsed = Date.now() - getSharedLastActivity();
        if (elapsed >= TIMEOUT_MS) {
            triggerAutoLogout(LOGOUT_URL);
        }
    }

    function recordActivity() {
        if (isLoggingOut) return;

        const now = Date.now();
        // Check first in case the user returned after >= 5 minutes of inactivity
        if (now - getSharedLastActivity() >= TIMEOUT_MS) {
            triggerAutoLogout(LOGOUT_URL);
            return;
        }

        lastActivity = now;
        hasUnpingedActivity = true;

        if (now - lastStorageWrite >= ACTIVITY_THROTTLE_MS) {
            lastStorageWrite = now;
            safeStorageSet(KEY_ACTIVITY, String(now));
        }
    }

    async function sendKeepAliveIfActive() {
        if (isLoggingOut || !hasUnpingedActivity) return;

        if (Date.now() - getSharedLastActivity() >= TIMEOUT_MS) {
            triggerAutoLogout(LOGOUT_URL);
            return;
        }

        hasUnpingedActivity = false;

        try {
            const res = await fetch(KEEP_ALIVE_URL, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': CSRF_TOKEN,
                    'X-Requested-With': 'XMLHttpRequest',
                },
                body: JSON.stringify({}),
                credentials: 'same-origin',
            });

            if (res.status === 401 || res.status === 419) {
                triggerAutoLogout(LOGIN_URL);
            }
        } catch (e) {
            // Network error: wait for next cycle or next navigation
        }
    }

    initSessionTracking();

    ['mousemove', 'mousedown', 'keydown', 'scroll', 'touchstart', 'click', 'input'].forEach((evt) => {
        window.addEventListener(evt, recordActivity, { passive: true });
    });

    document.addEventListener('visibilitychange', () => {
        if (document.visibilityState === 'visible') {
            checkTimeout();
        }
    });

    window.addEventListener('focus', checkTimeout);
    window.addEventListener('pageshow', (event) => {
        if (event.persisted) {
            checkTimeout();
        }
    });

    window.addEventListener('storage', (event) => {
        if (event.key === KEY_LOGGED_OUT && SESSION_NONCE && event.newValue === SESSION_NONCE) {
            triggerAutoLogout(LOGIN_URL);
        } else if (event.key === KEY_ACTIVITY && event.newValue) {
            const ts = parseInt(event.newValue, 10);
            if (!Number.isNaN(ts) && ts > lastActivity) {
                lastActivity = ts;
            }
        }
    });

    setInterval(checkTimeout, CHECK_INTERVAL_MS);
    setInterval(sendKeepAliveIfActive, KEEP_ALIVE_INTERVAL_MS);
})();
</script>
@endauth
