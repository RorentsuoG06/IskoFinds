import {
    AreaCode,
    BaseChannel,
    ChannelHandler,
    ChannelType,
    ConnectionStatus,
    ConnectionStatusHandler,
    DirectChannelIdentifier,
    MessageHandler,
    NCEngine,
    SendTextMessageParams
} from "@nexconn/chat";
import { NCChatUIApplication } from "@nexconn/chatui";

const appElement = document.getElementById("nexconnChatApp");
const statusElement = document.getElementById("nexconnChatStatus");

if (appElement && statusElement) {
    const csrfToken = appElement.dataset.csrfToken || "";
    const listingId = Number.parseInt(appElement.dataset.productId || "", 10);
    const transactionId = Number.parseInt(appElement.dataset.transactionId || "", 10);
    const peerUserId = Number.parseInt(appElement.dataset.peerUserId || "", 10);
    const blockToggleBtn = document.getElementById("chatBlockToggleBtn");
    const blockedCountEl = document.getElementById("chatBlockedCount");
    const blockedListEl = document.getElementById("blockedUsersList");
    const blockedModalStatusEl = document.getElementById("blockedUsersModalStatus");
    const safetyBannerEl = document.getElementById("nexconnSafetyBanner");
    const activePeerBadgeEl = document.getElementById("chatActivePeerBadge");
    const listingContextEl = document.getElementById("chatListingContext");
    const listingContextBodyEl = document.getElementById("chatListingContextBody");
    const listingSellerNameEl = document.getElementById("chatListingSellerName");
    const listingContextSubtitleEl = document.getElementById("chatListingContextSubtitle");
    const listingContextBadgeEl = document.getElementById("chatListingContextBadge");
    const listingThumbEl = document.getElementById("chatListingThumb");
    const listingTitleEl = document.getElementById("chatListingTitle");
    const listingTxTypeEl = document.getElementById("chatListingTxType");
    const listingConditionEl = document.getElementById("chatListingCondition");
    const listingPriceEl = document.getElementById("chatListingPrice");
    const listingCollapseBtn = document.getElementById("chatListingCollapseBtn");
    const listingDismissBtn = document.getElementById("chatListingDismissBtn");
    const sendListingBtn = document.getElementById("chatSendListingBtn");
    const requestTxBtn = document.getElementById("chatRequestTxBtn");
    const viewListingLink = document.getElementById("chatViewListingLink");
    let chatApp = null;
    let activePeerNexconnId = "";
    let activeListingContext = null;
    let activeListingPeerId = "";
    const profileCache = new Map();
    let blockedUsersList = [];
    const blockedNexconnIds = new Set();
    const blockedByNexconnIds = new Set();
    let lastSafetySyncAt = 0;
    let safetySyncPromise = null;
    let profanityRules = { high: [], medium: [], low: [] };
    let safetyBannerTimer = null;
    const channelListNotReadyCode = 39005;
    const themedShadowRoots = new WeakSet();
    const chatThemeObservers = [];
    const chatThemeStyles = `
        .nc-input-send-button:not(.disabled) {
            background-color: var(--pup-maroon, #800000) !important;
            color: #fff !important;
        }

        .nc-input-send-button:hover:not(.disabled) {
            background-color: var(--pup-maroon-dark, #5f0000) !important;
        }

        .nc-input-send-button.disabled {
            background-color: var(--line, #ebe6e1) !important;
            color: var(--muted, #716b68) !important;
        }

        .nc-chatui-modal-dialog-footer .confirm,
        button.confirm {
            border-color: var(--pup-maroon, #800000) !important;
            background-color: var(--pup-maroon, #800000) !important;
            color: #fff !important;
        }

        .nc-chatui-modal-dialog-footer .confirm:hover:not(:disabled),
        button.confirm:hover:not(:disabled) {
            border-color: var(--pup-maroon-dark, #5f0000) !important;
            background-color: var(--pup-maroon-dark, #5f0000) !important;
        }

        .nc-chatui-modal-dialog-footer .cancel {
            border-color: var(--line, #ebe6e1) !important;
            background-color: var(--canvas, #f8f6f3) !important;
            color: var(--ink, #292524) !important;
        }

        .nc-chatui-connection-status.is-warning {
            background-color: #fff6bf !important;
        }

        .unread-box {
            background-color: var(--pup-maroon, #800000) !important;
            color: #fff !important;
        }

        .unread-box.muted {
            background-color: var(--line, #ebe6e1) !important;
            color: var(--muted, #716b68) !important;
        }

        .nc-reaction-active {
            border-color: var(--pup-maroon, #800000) !important;
            background-color: #f4ece8 !important;
            color: var(--pup-maroon, #800000) !important;
        }

        .nc-reaction-count:hover,
        .nc-reaction-users-count:hover,
        .nc-message-edit-status,
        a:hover {
            color: var(--pup-maroon, #800000) !important;
        }

        .reactions-tab-item-active,
        .line.active {
            background-color: var(--pup-maroon, #800000) !important;
            color: #fff !important;
        }

        .forward-icon {
            border-color: var(--pup-maroon, #800000) !important;
        }

        .nc-chatui-modal-dialog-footer .confirm svg [fill="#0047FF"],
        .nc-chatui-modal-dialog-footer .confirm svg [fill="#0099FF"],
        button.confirm svg [fill="#0047FF"],
        button.confirm svg [fill="#0099FF"] {
            fill: #fff !important;
        }

        svg [fill="#0047FF"],
        svg [fill="#0099FF"],
        svg [stroke="#0047FF"],
        svg [stroke="#0099FF"] {
            fill: var(--pup-maroon, #800000) !important;
            stroke: var(--pup-maroon, #800000) !important;
        }
        .nc-channel-detail-bar .info {
            cursor: pointer;
            border-radius: 10px;
            padding: 4px 8px;
            transition: background-color 140ms ease;
        }

        .nc-channel-detail-bar .info:hover {
            background-color: rgba(128, 0, 0, 0.06);
        }

        .nc-channel-detail-bar .info:hover .name {
            color: var(--pup-maroon, #800000) !important;
            text-decoration: underline;
        }
    `;

    function setStatus(message, state = "loading") {
        statusElement.textContent = message;
        statusElement.dataset.state = state;
    }

    function showSafetyBanner(message, variant = "warning", autoHideMs = 0) {
        if (!safetyBannerEl) {
            return;
        }
        if (safetyBannerTimer) {
            window.clearTimeout(safetyBannerTimer);
            safetyBannerTimer = null;
        }
        safetyBannerEl.textContent = message;
        safetyBannerEl.className = `alert alert-${variant} chat-safety-banner`;
        if (autoHideMs > 0) {
            safetyBannerTimer = window.setTimeout(() => {
                safetyBannerEl.classList.add("d-none");
            }, autoHideMs);
        }
    }

    function hideSafetyBanner() {
        if (!safetyBannerEl) {
            return;
        }
        if (safetyBannerTimer) {
            window.clearTimeout(safetyBannerTimer);
            safetyBannerTimer = null;
        }
        safetyBannerEl.classList.add("d-none");
        safetyBannerEl.textContent = "";
    }

    function normalizeForProfanityCheck(text) {
        return String(text || "")
            .toLowerCase()
            .replace(/@/g, "a")
            .replace(/0/g, "o")
            .replace(/1/g, "i")
            .replace(/3/g, "e")
            .replace(/4/g, "a")
            .replace(/5/g, "s")
            .replace(/\$/g, "s")
            .replace(/7/g, "t")
            .replace(/[^\p{L}\p{N}\s]+/gu, " ")
            .replace(/\s+/g, " ")
            .trim();
    }

    function evaluateProfanityLocally(text) {
        const trimmed = String(text || "").trim();
        if (!trimmed || trimmed.startsWith("[IskoFinds Moderation")) {
            return { flagged: false, severity: "low", matched: [] };
        }
        const raw = trimmed.toLowerCase();
        const norm = normalizeForProfanityCheck(trimmed);
        if (!raw && !norm) {
            return { flagged: false, severity: "low", matched: [] };
        }

        const matched = [];
        const severityOrder = { low: 1, medium: 2, high: 3 };
        let highestSeverity = "low";

        for (const level of ["high", "medium", "low"]) {
            const words = Array.isArray(profanityRules[level]) ? profanityRules[level] : [];
            for (const word of words) {
                const escaped = String(word).replace(/[.*+?^${}()|[\]\\]/g, "\\$&");
                const re = new RegExp(`\\b${escaped}\\b`, "i");
                if (re.test(raw) || (norm && re.test(norm))) {
                    if (!matched.includes(word)) {
                        matched.push(word);
                    }
                    if (severityOrder[level] > severityOrder[highestSeverity]) {
                        highestSeverity = level;
                    }
                }
            }
        }

        return {
            flagged: matched.length > 0,
            severity: highestSeverity,
            matched
        };
    }

    function matchesProfanityRulesLocally(text) {
        return evaluateProfanityLocally(text).flagged;
    }

    function extractMessageText(messageOrParams) {
        if (!messageOrParams || typeof messageOrParams !== "object") {
            return "";
        }
        const content = messageOrParams.content;
        if (typeof content === "string") {
            return content;
        }
        if (content && typeof content === "object") {
            if (typeof content.content === "string") {
                return content.content;
            }
            if (typeof content.text === "string") {
                return content.text;
            }
        }
        if (typeof messageOrParams.text === "string") {
            return messageOrParams.text;
        }
        return "";
    }

    function isPeerBlocked(peerId) {
        const cleanId = String(peerId || "").trim();
        return cleanId !== "" && (blockedNexconnIds.has(cleanId) || blockedByNexconnIds.has(cleanId));
    }

    function isActivePeerBlocked() {
        return isPeerBlocked(activePeerNexconnId);
    }

    function syncComposerLock(rootNode, locked) {
        if (!rootNode) {
            return;
        }
        const applyLockToRoot = (sr) => {
            sr.querySelectorAll("nc-input-provider, .nc-input-provider").forEach((composerEl) => {
                composerEl.style.pointerEvents = locked ? "none" : "";
                composerEl.style.opacity = locked ? "0.45" : "";
                composerEl.setAttribute("aria-disabled", locked ? "true" : "false");
                if ("inert" in composerEl) {
                    composerEl.inert = locked;
                }
            });
            sr.querySelectorAll("textarea, [contenteditable='true'], [contenteditable='false'], input[type='file'], .nc-input-send-button").forEach((inputEl) => {
                if (inputEl.matches("textarea")) {
                    inputEl.disabled = locked;
                    inputEl.placeholder = locked
                        ? "Messaging is disabled because this user is blocked."
                        : "";
                } else if (inputEl.matches("input[type='file']")) {
                    inputEl.disabled = locked;
                    if (locked) {
                        inputEl.value = "";
                    }
                } else if (inputEl.hasAttribute("contenteditable")) {
                    inputEl.setAttribute("contenteditable", locked ? "false" : "true");
                } else {
                    inputEl.style.pointerEvents = locked ? "none" : "";
                    inputEl.style.opacity = locked ? "0.45" : "";
                }
            });
        };
        const walk = (el) => {
            if (!(el instanceof Element)) {
                return;
            }
            if (el.matches("nc-input-provider")) {
                el.style.pointerEvents = locked ? "none" : "";
                el.style.opacity = locked ? "0.45" : "";
                el.setAttribute("aria-disabled", locked ? "true" : "false");
                if ("inert" in el) {
                    el.inert = locked;
                }
            }
            const sr = el.shadowRoot;
            if (sr) {
                applyLockToRoot(sr);
                sr.querySelectorAll("*").forEach(walk);
            }
        };
        walk(rootNode);
    }

    function updateBlockUI() {
        const isBlockedByMe = activePeerNexconnId !== "" && blockedNexconnIds.has(activePeerNexconnId);
        const isBlockedByPeer = activePeerNexconnId !== "" && blockedByNexconnIds.has(activePeerNexconnId);
        const isEitherBlocked = isBlockedByMe || isBlockedByPeer;

        if (blockToggleBtn) {
            if (activePeerNexconnId) {
                blockToggleBtn.classList.remove("d-none");
                blockToggleBtn.textContent = isBlockedByMe ? "Unblock User" : "Block User";
                blockToggleBtn.className = isBlockedByMe
                    ? "btn btn-sm btn-outline-secondary"
                    : "btn btn-sm btn-outline-danger";
            } else {
                blockToggleBtn.classList.add("d-none");
            }
        }

        appElement.classList.toggle("is-chat-blocked", isEitherBlocked);
        syncComposerLock(appElement.querySelector("nc-chat-ui-app-provider"), isEitherBlocked);

        if (listingContextEl && activeListingPeerId) {
            listingContextEl.classList.toggle(
                "d-none",
                activePeerNexconnId !== activeListingPeerId || isEitherBlocked
            );
        }

        if (isBlockedByMe) {
            showSafetyBanner("You have blocked this user. Their listings, comments, forum posts, and messages are hidden from each other.", "danger");
        } else if (isBlockedByPeer) {
            showSafetyBanner("You cannot interact with this user because they have blocked you.", "danger");
        } else if (safetyBannerEl && safetyBannerEl.classList.contains("alert-danger")) {
            hideSafetyBanner();
        }
    }

    function renderBlockedUsersModal() {
        if (blockedCountEl) {
            blockedCountEl.textContent = String(blockedUsersList.length);
        }
        if (!blockedListEl) {
            return;
        }
        blockedListEl.replaceChildren();
        if (blockedUsersList.length === 0) {
            const empty = document.createElement("p");
            empty.className = "text-muted small mb-0";
            empty.textContent = "You have not blocked any users.";
            blockedListEl.append(empty);
            return;
        }

        for (const user of blockedUsersList) {
            const row = document.createElement("div");
            row.className = "blocked-user-row";

            const info = document.createElement("div");
            const name = document.createElement("div");
            name.className = "fw-semibold small";
            name.textContent = user.fullName || user.username || "Student";
            const meta = document.createElement("div");
            meta.className = "text-muted small";
            meta.textContent = `@${user.username} · Blocked ${user.createdAt}`;
            info.append(name, meta);

            const unblockBtn = document.createElement("button");
            unblockBtn.type = "button";
            unblockBtn.className = "btn btn-sm btn-outline-pup";
            unblockBtn.textContent = "Unblock";
            unblockBtn.addEventListener("click", async () => {
                unblockBtn.disabled = true;
                try {
                    await toggleBlockUser({
                        blockedUserId: user.userId,
                        peerNexconnId: user.nexconnUserId,
                        shouldBlock: false
                    });
                } finally {
                    unblockBtn.disabled = false;
                }
            });

            row.append(info, unblockBtn);
            blockedListEl.append(row);
        }
    }

    function applySafetyState(payload) {
        blockedUsersList = Array.isArray(payload.blockedUsers) ? payload.blockedUsers : [];
        blockedNexconnIds.clear();
        for (const u of blockedUsersList) {
            if (u.nexconnUserId) {
                blockedNexconnIds.add(u.nexconnUserId);
            }
        }
        blockedByNexconnIds.clear();
        if (Array.isArray(payload.blockedByNexconnIds)) {
            for (const id of payload.blockedByNexconnIds) {
                if (id) {
                    blockedByNexconnIds.add(id);
                }
            }
        }
        if (payload.rules && typeof payload.rules === "object") {
            profanityRules = payload.rules;
        }
        renderBlockedUsersModal();
        updateBlockUI();
    }

    async function loadSafetyStatus(force = false) {
        const now = Date.now();
        if (!force && safetySyncPromise) {
            return safetySyncPromise;
        }
        if (!force && now - lastSafetySyncAt < 3000) {
            return;
        }
        safetySyncPromise = (async () => {
            try {
                const payload = await requestJson("api/chat_safety.php?action=status", {
                    headers: { "Accept": "application/json" }
                });
                lastSafetySyncAt = Date.now();
                applySafetyState(payload);
            } catch (error) {
                console.warn("Unable to load chat safety status.", error);
            } finally {
                safetySyncPromise = null;
            }
        })();
        return safetySyncPromise;
    }

    async function ensurePeerNotBlocked(peerId) {
        const cleanId = String(peerId || activePeerNexconnId || "").trim();
        if (!cleanId) {
            return false;
        }
        if (isPeerBlocked(cleanId)) {
            updateBlockUI();
            showSafetyBanner("Messaging is disabled because this user is blocked.", "danger");
            return true;
        }
        if (Date.now() - lastSafetySyncAt >= 4000) {
            await loadSafetyStatus(true);
            if (isPeerBlocked(cleanId)) {
                updateBlockUI();
                showSafetyBanner("Messaging is disabled because this user is blocked.", "danger");
                return true;
            }
        }
        return false;
    }

    async function toggleBlockUser({ blockedUserId = null, peerNexconnId = "", shouldBlock = true }) {
        const body = {
            action: shouldBlock ? "block" : "unblock"
        };
        if (blockedUserId) {
            body.blocked_user_id = blockedUserId;
        }
        if (peerNexconnId) {
            body.peer_nexconn_id = peerNexconnId;
        }

        const payload = await requestJson("api/chat_safety.php", {
            method: "POST",
            headers: {
                "Content-Type": "application/json",
                "X-CSRF-Token": csrfToken
            },
            body: JSON.stringify(body)
        });

        if (peerNexconnId) {
            try {
                if (shouldBlock && typeof NCEngine.addToBlacklist === "function") {
                    await NCEngine.addToBlacklist(peerNexconnId);
                } else if (!shouldBlock && typeof NCEngine.removeFromBlacklist === "function") {
                    await NCEngine.removeFromBlacklist(peerNexconnId);
                }
            } catch (err) {
                console.warn("Nexconn blacklist sync failed; local block still active.", err);
            }
        }

        applySafetyState({
            blockedUsers: payload.blockedUsers || [],
            blockedByNexconnIds: [...blockedByNexconnIds],
            rules: profanityRules
        });

        if (blockedModalStatusEl) {
            blockedModalStatusEl.textContent = payload.message || "";
            blockedModalStatusEl.classList.remove("d-none");
        }
    }

    async function checkAndFlagMessage({ text, peerNexconnId = "", channelId = "", direction = "outgoing", wasBlocked = false }) {
        if (!text || String(text).trim().startsWith("[IskoFinds Moderation") || !matchesProfanityRulesLocally(text)) {
            return;
        }
        try {
            const result = await requestJson("api/chat_safety.php", {
                method: "POST",
                headers: {
                    "Content-Type": "application/json",
                    "X-CSRF-Token": csrfToken
                },
                body: JSON.stringify({
                    action: "flag_check",
                    message_text: text,
                    peer_nexconn_id: peerNexconnId,
                    channel_id: channelId,
                    direction,
                    was_blocked: Boolean(wasBlocked)
                })
            });
            if (result.flagged && !wasBlocked) {
                const matchedText = Array.isArray(result.matched) ? result.matched.join(", ") : "";
                showSafetyBanner(
                    `Auto-flagged (${result.severity} severity): A ${direction} message matched monitored keywords (${matchedText}) and was logged for moderation review.`,
                    "warning",
                    8000
                );
            }
        } catch (error) {
            console.warn("Chat auto-flagging check failed.", error);
        }
    }

    function installOutgoingSafetyGuard(app) {
        const messageModule = app?._ctx?.message;
        if (!messageModule || typeof messageModule.sendMessage !== "function") {
            return false;
        }
        if (messageModule.__iskofindsSafetyGuarded) {
            return true;
        }

        const originalSendMessage = messageModule.sendMessage.bind(messageModule);
        messageModule.sendMessage = async function (channelIdentifier, params) {
            const peerId = String(channelIdentifier?.channelId || activePeerNexconnId || "");
            if (await ensurePeerNotBlocked(peerId)) {
                return { isOk: false, code: -1002, data: null };
            }

            const text = extractMessageText(params);
            if (text) {
                const localEval = evaluateProfanityLocally(text);
                if (localEval.flagged && localEval.severity === "high") {
                    const matchedText = localEval.matched.join(", ");
                    showSafetyBanner(
                        `Message blocked: Prohibited high-severity content detected (${matchedText}). Your message was not sent and a violation report was sent to administrators.`,
                        "danger",
                        12000
                    );
                    void checkAndFlagMessage({
                        text,
                        peerNexconnId: peerId,
                        channelId: peerId,
                        direction: "outgoing",
                        wasBlocked: true
                    });
                    return { isOk: false, code: -1001, data: null };
                }
                if (localEval.flagged) {
                    void checkAndFlagMessage({
                        text,
                        peerNexconnId: peerId,
                        channelId: peerId,
                        direction: "outgoing",
                        wasBlocked: false
                    });
                }
            }

            return originalSendMessage(channelIdentifier, params);
        };

        if (typeof messageModule._sendMultiMediaMessage === "function") {
            const originalSendMultiMedia = messageModule._sendMultiMediaMessage.bind(messageModule);
            messageModule._sendMultiMediaMessage = async function (factory, channelIdentifier, files) {
                const peerId = String(channelIdentifier?.channelId || activePeerNexconnId || "");
                if (await ensurePeerNotBlocked(peerId)) {
                    return;
                }
                return originalSendMultiMedia(factory, channelIdentifier, files);
            };
        }

        if (typeof messageModule.resendMessage === "function") {
            const originalResendMessage = messageModule.resendMessage.bind(messageModule);
            messageModule.resendMessage = async function (messageModel) {
                const peerId = String(messageModel?.channelIdentifier?.channelId || activePeerNexconnId || "");
                if (await ensurePeerNotBlocked(peerId)) {
                    return;
                }
                return originalResendMessage(messageModel);
            };
        }

        if (typeof messageModule._push2SendQueue === "function") {
            const originalPush2SendQueue = messageModule._push2SendQueue.bind(messageModule);
            messageModule._push2SendQueue = async function (channelIdentifier, messageModel, params, generation) {
                const peerId = String(channelIdentifier?.channelId || activePeerNexconnId || "");
                if (await ensurePeerNotBlocked(peerId)) {
                    return;
                }
                return originalPush2SendQueue(channelIdentifier, messageModel, params, generation);
            };
        }

        messageModule.__iskofindsSafetyGuarded = true;
        return true;
    }

    function installChatTheme(element) {
        const shadowRoot = element.shadowRoot;
        if (!shadowRoot || themedShadowRoots.has(shadowRoot)) {
            return;
        }

        themedShadowRoots.add(shadowRoot);
        const themeStyle = document.createElement("style");
        themeStyle.dataset.pupmarketChatTheme = "true";
        themeStyle.textContent = chatThemeStyles;
        shadowRoot.append(themeStyle);

        if (element.tagName && element.tagName.toLowerCase() === "nc-channel-detail-bar-provider") {
            shadowRoot.addEventListener("click", (event) => {
                const target = event.target instanceof Element ? event.target : null;
                if (!target || !target.closest(".nc-channel-detail-bar .info")) {
                    return;
                }
                event.stopPropagation();
                void openActivePeerProfile();
            });
        }

        const observer = new MutationObserver((records) => {
            for (const record of records) {
                for (const node of record.addedNodes) {
                    if (!(node instanceof Element)) {
                        continue;
                    }
                    installChatTheme(node);
                    node.querySelectorAll("*").forEach(installChatTheme);
                    if (isActivePeerBlocked()) {
                        syncComposerLock(node, true);
                    }
                }
            }
        });
        observer.observe(shadowRoot, { childList: true, subtree: true });
        chatThemeObservers.push(observer);

        shadowRoot.querySelectorAll("*").forEach(installChatTheme);
        if (isActivePeerBlocked()) {
            syncComposerLock(element, true);
        }
    }

    async function openChannelWhenReady(identifier) {
        const deadline = Date.now() + 15000;
        while (true) {
            const result = await chatApp.openChannel(identifier, true);
            if (result.isOk || result.code !== channelListNotReadyCode || Date.now() >= deadline) {
                return result;
            }
            await new Promise((resolve) => window.setTimeout(resolve, 200));
        }
    }

    async function requestJson(url, options) {
        const response = await fetch(url, options);
        let payload;
        try {
            payload = await response.json();
        } catch {
            throw new Error("The chat service returned an unreadable response.");
        }

        if (!payload || typeof payload !== "object" || !response.ok || !payload.success) {
            const message = payload && typeof payload === "object" ? payload.message : "";
            throw new Error(message || "The chat request could not be completed.");
        }

        return payload;
    }

    async function getUserProfiles(userIds) {
        const payload = await requestJson("api/nexconn_profiles.php", {
            method: "POST",
            headers: {
                "Content-Type": "application/json",
                "X-CSRF-Token": csrfToken
            },
            body: JSON.stringify({ user_ids: userIds })
        });
        const profiles = Array.isArray(payload.profiles) ? payload.profiles : [];
        for (const profile of profiles) {
            if (profile && profile.userId) {
                profileCache.set(profile.userId, profile);
            }
        }
        updateActivePeerBadge();
        return profiles;
    }

    function formatListingPrice(listing) {
        const price = Number(listing?.price || 0);
        const txType = String(listing?.transactionType || "Selling");
        if (price <= 0 && (txType === "Trading" || txType === "Borrowing")) {
            return txType === "Trading" ? "Open for Trade" : "Free to Borrow";
        }
        return `₱${price.toLocaleString("en-PH", { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
    }

    async function openActivePeerProfile() {
        if (!activePeerNexconnId || isActivePeerBlocked()) {
            return;
        }
        let cached = profileCache.get(activePeerNexconnId);
        if (!cached || !cached.appUserId) {
            try {
                await getUserProfiles([activePeerNexconnId]);
                cached = profileCache.get(activePeerNexconnId);
            } catch {
                // Ignore profile lookup errors.
            }
        }
        if (cached && Number.isInteger(Number(cached.appUserId)) && Number(cached.appUserId) > 0) {
            window.location.href = `seller.php?id=${encodeURIComponent(String(cached.appUserId))}`;
        }
    }

    function updateActivePeerBadge() {
        if (!activePeerBadgeEl) {
            return;
        }
        if (!activePeerNexconnId) {
            activePeerBadgeEl.classList.add("d-none");
            activePeerBadgeEl.textContent = "";
            activePeerBadgeEl.removeAttribute("href");
            return;
        }
        const cached = profileCache.get(activePeerNexconnId);
        const displayName = cached?.name || "";
        if (!displayName) {
            activePeerBadgeEl.classList.add("d-none");
            return;
        }
        activePeerBadgeEl.textContent = `Chatting with: ${displayName}`;
        const appUserId = Number(cached?.appUserId || 0);
        if (appUserId > 0 && !isActivePeerBlocked()) {
            activePeerBadgeEl.href = `seller.php?id=${encodeURIComponent(String(appUserId))}`;
            activePeerBadgeEl.title = `View ${displayName}'s profile`;
            activePeerBadgeEl.classList.remove("pe-none");
        } else {
            activePeerBadgeEl.removeAttribute("href");
            activePeerBadgeEl.title = "";
            activePeerBadgeEl.classList.add("pe-none");
        }
        activePeerBadgeEl.classList.remove("d-none");
    }

    function formatTransactionStatusLabel(status) {
        const map = {
            pending: "Pending",
            accepted: "Accepted",
            completed: "Completed",
            declined: "Declined",
            cancelled: "Cancelled"
        };
        const key = String(status || "").toLowerCase();
        return map[key] || (key ? key.charAt(0).toUpperCase() + key.slice(1) : "Active");
    }

    function renderListingContext(listing, peerId) {
        if (!listingContextEl || !listing) {
            return;
        }
        activeListingContext = listing;
        activeListingPeerId = peerId || "";
        const isTxContext = Number.isInteger(listing.transactionId) && listing.transactionId > 0;
        const txStatusLabel = isTxContext ? formatTransactionStatusLabel(listing.transactionStatus) : "";

        if (listingSellerNameEl) {
            listingSellerNameEl.textContent = listing.sellerName || (isTxContext ? (listing.peerRoleLabel || "User") : "Seller");
            const cachedPeer = peerId ? profileCache.get(peerId) : null;
            const peerAppId = Number(cachedPeer?.appUserId || 0);
            if (listingSellerNameEl.tagName === "A") {
                if (peerAppId > 0 && !isPeerBlocked(peerId)) {
                    listingSellerNameEl.href = `seller.php?id=${encodeURIComponent(String(peerAppId))}`;
                    listingSellerNameEl.title = `View ${listingSellerNameEl.textContent}'s profile`;
                } else {
                    listingSellerNameEl.removeAttribute("href");
                    listingSellerNameEl.title = "";
                }
            }
        }
        if (listingContextSubtitleEl) {
            listingContextSubtitleEl.textContent = isTxContext
                ? `· Transaction #${listing.transactionId}`
                : "· You're inquiring about this item";
        }
        if (listingContextBadgeEl) {
            listingContextBadgeEl.innerHTML = isTxContext
                ? `<i class="bi bi-receipt-cutoff"></i> Transaction #${listing.transactionId} · ${txStatusLabel}`
                : '<i class="bi bi-chat-dots-fill"></i> Inquired';
        }
        if (listingThumbEl) {
            listingThumbEl.src = listing.image || "images/no-image.jpg";
            listingThumbEl.alt = listing.name || (isTxContext ? "Transaction item" : "Inquired item");
        }
        if (listingTitleEl) {
            listingTitleEl.textContent = listing.name || "Marketplace Listing";
        }
        if (listingTxTypeEl) {
            listingTxTypeEl.textContent = listing.transactionType || "Selling";
        }
        if (listingConditionEl) {
            const cond = String(listing.condition || "").trim();
            listingConditionEl.textContent = cond;
            listingConditionEl.classList.toggle("d-none", cond === "");
        }
        if (listingPriceEl) {
            listingPriceEl.textContent = formatListingPrice(listing);
        }
        if (sendListingBtn) {
            sendListingBtn.innerHTML = isTxContext
                ? '<i class="bi bi-send-fill me-1"></i>Send Transaction to Chat'
                : '<i class="bi bi-send-fill me-1"></i>Send Item to Chat';
        }
        if (requestTxBtn) {
            requestTxBtn.classList.toggle("d-none", isTxContext);
            if (!isTxContext) {
                if (listing.viewerHasActiveTransaction) {
                    requestTxBtn.disabled = true;
                    requestTxBtn.innerHTML = '<i class="bi bi-hourglass-split me-1"></i>Request Pending';
                } else if (listing.isInProcess) {
                    requestTxBtn.disabled = false;
                    requestTxBtn.innerHTML = '<i class="bi bi-hourglass-split me-1"></i>Request Backup Transaction';
                } else {
                    requestTxBtn.disabled = false;
                    requestTxBtn.innerHTML = '<i class="bi bi-bag-check-fill me-1"></i>Request Transaction';
                }
            }
        }
        if (viewListingLink) {
            if (isTxContext && !listing.listingId) {
                viewListingLink.href = "transactions.php";
                viewListingLink.textContent = "View Transactions";
            } else {
                const params = new URLSearchParams();
                if (listing.name) {
                    params.set("search", listing.name);
                }
                viewListingLink.href = params.toString() ? `listings.php?${params.toString()}` : "listings.php";
                viewListingLink.textContent = "View Listing";
            }
        }

        listingContextEl.classList.remove("d-none");
    }

    async function startChat() {
        setStatus("Connecting to Nexconn…", "loading");

        await loadSafetyStatus();

        const requestBody = {};
        if (Number.isInteger(transactionId) && transactionId > 0) {
            requestBody.transaction_id = transactionId;
        } else if (Number.isInteger(listingId) && listingId > 0) {
            requestBody.listing_id = listingId;
        } else if (Number.isInteger(peerUserId) && peerUserId > 0) {
            requestBody.peer_user_id = peerUserId;
        }

        const session = await requestJson("api/nexconn_token.php", {
            method: "POST",
            headers: {
                "Content-Type": "application/json",
                "X-CSRF-Token": csrfToken
            },
            body: JSON.stringify(requestBody)
        });

        const areaCodes = {
            SG: AreaCode.SG,
            NA: AreaCode.NA,
            SA: AreaCode.SA
        };
        const areaCode = areaCodes[session.region];
        if (areaCode === undefined) {
            throw new Error("The configured Nexconn data center is not supported by this SDK.");
        }

        NCEngine.initialize({ appKey: session.appKey, areaCode });
        chatApp = NCChatUIApplication.initialize({
            language: "en_US",
            hooks: {
                reqUserProfiles: getUserProfiles,
                reqGroupProfiles: async (groupIds) => groupIds.map((groupId) => ({
                    groupId,
                    name: "IskoFinds group",
                    memberCount: 0
                })),
                reqSystemProfiles: async (systemIds) => systemIds.map((systemId) => ({
                    systemId,
                    name: "IskoFinds"
                })),
                reqGroupMembers: async () => [],
                getDefaultUserProfile: (userId) => ({
                    userId,
                    name: "IskoFinds Student"
                })
            }
        });

        if (!chatApp) {
            throw new Error("Nexconn ChatUI could not be initialized.");
        }

        const outgoingSafetyGuardInstalled = installOutgoingSafetyGuard(chatApp);

        const chatChannels = new Map();
        let channelListLoaded = false;
        let conversationSelected = false;

        function applyUnreadDisplay(unreadMessages, unreadConversations) {
            const safeMessages = Math.max(0, Number.parseInt(String(unreadMessages ?? 0), 10) || 0);
            const safeConversations = Math.max(
                0,
                Number.parseInt(String(unreadConversations ?? (safeMessages > 0 ? 1 : 0)), 10) || 0
            );
            try {
                window.localStorage.setItem("pupmarket_unread_chats", String(safeMessages));
            } catch {
                // Ignore storage errors.
            }
            const badgeText = safeMessages > 99 ? "99+" : String(safeMessages);
            document.querySelectorAll("[data-nav-chat-badge]").forEach((badge) => {
                badge.textContent = badgeText;
                badge.classList.toggle("d-none", safeMessages === 0);
                badge.setAttribute(
                    "aria-label",
                    `${safeMessages} unread chat message${safeMessages === 1 ? "" : "s"}`
                );
            });
            const summary = document.getElementById("nexconnUnreadSummary");
            if (!summary) {
                return;
            }

            if (safeMessages > 0) {
                summary.textContent =
                    `${safeConversations} unread conversation${safeConversations === 1 ? "" : "s"} · ` +
                    `${safeMessages} unread message${safeMessages === 1 ? "" : "s"}`;
                summary.dataset.state = "unread";
            } else {
                summary.textContent = "No unread conversations.";
                summary.dataset.state = "clear";
            }
        }

        function updateUnreadSummary() {
            const unreadChannels = [...chatChannels.values()]
                .filter((channel) => Number(channel.unreadCount) > 0);
            const unreadMessages = unreadChannels.reduce(
                (total, channel) => total + Number(channel.unreadCount),
                0
            );
            applyUnreadDisplay(unreadMessages, unreadChannels.length);
        }

        async function refreshUnreadFromEngine() {
            let unreadConversations = 0;
            let unreadMessages = 0;
            let resolved = false;

            try {
                const channelsResult = await BaseChannel.getUnreadChannels([ChannelType.DIRECT]);
                if (channelsResult && channelsResult.isOk && Array.isArray(channelsResult.data)) {
                    const activeUnread = channelsResult.data.filter(
                        (ch) => Number(ch?.unreadCount) > 0
                    );
                    unreadConversations = activeUnread.length;
                    unreadMessages = activeUnread.reduce(
                        (sum, ch) => sum + (Number(ch?.unreadCount) || 0),
                        0
                    );
                    resolved = true;
                }
            } catch {
                // Fall back to getTotalUnreadCount below.
            }

            if (!resolved || unreadMessages === 0) {
                try {
                    const totalResult = await BaseChannel.getTotalUnreadCount();
                    if (totalResult && totalResult.isOk && typeof totalResult.data === "number") {
                        const totalCount = Math.max(0, totalResult.data);
                        if (!resolved || totalCount > unreadMessages) {
                            unreadMessages = totalCount;
                            if (totalCount > 0 && unreadConversations === 0) {
                                unreadConversations = 1;
                            }
                            resolved = true;
                        }
                    }
                } catch {
                    // Ignore transient engine errors.
                }
            }

            if (resolved) {
                applyUnreadDisplay(unreadMessages, unreadConversations);
            }
        }

        function updateIdleStatus() {
            if (session.peer || conversationSelected || !channelListLoaded) {
                return;
            }

            if (chatChannels.size === 0) {
                setStatus(
                    "No conversations yet. Contact a seller from a listing to start a chat.",
                    "empty"
                );
            } else {
                setStatus("Your conversations are ready. Choose one to view messages.", "connected");
            }
        }

        chatApp.addEventListener("CHANNELS_LIST_RESET", ({ data }) => {
            if (!Array.isArray(data?.list)) {
                return;
            }
            chatChannels.clear();
            data.list.forEach((channel) => chatChannels.set(channel.channelId, channel));
            channelListLoaded = true;
            updateUnreadSummary();
            updateIdleStatus();
        });
        chatApp.addEventListener("CHANNELS_ITEM_CHANGE", ({ data }) => {
            if (!Array.isArray(data)) {
                return;
            }
            data.forEach((channel) => chatChannels.set(channel.channelId, channel));
            updateUnreadSummary();
            updateIdleStatus();
        });
        chatApp.addEventListener("CHANNELS_ITEM_DELETED", ({ data }) => {
            if (!Array.isArray(data)) {
                return;
            }
            data.forEach((channel) => chatChannels.delete(channel.channelId));
            updateUnreadSummary();
            updateIdleStatus();
        });
        chatApp.addEventListener("CHANNEL_SELECTED", ({ data }) => {
            conversationSelected = true;
            const model = data?.model;
            activePeerNexconnId = String(
                model?.channelId || model?.channelIdentifier?.channelId || ""
            );
            updateBlockUI();
            void loadSafetyStatus(true);
            updateActivePeerBadge();
            if (activePeerNexconnId && !profileCache.has(activePeerNexconnId)) {
                void getUserProfiles([activePeerNexconnId]).catch(() => {});
            }
            if (listingContextEl && activeListingPeerId) {
                const peerBlocked =
                    blockedNexconnIds.has(activePeerNexconnId) ||
                    blockedByNexconnIds.has(activePeerNexconnId);
                listingContextEl.classList.toggle(
                    "d-none",
                    activePeerNexconnId !== activeListingPeerId || peerBlocked
                );
            }
            setStatus("Conversation opened. Messages appear here.", "connected");
            window.setTimeout(() => void refreshUnreadFromEngine(), 400);
            window.setTimeout(() => void refreshUnreadFromEngine(), 1200);
        });
        chatApp.addEventListener("MESSAGE_WILL_SEND", ({ data }) => {
            if (outgoingSafetyGuardInstalled) {
                return;
            }
            const peerId = String(data?.channelIdentifier?.channelId || activePeerNexconnId || "");
            if (peerId && (blockedNexconnIds.has(peerId) || blockedByNexconnIds.has(peerId))) {
                showSafetyBanner("Messaging is disabled because this user is blocked.", "danger");
                return;
            }
            const text = extractMessageText(data?.params);
            if (text) {
                void checkAndFlagMessage({
                    text,
                    peerNexconnId: peerId,
                    channelId: peerId,
                    direction: "outgoing"
                });
            }
        });

        chatApp.setMessageBubbleConfig({
            radius: 16,
            backgroundColorForMyself: 0x800000,
            backgroundColorForOthers: 0xF4ECE8,
            textColorForMyself: 0xFFFFFF,
            textColorForOthers: 0x292524
        });
        chatApp.setChannelsItemConfig({
            radius: 12,
            topBackgroundColor: 0xFFFFFF,
            hoverBackgroundColor: 0xF8F6F3,
            activeBackgroundColor: 0xF4ECE8
        });

        chatApp.ready();
        const chatRoot = document.createElement("nc-chat-ui-app-provider");
        chatRoot.className = "nexconn-chat-root";
        appElement.replaceChildren(chatRoot);
        installChatTheme(chatRoot);

        NCEngine.addChannelHandler(
            "pupmarket-chat-unread",
            new ChannelHandler({
                onChannelsSyncComplete() {
                    void refreshUnreadFromEngine();
                },
                onChannelUnreadStatusSync() {
                    void refreshUnreadFromEngine();
                },
                onChannelStatusSyncCompleted() {
                    void refreshUnreadFromEngine();
                }
            })
        );

        NCEngine.addMessageHandler(
            "pupmarket-safety-handler",
            new MessageHandler({
                onMessageReceived({ messages }) {
                    void refreshUnreadFromEngine();
                    window.setTimeout(() => void refreshUnreadFromEngine(), 450);
                    if (!Array.isArray(messages)) {
                        return;
                    }
                    for (const msg of messages) {
                        const senderId = String(msg?.senderUserId || msg?.channelId || "");
                        if (senderId && blockedNexconnIds.has(senderId)) {
                            continue;
                        }
                        const text = extractMessageText(msg);
                        if (text && !text.trim().startsWith("[IskoFinds Moderation")) {
                            void checkAndFlagMessage({
                                text,
                                peerNexconnId: senderId,
                                channelId: String(msg?.channelId || senderId),
                                direction: "incoming"
                            });
                        }
                    }
                }
            })
        );

        NCEngine.addConnectionStatusHandler(
            "pupmarket-chat-status",
            new ConnectionStatusHandler({
                onConnectionStatusChanged({ status }) {
                    if (status === ConnectionStatus.CONNECTED) {
                        setStatus("Connected to Nexconn.", "connected");
                    }
                }
            })
        );

        const connection = await NCEngine.connect({ token: session.token });
        if (!connection.isOk) {
            throw new Error(`Could not connect to Nexconn (code ${connection.code}).`);
        }

        setStatus("Connected to Nexconn.", "connected");
        void refreshUnreadFromEngine();
        window.setTimeout(() => void refreshUnreadFromEngine(), 700);
        window.setTimeout(() => void refreshUnreadFromEngine(), 2000);
        if (session.peer) {
            const txId = session.listing && Number.isInteger(session.listing.transactionId)
                ? session.listing.transactionId
                : null;
            setStatus(
                txId
                    ? `Opening conversation for Transaction #${txId}…`
                    : (session.listing ? "Opening the seller conversation…" : "Opening conversation…"),
                "loading"
            );
            const opened = await openChannelWhenReady(
                new DirectChannelIdentifier(session.peer.userId)
            );
            if (!opened.isOk) {
                console.error("Nexconn could not open the peer channel.", { code: opened.code });
                setStatus(
                    `Could not open the chat (Nexconn code ${opened.code}). Choose another conversation or try again.`,
                    "error"
                );
            } else {
                activePeerNexconnId = session.peer.userId;
                if (session.peer.name) {
                    profileCache.set(session.peer.userId, {
                        userId: session.peer.userId,
                        appUserId: session.peer.appUserId || 0,
                        name: session.peer.name,
                        avatarUrl: session.peer.avatarUrl || undefined
                    });
                }
                if (session.listing) {
                    renderListingContext(session.listing, session.peer.userId);
                }
                updateBlockUI();
                updateActivePeerBadge();
                setStatus(
                    txId
                        ? `Conversation opened for Transaction #${txId}. You can coordinate your meetup here.`
                        : (session.listing
                            ? "Conversation opened. You can message the seller here."
                            : "Conversation opened. You can message here."),
                    "connected"
                );
            }
        } else {
            updateIdleStatus();
        }
    }

    if (listingCollapseBtn && listingContextBodyEl) {
        listingCollapseBtn.addEventListener("click", () => {
            const collapsed = listingContextBodyEl.classList.toggle("d-none");
            listingCollapseBtn.innerHTML = collapsed
                ? 'Expand <i class="bi bi-chevron-down"></i>'
                : 'Collapse <i class="bi bi-chevron-up"></i>';
        });
    }

    if (listingDismissBtn && listingContextEl) {
        listingDismissBtn.addEventListener("click", () => {
            listingContextEl.classList.add("d-none");
            activeListingPeerId = "";
        });
    }

    if (sendListingBtn) {
        sendListingBtn.addEventListener("click", async () => {
            if (!chatApp || !activeListingContext || !activeListingPeerId) {
                return;
            }
            if (blockedNexconnIds.has(activeListingPeerId) || blockedByNexconnIds.has(activeListingPeerId)) {
                showSafetyBanner("Messaging is disabled because this user is blocked.", "danger");
                return;
            }
            sendListingBtn.disabled = true;
            const originalHtml = sendListingBtn.innerHTML;
            const isTxContext = Number.isInteger(activeListingContext.transactionId) && activeListingContext.transactionId > 0;
            const priceText = formatListingPrice(activeListingContext);
            const parts = [
                activeListingContext.name,
                `(${priceText}`,
                activeListingContext.transactionType ? `· ${activeListingContext.transactionType}` : "",
                activeListingContext.condition ? `· ${activeListingContext.condition}` : ""
            ].filter(Boolean).join(" ") + ")";
            const inquiryText = isTxContext
                ? `Hi! Following up on Transaction #${activeListingContext.transactionId} (${formatTransactionStatusLabel(activeListingContext.transactionStatus)}) for ${parts}.`
                : `Hi! I'm inquiring about: ${parts}. Is this still available?`;

            try {
                const res = await chatApp.sendMessage(
                    new DirectChannelIdentifier(activeListingPeerId),
                    new SendTextMessageParams({ text: inquiryText })
                );
                if (res && !res.isOk) {
                    throw new Error(`Could not send item details (code ${res.code}).`);
                }
                sendListingBtn.innerHTML = '<i class="bi bi-check-lg me-1"></i>Sent to Chat';
                window.setTimeout(() => {
                    sendListingBtn.innerHTML = originalHtml;
                    sendListingBtn.disabled = false;
                }, 2500);
            } catch (error) {
                showSafetyBanner(
                    error instanceof Error ? error.message : "Unable to send item inquiry.",
                    "danger"
                );
                sendListingBtn.innerHTML = originalHtml;
                sendListingBtn.disabled = false;
            }
        });
    }

    if (requestTxBtn) {
        requestTxBtn.addEventListener("click", async () => {
            if (!activeListingContext || !activeListingContext.listingId || requestTxBtn.disabled) {
                return;
            }
            if (activeListingPeerId && (blockedNexconnIds.has(activeListingPeerId) || blockedByNexconnIds.has(activeListingPeerId))) {
                showSafetyBanner("Cannot request a transaction because this user is blocked.", "danger");
                return;
            }
            const alreadyPending = Boolean(activeListingContext.isInProcess && !activeListingContext.viewerHasActiveTransaction);
            const confirmed = await window.IskoFindsDialog.confirm(
                alreadyPending
                    ? {
                        title: "Item Already Pending",
                        message: "This item already has an ongoing transaction with another buyer. Do you still want to send a backup transaction request?",
                        detail: "Your request will be queued in case the ongoing transaction does not complete, and you will be notified whether it is completed or falls through. IskoFinds does not process or hold payment.",
                        confirmText: "Send Backup Request",
                        variant: "warning",
                        icon: "bi-hourglass-split"
                    }
                    : {
                        title: "Request Transaction",
                        message: "Send a transaction request to this seller?",
                        detail: "This records an agreement only; IskoFinds will not process or hold payment.",
                        confirmText: "Send Request",
                        variant: "pup",
                        icon: "bi-bag-check-fill"
                    }
            );
            if (!confirmed) {
                return;
            }

            requestTxBtn.disabled = true;
            const originalHtml = requestTxBtn.innerHTML;
            requestTxBtn.innerHTML = '<i class="bi bi-hourglass-split me-1"></i>Sending…';

            const formData = new FormData();
            formData.set("action", "create");
            formData.set("listing_id", String(activeListingContext.listingId));

            try {
                const payload = await requestJson("api/transactions.php", {
                    method: "POST",
                    headers: {
                        "X-CSRF-Token": csrfToken
                    },
                    body: formData
                });
                activeListingContext.isInProcess = true;
                activeListingContext.viewerHasActiveTransaction = true;
                requestTxBtn.innerHTML = payload.isQueued
                    ? '<i class="bi bi-hourglass-split me-1"></i>Backup Request Queued'
                    : '<i class="bi bi-check-circle-fill me-1"></i>Request Sent';
                showSafetyBanner(
                    payload.message || "Transaction request sent! Track or confirm it on the Transactions page.",
                    "success",
                    8000
                );
            } catch (error) {
                showSafetyBanner(
                    error instanceof Error ? error.message : "Unable to send the transaction request.",
                    "danger"
                );
                requestTxBtn.innerHTML = originalHtml;
                requestTxBtn.disabled = false;
            }
        });
    }

    if (blockToggleBtn) {
        blockToggleBtn.addEventListener("click", async () => {
            if (!activePeerNexconnId) {
                return;
            }
            const currentlyBlocked = blockedNexconnIds.has(activePeerNexconnId);
            if (!currentlyBlocked) {
                const confirmed = await window.IskoFindsDialog.confirm({
                    title: "Block User",
                    message: "Block this user?",
                    detail: "You and this user will no longer see each other's listings, comments, forum posts, or chat messages. You can unblock them anytime from Blocked Users.",
                    confirmText: "Block User",
                    variant: "danger",
                    icon: "bi-slash-circle-fill"
                });
                if (!confirmed) {
                    return;
                }
            }
            blockToggleBtn.disabled = true;
            try {
                await toggleBlockUser({
                    peerNexconnId: activePeerNexconnId,
                    shouldBlock: !currentlyBlocked
                });
            } catch (error) {
                showSafetyBanner(
                    error instanceof Error ? error.message : "Unable to update block status.",
                    "danger"
                );
            } finally {
                blockToggleBtn.disabled = false;
            }
        });
    }

    startChat().catch((error) => {
        console.error("Nexconn chat could not be started.", error);
        setStatus(error instanceof Error ? error.message : "Nexconn chat could not be started.", "error");
        chatApp?.destroy();
        chatApp = null;
        appElement.replaceChildren();
    });

    window.addEventListener("pagehide", () => {
        chatThemeObservers.forEach((observer) => observer.disconnect());
        chatApp?.destroy();
        NCEngine.removeConnectionStatusHandler("pupmarket-chat-status");
        NCEngine.removeMessageHandler("pupmarket-safety-handler");
    }, { once: true });
}
