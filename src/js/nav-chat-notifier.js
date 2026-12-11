import {
    AreaCode,
    BaseChannel,
    ChannelHandler,
    ChannelType,
    DirectChannel,
    MessageHandler,
    NCEngine,
    SendTextMessageParams
} from "@nexconn/chat";

const navbar = document.getElementById("pupMainNavbar");
const STORAGE_KEY = "pupmarket_unread_chats";
let currentUnreadCount = 0;

function updateNavChatBadges(count, { persist = true, animate = false } = {}) {
    const safeCount = Math.max(0, Number.parseInt(String(count ?? 0), 10) || 0);
    const increased = safeCount > currentUnreadCount;
    currentUnreadCount = safeCount;

    if (persist) {
        try {
            window.localStorage.setItem(STORAGE_KEY, String(safeCount));
        } catch {
            // Ignore storage errors in private browsing modes.
        }
    }

    const label = safeCount > 99 ? "99+" : String(safeCount);
    document.querySelectorAll("[data-nav-chat-badge]").forEach((badge) => {
        badge.textContent = label;
        badge.classList.toggle("d-none", safeCount === 0);
        badge.setAttribute(
            "aria-label",
            `${safeCount} unread chat message${safeCount === 1 ? "" : "s"}`
        );

        if (animate && increased && safeCount > 0) {
            badge.classList.remove("nav-chat-badge-pop");
            void badge.offsetWidth;
            badge.classList.add("nav-chat-badge-pop");
        }
    });
}

function showIncomingChatToast(previewText, titleText = "New unread chat message") {
    const container = document.getElementById("navChatToastContainer");
    if (!container) {
        return;
    }

    container.replaceChildren();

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
    title.textContent = titleText;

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

    const TOASTED_COUNT_KEY = "pupmarket_last_toasted_unread";

    function readLastToastedCount() {
        try {
            return Math.max(0, Number.parseInt(window.sessionStorage.getItem(TOASTED_COUNT_KEY) || "0", 10) || 0);
        } catch {
            return 0;
        }
    }

    function saveLastToastedCount(count) {
        try {
            window.sessionStorage.setItem(TOASTED_COUNT_KEY, String(Math.max(0, count)));
        } catch {
            // Ignore storage errors.
        }
    }

    async function refreshUnreadCount({ animate = false, allowToast = true } = {}) {
        let count = 0;
        let resolved = false;
        let latestPreview = "";

        try {
            const channelsRes = await BaseChannel.getUnreadChannels([ChannelType.DIRECT]);
            if (channelsRes && channelsRes.isOk && Array.isArray(channelsRes.data)) {
                const unreadChannels = channelsRes.data.filter(
                    (ch) => Number(ch?.unreadCount) > 0
                );
                count = unreadChannels.reduce(
                    (sum, channel) => sum + (Number(channel?.unreadCount) || 0),
                    0
                );
                if (unreadChannels.length > 0) {
                    latestPreview = extractPreview(unreadChannels[0]?.latestMessage);
                }
                resolved = true;
            }
        } catch {
            // Fall back to getTotalUnreadCount below.
        }

        if (!resolved || count === 0) {
            try {
                const result = await BaseChannel.getTotalUnreadCount();
                if (result && result.isOk && typeof result.data === "number") {
                    const total = Math.max(0, result.data);
                    if (!resolved || total > count) {
                        count = total;
                        resolved = true;
                    }
                }
            } catch {
                // Ignore transient unread fetch errors.
            }
        }

        if (resolved) {
            updateNavChatBadges(count, { animate });
            if (count === 0) {
                saveLastToastedCount(0);
            } else if (allowToast && count > readLastToastedCount()) {
                saveLastToastedCount(count);
                const title =
                    count === 1
                        ? "You have 1 unread message"
                        : `You have ${count} unread messages`;
                showIncomingChatToast(
                    latestPreview || "Open Chats to read and reply to your messages.",
                    title
                );
            }
        }
    }

    let isConnected = false;
    let connectPromise = null;

    function ensureConnected() {
        if (isConnected) {
            return Promise.resolve(true);
        }
        if (!connectPromise) {
            connectPromise = startNavNotifier()
                .then(() => isConnected)
                .catch(() => {
                    connectPromise = null;
                    return false;
                });
        }
        return connectPromise;
    }

    window.IskoFindsChat = {
        async sendDirectMessage(targetNexconnUserId, text) {
            const targetId = String(targetNexconnUserId || "").trim();
            const body = String(text || "").trim();
            if (!targetId || !body) {
                return { ok: false, error: "Missing chat recipient or message." };
            }
            try {
                const connected = await ensureConnected();
                if (!connected || !isConnected) {
                    return { ok: false, error: "Unable to connect to Nexconn chat." };
                }
                const channel = new DirectChannel(targetId);
                const result = await channel.sendMessage(new SendTextMessageParams({ text: body }));
                if (result && result.isOk) {
                    return { ok: true };
                }
                return {
                    ok: false,
                    error: `Nexconn returned code ${result?.code ?? "unknown"}.`
                };
            } catch (error) {
                return {
                    ok: false,
                    error: error instanceof Error ? error.message : "Unable to deliver chat warning."
                };
            }
        }
    };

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
                },
                onChannelStatusSyncCompleted() {
                    void refreshUnreadCount();
                }
            })
        );

        NCEngine.addMessageHandler(
            "pupmarket-nav-message-unread",
            new MessageHandler({
                onMessageReceived({ messages }) {
                    const list = Array.isArray(messages) ? messages : [];
                    const incoming = list.filter((msg) => {
                        const senderId = msg?.senderId ?? msg?.senderUserId ?? "";
                        return !session.userId || String(senderId) !== String(session.userId);
                    });

                    if (incoming.length > 0) {
                        const nextCount = currentUnreadCount + incoming.length;
                        updateNavChatBadges(nextCount, {
                            animate: true
                        });
                        saveLastToastedCount(nextCount);
                        const latest = incoming[incoming.length - 1];
                        const preview = extractPreview(latest);
                        const toastTitle = preview.startsWith("[IskoFinds Moderation")
                            ? "Official Moderation Notice"
                            : "New unread chat message";
                        showIncomingChatToast(preview, toastTitle);
                    }

                    void refreshUnreadCount({ animate: true, allowToast: false });
                    window.setTimeout(() => void refreshUnreadCount({ allowToast: false }), 450);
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
                session = fresh;
                connection = await NCEngine.connect({ token: fresh.token });
            }
        }
        if (connection && connection.isOk) {
            isConnected = true;
            await refreshUnreadCount();
            window.setTimeout(() => void refreshUnreadCount(), 900);
            window.setTimeout(() => void refreshUnreadCount(), 2200);
        }
    }

    window.addEventListener("storage", (event) => {
        if (event.key === STORAGE_KEY) {
            updateNavChatBadges(event.newValue ?? 0, { persist: false });
        }
    });

    const handleReturnToTab = () => {
        if (isConnected && document.visibilityState !== "hidden") {
            void refreshUnreadCount();
        }
    };
    document.addEventListener("visibilitychange", handleReturnToTab);
    window.addEventListener("focus", handleReturnToTab);

    const scheduleStart = () => {
        ensureConnected().catch(() => {
            // Keep page functional even if Nexconn is temporarily unreachable.
        });
    };

    window.setTimeout(scheduleStart, 100);

    window.addEventListener("pagehide", () => {
        NCEngine.removeChannelHandler("pupmarket-nav-channel-unread");
        NCEngine.removeMessageHandler("pupmarket-nav-message-unread");
    }, { once: true });
}
