(function () {
    const navbar = document.getElementById("pupMainNavbar");
    if (!navbar || navbar.dataset.authenticated !== "true") {
        return;
    }

    const csrfToken = navbar.dataset.csrfToken || "";
    const badges = Array.from(document.querySelectorAll("[data-nav-notif-badge]"));
    const toggles = Array.from(document.querySelectorAll("[data-nav-notif-toggle]"));
    const lists = Array.from(document.querySelectorAll("[data-notif-list]"));
    const unreadPills = Array.from(document.querySelectorAll("[data-notif-unread-pill]"));
    const markAllBtns = Array.from(document.querySelectorAll("[data-notif-mark-all]"));
    const clearReadBtns = Array.from(document.querySelectorAll("[data-notif-clear-read]"));
    const footers = Array.from(document.querySelectorAll("[data-notif-footer]"));
    const toastContainer = document.getElementById("navChatToastContainer");

    if (!lists.length) {
        return;
    }

    const POLL_INTERVAL_MS = 25000;
    let notifications = [];
    let unreadCount = 0;
    let hasLoadedOnce = false;
    let knownIds = new Set();
    let pollTimer = null;
    let isFetching = false;

    const TYPE_META = {
        transaction_request: {
            icon: "bi-bag-check-fill",
            tone: "warning",
        },
        transaction_accepted: {
            icon: "bi-check-circle-fill",
            tone: "success",
        },
        transaction_declined: {
            icon: "bi-x-circle-fill",
            tone: "secondary",
        },
        transaction_completed: {
            icon: "bi-patch-check-fill",
            tone: "success",
        },
        transaction_available: {
            icon: "bi-bag-plus-fill",
            tone: "success",
        },
        transaction_item_completed: {
            icon: "bi-info-circle-fill",
            tone: "secondary",
        },
        transaction_cancelled: {
            icon: "bi-x-circle-fill",
            tone: "danger",
        },
        listing_approved: {
            icon: "bi-patch-check-fill",
            tone: "success",
        },
        listing_rejected: {
            icon: "bi-exclamation-circle-fill",
            tone: "danger",
        },
        forum_approved: {
            icon: "bi-megaphone-fill",
            tone: "success",
        },
        forum_rejected: {
            icon: "bi-exclamation-circle-fill",
            tone: "danger",
        },
        listing_comment: {
            icon: "bi-chat-left-text-fill",
            tone: "info",
        },
        listing_comment_reply: {
            icon: "bi-reply-fill",
            tone: "info",
        },
        forum_comment: {
            icon: "bi-chat-square-quote-fill",
            tone: "pup",
        },
        moderation_flagged: {
            icon: "bi-flag-fill",
            tone: "danger",
        },
        moderation_warning: {
            icon: "bi-exclamation-triangle-fill",
            tone: "warning",
        },
        moderation_listing_removed: {
            icon: "bi-trash3-fill",
            tone: "danger",
        },
        moderation_suspended: {
            icon: "bi-person-lock",
            tone: "danger",
        },
        moderation_restored: {
            icon: "bi-person-check-fill",
            tone: "success",
        },
    };

    function getMeta(type) {
        return TYPE_META[type] || { icon: "bi-bell-fill", tone: "pup" };
    }

    function updateBadges(nextCount, animatePop = false) {
        unreadCount = Math.max(0, Number(nextCount) || 0);
        const label = unreadCount > 99 ? "99+" : String(unreadCount);

        badges.forEach((badge) => {
            const prev = badge.textContent;
            badge.textContent = label;
            badge.classList.toggle("d-none", unreadCount <= 0);
            if (animatePop && unreadCount > 0 && prev !== label) {
                badge.classList.remove("nav-chat-badge-pop");
                void badge.offsetWidth;
                badge.classList.add("nav-chat-badge-pop");
            }
        });

        unreadPills.forEach((pill) => {
            pill.textContent = `${unreadCount} unread`;
            pill.classList.toggle("d-none", unreadCount <= 0);
        });

        markAllBtns.forEach((btn) => {
            btn.classList.toggle("d-none", unreadCount <= 0);
        });
    }

    function showNotificationToast(notif) {
        if (!toastContainer) {
            return;
        }
        const meta = getMeta(notif.type);
        const toast = document.createElement("div");
        toast.className = "pup-notif-toast";
        toast.setAttribute("role", "status");

        const iconWrap = document.createElement("span");
        iconWrap.className = `pup-notif-item__icon pup-notif-item__icon--${meta.tone}`;
        iconWrap.innerHTML = `<i class="bi ${meta.icon}" aria-hidden="true"></i>`;

        const content = document.createElement("div");
        content.className = "pup-notif-toast__body";
        const title = document.createElement("div");
        title.className = "pup-notif-toast__title";
        title.textContent = notif.title;
        const msg = document.createElement("div");
        msg.className = "pup-notif-toast__msg";
        msg.textContent = notif.message;
        content.append(title, msg);

        const closeBtn = document.createElement("button");
        closeBtn.type = "button";
        closeBtn.className = "btn-close btn-close-sm ms-1";
        closeBtn.setAttribute("aria-label", "Dismiss notification");

        toast.append(iconWrap, content, closeBtn);

        const dismiss = () => {
            toast.classList.remove("is-visible");
            window.setTimeout(() => toast.remove(), 220);
        };

        closeBtn.addEventListener("click", (e) => {
            e.stopPropagation();
            dismiss();
        });

        if (notif.linkUrl) {
            toast.style.cursor = "pointer";
            toast.addEventListener("click", () => {
                markAsRead(notif.notificationId, true);
                window.location.href = notif.linkUrl;
            });
        }

        toastContainer.append(toast);
        window.requestAnimationFrame(() => toast.classList.add("is-visible"));
        window.setTimeout(dismiss, 6500);
    }

    async function postNotificationAction(payload, keepalive = false) {
        const res = await fetch("api/notifications.php", {
            method: "POST",
            credentials: "same-origin",
            keepalive,
            headers: {
                "Content-Type": "application/json",
                "X-CSRF-Token": csrfToken,
            },
            body: JSON.stringify(payload),
        });
        if (keepalive) {
            return null;
        }
        const data = await res.json();
        if (!res.ok || !data.success) {
            throw new Error(data.message || "Notification update failed.");
        }
        return data;
    }

    async function markAsRead(notificationId, keepalive = false) {
        const target = notifications.find((n) => n.notificationId === notificationId);
        if (target && !target.isRead) {
            target.isRead = true;
            updateBadges(Math.max(0, unreadCount - 1));
            renderLists();
        }
        try {
            const data = await postNotificationAction(
                { action: "mark_read", notification_id: notificationId },
                keepalive
            );
            if (data && typeof data.unreadCount === "number") {
                updateBadges(data.unreadCount);
            }
        } catch (err) {
            console.error("Failed to mark notification read.", err);
        }
    }

    async function deleteNotification(notificationId) {
        notifications = notifications.filter((n) => n.notificationId !== notificationId);
        renderLists();
        try {
            const data = await postNotificationAction({
                action: "delete",
                notification_id: notificationId,
            });
            if (data && typeof data.unreadCount === "number") {
                updateBadges(data.unreadCount);
            }
        } catch (err) {
            console.error("Failed to delete notification.", err);
            await fetchNotifications();
        }
    }

    function createNotificationRow(notif) {
        const meta = getMeta(notif.type);
        const row = document.createElement("div");
        row.className = `pup-notif-item${notif.isRead ? "" : " is-unread"}`;
        row.dataset.notificationId = String(notif.notificationId);

        const mainBtn = document.createElement("button");
        mainBtn.type = "button";
        mainBtn.className = "pup-notif-item__main";

        const iconWrap = document.createElement("span");
        iconWrap.className = `pup-notif-item__icon pup-notif-item__icon--${meta.tone}`;
        iconWrap.innerHTML = `<i class="bi ${meta.icon}" aria-hidden="true"></i>`;

        const textWrap = document.createElement("div");
        textWrap.className = "pup-notif-item__body";

        const titleRow = document.createElement("div");
        titleRow.className = "pup-notif-item__title-row";
        const title = document.createElement("span");
        title.className = "pup-notif-item__title";
        title.textContent = notif.title;
        titleRow.append(title);
        if (!notif.isRead) {
            const dot = document.createElement("span");
            dot.className = "pup-notif-item__dot";
            dot.setAttribute("aria-label", "Unread");
            titleRow.append(dot);
        }

        const msg = document.createElement("div");
        msg.className = "pup-notif-item__message";
        msg.textContent = notif.message;

        const time = document.createElement("div");
        time.className = "pup-notif-item__time";
        time.textContent = notif.timeAgo || notif.createdAt;
        if (notif.createdAt) {
            time.title = notif.createdAt;
        }

        textWrap.append(titleRow, msg, time);
        mainBtn.append(iconWrap, textWrap);

        mainBtn.addEventListener("click", () => {
            if (!notif.isRead) {
                markAsRead(notif.notificationId, Boolean(notif.linkUrl));
            }
            if (notif.linkUrl) {
                window.location.href = notif.linkUrl;
            }
        });

        const removeBtn = document.createElement("button");
        removeBtn.type = "button";
        removeBtn.className = "pup-notif-item__dismiss";
        removeBtn.title = "Dismiss";
        removeBtn.setAttribute("aria-label", "Dismiss notification");
        removeBtn.innerHTML = '<i class="bi bi-x" aria-hidden="true"></i>';
        removeBtn.addEventListener("click", (e) => {
            e.preventDefault();
            e.stopPropagation();
            deleteNotification(notif.notificationId);
        });

        row.append(mainBtn, removeBtn);
        return row;
    }

    function renderLists() {
        const hasRead = notifications.some((n) => n.isRead);
        footers.forEach((footer) => footer.classList.toggle("d-none", !hasRead));

        lists.forEach((listEl) => {
            listEl.replaceChildren();
            if (!notifications.length) {
                const empty = document.createElement("div");
                empty.className = "pup-notif-empty";
                empty.innerHTML = `
                    <i class="bi bi-bell-slash" aria-hidden="true"></i>
                    <div class="fw-semibold">You're all caught up!</div>
                    <div class="small text-muted">Transaction requests, comments, and approval updates will appear here.</div>
                `;
                listEl.append(empty);
                return;
            }
            notifications.forEach((notif) => {
                listEl.append(createNotificationRow(notif));
            });
        });
    }

    async function fetchNotifications() {
        if (isFetching) {
            return;
        }
        isFetching = true;
        try {
            const res = await fetch("api/notifications.php?limit=25", {
                credentials: "same-origin",
                headers: { Accept: "application/json" },
            });
            if (!res.ok) {
                return;
            }
            const data = await res.json();
            if (!data || !data.success || !Array.isArray(data.notifications)) {
                return;
            }

            const incoming = data.notifications;
            if (hasLoadedOnce) {
                const brandNewUnread = incoming.filter(
                    (n) => !n.isRead && !knownIds.has(n.notificationId)
                );
                if (brandNewUnread.length > 0) {
                    brandNewUnread.slice(0, 2).forEach(showNotificationToast);
                }
            }

            notifications = incoming;
            knownIds = new Set(incoming.map((n) => n.notificationId));
            const animatePop = hasLoadedOnce && Number(data.unreadCount) > unreadCount;
            hasLoadedOnce = true;

            updateBadges(data.unreadCount, animatePop);
            renderLists();
        } catch (err) {
            console.error("Unable to fetch notifications.", err);
        } finally {
            isFetching = false;
        }
    }

    markAllBtns.forEach((btn) => {
        btn.addEventListener("click", async (e) => {
            e.preventDefault();
            e.stopPropagation();
            notifications.forEach((n) => {
                n.isRead = true;
            });
            updateBadges(0);
            renderLists();
            try {
                await postNotificationAction({ action: "mark_all_read" });
            } catch (err) {
                console.error("Failed to mark all notifications read.", err);
                await fetchNotifications();
            }
        });
    });

    clearReadBtns.forEach((btn) => {
        btn.addEventListener("click", async (e) => {
            e.preventDefault();
            e.stopPropagation();
            notifications = notifications.filter((n) => !n.isRead);
            renderLists();
            try {
                const data = await postNotificationAction({ action: "clear_read" });
                if (data && typeof data.unreadCount === "number") {
                    updateBadges(data.unreadCount);
                }
            } catch (err) {
                console.error("Failed to clear read notifications.", err);
                await fetchNotifications();
            }
        });
    });

    toggles.forEach((toggle) => {
        toggle.addEventListener("show.bs.dropdown", () => {
            fetchNotifications();
        });
    });

    document.addEventListener("visibilitychange", () => {
        if (document.visibilityState === "visible") {
            fetchNotifications();
        }
    });

    fetchNotifications();
    pollTimer = window.setInterval(() => {
        if (document.visibilityState === "visible") {
            fetchNotifications();
        }
    }, POLL_INTERVAL_MS);

    window.addEventListener("beforeunload", () => {
        if (pollTimer) {
            window.clearInterval(pollTimer);
        }
    });
})();
