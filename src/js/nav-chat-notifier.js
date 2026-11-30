import {
    AreaCode,
    ChannelHandler,
    MessageHandler,
    NCEngine
} from "@nexconn/chat";

const navbar = document.getElementById("pupMainNavbar");
const STORAGE_KEY = "pupmarket_unread_chats";

function updateNavChatBadges(count) {
    const safeCount = Math.max(0, Number.parseInt(String(count ?? 0), 10) || 0);
    try {
        window.localStorage.setItem(STORAGE_KEY, String(safeCount));
    } catch {
        // Ignore storage errors in private browsing modes.
    }

    const label = safeCount > 99 ? "99+" : String(safeCount);
    document.querySelectorAll("[data-nav-chat-badge]").forEach((badge) => {
        badge.textContent = label;
        badge.classList.toggle("d-none", safeCount === 0);
        badge.setAttribute(
            "aria-label",
            `${safeCount} unread chat message${safeCount === 1 ? "" : "s"}`
        );
    });
}

function showIncomingChatToast(previewText) {
    const container = document.getElementById("navChatToastContainer");
    if (!container) {
        return;
    }

    const toast = document.createElement("div");
    toast.className = "pup-chat-toast";
    toast.setAttribute("role", "status");

    const iconWrap = document.createElement("div");
    iconWrap.className = "pup-chat-toast-icon";
    iconWrap.innerHTML = '<i class="bi bi-chat-dots-fill" aria-hidden="true"></i>';

    const body = document.createElement("div");
    body.className = "pup-chat-toast-body";

    const title = document.createElement("div");
    title.className = "pup-chat-toast-title";
    title.textContent = "New unread chat message";

    const text = document.createElement("p");
    text.className = "pup-chat-toast-text";
    text.textContent = previewText || "Someone sent you a message on IskoFinds.";

    const actions = document.createElement("div");
    actions.className = "pup-chat-toast-actions";

    const openLink = document.createElement("a");
    openLink.href = "chats.php";
    openLink.className = "btn btn-sm btn-pup py-0 px-2";
    openLink.textContent = "Open Chats";

    const dismissBtn = document.createElement("button");
    dismissBtn.type = "button";
    dismissBtn.className = "btn btn-sm btn-link text-muted p-0 text-decoration-none";
    dismissBtn.textContent = "Dismiss";
    dismissBtn.addEventListener("click", () => toast.remove());

    actions.append(openLink, dismissBtn);
    body.append(title, text, actions);
    toast.append(iconWrap, body);
    container.append(toast);

    window.setTimeout(() => {
        toast.remove();
    }, 6500);
}

function extractPreview(message) {
    if (!message || typeof message !== "object") {
        return "";
    }
    const content = message.content;
    if (typeof content === "string") {
        return content.trim();
    }
    if (content && typeof content === "object") {
        if (typeof content.content === "string") {
            return content.content.trim();
        }
        if (typeof content.text === "string") {
            return content.text.trim();
        }
    }
    return "";
}

if (navbar && navbar.dataset.authenticated === "true" && navbar.dataset.currentPage !== "chats") {
    const csrfToken = navbar.dataset.csrfToken || "";
    const TOKEN_CACHE_KEY = "pupmarket_nexconn_nav_session";
    const TOKEN_CACHE_TTL_MS = 20 * 60 * 1000;

    try {
        const cached = window.localStorage.getItem(STORAGE_KEY);
        if (cached !== null) {
            updateNavChatBadges(cached);
        }
    } catch {
        // Ignore storage read errors.
    }

    function readCachedSession() {
        try {
            const raw = window.sessionStorage.getItem(TOKEN_CACHE_KEY);
            if (!raw) {
                return null;
            }
            const parsed = JSON.parse(raw);
            if (
                parsed &&
                parsed.token &&
                parsed.appKey &&
                parsed.region &&
                typeof parsed.cachedAt === "number" &&
                Date.now() - parsed.cachedAt < TOKEN_CACHE_TTL_MS
            ) {
                return parsed;
            }
        } catch {
            // Ignore malformed cache.
        }
        return null;
    }

    function saveCachedSession(session) {
        try {
            window.sessionStorage.setItem(
                TOKEN_CACHE_KEY,
                JSON.stringify({
                    appKey: session.appKey,
                    region: session.region,
                    token: session.token,
                    userId: session.userId,
                    cachedAt: Date.now()
                })
            );
        } catch {
            // Ignore storage errors.
        }
    }

    async function fetchFreshSession() {
        const response = await fetch("api/nexconn_token.php", {
            method: "POST",
            headers: {
                "Content-Type": "application/json",
                "X-CSRF-Token": csrfToken
            },
            body: JSON.stringify({})
        });

        if (!response.ok) {
            return null;
        }
        const session = await response.json();
        if (!session || !session.success || !session.appKey || !session.token) {
            return null;
        }
        saveCachedSession(session);
        return session;
    }

    async function refreshUnreadCount() {
        try {
            const result = await NCEngine.getTotalUnreadCount();
            if (result && result.isOk) {
                updateNavChatBadges(result.data);
            }
        } catch {
            // Ignore transient unread fetch errors.
        }
    }

    async function startNavNotifier() {
        let fromCache = true;
        let session = readCachedSession();
        if (!session) {
            fromCache = false;
            session = await fetchFreshSession();
        }
        if (!session) {
            return;
        }

        const areaCodes = {
            SG: AreaCode.SG,
            NA: AreaCode.NA,
            SA: AreaCode.SA
        };
        const areaCode = areaCodes[session.region];
        if (areaCode === undefined) {
            return;
        }

        NCEngine.initialize({ appKey: session.appKey, areaCode });

        NCEngine.addChannelHandler(
            "pupmarket-nav-channel-unread",
            new ChannelHandler({
                onChannelsSyncComplete() {
                    void refreshUnreadCount();
                },
                onChannelUnreadStatusSync() {
                    void refreshUnreadCount();
                }
            })
        );

        NCEngine.addMessageHandler(
            "pupmarket-nav-message-unread",
            new MessageHandler({
                onMessageReceived({ messages }) {
                    void refreshUnreadCount();
                    window.setTimeout(() => void refreshUnreadCount(), 350);
                    if (Array.isArray(messages) && messages.length > 0) {
                        const latest = messages[messages.length - 1];
                        showIncomingChatToast(extractPreview(latest));
                    }
                }
            })
        );

        let connection = await NCEngine.connect({ token: session.token });
        if ((!connection || !connection.isOk) && fromCache) {
            try {
                window.sessionStorage.removeItem(TOKEN_CACHE_KEY);
            } catch {
                // Ignore storage errors.
            }
            const fresh = await fetchFreshSession();
            if (fresh) {
                connection = await NCEngine.connect({ token: fresh.token });
            }
        }
        if (connection && connection.isOk) {
            await refreshUnreadCount();
            window.setTimeout(() => void refreshUnreadCount(), 800);
        }
    }

    const scheduleStart = () => {
        startNavNotifier().catch(() => {
            // Keep page functional even if Nexconn is temporarily unreachable.
        });
    };

    if (typeof window.requestIdleCallback === "function") {
        window.requestIdleCallback(scheduleStart, { timeout: 1500 });
    } else {
        window.setTimeout(scheduleStart, 900);
    }

    window.addEventListener("pagehide", () => {
        NCEngine.removeChannelHandler("pupmarket-nav-channel-unread");
        NCEngine.removeMessageHandler("pupmarket-nav-message-unread");
    }, { once: true });
}
