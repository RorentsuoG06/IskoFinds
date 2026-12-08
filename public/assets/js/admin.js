(() => {
    const app = document.getElementById("adminPanelApp");
    if (!app) return;

    const csrfToken = app.dataset.csrfToken || "";
    const currentUserId = Number(app.dataset.currentUserId || 0);
    const apiUrl = "api/admin.php";

    const sectionTitles = {
        overview: "Dashboard Overview",
        listings: "Products & Listings",
        categories: "Categories Management",
        users: "Users & Accounts",
        transactions: "Transactions & Orders",
        inquiries: "Contact Inquiries",
    };

    const state = {
        activeSection: "overview",
        usersPage: 1,
        listingsPage: 1,
        transactionsPage: 1,
        inquiriesPage: 1,
        usersCache: [],
        listingsCache: [],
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

    async function apiGet(params) {
        const query = new URLSearchParams(params).toString();
        const res = await fetch(`${apiUrl}?${query}`, { credentials: "same-origin" });
        const json = await res.json();
        if (!res.ok || !json.success) {
            throw new Error(json.message || "Request failed.");
        }
        return json;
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
        const json = await res.json();
        if (!res.ok || !json.success) {
            throw new Error(json.message || "Action failed.");
        }
        return json;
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

    async function loadOverview() {
        try {
            const { stats } = await apiGet({ resource: "overview" });
            document.getElementById("statUsersTotal").textContent = stats.users.total;
            document.getElementById("statUsersSub").textContent = `${stats.users.admins} admins · ${stats.users.students} students`;
            document.getElementById("statListingsTotal").textContent = stats.listings.total;
            document.getElementById("statListingsSub").innerHTML = `Catalog value: ${formatCurrency(stats.listings.total_value)}`;
            document.getElementById("statTxTotal").textContent = stats.transactions.total;
            document.getElementById("statTxSub").innerHTML = `${stats.transactions.completed} completed · ${formatCurrency(stats.transactions.completed_volume)}`;
            const pendingCount = Number(stats.moderation.pending_reports || 0) + Number(stats.moderation.pending_chat_flags || 0);
            document.getElementById("statPendingTotal").textContent = pendingCount;
            document.getElementById("statPendingSub").textContent = `${stats.moderation.pending_reports} reports · ${stats.inquiries.total} inquiries`;
        } catch (err) {
            showAlert(err.message, "danger");
        }
    }

    async function loadListings() {
        const search = document.getElementById("listingSearchInput")?.value.trim() || "";
        const category = document.getElementById("listingCategoryFilter")?.value || "all";
        const transaction_type = document.getElementById("listingTypeFilter")?.value || "all";

        try {
            const { data } = await apiGet({
                resource: "listings",
                search,
                category,
                transaction_type,
                page: state.listingsPage,
            });
            state.listingsCache = data.items || [];
            const tbody = document.getElementById("adminListingsBody");
            if (!state.listingsCache.length) {
                tbody.innerHTML = `<tr><td colspan="7" class="text-center text-muted py-4">No listings found.</td></tr>`;
            } else {
                tbody.innerHTML = state.listingsCache.map((item) => `
                    <tr>
                        <td class="text-muted">#${item.listing_id}</td>
                        <td>
                            <div class="fw-semibold">${escapeHtml(item.name)}</div>
                            <div class="text-muted text-truncate" style="max-width: 240px;">${escapeHtml(item.description)}</div>
                        </td>
                        <td><span class="badge text-bg-light border">${escapeHtml(item.category)}</span></td>
                        <td>${escapeHtml(item.transaction_type)} <span class="text-muted">(${escapeHtml(item.item_condition)})</span></td>
                        <td class="fw-semibold">${formatCurrency(item.price)}</td>
                        <td>@${escapeHtml(item.seller_username)}</td>
                        <td class="text-end text-nowrap">
                            <button type="button" class="btn btn-sm btn-outline-primary me-1" data-edit-listing="${item.listing_id}" title="Edit">
                                <i class="bi bi-pencil-square"></i>
                            </button>
                            <button type="button" class="btn btn-sm btn-outline-danger" data-delete-listing="${item.listing_id}" title="Delete">
                                <i class="bi bi-trash"></i>
                            </button>
                        </td>
                    </tr>
                `).join("");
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
                        <td class="text-muted text-nowrap">${escapeHtml(String(inq.submitted_at || "").slice(0, 16))}</td>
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
    ["listingSearchInput", "listingCategoryFilter", "listingTypeFilter"].forEach((id) => {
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

    // User Modal & CRUD
    document.getElementById("addUserBtn")?.addEventListener("click", () => {
        document.getElementById("adminUserModalTitle").textContent = "Add User Account";
        document.getElementById("userFormId").value = "";
        document.getElementById("userFormFullName").value = "";
        document.getElementById("userFormEmail").value = "";
        document.getElementById("userFormUsername").value = "";
        document.getElementById("userFormCourse").value = "";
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
            document.getElementById("adminUserModalTitle").textContent = `Edit User #${id}`;
            document.getElementById("userFormId").value = String(id);
            document.getElementById("userFormFullName").value = user.full_name || "";
            document.getElementById("userFormEmail").value = user.email || "";
            document.getElementById("userFormUsername").value = user.username || "";
            document.getElementById("userFormCourse").value = user.course || "";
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
            if (!confirm(`Delete user #${id}? This will also remove their listings.`)) return;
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
        const userId = document.getElementById("userFormId").value;
        const payload = {
            resource: "users",
            action: userId ? "update" : "create",
            user_id: userId ? Number(userId) : undefined,
            full_name: document.getElementById("userFormFullName").value.trim(),
            email: document.getElementById("userFormEmail").value.trim(),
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
            showAlert(err.message, "danger");
        }
    });

    // Listing Modal & CRUD
    document.getElementById("addListingBtn")?.addEventListener("click", () => {
        document.getElementById("adminListingModalTitle").textContent = "Add Marketplace Listing";
        document.getElementById("listingFormId").value = "";
        document.getElementById("listingFormName").value = "";
        document.getElementById("listingFormPrice").value = "0";
        document.getElementById("listingFormImage").value = "images/iskofinds-logo.png";
        document.getElementById("listingFormDescription").value = "";
        listingModal.show();
    });

    document.getElementById("adminListingsBody")?.addEventListener("click", async (e) => {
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
            document.getElementById("listingFormImage").value = item.image_path || "";
            document.getElementById("listingFormDescription").value = item.description || "";
            listingModal.show();
            return;
        }

        const deleteBtn = e.target.closest("[data-delete-listing]");
        if (deleteBtn) {
            const id = Number(deleteBtn.dataset.deleteListing);
            if (!confirm(`Delete listing #${id}?`)) return;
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
        if (!confirm(`Delete transaction #${transaction_id}?`)) return;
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
        if (!confirm(`Delete inquiry #${inquiry_id}?`)) return;
        try {
            const res = await apiPost({ resource: "inquiries", action: "delete", inquiry_id });
            showAlert(res.message, "success");
            loadInquiries();
            loadOverview();
        } catch (err) {
            showAlert(err.message, "danger");
        }
    });
})();
