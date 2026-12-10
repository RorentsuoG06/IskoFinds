(function () {
    function setupListingReports() {
        const reportButton = document.getElementById("reportListingBtn");
        const reportForm = document.getElementById("listingReportForm");
        const productModal = document.getElementById("productModal");
        const reportModal = document.getElementById("listingReportModal");
        const status = document.getElementById("listingReportStatus");
        if (!reportButton || !reportForm || !productModal || !reportModal) {
            return;
        }

        const submitButton = document.getElementById("listingReportSubmit");

        function setStatus(message, type) {
            status.textContent = message;
            status.className = `small mt-3 mb-0 report-form-status text-${type}`;
        }

        function resetForm() {
            reportForm.reset();
            status.textContent = "";
            status.className = "small mb-0 d-none";
            submitButton.disabled = false;
            reportForm.querySelectorAll("select, textarea").forEach((field) => {
                field.disabled = false;
            });
        }

        reportButton.addEventListener("click", function () {
            if (reportButton.dataset.authenticated !== "true") {
                window.location.href = "login.php";
                return;
            }

            const listingId = reportButton.dataset.listingId;
            if (!listingId || reportButton.disabled) {
                return;
            }
            reportForm.querySelector('[name="listing_id"]').value = listingId;
            status.textContent = "";
            status.className = "small mb-0 d-none";

            const openReportModal = function () {
                bootstrap.Modal.getOrCreateInstance(reportModal).show();
            };
            const productModalInstance = bootstrap.Modal.getInstance(productModal);
            if (productModalInstance) {
                productModal.addEventListener("hidden.bs.modal", openReportModal, { once: true });
                productModalInstance.hide();
            } else {
                openReportModal();
            }
        });

        reportModal.addEventListener("hidden.bs.modal", resetForm);
        reportForm.addEventListener("submit", async function (event) {
            event.preventDefault();
            if (!reportForm.reportValidity()) {
                return;
            }

            submitButton.disabled = true;
            setStatus("Submitting your report…", "muted");
            const formData = new FormData(reportForm);
            formData.set("action", "create");
            try {
                const response = await fetch("api/reports.php", {
                    method: "POST",
                    headers: {
                        "X-CSRF-Token": reportForm.dataset.csrfToken || ""
                    },
                    body: formData
                });
                const result = await response.json();
                if (!response.ok || !result.success) {
                    throw new Error(result.message || "Unable to submit your report.");
                }

                setStatus("Thank you. Your report has been sent to the moderation team.", "success");
                reportForm.querySelectorAll("select, textarea").forEach((field) => {
                    field.disabled = true;
                });
            } catch (error) {
                console.error("Marketplace report could not be submitted.", error);
                setStatus(
                    error instanceof Error ? error.message : "Unable to submit your report.",
                    "danger"
                );
                submitButton.disabled = false;
            }
        });
    }

    function setupModerationReports() {
        const app = document.getElementById("moderationReportsApp");
        const container = document.getElementById("moderationReports");
        const status = document.getElementById("moderationStatus");
        const filter = document.getElementById("moderationStatusFilter");
        const pagination = document.getElementById("moderationPagination");
        const previousButton = document.getElementById("moderationPrevious");
        const nextButton = document.getElementById("moderationNext");
        const pageStatus = document.getElementById("moderationPageStatus");
        if (!app || !container || !filter) {
            return;
        }

        let currentPage = 1;
        let totalPages = 1;
        let requestSequence = 0;
        const reasonLabels = {
            scam: "Scam or fraudulent activity",
            prohibited_item: "Prohibited or unsafe item",
            misleading_listing: "Misleading listing information",
            harassment: "Harassment or inappropriate behavior",
            other: "Other"
        };
        const statusLabels = {
            pending: "Pending",
            reviewed: "Reviewed",
            dismissed: "Dismissed",
            actioned: "Actioned"
        };

        function setStatus(message, type = "info") {
            status.textContent = message;
            status.className = `alert alert-${type}`;
        }

        function appendText(parent, tagName, className, text) {
            const element = document.createElement(tagName);
            if (className) {
                element.className = className;
            }
            element.textContent = text;
            parent.append(element);
            return element;
        }

        async function confirmEnforcement(action, username) {
            const label = username ? `@${username}` : "this user";
            const configs = {
                warn: {
                    title: "Send Official Warning",
                    message: `Send an official warning (Email + Chat) to ${label}?`,
                    confirmText: "Send Warning",
                    variant: "warning",
                    icon: "bi-exclamation-triangle-fill"
                },
                remove_listing: {
                    title: "Remove Reported Listing",
                    message: `Permanently remove the reported listing and notify ${label} via Email + Chat?`,
                    confirmText: "Remove Listing",
                    variant: "danger",
                    icon: "bi-trash3-fill"
                },
                warn_remove_listing: {
                    title: "Warn & Remove Listing",
                    message: `Issue an official warning, permanently remove the listing, and notify ${label} via Email + Chat?`,
                    confirmText: "Warn & Remove",
                    variant: "danger",
                    icon: "bi-shield-exclamation"
                },
                suspend_user: {
                    title: "Suspend Account",
                    message: `Suspend ${label}'s account and send a notice via Email + Chat?`,
                    detail: "This immediately restricts their sign-in and marketplace access.",
                    confirmText: "Suspend Account",
                    variant: "danger",
                    icon: "bi-person-lock"
                },
                unsuspend_user: {
                    title: "Lift Account Suspension",
                    message: `Lift the suspension on ${label}'s account and notify them via Email + Chat?`,
                    confirmText: "Restore Access",
                    variant: "pup",
                    icon: "bi-person-check-fill"
                },
                delete_user: {
                    title: "Delete Account Permanently",
                    message: `Permanently delete ${label}'s account and all of their listings?`,
                    detail: "This action cannot be undone.",
                    confirmText: "Delete Account",
                    variant: "danger",
                    icon: "bi-person-x-fill"
                }
            };
            if (!configs[action]) {
                return true;
            }
            return window.IskoFindsDialog.confirm(configs[action]);
        }

        async function finalizeEnforcementNotice(enforcement, fallbackMessage) {
            if (!enforcement || enforcement.actionApplied === "none") {
                if (enforcement && enforcement.notificationSent) {
                    return {
                        message: `${fallbackMessage} (in-app notification sent)`,
                        type: "success"
                    };
                }
                return { message: fallbackMessage, type: "success" };
            }

            const notes = [];
            let hasWarning = false;

            if (enforcement.notificationSent) {
                notes.push("in-app notification sent");
            }

            if (enforcement.emailSent) {
                notes.push("email sent");
            } else {
                hasWarning = true;
                notes.push(`email not sent (${enforcement.emailError || "check Resend config"})`);
            }

            if (enforcement.chatWarning && enforcement.chatWarning.nexconnUserId && enforcement.chatWarning.message) {
                if (window.IskoFindsChat && typeof window.IskoFindsChat.sendDirectMessage === "function") {
                    const chatResult = await window.IskoFindsChat.sendDirectMessage(
                        enforcement.chatWarning.nexconnUserId,
                        enforcement.chatWarning.message
                    );
                    if (chatResult.ok) {
                        notes.push("direct chat notice delivered");
                    } else {
                        hasWarning = true;
                        notes.push(`chat notice failed (${chatResult.error || "chat offline"})`);
                    }
                } else {
                    hasWarning = true;
                    notes.push("chat notice unavailable (Nexconn notifier not loaded)");
                }
            }

            const detail = notes.length ? ` (${notes.join("; ")})` : "";
            return {
                message: `${enforcement.summary || fallbackMessage}${detail}`,
                type: hasWarning ? "warning" : "success"
            };
        }

        function makeReportCard(report) {
            const card = document.createElement("article");
            card.className = "card moderation-report-card";

            const header = document.createElement("div");
            header.className = "d-flex flex-wrap justify-content-between align-items-start gap-2";
            appendText(
                header,
                "h2",
                "h5 mb-0",
                `Report #${report.report_id} — ${report.target_type === "seller" ? "Seller" : "Listing"}`
            );

            const badgesWrap = document.createElement("div");
            badgesWrap.className = "d-flex flex-wrap align-items-center gap-1";
            if (report.reported_user_warning_count > 0) {
                appendText(
                    badgesWrap,
                    "span",
                    "badge text-bg-warning text-dark",
                    `Warnings: ${report.reported_user_warning_count}`
                );
            }
            if (report.reported_user_is_suspended) {
                appendText(badgesWrap, "span", "badge text-bg-danger", "SUSPENDED");
            }
            if (!report.reported_user_exists) {
                appendText(badgesWrap, "span", "badge text-bg-secondary", "Account Deleted");
            }
            if (report.listing_id === null) {
                appendText(badgesWrap, "span", "badge text-bg-secondary", "Listing Removed");
            }
            appendText(
                badgesWrap,
                "span",
                `badge moderation-status-badge moderation-status-${report.status}`,
                statusLabels[report.status] || report.status
            );
            header.append(badgesWrap);
            card.append(header);

            const target = report.target_type === "seller"
                ? `Seller: @${report.reported_username_snapshot} · Listing: ${report.listing_name_snapshot}`
                : `Listing: ${report.listing_name_snapshot} · Seller: @${report.reported_username_snapshot}`;
            appendText(card, "p", "moderation-report-target", target);
            appendText(
                card,
                "p",
                "small text-muted mb-2",
                `Reported by @${report.reporter_username} · ${report.created_at}`
            );
            appendText(
                card,
                "p",
                "mb-2",
                `Reason: ${reasonLabels[report.reason] || report.reason}`
            );
            if (report.details) {
                appendText(card, "p", "moderation-report-details", report.details);
            }

            const form = document.createElement("form");
            form.className = "moderation-review-form moderation-review-form--enforce";
            form.dataset.reportReview = "true";
            form.dataset.reportId = String(report.report_id);
            form.dataset.targetUsername = String(report.reported_username_snapshot || "");

            const statusField = document.createElement("div");
            statusField.className = "moderation-review-field";
            const statusLabel = appendText(statusField, "label", "form-label", "Decision");
            const statusSelect = document.createElement("select");
            statusSelect.className = "form-select";
            statusSelect.name = "status";
            statusSelect.required = true;
            statusLabel.htmlFor = `reportStatus${report.report_id}`;
            statusSelect.id = statusLabel.htmlFor;
            Object.entries(statusLabels).forEach(([value, label]) => {
                const option = document.createElement("option");
                option.value = value;
                option.textContent = label;
                option.selected = report.status === value;
                statusSelect.append(option);
            });
            statusField.append(statusSelect);

            const actionField = document.createElement("div");
            actionField.className = "moderation-review-field";
            const actionLabel = appendText(actionField, "label", "form-label", "Warning / Punishment");
            const actionSelect = document.createElement("select");
            actionSelect.className = "form-select";
            actionSelect.name = "enforcement_action";
            actionLabel.htmlFor = `reportAction${report.report_id}`;
            actionSelect.id = actionLabel.htmlFor;

            const actionOptions = [
                ["none", "No enforcement (status update only)"]
            ];
            if (report.reported_user_exists) {
                actionOptions.push(["warn", "Send Official Warning (Email + Chat)"]);
                if (report.listing_id !== null) {
                    actionOptions.push(["warn_remove_listing", "Warn User & Remove Listing (Email + Chat)"]);
                    actionOptions.push(["remove_listing", "Remove Listing Only (Email + Chat)"]);
                }
                if (!report.reported_user_is_admin) {
                    if (report.reported_user_is_suspended) {
                        actionOptions.push(["unsuspend_user", "Lift Account Suspension (Email + Chat)"]);
                    } else {
                        actionOptions.push(["suspend_user", "Suspend Account (Email + Chat)"]);
                    }
                    actionOptions.push(["delete_user", "Delete Account Permanently (Email)"]);
                }
            }
            actionOptions.forEach(([value, label]) => {
                const option = document.createElement("option");
                option.value = value;
                option.textContent = label;
                actionSelect.append(option);
            });
            actionField.append(actionSelect);

            const noteField = document.createElement("div");
            noteField.className = "moderation-review-field moderation-review-field--full";
            const noteLabel = appendText(
                noteField,
                "label",
                "form-label",
                "Moderator note / Warning message (sent in Email & Chat when an action is selected)"
            );
            const note = document.createElement("textarea");
            note.className = "form-control";
            note.name = "moderator_note";
            note.rows = 2;
            note.maxLength = 2000;
            note.placeholder = "Explain the violation or warning details to the user (optional — a default notice is used if blank)...";
            note.value = report.moderator_note || "";
            noteLabel.htmlFor = `reportNote${report.report_id}`;
            note.id = noteLabel.htmlFor;
            noteField.append(note);

            const actionRow = document.createElement("div");
            actionRow.className = "d-flex justify-content-end moderation-review-actions";
            const saveButton = document.createElement("button");
            saveButton.type = "submit";
            saveButton.className = "btn btn-pup";
            saveButton.textContent = "Save decision";
            actionRow.append(saveButton);

            actionSelect.addEventListener("change", () => {
                const selected = actionSelect.value;
                if (selected !== "none") {
                    statusSelect.value = "actioned";
                    saveButton.textContent = selected === "delete_user"
                        ? "Delete Account & Notify"
                        : "Apply Action & Notify";
                } else {
                    saveButton.textContent = "Save decision";
                }
            });

            form.append(statusField, actionField, noteField, actionRow);
            card.append(form);
            return card;
        }

        async function loadReports(page = 1, successMessage = "", messageType = "success") {
            const sequence = ++requestSequence;
            setStatus("Loading moderation reports…", "info");
            const params = new URLSearchParams({
                status: filter.value,
                page: String(page)
            });
            try {
                const response = await fetch(`api/reports.php?${params.toString()}`, {
                    headers: { "Accept": "application/json" }
                });
                const result = await response.json();
                if (
                    !response.ok ||
                    !result.success ||
                    !Array.isArray(result.reports) ||
                    !result.pagination
                ) {
                    throw new Error(result.message || "Unable to load moderation reports.");
                }
                if (sequence !== requestSequence) {
                    return;
                }

                currentPage = Number(result.pagination.page);
                totalPages = Number(result.pagination.totalPages);
                container.replaceChildren(...result.reports.map(makeReportCard));
                pagination.classList.toggle("d-none", totalPages <= 1);
                pageStatus.textContent =
                    `Page ${currentPage} of ${totalPages} · ${Number(result.pagination.total)} reports`;
                previousButton.disabled = currentPage <= 1;
                nextButton.disabled = currentPage >= totalPages;
                if (result.reports.length === 0) {
                    appendText(
                        container,
                        "p",
                        "moderation-empty-state",
                        filter.value === "pending"
                            ? "There are no pending reports."
                            : "There are no reports in this view."
                    );
                }
                if (successMessage) {
                    setStatus(successMessage, messageType);
                } else {
                    status.classList.add("d-none");
                }
            } catch (error) {
                if (sequence !== requestSequence) {
                    return;
                }
                console.error("Moderation reports could not be loaded.", error);
                setStatus(
                    error instanceof Error ? error.message : "Unable to load moderation reports.",
                    "danger"
                );
            }
        }

        filter.addEventListener("change", () => loadReports(1));
        previousButton.addEventListener("click", function () {
            if (currentPage > 1) {
                loadReports(currentPage - 1);
            }
        });
        nextButton.addEventListener("click", function () {
            if (currentPage < totalPages) {
                loadReports(currentPage + 1);
            }
        });
        container.addEventListener("submit", async function (event) {
            const form = event.target.closest("[data-report-review]");
            if (!form) {
                return;
            }
            event.preventDefault();
            if (!form.reportValidity()) {
                return;
            }

            const formData = new FormData(form);
            const enforcementAction = String(formData.get("enforcement_action") || "none");
            if (!(await confirmEnforcement(enforcementAction, form.dataset.targetUsername || ""))) {
                return;
            }

            const button = form.querySelector('button[type="submit"]');
            button.disabled = true;
            setStatus(
                enforcementAction !== "none"
                    ? "Applying moderation action and sending notices…"
                    : "Saving moderation decision…",
                "info"
            );
            formData.set("action", "review");
            formData.set("report_id", form.dataset.reportId);
            try {
                const response = await fetch("api/reports.php", {
                    method: "POST",
                    headers: {
                        "X-CSRF-Token": app.dataset.csrfToken || ""
                    },
                    body: formData
                });
                const result = await response.json();
                if (!response.ok || !result.success) {
                    throw new Error(result.message || "Unable to update the report.");
                }
                const feedback = await finalizeEnforcementNotice(
                    result.enforcement,
                    "Moderation decision saved."
                );
                await loadReports(currentPage, feedback.message, feedback.type);
            } catch (error) {
                console.error("Moderation decision could not be saved.", error);
                setStatus(
                    error instanceof Error ? error.message : "Unable to update the report.",
                    "danger"
                );
                button.disabled = false;
            }
        });

        loadReports();
    }

    function setupChatFlags() {
        const app = document.getElementById("chatFlagsApp");
        const container = document.getElementById("chatFlagsList");
        const status = document.getElementById("chatFlagStatus");
        const filter = document.getElementById("chatFlagStatusFilter");
        const pagination = document.getElementById("chatFlagsPagination");
        const previousButton = document.getElementById("chatFlagsPrevious");
        const nextButton = document.getElementById("chatFlagsNext");
        const pageStatus = document.getElementById("chatFlagsPageStatus");
        if (!app || !container || !filter) {
            return;
        }

        let currentPage = 1;
        let totalPages = 1;
        let requestSequence = 0;
        const statusLabels = {
            pending: "Pending",
            reviewed: "Reviewed",
            dismissed: "Dismissed",
            actioned: "Actioned"
        };

        function setStatus(message, type = "info") {
            status.textContent = message;
            status.className = `alert alert-${type}`;
        }

        function appendText(parent, tagName, className, text) {
            const element = document.createElement(tagName);
            if (className) {
                element.className = className;
            }
            element.textContent = text;
            parent.append(element);
            return element;
        }

        async function confirmFlagEnforcement(action, username) {
            const label = username ? `@${username}` : "this user";
            const configs = {
                warn: {
                    title: "Send Official Warning",
                    message: `Send an official warning (Email + Chat) to ${label}?`,
                    confirmText: "Send Warning",
                    variant: "warning",
                    icon: "bi-exclamation-triangle-fill"
                },
                suspend_user: {
                    title: "Suspend Account",
                    message: `Suspend ${label}'s account and send a notice via Email + Chat?`,
                    detail: "This immediately restricts their sign-in and marketplace access.",
                    confirmText: "Suspend Account",
                    variant: "danger",
                    icon: "bi-person-lock"
                },
                unsuspend_user: {
                    title: "Lift Account Suspension",
                    message: `Lift the suspension on ${label}'s account and notify them via Email + Chat?`,
                    confirmText: "Restore Access",
                    variant: "pup",
                    icon: "bi-person-check-fill"
                },
                delete_user: {
                    title: "Delete Account Permanently",
                    message: `Permanently delete ${label}'s account and all of their listings?`,
                    detail: "This action cannot be undone.",
                    confirmText: "Delete Account",
                    variant: "danger",
                    icon: "bi-person-x-fill"
                }
            };
            if (!configs[action]) {
                return true;
            }
            return window.IskoFindsDialog.confirm(configs[action]);
        }

        async function finalizeFlagNotice(enforcement, fallbackMessage) {
            if (!enforcement || enforcement.actionApplied === "none") {
                if (enforcement && enforcement.notificationSent) {
                    return {
                        message: `${fallbackMessage} (in-app notification sent)`,
                        type: "success"
                    };
                }
                return { message: fallbackMessage, type: "success" };
            }

            const notes = [];
            let hasWarning = false;

            if (enforcement.notificationSent) {
                notes.push("in-app notification sent");
            }

            if (enforcement.emailSent) {
                notes.push("email sent");
            } else {
                hasWarning = true;
                notes.push(`email not sent (${enforcement.emailError || "check Resend config"})`);
            }

            if (enforcement.chatWarning && enforcement.chatWarning.nexconnUserId && enforcement.chatWarning.message) {
                if (window.IskoFindsChat && typeof window.IskoFindsChat.sendDirectMessage === "function") {
                    const chatResult = await window.IskoFindsChat.sendDirectMessage(
                        enforcement.chatWarning.nexconnUserId,
                        enforcement.chatWarning.message
                    );
                    if (chatResult.ok) {
                        notes.push("direct chat notice delivered");
                    } else {
                        hasWarning = true;
                        notes.push(`chat notice failed (${chatResult.error || "chat offline"})`);
                    }
                } else {
                    hasWarning = true;
                    notes.push("chat notice unavailable (Nexconn notifier not loaded)");
                }
            }

            const detail = notes.length ? ` (${notes.join("; ")})` : "";
            return {
                message: `${enforcement.summary || fallbackMessage}${detail}`,
                type: hasWarning ? "warning" : "success"
            };
        }

        function makeFlagCard(flag) {
            const card = document.createElement("article");
            card.className = "card moderation-report-card";

            const header = document.createElement("div");
            header.className = "d-flex flex-wrap justify-content-between align-items-start gap-2";
            appendText(
                header,
                "h3",
                "h5 mb-0",
                `Flag #${flag.flag_id} — ${String(flag.severity || "medium").toUpperCase()} severity`
            );

            const badgesWrap = document.createElement("div");
            badgesWrap.className = "d-flex flex-wrap align-items-center gap-1";
            if (flag.was_blocked) {
                appendText(badgesWrap, "span", "badge text-bg-danger", "AUTO-BLOCKED");
            }
            if (flag.sender_warning_count > 0) {
                appendText(
                    badgesWrap,
                    "span",
                    "badge text-bg-warning text-dark",
                    `Warnings: ${flag.sender_warning_count}`
                );
            }
            if (flag.sender_is_suspended) {
                appendText(badgesWrap, "span", "badge text-bg-danger", "SUSPENDED");
            }
            appendText(
                badgesWrap,
                "span",
                `badge moderation-status-badge moderation-status-${flag.status}`,
                statusLabels[flag.status] || flag.status
            );
            header.append(badgesWrap);
            card.append(header);

            const recipientLabel = flag.recipient_username ? ` → @${flag.recipient_username}` : "";
            appendText(
                card,
                "p",
                "moderation-report-target",
                `Sender: @${flag.sender_username}${recipientLabel} (${flag.direction})`
            );
            appendText(
                card,
                "p",
                "small text-muted mb-2",
                `Matched keywords: ${flag.matched_keywords} · ${flag.created_at}`
            );
            appendText(card, "p", "moderation-report-details", flag.message_text);

            const form = document.createElement("form");
            form.className = "moderation-review-form moderation-review-form--enforce";
            form.dataset.flagReview = "true";
            form.dataset.flagId = String(flag.flag_id);
            form.dataset.targetUsername = String(flag.sender_username || "");

            const statusField = document.createElement("div");
            statusField.className = "moderation-review-field";
            const statusLabel = appendText(statusField, "label", "form-label", "Decision");
            const statusSelect = document.createElement("select");
            statusSelect.className = "form-select";
            statusSelect.name = "status";
            statusSelect.required = true;
            statusLabel.htmlFor = `flagStatus${flag.flag_id}`;
            statusSelect.id = statusLabel.htmlFor;
            Object.entries(statusLabels).forEach(([value, label]) => {
                const option = document.createElement("option");
                option.value = value;
                option.textContent = label;
                option.selected = flag.status === value;
                statusSelect.append(option);
            });
            statusField.append(statusSelect);

            const actionField = document.createElement("div");
            actionField.className = "moderation-review-field";
            const actionLabel = appendText(actionField, "label", "form-label", "Warning / Punishment");
            const actionSelect = document.createElement("select");
            actionSelect.className = "form-select";
            actionSelect.name = "enforcement_action";
            actionLabel.htmlFor = `flagAction${flag.flag_id}`;
            actionSelect.id = actionLabel.htmlFor;

            const actionOptions = [
                ["none", "No enforcement (status update only)"],
                ["warn", "Send Official Warning (Email + Chat)"]
            ];
            if (!flag.sender_is_admin) {
                if (flag.sender_is_suspended) {
                    actionOptions.push(["unsuspend_user", "Lift Account Suspension (Email + Chat)"]);
                } else {
                    actionOptions.push(["suspend_user", "Suspend Account (Email + Chat)"]);
                }
                actionOptions.push(["delete_user", "Delete Account Permanently (Email)"]);
            }
            actionOptions.forEach(([value, label]) => {
                const option = document.createElement("option");
                option.value = value;
                option.textContent = label;
                actionSelect.append(option);
            });
            actionField.append(actionSelect);

            const noteField = document.createElement("div");
            noteField.className = "moderation-review-field moderation-review-field--full";
            const noteLabel = appendText(
                noteField,
                "label",
                "form-label",
                "Moderator note / Warning message (sent in Email & Chat when an action is selected)"
            );
            const note = document.createElement("textarea");
            note.className = "form-control";
            note.name = "moderator_note";
            note.rows = 2;
            note.maxLength = 2000;
            note.placeholder = "Explain the policy violation or warning to the user (optional — a default notice is used if blank)...";
            note.value = flag.moderator_note || "";
            noteLabel.htmlFor = `flagNote${flag.flag_id}`;
            note.id = noteLabel.htmlFor;
            noteField.append(note);

            const actionRow = document.createElement("div");
            actionRow.className = "d-flex justify-content-end moderation-review-actions";
            const saveButton = document.createElement("button");
            saveButton.type = "submit";
            saveButton.className = "btn btn-pup";
            saveButton.textContent = "Save decision";
            actionRow.append(saveButton);

            actionSelect.addEventListener("change", () => {
                const selected = actionSelect.value;
                if (selected !== "none") {
                    statusSelect.value = "actioned";
                    saveButton.textContent = selected === "delete_user"
                        ? "Delete Account & Notify"
                        : "Apply Action & Notify";
                } else {
                    saveButton.textContent = "Save decision";
                }
            });

            form.append(statusField, actionField, noteField, actionRow);
            card.append(form);
            return card;
        }

        async function loadFlags(page = 1, successMessage = "", messageType = "success") {
            const sequence = ++requestSequence;
            setStatus("Loading flagged chat messages…", "info");
            const params = new URLSearchParams({
                action: "flags",
                status: filter.value,
                page: String(page)
            });
            try {
                const response = await fetch(`api/chat_safety.php?${params.toString()}`, {
                    headers: { "Accept": "application/json" }
                });
                const result = await response.json();
                if (!response.ok || !result.success || !Array.isArray(result.flags) || !result.pagination) {
                    throw new Error(result.message || "Unable to load flagged messages.");
                }
                if (sequence !== requestSequence) {
                    return;
                }

                currentPage = Number(result.pagination.page);
                totalPages = Number(result.pagination.totalPages);
                container.replaceChildren(...result.flags.map(makeFlagCard));
                pagination.classList.toggle("d-none", totalPages <= 1);
                pageStatus.textContent =
                    `Page ${currentPage} of ${totalPages} · ${Number(result.pagination.total)} flagged messages`;
                previousButton.disabled = currentPage <= 1;
                nextButton.disabled = currentPage >= totalPages;
                if (result.flags.length === 0) {
                    appendText(
                        container,
                        "p",
                        "moderation-empty-state",
                        filter.value === "pending"
                            ? "There are no pending flagged messages."
                            : "There are no flagged messages in this view."
                    );
                }
                if (successMessage) {
                    setStatus(successMessage, messageType);
                } else {
                    status.classList.add("d-none");
                }
            } catch (error) {
                if (sequence !== requestSequence) {
                    return;
                }
                console.error("Flagged chat messages could not be loaded.", error);
                setStatus(
                    error instanceof Error ? error.message : "Unable to load flagged messages.",
                    "danger"
                );
            }
        }

        filter.addEventListener("change", () => loadFlags(1));
        previousButton.addEventListener("click", () => {
            if (currentPage > 1) {
                loadFlags(currentPage - 1);
            }
        });
        nextButton.addEventListener("click", () => {
            if (currentPage < totalPages) {
                loadFlags(currentPage + 1);
            }
        });
        container.addEventListener("submit", async (event) => {
            const form = event.target.closest("[data-flag-review]");
            if (!form) {
                return;
            }
            event.preventDefault();
            const formData = new FormData(form);
            const enforcementAction = String(formData.get("enforcement_action") || "none");
            if (!(await confirmFlagEnforcement(enforcementAction, form.dataset.targetUsername || ""))) {
                return;
            }

            const button = form.querySelector('button[type="submit"]');
            button.disabled = true;
            setStatus(
                enforcementAction !== "none"
                    ? "Applying moderation action and sending notices…"
                    : "Saving decision…",
                "info"
            );
            try {
                const response = await fetch("api/chat_safety.php", {
                    method: "POST",
                    headers: {
                        "Content-Type": "application/json",
                        "X-CSRF-Token": app.dataset.csrfToken || ""
                    },
                    body: JSON.stringify({
                        action: "review_flag",
                        flag_id: Number(form.dataset.flagId),
                        status: formData.get("status"),
                        enforcement_action: enforcementAction,
                        moderator_note: formData.get("moderator_note")
                    })
                });
                const result = await response.json();
                if (!response.ok || !result.success) {
                    throw new Error(result.message || "Unable to update flagged message.");
                }
                const feedback = await finalizeFlagNotice(
                    result.enforcement,
                    "Flagged message decision saved."
                );
                await loadFlags(currentPage, feedback.message, feedback.type);
            } catch (error) {
                setStatus(
                    error instanceof Error ? error.message : "Unable to update flagged message.",
                    "danger"
                );
                button.disabled = false;
            }
        });

        loadFlags();
    }

    document.addEventListener("DOMContentLoaded", function () {
        setupListingReports();
        setupModerationReports();
        setupChatFlags();
    });
})();
