(function () {
    const app = document.getElementById("forumApp");
    if (!app) {
        return;
    }

    const isAuthenticated = app.dataset.authenticated === "true";
    const csrfToken = app.dataset.csrfToken || "";
    const postsContainer = document.getElementById("forumPostsContainer");
    const statusEl = document.getElementById("forumStatus");
    const searchInput = document.getElementById("forumSearchInput");
    const categoryFilter = document.getElementById("forumCategoryFilter");
    const statusFilter = document.getElementById("forumStatusFilter");
    const mineToggle = document.getElementById("forumMineToggle");
    const paginationNav = document.getElementById("forumPagination");
    const prevBtn = document.getElementById("forumPrevBtn");
    const nextBtn = document.getElementById("forumNextBtn");
    const pageStatusEl = document.getElementById("forumPageStatus");
    const createForm = document.getElementById("createForumPostForm");
    const createModalEl = document.getElementById("createForumPostModal");
    const createStatusEl = document.getElementById("forumPostSubmitStatus");

    let currentPage = 1;
    let totalPages = 1;
    let searchTimer = null;
    let myListingsCache = null;

    function formatPeso(amount) {
        return `₱${Number(amount).toLocaleString("en-PH", {
            minimumFractionDigits: 2,
            maximumFractionDigits: 2
        })}`;
    }

    function setBanner(message, type = "info") {
        if (!statusEl) {
            return;
        }
        if (!message) {
            statusEl.textContent = "";
            statusEl.className = "alert d-none";
            return;
        }
        statusEl.textContent = message;
        statusEl.className = `alert alert-${type}`;
    }

    function setModalStatus(message, type = "info") {
        if (!createStatusEl) {
            return;
        }
        if (!message) {
            createStatusEl.textContent = "";
            createStatusEl.className = "alert d-none mt-3 mb-0";
            return;
        }
        createStatusEl.textContent = message;
        createStatusEl.className = `alert alert-${type} mt-3 mb-0`;
    }

    async function forumFetchJson(url, options = {}) {
        const response = await fetch(url, options);
        const payload = await response.json();
        if (!response.ok || !payload.success) {
            throw new Error(payload.message || "Unable to complete forum request.");
        }
        return payload;
    }

    async function ensureMyListingsLoaded() {
        if (!isAuthenticated) {
            return [];
        }
        if (myListingsCache !== null) {
            return myListingsCache;
        }
        try {
            const data = await forumFetchJson("api/forum.php?action=my_listings", {
                headers: { "Accept": "application/json" }
            });
            myListingsCache = Array.isArray(data.listings) ? data.listings : [];
        } catch {
            myListingsCache = [];
        }
        return myListingsCache;
    }

    function txLabel(txType) {
        const map = {
            Selling: "Looking to Buy",
            Trading: "Looking to Trade",
            Renting: "Looking to Rent",
            Borrowing: "Looking to Borrow"
        };
        return map[txType] || txType;
    }

    function renderAttachedListingCard(listing) {
        const card = document.createElement("div");
        card.className = "forum-attached-listing";

        const img = document.createElement("img");
        img.className = "forum-attached-listing__thumb";
        img.src = listing.image || "images/no-image.jpg";
        img.alt = listing.name;
        img.onerror = () => {
            img.onerror = null;
            img.src = "images/no-image.jpg";
        };

        const meta = document.createElement("div");
        meta.className = "forum-attached-listing__meta";

        const title = document.createElement("div");
        title.className = "forum-attached-listing__title";
        title.textContent = listing.name;

        const sub = document.createElement("div");
        sub.className = "small text-muted";
        sub.textContent = [listing.transactionType, listing.condition, listing.category]
            .filter(Boolean)
            .join(" · ");

        const price = document.createElement("div");
        price.className = "forum-attached-listing__price";
        price.textContent = listing.price <= 0 && ["Trading", "Borrowing"].includes(listing.transactionType)
            ? (listing.transactionType === "Trading" ? "Open for Trade" : "Free to Borrow")
            : formatPeso(listing.price);

        meta.append(title, sub, price);
        card.append(img, meta);

        const actions = document.createElement("div");
        actions.className = "d-flex flex-wrap gap-2";

        if (!listing.isOwnListing) {
            const chatLink = document.createElement("a");
            chatLink.href = isAuthenticated ? `chats.php?product=${listing.listingId}` : "login.php";
            chatLink.className = "btn btn-sm btn-pup";
            chatLink.innerHTML = '<i class="bi bi-chat-dots-fill me-1"></i>Chat Seller';
            actions.append(chatLink);
        }

        const viewLink = document.createElement("a");
        viewLink.href = `products.php?search=${encodeURIComponent(listing.name)}`;
        viewLink.className = "btn btn-sm btn-outline-pup";
        viewLink.textContent = "View";
        actions.append(viewLink);

        card.append(actions);
        return card;
    }

    function renderCommentItem(comment, onDeleted) {
        const item = document.createElement("div");
        item.className = "forum-comment-item";

        const top = document.createElement("div");
        top.className = "d-flex flex-wrap align-items-center justify-content-between gap-2 mb-1";

        const authorWrap = document.createElement("div");
        authorWrap.className = "d-flex flex-wrap align-items-center gap-2";

        const author = document.createElement("strong");
        author.className = "small";
        author.textContent = comment.authorName;

        const date = document.createElement("span");
        date.className = "small text-muted";
        date.textContent = comment.createdAt;

        authorWrap.append(author, date);

        if (comment.offerPrice !== null) {
            const offerBadge = document.createElement("span");
            offerBadge.className = "forum-offer-badge";
            offerBadge.textContent = `Offer: ${formatPeso(comment.offerPrice)}`;
            authorWrap.append(offerBadge);
        }

        top.append(authorWrap);

        if (comment.canDelete) {
            const delBtn = document.createElement("button");
            delBtn.type = "button";
            delBtn.className = "btn btn-sm btn-link text-danger p-0 text-decoration-none";
            delBtn.textContent = "Delete";
            delBtn.addEventListener("click", async () => {
                if (!window.confirm("Delete this comment?")) {
                    return;
                }
                delBtn.disabled = true;
                try {
                    await forumFetchJson("api/forum.php", {
                        method: "POST",
                        headers: {
                            "Content-Type": "application/json",
                            "X-CSRF-Token": csrfToken
                        },
                        body: JSON.stringify({
                            action: "delete_comment",
                            comment_id: comment.commentId
                        })
                    });
                    onDeleted();
                } catch (err) {
                    setBanner(err instanceof Error ? err.message : "Unable to delete comment.", "danger");
                    delBtn.disabled = false;
                }
            });
            top.append(delBtn);
        }

        const text = document.createElement("p");
        text.className = "small mb-0";
        text.style.whiteSpace = "pre-wrap";
        text.textContent = comment.commentText;

        item.append(top, text);

        if (comment.imagePath) {
            const imgLink = document.createElement("a");
            imgLink.href = comment.imagePath;
            imgLink.target = "_blank";
            imgLink.rel = "noopener noreferrer";
            imgLink.className = "comment-attached-image-link";
            const img = document.createElement("img");
            img.src = comment.imagePath;
            img.alt = "Comment photo";
            img.className = "comment-attached-image";
            img.loading = "lazy";
            imgLink.append(img);
            item.append(imgLink);
        }

        if (comment.attachedListing) {
            item.append(renderAttachedListingCard(comment.attachedListing));
        }

        return item;
    }

    async function loadCommentsForPost(post, panelEl, countBtnEl) {
        panelEl.innerHTML = '<p class="small text-muted mb-2">Loading offers &amp; comments…</p>';
        try {
            const [commentsRes, myListings] = await Promise.all([
                forumFetchJson(`api/forum.php?action=comments&post_id=${post.postId}`, {
                    headers: { "Accept": "application/json" }
                }),
                ensureMyListingsLoaded()
            ]);
            const comments = Array.isArray(commentsRes.comments) ? commentsRes.comments : [];
            if (countBtnEl) {
                countBtnEl.innerHTML = `<i class="bi bi-chat-left-text me-1"></i>Offers &amp; Comments (${comments.length})`;
            }

            panelEl.replaceChildren();

            if (comments.length === 0) {
                const empty = document.createElement("p");
                empty.className = "small text-muted mb-2";
                empty.textContent = "No offers yet. Be the first seller to reply or attach your listing!";
                panelEl.append(empty);
            } else {
                comments.forEach((c) => {
                    panelEl.append(renderCommentItem(c, () => loadCommentsForPost(post, panelEl, countBtnEl)));
                });
            }

            if (isAuthenticated && post.status === "open") {
                const form = document.createElement("form");
                form.className = "forum-comment-form";

                const textarea = document.createElement("textarea");
                textarea.className = "form-control form-control-sm mb-2";
                textarea.rows = 2;
                textarea.maxLength = 2000;
                textarea.required = true;
                textarea.placeholder = "Write your offer or reply (e.g. I have this in Like New condition, can meet at lobby)...";

                const row = document.createElement("div");
                row.className = "row g-2 align-items-center";

                const priceCol = document.createElement("div");
                priceCol.className = "col-sm-4";
                priceCol.innerHTML = `
                    <div class="input-group input-group-sm">
                        <span class="input-group-text">Offer ₱</span>
                        <input type="number" class="form-control" name="offer_price" min="0" step="0.01" placeholder="Optional">
                    </div>
                `;

                const listingCol = document.createElement("div");
                listingCol.className = "col-sm-5";
                const select = document.createElement("select");
                select.className = "form-select form-select-sm";
                select.name = "attached_listing_id";
                const defaultOpt = document.createElement("option");
                defaultOpt.value = "";
                defaultOpt.textContent = myListings.length > 0
                    ? "Attach one of your listings (optional)"
                    : "No listings to attach";
                select.append(defaultOpt);
                myListings.forEach((item) => {
                    const opt = document.createElement("option");
                    opt.value = String(item.listingId);
                    opt.textContent = `${item.name} (${formatPeso(item.price)})`;
                    select.append(opt);
                });
                listingCol.append(select);

                const submitCol = document.createElement("div");
                submitCol.className = "col-sm-3 d-grid";
                const submitBtn = document.createElement("button");
                submitBtn.type = "submit";
                submitBtn.className = "btn btn-sm btn-pup";
                submitBtn.innerHTML = '<i class="bi bi-send-fill me-1"></i>Post Offer';
                submitCol.append(submitBtn);

                row.append(priceCol, listingCol, submitCol);

                const previewWrap = document.createElement("div");
                previewWrap.className = "d-none";

                select.addEventListener("change", () => {
                    const chosen = myListings.find((x) => String(x.listingId) === select.value);
                    previewWrap.replaceChildren();
                    if (chosen) {
                        const mini = document.createElement("div");
                        mini.className = "small text-muted mt-2 d-flex align-items-center gap-2";
                        mini.innerHTML = `<i class="bi bi-paperclip text-pup"></i> Attaching: <strong></strong>`;
                        mini.querySelector("strong").textContent = `${chosen.name} (${formatPeso(chosen.price)})`;
                        previewWrap.append(mini);
                        previewWrap.classList.remove("d-none");
                    } else {
                        previewWrap.classList.add("d-none");
                    }
                });

                const photoRow = document.createElement("div");
                photoRow.className = "d-flex flex-wrap align-items-center gap-2 mt-2";
                const fileInput = document.createElement("input");
                fileInput.type = "file";
                fileInput.name = "image";
                fileInput.accept = "image/jpeg,image/png,image/webp";
                fileInput.className = "d-none";
                const photoBtn = document.createElement("button");
                photoBtn.type = "button";
                photoBtn.className = "btn btn-sm btn-outline-secondary";
                photoBtn.innerHTML = '<i class="bi bi-image me-1"></i>Attach Photo';
                photoBtn.addEventListener("click", () => fileInput.click());
                const photoPreview = document.createElement("div");
                photoPreview.className = "comment-image-preview d-none";
                const photoPreviewImg = document.createElement("img");
                photoPreviewImg.alt = "Attached photo preview";
                const photoClearBtn = document.createElement("button");
                photoClearBtn.type = "button";
                photoClearBtn.className = "btn btn-sm btn-outline-danger py-0 px-2";
                photoClearBtn.textContent = "×";
                photoPreview.append(photoPreviewImg, photoClearBtn);

                let forumPhotoUrl = null;
                const clearForumPhoto = () => {
                    if (forumPhotoUrl) {
                        URL.revokeObjectURL(forumPhotoUrl);
                        forumPhotoUrl = null;
                    }
                    fileInput.value = "";
                    photoPreviewImg.src = "";
                    photoPreview.classList.add("d-none");
                };
                photoClearBtn.addEventListener("click", clearForumPhoto);
                fileInput.addEventListener("change", () => {
                    if (forumPhotoUrl) {
                        URL.revokeObjectURL(forumPhotoUrl);
                        forumPhotoUrl = null;
                    }
                    const f = fileInput.files?.[0];
                    if (!f) {
                        clearForumPhoto();
                        return;
                    }
                    forumPhotoUrl = URL.createObjectURL(f);
                    photoPreviewImg.src = forumPhotoUrl;
                    photoPreview.classList.remove("d-none");
                });
                photoRow.append(photoBtn, fileInput, photoPreview);

                const formMsg = document.createElement("div");
                formMsg.className = "small text-danger mt-2 d-none";

                form.append(textarea, row, photoRow, previewWrap, formMsg);

                form.addEventListener("submit", async (e) => {
                    e.preventDefault();
                    const commentText = textarea.value.trim();
                    if (!commentText) {
                        return;
                    }
                    submitBtn.disabled = true;
                    formMsg.classList.add("d-none");
                    const fd = new FormData();
                    fd.set("action", "create_comment");
                    fd.set("post_id", String(post.postId));
                    fd.set("comment_text", commentText);
                    fd.set("offer_price", form.querySelector('[name="offer_price"]').value.trim());
                    fd.set("attached_listing_id", select.value);
                    if (fileInput.files?.[0]) {
                        fd.set("image", fileInput.files[0]);
                    }
                    try {
                        await forumFetchJson("api/forum.php", {
                            method: "POST",
                            headers: {
                                "X-CSRF-Token": csrfToken
                            },
                            body: fd
                        });
                        clearForumPhoto();
                        await loadCommentsForPost(post, panelEl, countBtnEl);
                    } catch (err) {
                        formMsg.textContent = err instanceof Error ? err.message : "Unable to post offer.";
                        formMsg.classList.remove("d-none");
                        submitBtn.disabled = false;
                    }
                });

                panelEl.append(form);
            } else if (!isAuthenticated) {
                const hint = document.createElement("p");
                hint.className = "small text-muted mb-0 mt-2";
                hint.innerHTML = '<a href="login.php" class="text-decoration-underline">Sign in</a> to reply with an offer or attach a listing.';
                panelEl.append(hint);
            }
        } catch (err) {
            panelEl.innerHTML = "";
            const errP = document.createElement("p");
            errP.className = "small text-danger mb-0";
            errP.textContent = err instanceof Error ? err.message : "Unable to load comments.";
            panelEl.append(errP);
        }
    }

    function renderPostCard(post) {
        const card = document.createElement("article");
        card.className = "forum-post-card";

        const header = document.createElement("div");
        header.className = "forum-post-header";

        const left = document.createElement("div");
        const badges = document.createElement("div");
        badges.className = "forum-post-badges mb-2";

        const statusPill = document.createElement("span");
        statusPill.className = `forum-status-pill forum-status-${post.status}`;
        statusPill.textContent = post.status;
        badges.append(statusPill);

        const catBadge = document.createElement("span");
        catBadge.className = "badge bg-light text-dark border";
        catBadge.textContent = post.category;
        badges.append(catBadge);

        const txBadge = document.createElement("span");
        txBadge.className = "badge bg-light text-dark border";
        txBadge.textContent = txLabel(post.transactionType);
        badges.append(txBadge);

        if (post.budget !== null) {
            const budgetBadge = document.createElement("span");
            budgetBadge.className = "forum-budget-badge";
            budgetBadge.textContent = `Budget: up to ${formatPeso(post.budget)}`;
            badges.append(budgetBadge);
        }

        const title = document.createElement("h2");
        title.className = "h5 fw-bold mb-1";
        title.textContent = post.title;

        const meta = document.createElement("div");
        meta.className = "small text-muted";
        meta.textContent = `Posted by ${post.authorName} · ${post.createdAt}`;

        left.append(badges, title, meta);
        header.append(left);

        if (post.canManage) {
            const manageWrap = document.createElement("div");
            manageWrap.className = "d-flex flex-wrap gap-1";

            const toggleStatusBtn = document.createElement("button");
            toggleStatusBtn.type = "button";
            toggleStatusBtn.className = "btn btn-sm btn-outline-pup";
            const nextStatus = post.status === "open" ? "fulfilled" : "open";
            toggleStatusBtn.textContent = post.status === "open" ? "Mark Fulfilled" : "Reopen";
            toggleStatusBtn.addEventListener("click", async () => {
                toggleStatusBtn.disabled = true;
                try {
                    await forumFetchJson("api/forum.php", {
                        method: "POST",
                        headers: {
                            "Content-Type": "application/json",
                            "X-CSRF-Token": csrfToken
                        },
                        body: JSON.stringify({
                            action: "update_status",
                            post_id: post.postId,
                            status: nextStatus
                        })
                    });
                    await loadPosts(currentPage);
                } catch (err) {
                    setBanner(err instanceof Error ? err.message : "Unable to update status.", "danger");
                    toggleStatusBtn.disabled = false;
                }
            });

            const deleteBtn = document.createElement("button");
            deleteBtn.type = "button";
            deleteBtn.className = "btn btn-sm btn-outline-danger";
            deleteBtn.textContent = "Delete";
            deleteBtn.addEventListener("click", async () => {
                if (!window.confirm(`Delete "${post.title}"?`)) {
                    return;
                }
                deleteBtn.disabled = true;
                try {
                    await forumFetchJson("api/forum.php", {
                        method: "POST",
                        headers: {
                            "Content-Type": "application/json",
                            "X-CSRF-Token": csrfToken
                        },
                        body: JSON.stringify({
                            action: "delete_post",
                            post_id: post.postId
                        })
                    });
                    await loadPosts(currentPage, "Forum post removed.");
                } catch (err) {
                    setBanner(err instanceof Error ? err.message : "Unable to delete post.", "danger");
                    deleteBtn.disabled = false;
                }
            });

            manageWrap.append(toggleStatusBtn, deleteBtn);
            header.append(manageWrap);
        }

        const body = document.createElement("p");
        body.className = "forum-post-body";
        body.textContent = post.body;

        const footer = document.createElement("div");
        footer.className = "forum-post-footer";

        const commentsBtn = document.createElement("button");
        commentsBtn.type = "button";
        commentsBtn.className = "btn btn-sm btn-outline-pup";
        commentsBtn.innerHTML = `<i class="bi bi-chat-left-text me-1"></i>Offers &amp; Comments (${post.commentCount})`;

        const commentsPanel = document.createElement("div");
        commentsPanel.className = "forum-comments-panel d-none";

        let loadedOnce = false;
        commentsBtn.addEventListener("click", () => {
            const opening = commentsPanel.classList.contains("d-none");
            commentsPanel.classList.toggle("d-none", !opening);
            if (opening && !loadedOnce) {
                loadedOnce = true;
                void loadCommentsForPost(post, commentsPanel, commentsBtn);
            }
        });

        footer.append(commentsBtn);
        card.append(header, body, footer, commentsPanel);
        return card;
    }

    async function loadPosts(page = 1, successMsg = "") {
        setBanner("Loading forum requests…", "info");
        const params = new URLSearchParams({
            action: "list",
            status: statusFilter?.value || "open",
            category: categoryFilter?.value || "all",
            search: searchInput?.value.trim() || "",
            page: String(page)
        });
        if (mineToggle?.checked) {
            params.set("mine", "1");
        }

        try {
            const data = await forumFetchJson(`api/forum.php?${params.toString()}`, {
                headers: { "Accept": "application/json" }
            });
            currentPage = Number(data.pagination.page);
            totalPages = Number(data.pagination.totalPages);
            const posts = Array.isArray(data.posts) ? data.posts : [];

            postsContainer.replaceChildren(...posts.map(renderPostCard));
            if (posts.length === 0) {
                const empty = document.createElement("div");
                empty.className = "text-center py-5 text-muted";
                empty.innerHTML = '<i class="bi bi-megaphone fs-1 d-block mb-2"></i><p class="mb-0">No matching "Looking For" requests yet.</p>';
                postsContainer.append(empty);
            }

            paginationNav?.classList.toggle("d-none", totalPages <= 1);
            if (pageStatusEl) {
                pageStatusEl.textContent = `Page ${currentPage} of ${totalPages} · ${Number(data.pagination.total)} posts`;
            }
            if (prevBtn) prevBtn.disabled = currentPage <= 1;
            if (nextBtn) nextBtn.disabled = currentPage >= totalPages;

            if (successMsg) {
                setBanner(successMsg, "success");
            } else {
                setBanner("");
            }
        } catch (err) {
            setBanner(err instanceof Error ? err.message : "Unable to load forum posts.", "danger");
        }
    }

    createForm?.addEventListener("submit", async (e) => {
        e.preventDefault();
        if (!createForm.reportValidity()) {
            return;
        }
        const submitBtn = createForm.querySelector('button[type="submit"]');
        submitBtn.disabled = true;
        setModalStatus("Publishing your request…", "info");

        const formData = new FormData(createForm);
        try {
            await forumFetchJson("api/forum.php", {
                method: "POST",
                headers: {
                    "Content-Type": "application/json",
                    "X-CSRF-Token": csrfToken
                },
                body: JSON.stringify({
                    action: "create_post",
                    title: formData.get("title"),
                    category: formData.get("category"),
                    transaction_type: formData.get("transaction_type"),
                    budget: formData.get("budget"),
                    body: formData.get("body")
                })
            });
            bootstrap.Modal.getInstance(createModalEl)?.hide();
            createForm.reset();
            setModalStatus("");
            await loadPosts(1, "Your request has been posted to the forum!");
        } catch (err) {
            setModalStatus(err instanceof Error ? err.message : "Unable to publish request.", "danger");
        } finally {
            submitBtn.disabled = false;
        }
    });

    searchInput?.addEventListener("input", () => {
        if (searchTimer) window.clearTimeout(searchTimer);
        searchTimer = window.setTimeout(() => loadPosts(1), 250);
    });
    categoryFilter?.addEventListener("change", () => loadPosts(1));
    statusFilter?.addEventListener("change", () => loadPosts(1));
    mineToggle?.addEventListener("change", () => loadPosts(1));
    prevBtn?.addEventListener("click", () => { if (currentPage > 1) loadPosts(currentPage - 1); });
    nextBtn?.addEventListener("click", () => { if (currentPage < totalPages) loadPosts(currentPage + 1); });

    loadPosts(1);
})();
