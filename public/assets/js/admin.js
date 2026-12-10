(() => {
    const app = document.getElementById("adminPanelApp");
    if (!app) return;

    const csrfToken = app.dataset.csrfToken || "";
    const currentUserId = Number(app.dataset.currentUserId || 0);
    const apiUrl = "api/admin.php";

    const sectionTitles = {
        overview: "Dashboard Overview",
        approvals: "Listing Approvals",
        forum_approvals: "Forum Post Approvals",
        listings: "Listings Management",
        categories: "Categories Management",
        users: "Users & Accounts",
        transactions: "Transactions & Orders",
        inquiries: "Contact Inquiries",
    };

    const state = {
        activeSection: "overview",
        approvalsStatus: "pending",
        approvalsPage: 1,
        forumApprovalsStatus: "pending",
        forumApprovalsPage: 1,
        usersPage: 1,
        listingsPage: 1,
        transactionsPage: 1,
        inquiriesPage: 1,
        usersCache: [],
        listingsCache: [],
        approvalsCache: [],
        forumApprovalsCache: [],
    };

    const alertEl = document.getElementById("adminGlobalAlert");
    const sectionTitleEl = document.getElementById("adminSectionTitle");
    const sidebarEl = document.getElementById("adminSidebar");
    const userModal = new bootstrap.Modal(document.getElementById("adminUserModal"));
    const listingModal = new bootstrap.Modal(document.getElementById("adminListingModal"));

    function escapeHtml(value) {
        return String(value ?? "")
            .replace(/&/g, "&amp;")
            .replace(/</g, "&lt;")
            .replace(/>/g, "&gt;")
            .replace(/"/g, "&quot;")
            .replace(/'/g, "&#39;");
    }

    function formatCurrency(amount) {
        return "&#8369;" + Number(amount || 0).toLocaleString("en-PH", {
            minimumFractionDigits: 2,
            maximumFractionDigits: 2,
        });
    }

    function showAlert(message, type = "success") {
        if (!alertEl) return;
        alertEl.className = `alert alert-${type} alert-dismissible fade show`;
        alertEl.innerHTML = `${escapeHtml(message)}<button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>`;
        alertEl.classList.remove("d-none");
    }

    async function parseJsonResponse(res, fallbackMessage) {
        const rawText = await res.text();
        let json = null;
        try {
            json = rawText ? JSON.parse(rawText) : null;
        } catch {
            throw new Error(`Server returned an unexpected response (HTTP ${res.status}). Please try again.`);
        }
        if (!res.ok || !json || !json.success) {
            throw new Error((json && json.message) || fallbackMessage);
        }
        return json;
    }

    async function apiGet(params) {
        const query = new URLSearchParams(params).toString();
        const res = await fetch(`${apiUrl}?${query}`, { credentials: "same-origin" });
        return parseJsonResponse(res, "Request failed.");
    }

    async function apiPost(payload) {
        const res = await fetch(apiUrl, {
            method: "POST",
            credentials: "same-origin",
            headers: {
                "Content-Type": "application/json",
                "X-CSRF-Token": csrfToken,
            },
            body: JSON.stringify(payload),
        });
        return parseJsonResponse(res, "Action failed.");
    }

    function switchSection(section) {
        if (!sectionTitles[section]) return;
        state.activeSection = section;

        document.querySelectorAll("[data-admin-section]").forEach((btn) => {
            btn.classList.toggle("active", btn.dataset.adminSection === section);
        });
        document.querySelectorAll("[data-section-panel]").forEach((panel) => {
            panel.classList.toggle("d-none", panel.dataset.sectionPanel !== section);
        });
        if (sectionTitleEl) {
            sectionTitleEl.textContent = sectionTitles[section];
        }
        if (sidebarEl) {
            sidebarEl.classList.remove("open");
        }

        if (section === "overview") loadOverview();
        if (section === "approvals") loadApprovals();
        if (section === "forum_approvals") loadForumApprovals();
        if (section === "listings") loadListings();
        if (section === "categories") loadCategories();
        if (section === "users") loadUsers();
        if (section === "transactions") loadTransactions();
        if (section === "inquiries") loadInquiries();
    }

    function renderPagination(containerId, page, totalPages, total, onPageChange) {
        const container = document.getElementById(containerId);
        if (!container) return;
        if (total === 0) {
            container.innerHTML = `<span class="small text-muted">0 records</span>`;
            return;
        }
        container.innerHTML = `
            <div class="d-flex align-items-center justify-content-between flex-wrap gap-2">
                <span class="small text-muted">Showing page ${page} of ${totalPages} (${total} total)</span>
                <div class="btn-group btn-group-sm">
                    <button type="button" class="btn btn-outline-secondary" data-page-prev ${page <= 1 ? "disabled" : ""}>Previous</button>
                    <button type="button" class="btn btn-outline-secondary" data-page-next ${page >= totalPages ? "disabled" : ""}>Next</button>
                </div>
            </div>
        `;
        container.querySelector("[data-page-prev]")?.addEventListener("click", () => onPageChange(page - 1));
        container.querySelector("[data-page-next]")?.addEventListener("click", () => onPageChange(page + 1));
    }

    function approvalStatusBadgeHtml(status) {
        const key = String(status || "approved").toLowerCase();
        if (key === "pending") {
            return `<span class="badge text-bg-warning text-dark"><i class="bi bi-hourglass-split me-1"></i>Pending</span>`;
        }
        if (key === "rejected") {
            return `<span class="badge text-bg-danger"><i class="bi bi-x-circle me-1"></i>Rejected</span>`;
        }
        return `<span class="badge text-bg-success"><i class="bi bi-check-circle me-1"></i>Approved</span>`;
    }

    function updatePendingApprovalsIndicators(pendingCount, pendingForumCount = null) {
        const count = Number(pendingCount || 0);
        const badge = document.getElementById("adminPendingApprovalsBadge");
        if (badge) {
            badge.textContent = String(count);
            badge.classList.toggle("d-none", count <= 0);
        }
        const banner = document.getElementById("adminPendingApprovalBanner");
        const bannerTitle = document.getElementById("adminPendingApprovalBannerTitle");
        if (banner) {
            banner.classList.toggle("d-none", count <= 0);
        }
        if (bannerTitle) {
            bannerTitle.textContent = `${count} new listing${count === 1 ? "" : "s"} awaiting approval`;
        }

        if (pendingForumCount !== null) {
            const fCount = Number(pendingForumCount || 0);
            const fBadge = document.getElementById("adminPendingForumBadge");
            if (fBadge) {
                fBadge.textContent = String(fCount);
                fBadge.classList.toggle("d-none", fCount <= 0);
            }
            const fBanner = document.getElementById("adminPendingForumBanner");
            const fBannerTitle = document.getElementById("adminPendingForumBannerTitle");
            if (fBanner) {
                fBanner.classList.toggle("d-none", fCount <= 0);
            }
            if (fBannerTitle) {
                fBannerTitle.textContent = `${fCount} new forum post${fCount === 1 ? "" : "s"} awaiting approval`;
            }
        }
    }

    async function loadOverview() {
        try {
            const { stats, recent } = await apiGet({ resource: "overview" });
            const pendingListings = Number(stats.listings.pending || 0);
            const pendingForum = Number(stats.forum_posts?.pending || 0);
            const approvedListings = Number(stats.listings.approved ?? stats.listings.total ?? 0);

            document.getElementById("statUsersTotal").textContent = stats.users.total;
            document.getElementById("statUsersSub").textContent = `${stats.users.admins} admins · ${stats.users.students} students`;
            document.getElementById("statListingsTotal").textContent = approvedListings;
            document.getElementById("statListingsSub").innerHTML = `${pendingListings} pending · ${formatCurrency(stats.listings.total_value)}`;
            document.getElementById("statTxTotal").textContent = stats.transactions.total;
            document.getElementById("statTxSub").innerHTML = `${stats.transactions.completed} completed · ${formatCurrency(stats.transactions.completed_volume)}`;
            const pendingCount = pendingListings + pendingForum + Number(stats.moderation.pending_reports || 0) + Number(stats.moderation.pending_chat_flags || 0);
            document.getElementById("statPendingTotal").textContent = pendingCount;
            document.getElementById("statPendingSub").textContent = `${pendingListings} listings · ${pendingForum} forum · ${stats.moderation.pending_reports} reports · ${stats.moderation.pending_chat_flags} flags`;
            updatePendingApprovalsIndicators(pendingListings, pendingForum);

            const recentBody = document.getElementById("recentListingsBody");
            if (recentBody && recent && Array.isArray(recent.listings)) {
                if (!recent.listings.length) {
                    recentBody.innerHTML = `<tr><td colspan="4" class="text-muted text-center py-3">No listings yet.</td></tr>`;
                } else {
                    recentBody.innerHTML = recent.listings.map((item) => `
                        <tr>
                            <td>
                                <div class="fw-semibold">${escapeHtml(item.name)}</div>
                                <span class="small text-muted">${escapeHtml(item.category)}</span>
                            </td>
                            <td>${approvalStatusBadgeHtml(item.approval_status)}</td>
                            <td>${formatCurrency(item.price)}</td>
                            <td>@${escapeHtml(item.seller_username)}</td>
                        </tr>
                    `).join("");
                }
            }
        } catch (err) {
            showAlert(err.message, "danger");
        }
    }

    function renderApprovalCard(item) {
        const gallery = Array.isArray(item.images) && item.images.length
            ? item.images
            : [item.image_path || "images/no-image.jpg"];
        const primaryImg = gallery[0];
        const status = String(item.approval_status || "pending");
        const thumbsHtml = gallery.length > 1
            ? `<div class="admin-approval-thumbs mt-2">${gallery.map((src, idx) => `
                <button type="button"
                        class="admin-approval-thumb${idx === 0 ? " is-active" : ""}"
                        data-approval-thumb="${item.listing_id}"
                        data-thumb-src="${escapeHtml(src)}"
                        aria-label="Preview photo ${idx + 1}">
                    <img src="${escapeHtml(src)}" alt="">
                </button>`).join("")}</div>`
            : "";

        const reviewedMeta = item.reviewed_at_formatted
            ? `<div class="small text-muted mt-1">Last reviewed ${escapeHtml(item.reviewed_at_formatted)}${item.reviewer_username ? ` by @${escapeHtml(item.reviewer_username)}` : ""}</div>`
            : "";

        return `
            <article class="admin-approval-card" data-approval-card="${item.listing_id}">
                <div class="admin-approval-media">
                    <a href="${escapeHtml(primaryImg)}" target="_blank" rel="noopener noreferrer" class="admin-approval-main-link" data-approval-main-link="${item.listing_id}" title="Open full photo in new tab">
                        <img src="${escapeHtml(primaryImg)}" alt="${escapeHtml(item.name)}" class="admin-approval-main-img" data-approval-main-img="${item.listing_id}">
                        <span class="admin-approval-photo-count"><i class="bi bi-images"></i> ${gallery.length} photo${gallery.length === 1 ? "" : "s"}</span>
                    </a>
                    ${thumbsHtml}
                </div>
                <div class="admin-approval-body">
                    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-2">
                        <div>
                            <div class="d-flex flex-wrap align-items-center gap-2">
                                <span class="text-muted small fw-semibold">#${item.listing_id}</span>
                                <h3 class="h6 fw-bold mb-0">${escapeHtml(item.name)}</h3>
                                ${approvalStatusBadgeHtml(status)}
                            </div>
                            <div class="small text-muted mt-1">
                                Submitted by <strong>${escapeHtml(item.seller_name || "")}</strong> (@${escapeHtml(item.seller_username || "")})
                                ${item.created_at_formatted ? ` &middot; ${escapeHtml(item.created_at_formatted)}` : ""}
                            </div>
                        </div>
                        <div class="fs-6 fw-bold text-pup">${formatCurrency(item.price)}</div>
                    </div>

                    <div class="d-flex flex-wrap gap-1 mb-2">
                        <span class="badge text-bg-light border">${escapeHtml(item.category)}</span>
                        <span class="badge text-bg-light border">${escapeHtml(item.transaction_type)}</span>
                        <span class="badge text-bg-light border">${escapeHtml(item.item_condition)}</span>
                    </div>

                    <p class="small mb-2 admin-approval-desc">${escapeHtml(item.description)}</p>
                    ${reviewedMeta}

                    <div class="admin-approval-controls mt-3 pt-3 border-top">
                        <div class="mb-2">
                            <label class="form-label small fw-semibold mb-1" for="approvalNote${item.listing_id}">
                                Review / Rejection Note <span class="text-muted fw-normal">(shown to seller if rejected)</span>
                            </label>
                            <input type="text"
                                   class="form-control form-control-sm"
                                   id="approvalNote${item.listing_id}"
                                   data-approval-note="${item.listing_id}"
                                   maxlength="500"
                                   value="${escapeHtml(item.approval_note || "")}"
                                   placeholder="e.g. Blurry photos, unclear price, or prohibited item...">
                        </div>
                        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
                            <div class="d-flex flex-wrap gap-2">
                                ${status !== "approved"
                                    ? `<button type="button" class="btn btn-sm btn-success fw-semibold" data-approve-listing="${item.listing_id}">
                                           <i class="bi bi-check-lg me-1"></i> Approve &amp; Publish
                                       </button>`
                                    : ""}
                                ${status !== "rejected"
                                    ? `<button type="button" class="btn btn-sm btn-outline-danger fw-semibold" data-reject-listing="${item.listing_id}">
                                           <i class="bi bi-x-lg me-1"></i> Reject
                                       </button>`
                                    : ""}
                            </div>
                            <button type="button" class="btn btn-sm btn-outline-secondary" data-delete-approval-listing="${item.listing_id}" title="Delete listing permanently">
                                <i class="bi bi-trash"></i> Delete
                            </button>
                        </div>
                    </div>
                </div>
            </article>
        `;
    }

    async function loadApprovals() {
        const search = document.getElementById("approvalSearchInput")?.value.trim() || "";
        const category = document.getElementById("approvalCategoryFilter")?.value || "all";
        const container = document.getElementById("adminApprovalsList");
        if (!container) return;

        try {
            const { data } = await apiGet({
                resource: "listings",
                search,
                category,
                approval_status: state.approvalsStatus,
                page: state.approvalsPage,
            });
            state.approvalsCache = data.items || [];
            if (!state.approvalsCache.length) {
                const emptyMsg = state.approvalsStatus === "pending"
                    ? "All caught up! There are no pending listings awaiting approval."
                    : "No listings found in this view.";
                container.innerHTML = `
                    <div class="text-center py-5 text-muted">
                        <i class="bi bi-patch-check fs-1 d-block mb-2 text-success"></i>
                        <div class="fw-semibold">${escapeHtml(emptyMsg)}</div>
                    </div>
                `;
            } else {
                container.innerHTML = `<div class="admin-approvals-stack">${state.approvalsCache.map(renderApprovalCard).join("")}</div>`;
            }
            renderPagination("adminApprovalsPagination", data.page, data.total_pages, data.total, (nextPage) => {
                state.approvalsPage = nextPage;
                loadApprovals();
            });
        } catch (err) {
            showAlert(err.message, "danger");
        }
    }

    async function handleApprovalDecision(listingId, action, noteValue = "", skipEmptyNoteConfirm = false) {
        const note = String(noteValue || "").trim();
        if (action === "reject" && note === "" && !skipEmptyNoteConfirm) {
            const confirmed = await window.IskoFindsDialog.confirm({
                title: "Reject Without Reason?",
                message: `Reject listing #${listingId} without a reason note?`,
                detail: "Adding a brief reason helps the seller fix and resubmit their listing.",
                confirmText: "Reject Anyway",
                variant: "warning",
                icon: "bi-exclamation-triangle-fill",
            });
            if (!confirmed) {
                return;
            }
        }
        try {
            const res = await apiPost({
                resource: "listings",
                action,
                listing_id: listingId,
                approval_note: note,
            });
            showAlert(res.message, "success");
            if (state.activeSection === "approvals") {
                loadApprovals();
            }
            if (state.activeSection === "listings") {
                loadListings();
            }
            loadOverview();
        } catch (err) {
            showAlert(err.message, "danger");
        }
    }

    function forumTxLabel(txType) {
        return {
            Selling: "Looking to Buy",
            Trading: "Looking to Trade",
            Renting: "Looking to Rent",
            Borrowing: "Looking to Borrow",
        }[txType] || txType;
    }

    function renderForumApprovalCard(post) {
        const status = String(post.approval_status || "pending");
        const budgetText = post.budget !== null && post.budget !== undefined
            ? `Budget: up to ${formatCurrency(post.budget)}`
            : "No max budget";
        const reviewedMeta = post.reviewed_at_formatted
            ? `<div class="small text-muted mt-1">Last reviewed ${escapeHtml(post.reviewed_at_formatted)}${post.reviewer_username ? ` by @${escapeHtml(post.reviewer_username)}` : ""}</div>`
            : "";

        return `
            <article class="admin-forum-approval-card" data-forum-approval-card="${post.post_id}">
                <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-2">
                    <div>
                        <div class="d-flex flex-wrap align-items-center gap-2">
                            <span class="text-muted small fw-semibold">#${post.post_id}</span>
                            <h3 class="h6 fw-bold mb-0">${escapeHtml(post.title)}</h3>
                            ${approvalStatusBadgeHtml(status)}
                        </div>
                        <div class="small text-muted mt-1">
                            Submitted by <strong>${escapeHtml(post.author_name || "")}</strong> (@${escapeHtml(post.author_username || "")})
                            ${post.created_at_formatted ? ` &middot; ${escapeHtml(post.created_at_formatted)}` : ""}
                        </div>
                    </div>
                    <div class="small fw-bold text-pup">${budgetText}</div>
                </div>

                <div class="d-flex flex-wrap gap-1 mb-2">
                    <span class="badge text-bg-light border">${escapeHtml(post.category)}</span>
                    <span class="badge text-bg-light border">${escapeHtml(forumTxLabel(post.transaction_type))}</span>
                    <span class="badge text-bg-light border text-capitalize">${escapeHtml(post.status || "open")}</span>
                </div>

                <p class="small mb-2 admin-approval-desc">${escapeHtml(post.body)}</p>
                ${reviewedMeta}

                <div class="admin-approval-controls mt-3 pt-3 border-top">
                    <div class="mb-2">
                        <label class="form-label small fw-semibold mb-1" for="forumApprovalNote${post.post_id}">
                            Review / Rejection Note <span class="text-muted fw-normal">(shown to author if rejected)</span>
                        </label>
                        <input type="text"
                               class="form-control form-control-sm"
                               id="forumApprovalNote${post.post_id}"
                               data-forum-approval-note="${post.post_id}"
                               maxlength="500"
                               value="${escapeHtml(post.approval_note || "")}"
                               placeholder="e.g. Off-topic request, prohibited item, or unclear details...">
                    </div>
                    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
                        <div class="d-flex flex-wrap gap-2">
                            ${status !== "approved"
                                ? `<button type="button" class="btn btn-sm btn-success fw-semibold" data-approve-forum-post="${post.post_id}">
                                       <i class="bi bi-check-lg me-1"></i> Approve &amp; Publish
                                   </button>`
                                : ""}
                            ${status !== "rejected"
                                ? `<button type="button" class="btn btn-sm btn-outline-danger fw-semibold" data-reject-forum-post="${post.post_id}">
                                       <i class="bi bi-x-lg me-1"></i> Reject
                                   </button>`
                                : ""}
                        </div>
                        <button type="button" class="btn btn-sm btn-outline-secondary" data-delete-forum-post="${post.post_id}" title="Delete forum post permanently">
                            <i class="bi bi-trash"></i> Delete
                        </button>
                    </div>
                </div>
            </article>
        `;
    }

    async function loadForumApprovals() {
        const search = document.getElementById("forumApprovalSearchInput")?.value.trim() || "";
        const category = document.getElementById("forumApprovalCategoryFilter")?.value || "all";
        const container = document.getElementById("adminForumApprovalsList");
        if (!container) return;

        try {
            const { data } = await apiGet({
                resource: "forum_posts",
                search,
                category,
                approval_status: state.forumApprovalsStatus,
                page: state.forumApprovalsPage,
            });
            state.forumApprovalsCache = data.items || [];
            if (!state.forumApprovalsCache.length) {
                const emptyMsg = state.forumApprovalsStatus === "pending"
                    ? "All caught up! There are no pending forum posts awaiting approval."
                    : "No forum posts found in this view.";
                container.innerHTML = `
                    <div class="text-center py-5 text-muted">
                        <i class="bi bi-megaphone fs-1 d-block mb-2 text-success"></i>
                        <div class="fw-semibold">${escapeHtml(emptyMsg)}</div>
                    </div>
                `;
            } else {
                container.innerHTML = `<div class="admin-approvals-stack">${state.forumApprovalsCache.map(renderForumApprovalCard).join("")}</div>`;
            }
            renderPagination("adminForumApprovalsPagination", data.page, data.total_pages, data.total, (nextPage) => {
                state.forumApprovalsPage = nextPage;
                loadForumApprovals();
            });
        } catch (err) {
            showAlert(err.message, "danger");
        }
    }

    async function handleForumApprovalDecision(postId, action, noteValue = "") {
        const note = String(noteValue || "").trim();
        if (action === "reject" && note === "") {
            const confirmed = await window.IskoFindsDialog.confirm({
                title: "Reject Without Reason?",
                message: `Reject forum post #${postId} without a reason note?`,
                detail: "Adding a brief reason helps the author fix and resubmit their request.",
                confirmText: "Reject Anyway",
                variant: "warning",
                icon: "bi-exclamation-triangle-fill",
            });
            if (!confirmed) {
                return;
            }
        }
        try {
            const res = await apiPost({
                resource: "forum_posts",
                action,
                post_id: postId,
                approval_note: note,
            });
            showAlert(res.message, "success");
            loadForumApprovals();
            loadOverview();
        } catch (err) {
            showAlert(err.message, "danger");
        }
    }

    async function loadListings() {
        const search = document.getElementById("listingSearchInput")?.value.trim() || "";
        const approval_status = document.getElementById("listingApprovalFilter")?.value || "all";
        const category = document.getElementById("listingCategoryFilter")?.value || "all";
        const transaction_type = document.getElementById("listingTypeFilter")?.value || "all";

        try {
            const { data } = await apiGet({
                resource: "listings",
                search,
                approval_status,
                category,
                transaction_type,
                page: state.listingsPage,
            });
            state.listingsCache = data.items || [];
            const tbody = document.getElementById("adminListingsBody");
            if (!state.listingsCache.length) {
                tbody.innerHTML = `<tr><td colspan="8" class="text-center text-muted py-4">No listings found.</td></tr>`;
            } else {
                tbody.innerHTML = state.listingsCache.map((item) => {
                    const status = String(item.approval_status || "approved");
                    return `
                    <tr>
                        <td class="text-muted">#${item.listing_id}</td>
                        <td>
                            <div class="fw-semibold">${escapeHtml(item.name)}</div>
                            <div class="text-muted text-truncate" style="max-width: 220px;">${escapeHtml(item.description)}</div>
                        </td>
                        <td><span class="badge text-bg-light border">${escapeHtml(item.category)}</span></td>
                        <td>${escapeHtml(item.transaction_type)} <span class="text-muted">(${escapeHtml(item.item_condition)})</span></td>
                        <td class="fw-semibold">${formatCurrency(item.price)}</td>
                        <td>@${escapeHtml(item.seller_username)}</td>
                        <td>${approvalStatusBadgeHtml(status)}</td>
                        <td class="text-end text-nowrap">
                            ${status !== "approved"
                                ? `<button type="button" class="btn btn-sm btn-outline-success me-1" data-quick-approve="${item.listing_id}" title="Approve Listing">
                                       <i class="bi bi-check-lg"></i>
                                   </button>`
                                : ""}
                            ${status === "pending"
                                ? `<button type="button" class="btn btn-sm btn-outline-warning me-1" data-quick-reject="${item.listing_id}" title="Reject Listing">
                                       <i class="bi bi-x-lg"></i>
                                   </button>`
                                : ""}
                            <button type="button" class="btn btn-sm btn-outline-primary me-1" data-edit-listing="${item.listing_id}" title="Edit">
                                <i class="bi bi-pencil-square"></i>
                            </button>
                            <button type="button" class="btn btn-sm btn-outline-danger" data-delete-listing="${item.listing_id}" title="Delete">
                                <i class="bi bi-trash"></i>
                            </button>
                        </td>
                    </tr>
                `;
                }).join("");
            }
            renderPagination("adminListingsPagination", data.page, data.total_pages, data.total, (nextPage) => {
                state.listingsPage = nextPage;
                loadListings();
            });
        } catch (err) {
            showAlert(err.message, "danger");
        }
    }

    async function loadCategories() {
        try {
            const { categories } = await apiGet({ resource: "categories" });
            const tbody = document.getElementById("adminCategoriesBody");
            if (!categories.length) {
                tbody.innerHTML = `<tr><td colspan="4" class="text-center text-muted py-4">No categories found.</td></tr>`;
                return;
            }
            tbody.innerHTML = categories.map((cat) => `
                <tr>
                    <td class="fw-semibold">${escapeHtml(cat.category)}</td>
                    <td><span class="badge text-bg-dark">${cat.listing_count}</span></td>
                    <td>${formatCurrency(cat.avg_price)}</td>
                    <td>${formatCurrency(cat.total_value)}</td>
                </tr>
            `).join("");
        } catch (err) {
            showAlert(err.message, "danger");
        }
    }

    async function loadUsers() {
        const search = document.getElementById("userSearchInput")?.value.trim() || "";
        const role = document.getElementById("userRoleFilter")?.value || "all";

        try {
            const { data } = await apiGet({
                resource: "users",
                search,
                role,
                page: state.usersPage,
            });
            state.usersCache = data.items || [];
            const tbody = document.getElementById("adminUsersBody");
            if (!state.usersCache.length) {
                tbody.innerHTML = `<tr><td colspan="6" class="text-center text-muted py-4">No user accounts found.</td></tr>`;
            } else {
                tbody.innerHTML = state.usersCache.map((u) => `
                    <tr>
                        <td class="text-muted">#${u.user_id}</td>
                        <td class="fw-semibold">${escapeHtml(u.full_name)}</td>
                        <td>
                            <div>${escapeHtml(u.email)}</div>
                            <small class="text-muted">@${escapeHtml(u.username)}</small>
                        </td>
                        <td>${escapeHtml(u.course_year || [u.course, u.year_level].filter(Boolean).join(" · ") || "—")}</td>
                        <td>
                            ${u.is_admin
                                ? `<span class="badge text-bg-warning text-dark">Admin</span>`
                                : `<span class="badge text-bg-light border">Student</span>`}
                        </td>
                        <td class="text-end text-nowrap">
                            <button type="button" class="btn btn-sm btn-outline-primary me-1" data-edit-user="${u.user_id}" title="Edit">
                                <i class="bi bi-pencil-square"></i>
                            </button>
                            <button type="button" class="btn btn-sm btn-outline-danger" data-delete-user="${u.user_id}" ${Number(u.user_id) === currentUserId ? "disabled" : ""} title="Delete">
                                <i class="bi bi-trash"></i>
                            </button>
                        </td>
                    </tr>
                `).join("");
            }
            renderPagination("adminUsersPagination", data.page, data.total_pages, data.total, (nextPage) => {
                state.usersPage = nextPage;
                loadUsers();
            });
        } catch (err) {
            showAlert(err.message, "danger");
        }
    }

    async function loadTransactions() {
        const search = document.getElementById("txSearchInput")?.value.trim() || "";
        const status = document.getElementById("txStatusFilter")?.value || "all";

        try {
            const { data } = await apiGet({
                resource: "transactions",
                search,
                status,
                page: state.transactionsPage,
            });
            const items = data.items || [];
            const tbody = document.getElementById("adminTransactionsBody");
            if (!items.length) {
                tbody.innerHTML = `<tr><td colspan="7" class="text-center text-muted py-4">No transactions found.</td></tr>`;
            } else {
                const statuses = ["pending", "accepted", "declined", "completed", "cancelled"];
                tbody.innerHTML = items.map((tx) => `
                    <tr>
                        <td class="text-muted">#${tx.transaction_id}</td>
                        <td>
                            <div class="fw-semibold">${escapeHtml(tx.listing_name_snapshot)}</div>
                            <small class="text-muted">${escapeHtml(tx.transaction_type)}</small>
                        </td>
                        <td>@${escapeHtml(tx.buyer_username_snapshot)}</td>
                        <td>@${escapeHtml(tx.seller_username_snapshot)}</td>
                        <td class="fw-semibold">${formatCurrency(tx.price_snapshot)}</td>
                        <td>
                            <select class="form-select form-select-sm" data-tx-status="${tx.transaction_id}" style="min-width: 125px;">
                                ${statuses.map((s) => `<option value="${s}" ${tx.status === s ? "selected" : ""}>${s.charAt(0).toUpperCase() + s.slice(1)}</option>`).join("")}
                            </select>
                        </td>
                        <td class="text-end">
                            <button type="button" class="btn btn-sm btn-outline-danger" data-delete-tx="${tx.transaction_id}" title="Delete">
                                <i class="bi bi-trash"></i>
                            </button>
                        </td>
                    </tr>
                `).join("");
            }
            renderPagination("adminTransactionsPagination", data.page, data.total_pages, data.total, (nextPage) => {
                state.transactionsPage = nextPage;
                loadTransactions();
            });
        } catch (err) {
            showAlert(err.message, "danger");
        }
    }

    async function loadInquiries() {
        const search = document.getElementById("inquirySearchInput")?.value.trim() || "";
        try {
            const { data } = await apiGet({
                resource: "inquiries",
                search,
                page: state.inquiriesPage,
            });
            const items = data.items || [];
            const tbody = document.getElementById("adminInquiriesBody");
            if (!items.length) {
                tbody.innerHTML = `<tr><td colspan="6" class="text-center text-muted py-4">No contact inquiries found.</td></tr>`;
            } else {
                tbody.innerHTML = items.map((inq) => `
                    <tr>
                        <td class="text-muted">#${inq.inquiry_id}</td>
                        <td>
                            <div class="fw-semibold">${escapeHtml(inq.name)}</div>
                            <small class="text-muted">${escapeHtml(inq.email)}</small>
                        </td>
                        <td class="fw-semibold">${escapeHtml(inq.subject)}</td>
                        <td style="max-width: 300px;">${escapeHtml(inq.message)}</td>
                        <td class="text-muted text-nowrap">${escapeHtml(String(inq.submitted_at || ""))}</td>
                        <td class="text-end">
                            <button type="button" class="btn btn-sm btn-outline-danger" data-delete-inquiry="${inq.inquiry_id}" title="Delete">
                                <i class="bi bi-trash"></i>
                            </button>
                        </td>
                    </tr>
                `).join("");
            }
            renderPagination("adminInquiriesPagination", data.page, data.total_pages, data.total, (nextPage) => {
                state.inquiriesPage = nextPage;
                loadInquiries();
            });
        } catch (err) {
            showAlert(err.message, "danger");
        }
    }

    // Navigation & Sidebar
    document.querySelectorAll("[data-admin-section]").forEach((btn) => {
        btn.addEventListener("click", () => switchSection(btn.dataset.adminSection));
    });
    document.querySelectorAll("[data-jump-section]").forEach((btn) => {
        btn.addEventListener("click", () => switchSection(btn.dataset.jumpSection));
    });
    document.getElementById("adminSidebarToggle")?.addEventListener("click", () => {
        sidebarEl?.classList.toggle("open");
    });

    // Search & Filter listeners
    document.getElementById("approvalStatusTabs")?.addEventListener("click", (e) => {
        const btn = e.target.closest("[data-approval-tab]");
        if (!btn) return;
        state.approvalsStatus = btn.dataset.approvalTab || "pending";
        state.approvalsPage = 1;
        document.querySelectorAll("#approvalStatusTabs [data-approval-tab]").forEach((tab) => {
            const isActive = tab.dataset.approvalTab === state.approvalsStatus;
            tab.classList.toggle("active", isActive);
            tab.classList.toggle("btn-pup", isActive);
            tab.classList.toggle("btn-outline-secondary", !isActive);
        });
        loadApprovals();
    });
    ["approvalSearchInput", "approvalCategoryFilter"].forEach((id) => {
        document.getElementById(id)?.addEventListener("input", () => {
            state.approvalsPage = 1;
            loadApprovals();
        });
    });
    document.getElementById("refreshApprovalsBtn")?.addEventListener("click", () => {
        loadApprovals();
        loadOverview();
    });

    document.getElementById("forumApprovalStatusTabs")?.addEventListener("click", (e) => {
        const btn = e.target.closest("[data-forum-approval-tab]");
        if (!btn) return;
        state.forumApprovalsStatus = btn.dataset.forumApprovalTab || "pending";
        state.forumApprovalsPage = 1;
        document.querySelectorAll("#forumApprovalStatusTabs [data-forum-approval-tab]").forEach((tab) => {
            const isActive = tab.dataset.forumApprovalTab === state.forumApprovalsStatus;
            tab.classList.toggle("active", isActive);
            tab.classList.toggle("btn-pup", isActive);
            tab.classList.toggle("btn-outline-secondary", !isActive);
        });
        loadForumApprovals();
    });
    ["forumApprovalSearchInput", "forumApprovalCategoryFilter"].forEach((id) => {
        document.getElementById(id)?.addEventListener("input", () => {
            state.forumApprovalsPage = 1;
            loadForumApprovals();
        });
    });
    document.getElementById("refreshForumApprovalsBtn")?.addEventListener("click", () => {
        loadForumApprovals();
        loadOverview();
    });

    document.getElementById("adminForumApprovalsList")?.addEventListener("click", async (e) => {
        const approveBtn = e.target.closest("[data-approve-forum-post]");
        if (approveBtn) {
            const pid = Number(approveBtn.dataset.approveForumPost);
            const noteInput = document.querySelector(`[data-forum-approval-note="${pid}"]`);
            approveBtn.disabled = true;
            await handleForumApprovalDecision(pid, "approve", noteInput ? noteInput.value : "");
            approveBtn.disabled = false;
            return;
        }

        const rejectBtn = e.target.closest("[data-reject-forum-post]");
        if (rejectBtn) {
            const pid = Number(rejectBtn.dataset.rejectForumPost);
            const noteInput = document.querySelector(`[data-forum-approval-note="${pid}"]`);
            rejectBtn.disabled = true;
            await handleForumApprovalDecision(pid, "reject", noteInput ? noteInput.value : "");
            rejectBtn.disabled = false;
            return;
        }

        const deleteBtn = e.target.closest("[data-delete-forum-post]");
        if (deleteBtn) {
            const pid = Number(deleteBtn.dataset.deleteForumPost);
            const confirmed = await window.IskoFindsDialog.confirm({
                title: "Delete Forum Post",
                message: `Permanently delete forum post #${pid}?`,
                detail: "All offers and comments on this post will also be removed.",
                confirmText: "Delete Post",
                variant: "danger",
                icon: "bi-trash3-fill",
            });
            if (!confirmed) return;
            deleteBtn.disabled = true;
            try {
                const res = await apiPost({ resource: "forum_posts", action: "delete", post_id: pid });
                showAlert(res.message, "success");
                loadForumApprovals();
                loadOverview();
            } catch (err) {
                showAlert(err.message, "danger");
                deleteBtn.disabled = false;
            }
        }
    });

    document.getElementById("adminApprovalsList")?.addEventListener("click", async (e) => {
        const thumbBtn = e.target.closest("[data-approval-thumb]");
        if (thumbBtn) {
            const lid = thumbBtn.dataset.approvalThumb;
            const src = thumbBtn.dataset.thumbSrc;
            const mainImg = document.querySelector(`[data-approval-main-img="${lid}"]`);
            const mainLink = document.querySelector(`[data-approval-main-link="${lid}"]`);
            if (mainImg && src) mainImg.src = src;
            if (mainLink && src) mainLink.href = src;
            thumbBtn.closest(".admin-approval-thumbs")?.querySelectorAll("[data-approval-thumb]").forEach((b) => {
                b.classList.toggle("is-active", b === thumbBtn);
            });
            return;
        }

        const approveBtn = e.target.closest("[data-approve-listing]");
        if (approveBtn) {
            const lid = Number(approveBtn.dataset.approveListing);
            const noteInput = document.querySelector(`[data-approval-note="${lid}"]`);
            approveBtn.disabled = true;
            await handleApprovalDecision(lid, "approve", noteInput ? noteInput.value : "");
            approveBtn.disabled = false;
            return;
        }

        const rejectBtn = e.target.closest("[data-reject-listing]");
        if (rejectBtn) {
            const lid = Number(rejectBtn.dataset.rejectListing);
            const noteInput = document.querySelector(`[data-approval-note="${lid}"]`);
            rejectBtn.disabled = true;
            await handleApprovalDecision(lid, "reject", noteInput ? noteInput.value : "");
            rejectBtn.disabled = false;
            return;
        }

        const deleteBtn = e.target.closest("[data-delete-approval-listing]");
        if (deleteBtn) {
            const lid = Number(deleteBtn.dataset.deleteApprovalListing);
            const confirmed = await window.IskoFindsDialog.confirm({
                title: "Delete Listing",
                message: `Permanently delete listing #${lid}?`,
                detail: "This cannot be undone.",
                confirmText: "Delete Listing",
                variant: "danger",
                icon: "bi-trash3-fill",
            });
            if (!confirmed) return;
            deleteBtn.disabled = true;
            try {
                const res = await apiPost({ resource: "listings", action: "delete", listing_id: lid });
                showAlert(res.message, "success");
                loadApprovals();
                loadOverview();
            } catch (err) {
                showAlert(err.message, "danger");
                deleteBtn.disabled = false;
            }
        }
    });

    ["listingSearchInput", "listingApprovalFilter", "listingCategoryFilter", "listingTypeFilter"].forEach((id) => {
        document.getElementById(id)?.addEventListener("input", () => {
            state.listingsPage = 1;
            loadListings();
        });
    });
    ["userSearchInput", "userRoleFilter"].forEach((id) => {
        document.getElementById(id)?.addEventListener("input", () => {
            state.usersPage = 1;
            loadUsers();
        });
    });
    ["txSearchInput", "txStatusFilter"].forEach((id) => {
        document.getElementById(id)?.addEventListener("input", () => {
            state.transactionsPage = 1;
            loadTransactions();
        });
    });
    document.getElementById("inquirySearchInput")?.addEventListener("input", () => {
        state.inquiriesPage = 1;
        loadInquiries();
    });

    function setUserYearLevelValue(value) {
        const select = document.getElementById("userFormYearLevel");
        if (!select) return;
        select.querySelectorAll("option[data-custom-year-level]").forEach((opt) => opt.remove());
        const normalized = String(value || "").trim();
        if (normalized && !Array.from(select.options).some((opt) => opt.value === normalized)) {
            const customOpt = document.createElement("option");
            customOpt.value = normalized;
            customOpt.textContent = normalized;
            customOpt.dataset.customYearLevel = "1";
            select.appendChild(customOpt);
        }
        select.value = normalized;
    }

    const PUP_EMAIL_PATTERN = /^[^\s@]+@iskolarngbayan\.pup\.edu\.ph$/i;

    function clearUserFormError() {
        const errEl = document.getElementById("userFormError");
        if (errEl) {
            errEl.textContent = "";
            errEl.classList.add("d-none");
        }
        document.getElementById("userFormEmail")?.classList.remove("is-invalid");
    }

    function showUserFormError(message, highlightEmail = false) {
        const errEl = document.getElementById("userFormError");
        if (errEl) {
            errEl.textContent = message;
            errEl.classList.remove("d-none");
        } else {
            showAlert(message, "danger");
        }
        if (highlightEmail) {
            const emailInput = document.getElementById("userFormEmail");
            if (emailInput) {
                emailInput.classList.add("is-invalid");
                emailInput.focus();
            }
        }
    }

    document.getElementById("userFormEmail")?.addEventListener("input", () => {
        document.getElementById("userFormEmail")?.classList.remove("is-invalid");
        const errEl = document.getElementById("userFormError");
        if (errEl && !errEl.classList.contains("d-none")) {
            errEl.classList.add("d-none");
        }
    });

    function setUserCourseValue(value) {
        const select = document.getElementById("userFormCourse");
        if (!select) return;
        const normalized = String(value || "").trim();
        select.querySelectorAll("option[data-legacy-course]").forEach((opt) => opt.remove());
        if (normalized !== "" && !Array.from(select.options).some((opt) => opt.value === normalized)) {
            const legacyOpt = document.createElement("option");
            legacyOpt.value = normalized;
            legacyOpt.textContent = normalized;
            legacyOpt.dataset.legacyCourse = "true";
            select.appendChild(legacyOpt);
        }
        select.value = normalized;
    }

    // User Modal & CRUD
    document.getElementById("addUserBtn")?.addEventListener("click", () => {
        clearUserFormError();
        document.getElementById("adminUserModalTitle").textContent = "Add User Account";
        document.getElementById("userFormId").value = "";
        document.getElementById("userFormFullName").value = "";
        document.getElementById("userFormEmail").value = "";
        document.getElementById("userFormUsername").value = "";
        setUserCourseValue("");
        setUserYearLevelValue("");
        document.getElementById("userFormContact").value = "";
        document.getElementById("userFormPassword").value = "";
        document.getElementById("userFormPassword").required = true;
        document.getElementById("userPasswordHint").textContent = "(required, min. 6 chars)";
        document.getElementById("userFormIsAdmin").checked = false;
        userModal.show();
    });

    document.getElementById("adminUsersBody")?.addEventListener("click", async (e) => {
        const editBtn = e.target.closest("[data-edit-user]");
        if (editBtn) {
            const id = Number(editBtn.dataset.editUser);
            const user = state.usersCache.find((u) => Number(u.user_id) === id);
            if (!user) return;
            clearUserFormError();
            document.getElementById("adminUserModalTitle").textContent = `Edit User #${id}`;
            document.getElementById("userFormId").value = String(id);
            document.getElementById("userFormFullName").value = user.full_name || "";
            document.getElementById("userFormEmail").value = user.email || "";
            document.getElementById("userFormUsername").value = user.username || "";
            setUserCourseValue(user.course || "");
            setUserYearLevelValue(user.year_level || "");
            document.getElementById("userFormContact").value = user.contact_info || "";
            document.getElementById("userFormPassword").value = "";
            document.getElementById("userFormPassword").required = false;
            document.getElementById("userPasswordHint").textContent = "(leave blank to keep current)";
            document.getElementById("userFormIsAdmin").checked = Boolean(user.is_admin);
            userModal.show();
            return;
        }

        const deleteBtn = e.target.closest("[data-delete-user]");
        if (deleteBtn) {
            const id = Number(deleteBtn.dataset.deleteUser);
            const confirmed = await window.IskoFindsDialog.confirm({
                title: "Delete User Account",
                message: `Delete user #${id}?`,
                detail: "This will also permanently remove their listings.",
                confirmText: "Delete User",
                variant: "danger",
                icon: "bi-person-x-fill",
            });
            if (!confirmed) return;
            try {
                const res = await apiPost({ resource: "users", action: "delete", user_id: id });
                showAlert(res.message, "success");
                loadUsers();
                loadOverview();
            } catch (err) {
                showAlert(err.message, "danger");
            }
        }
    });

    document.getElementById("adminUserForm")?.addEventListener("submit", async (e) => {
        e.preventDefault();
        clearUserFormError();
        const userId = document.getElementById("userFormId").value;
        const email = document.getElementById("userFormEmail").value.trim().toLowerCase();
        if (!PUP_EMAIL_PATTERN.test(email)) {
            showUserFormError("Email must be a valid @iskolarngbayan.pup.edu.ph address.", true);
            return;
        }
        const payload = {
            resource: "users",
            action: userId ? "update" : "create",
            user_id: userId ? Number(userId) : undefined,
            full_name: document.getElementById("userFormFullName").value.trim(),
            email,
            username: document.getElementById("userFormUsername").value.trim(),
            course: document.getElementById("userFormCourse").value.trim(),
            year_level: document.getElementById("userFormYearLevel").value.trim(),
            contact_info: document.getElementById("userFormContact").value.trim(),
            password: document.getElementById("userFormPassword").value,
            is_admin: document.getElementById("userFormIsAdmin").checked,
        };
        try {
            const res = await apiPost(payload);
            userModal.hide();
            showAlert(res.message, "success");
            loadUsers();
            loadOverview();
        } catch (err) {
            showUserFormError(err.message, /email/i.test(err.message || ""));
        }
    });

    // Listing Modal & CRUD
    document.getElementById("addListingBtn")?.addEventListener("click", () => {
        document.getElementById("adminListingModalTitle").textContent = "Add Marketplace Listing";
        document.getElementById("listingFormId").value = "";
        document.getElementById("listingFormName").value = "";
        document.getElementById("listingFormPrice").value = "0";
        document.getElementById("listingFormApprovalStatus").value = "approved";
        document.getElementById("listingFormApprovalNote").value = "";
        document.getElementById("listingFormImage").value = "images/iskofinds-logo.png";
        document.getElementById("listingFormDescription").value = "";
        listingModal.show();
    });

    document.getElementById("adminListingsBody")?.addEventListener("click", async (e) => {
        const quickApproveBtn = e.target.closest("[data-quick-approve]");
        if (quickApproveBtn) {
            const id = Number(quickApproveBtn.dataset.quickApprove);
            quickApproveBtn.disabled = true;
            await handleApprovalDecision(id, "approve", "");
            quickApproveBtn.disabled = false;
            return;
        }

        const quickRejectBtn = e.target.closest("[data-quick-reject]");
        if (quickRejectBtn) {
            const id = Number(quickRejectBtn.dataset.quickReject);
            const reason = await window.IskoFindsDialog.prompt({
                title: "Reject Listing",
                message: `Reject listing #${id}?`,
                label: "Reason for rejection (optional, shown to seller)",
                placeholder: "e.g. Blurry photos, unclear price, or prohibited item...",
                confirmText: "Reject Listing",
                variant: "danger",
                icon: "bi-x-circle-fill",
                maxLength: 500,
            });
            if (reason === null) return;
            quickRejectBtn.disabled = true;
            await handleApprovalDecision(id, "reject", reason, true);
            quickRejectBtn.disabled = false;
            return;
        }

        const editBtn = e.target.closest("[data-edit-listing]");
        if (editBtn) {
            const id = Number(editBtn.dataset.editListing);
            const item = state.listingsCache.find((l) => Number(l.listing_id) === id);
            if (!item) return;
            document.getElementById("adminListingModalTitle").textContent = `Edit Listing #${id}`;
            document.getElementById("listingFormId").value = String(id);
            document.getElementById("listingFormName").value = item.name || "";
            document.getElementById("listingFormSeller").value = String(item.seller_user_id);
            document.getElementById("listingFormPrice").value = String(item.price ?? 0);
            document.getElementById("listingFormCategory").value = item.category || "Books";
            document.getElementById("listingFormType").value = item.transaction_type || "Selling";
            document.getElementById("listingFormCondition").value = item.item_condition || "Good";
            document.getElementById("listingFormApprovalStatus").value = item.approval_status || "approved";
            document.getElementById("listingFormApprovalNote").value = item.approval_note || "";
            document.getElementById("listingFormImage").value = item.image_path || "";
            document.getElementById("listingFormDescription").value = item.description || "";
            listingModal.show();
            return;
        }

        const deleteBtn = e.target.closest("[data-delete-listing]");
        if (deleteBtn) {
            const id = Number(deleteBtn.dataset.deleteListing);
            const confirmed = await window.IskoFindsDialog.confirm({
                title: "Delete Listing",
                message: `Delete listing #${id}?`,
                detail: "This cannot be undone.",
                confirmText: "Delete Listing",
                variant: "danger",
                icon: "bi-trash3-fill",
            });
            if (!confirmed) return;
            try {
                const res = await apiPost({ resource: "listings", action: "delete", listing_id: id });
                showAlert(res.message, "success");
                loadListings();
                loadOverview();
            } catch (err) {
                showAlert(err.message, "danger");
            }
        }
    });

    document.getElementById("adminListingForm")?.addEventListener("submit", async (e) => {
        e.preventDefault();
        const listingId = document.getElementById("listingFormId").value;
        const payload = {
            resource: "listings",
            action: listingId ? "update" : "create",
            listing_id: listingId ? Number(listingId) : undefined,
            seller_user_id: Number(document.getElementById("listingFormSeller").value),
            name: document.getElementById("listingFormName").value.trim(),
            price: Number(document.getElementById("listingFormPrice").value),
            category: document.getElementById("listingFormCategory").value,
            transaction_type: document.getElementById("listingFormType").value,
            item_condition: document.getElementById("listingFormCondition").value,
            approval_status: document.getElementById("listingFormApprovalStatus").value,
            approval_note: document.getElementById("listingFormApprovalNote").value.trim(),
            image_path: document.getElementById("listingFormImage").value.trim(),
            description: document.getElementById("listingFormDescription").value.trim(),
        };
        try {
            const res = await apiPost(payload);
            listingModal.hide();
            showAlert(res.message, "success");
            loadListings();
            loadOverview();
        } catch (err) {
            showAlert(err.message, "danger");
        }
    });

    // Categories reassign
    document.getElementById("reassignCategoryForm")?.addEventListener("submit", async (e) => {
        e.preventDefault();
        const from_category = document.getElementById("fromCategorySelect").value;
        const to_category = document.getElementById("toCategorySelect").value;
        try {
            const res = await apiPost({ resource: "categories", action: "reassign", from_category, to_category });
            showAlert(res.message, "success");
            loadCategories();
            loadOverview();
        } catch (err) {
            showAlert(err.message, "danger");
        }
    });

    // Transactions status update & delete
    document.getElementById("adminTransactionsBody")?.addEventListener("change", async (e) => {
        const select = e.target.closest("[data-tx-status]");
        if (!select) return;
        const transaction_id = Number(select.dataset.txStatus);
        const status = select.value;
        try {
            const res = await apiPost({ resource: "transactions", action: "update_status", transaction_id, status });
            showAlert(res.message, "success");
            loadOverview();
        } catch (err) {
            showAlert(err.message, "danger");
            loadTransactions();
        }
    });

    document.getElementById("adminTransactionsBody")?.addEventListener("click", async (e) => {
        const deleteBtn = e.target.closest("[data-delete-tx]");
        if (!deleteBtn) return;
        const transaction_id = Number(deleteBtn.dataset.deleteTx);
        const confirmed = await window.IskoFindsDialog.confirm({
            title: "Delete Transaction",
            message: `Delete transaction #${transaction_id}?`,
            detail: "This record will be permanently removed.",
            confirmText: "Delete",
            variant: "danger",
            icon: "bi-trash3-fill",
        });
        if (!confirmed) return;
        try {
            const res = await apiPost({ resource: "transactions", action: "delete", transaction_id });
            showAlert(res.message, "success");
            loadTransactions();
            loadOverview();
        } catch (err) {
            showAlert(err.message, "danger");
        }
    });

    // Inquiries delete
    document.getElementById("adminInquiriesBody")?.addEventListener("click", async (e) => {
        const deleteBtn = e.target.closest("[data-delete-inquiry]");
        if (!deleteBtn) return;
        const inquiry_id = Number(deleteBtn.dataset.deleteInquiry);
        const confirmed = await window.IskoFindsDialog.confirm({
            title: "Delete Inquiry",
            message: `Delete contact inquiry #${inquiry_id}?`,
            detail: "This message will be permanently removed.",
            confirmText: "Delete",
            variant: "danger",
            icon: "bi-trash3-fill",
        });
        if (!confirmed) return;
        try {
            const res = await apiPost({ resource: "inquiries", action: "delete", inquiry_id });
            showAlert(res.message, "success");
            loadInquiries();
            loadOverview();
        } catch (err) {
            showAlert(err.message, "danger");
        }
    });

    // Support direct section deep-links such as admin.php?section=approvals
    const initialSection = new URLSearchParams(window.location.search).get("section");
    if (initialSection && sectionTitles[initialSection]) {
        switchSection(initialSection);
    }
})();
