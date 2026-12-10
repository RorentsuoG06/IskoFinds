(function () {
    const MODAL_ID = "iskoDialogModal";
    let modalEl = null;
    let activeResolver = null;
    let modalResult = undefined;
    let activeMode = "confirm";
    let isPromptMode = false;

    const VARIANT_CONFIG = {
        pup: {
            btnClass: "btn-pup",
            iconWrapClass: "isko-dialog__icon--pup",
            defaultIcon: "bi-question-circle-fill",
        },
        warning: {
            btnClass: "btn-warning fw-semibold",
            iconWrapClass: "isko-dialog__icon--warning",
            defaultIcon: "bi-exclamation-triangle-fill",
        },
        danger: {
            btnClass: "btn-danger fw-semibold",
            iconWrapClass: "isko-dialog__icon--danger",
            defaultIcon: "bi-exclamation-octagon-fill",
        },
        info: {
            btnClass: "btn-pup",
            iconWrapClass: "isko-dialog__icon--info",
            defaultIcon: "bi-info-circle-fill",
        },
    };

    function ensureModalElement() {
        if (modalEl && document.body.contains(modalEl)) {
            return modalEl;
        }

        const existing = document.getElementById(MODAL_ID);
        if (existing) {
            modalEl = existing;
            return modalEl;
        }

        const wrapper = document.createElement("div");
        wrapper.innerHTML = `
            <div class="modal fade isko-dialog-modal"
                 id="${MODAL_ID}"
                 tabindex="-1"
                 aria-labelledby="iskoDialogTitle"
                 aria-describedby="iskoDialogMessage"
                 aria-hidden="true">
                <div class="modal-dialog modal-dialog-centered isko-dialog__dialog">
                    <div class="modal-content isko-dialog__content">
                        <div class="modal-body isko-dialog__body">
                            <button type="button"
                                    class="btn-close isko-dialog__close"
                                    data-bs-dismiss="modal"
                                    aria-label="Close"></button>
                            <div class="isko-dialog__header">
                                <span class="isko-dialog__icon" id="iskoDialogIconWrap" aria-hidden="true">
                                    <i class="bi bi-question-circle-fill" id="iskoDialogIcon"></i>
                                </span>
                                <div class="isko-dialog__text">
                                    <h5 class="isko-dialog__title" id="iskoDialogTitle">Confirm</h5>
                                    <p class="isko-dialog__message mb-0" id="iskoDialogMessage"></p>
                                </div>
                            </div>
                            <div class="isko-dialog__detail d-none" id="iskoDialogDetail"></div>
                            <div class="isko-dialog__prompt d-none" id="iskoDialogPromptWrap">
                                <label class="form-label small fw-semibold mb-1" for="iskoDialogPromptInput" id="iskoDialogPromptLabel"></label>
                                <textarea class="form-control form-control-sm"
                                          id="iskoDialogPromptInput"
                                          rows="3"></textarea>
                            </div>
                        </div>
                        <div class="modal-footer isko-dialog__footer">
                            <button type="button"
                                    class="btn btn-outline-secondary"
                                    id="iskoDialogCancelBtn"
                                    data-bs-dismiss="modal">Cancel</button>
                            <button type="button"
                                    class="btn btn-pup px-4"
                                    id="iskoDialogConfirmBtn">Confirm</button>
                        </div>
                    </div>
                </div>
            </div>
        `.trim();

        modalEl = wrapper.firstElementChild;
        document.body.appendChild(modalEl);

        const confirmBtn = modalEl.querySelector("#iskoDialogConfirmBtn");
        const promptInput = modalEl.querySelector("#iskoDialogPromptInput");

        confirmBtn.addEventListener("click", function () {
            if (isPromptMode) {
                modalResult = promptInput ? promptInput.value : "";
            } else {
                modalResult = true;
            }
            bootstrap.Modal.getOrCreateInstance(modalEl).hide();
        });

        promptInput.addEventListener("keydown", function (event) {
            if ((event.ctrlKey || event.metaKey) && event.key === "Enter") {
                event.preventDefault();
                confirmBtn.click();
            }
        });

        modalEl.addEventListener("show.bs.modal", function () {
            window.setTimeout(function () {
                const backdrops = document.querySelectorAll(".modal-backdrop");
                const latestBackdrop = backdrops[backdrops.length - 1];
                if (latestBackdrop) {
                    latestBackdrop.classList.add("isko-dialog-backdrop");
                }
            }, 0);
        });

        modalEl.addEventListener("shown.bs.modal", function () {
            if (isPromptMode && promptInput) {
                promptInput.focus();
                promptInput.select();
            } else {
                confirmBtn.focus();
            }
        });

        modalEl.addEventListener("hidden.bs.modal", function () {
            // Preserve scroll lock if another modal (such as #productModal) remains open underneath.
            if (document.querySelector(".modal.show")) {
                document.body.classList.add("modal-open");
            }

            const resolve = activeResolver;
            const mode = activeMode;
            const result = modalResult;
            activeResolver = null;
            modalResult = undefined;

            if (resolve) {
                if (mode === "alert") {
                    resolve();
                } else if (mode === "prompt") {
                    resolve(result === undefined ? null : String(result));
                } else {
                    resolve(result === true);
                }
            }
        });

        return modalEl;
    }

    function openDialog(mode, rawOptions) {
        const opts = typeof rawOptions === "string"
            ? { message: rawOptions }
            : (rawOptions || {});

        if (typeof bootstrap === "undefined" || !bootstrap.Modal) {
            if (mode === "alert") {
                return Promise.resolve();
            }
            if (mode === "prompt") {
                return Promise.resolve(null);
            }
            return Promise.resolve(false);
        }

        const el = ensureModalElement();
        const variantKey = VARIANT_CONFIG[opts.variant] ? opts.variant : "pup";
        const variant = VARIANT_CONFIG[variantKey];

        const iconWrap = el.querySelector("#iskoDialogIconWrap");
        const iconEl = el.querySelector("#iskoDialogIcon");
        const titleEl = el.querySelector("#iskoDialogTitle");
        const messageEl = el.querySelector("#iskoDialogMessage");
        const detailEl = el.querySelector("#iskoDialogDetail");
        const promptWrap = el.querySelector("#iskoDialogPromptWrap");
        const promptLabel = el.querySelector("#iskoDialogPromptLabel");
        const promptInput = el.querySelector("#iskoDialogPromptInput");
        const cancelBtn = el.querySelector("#iskoDialogCancelBtn");
        const confirmBtn = el.querySelector("#iskoDialogConfirmBtn");

        iconWrap.className = `isko-dialog__icon ${variant.iconWrapClass}`;
        iconEl.className = `bi ${opts.icon || variant.defaultIcon}`;

        titleEl.textContent = opts.title || (
            mode === "alert" ? "Notice" : mode === "prompt" ? "Enter Details" : "Confirm Action"
        );
        messageEl.textContent = opts.message || "";

        if (opts.detail) {
            detailEl.textContent = opts.detail;
            detailEl.classList.remove("d-none");
        } else {
            detailEl.textContent = "";
            detailEl.classList.add("d-none");
        }

        isPromptMode = mode === "prompt";
        if (isPromptMode) {
            promptWrap.classList.remove("d-none");
            promptLabel.textContent = opts.label || "Details";
            promptInput.placeholder = opts.placeholder || "";
            promptInput.value = opts.defaultValue || "";
            if (opts.maxLength) {
                promptInput.maxLength = Number(opts.maxLength);
            } else {
                promptInput.removeAttribute("maxlength");
            }
        } else {
            promptWrap.classList.add("d-none");
            promptInput.value = "";
        }

        cancelBtn.classList.toggle("d-none", mode === "alert");
        cancelBtn.textContent = opts.cancelText || "Cancel";
        confirmBtn.className = `btn ${variant.btnClass} px-4`;
        confirmBtn.textContent = opts.confirmText || (mode === "alert" ? (opts.okText || "OK") : "Confirm");

        activeMode = mode;
        modalResult = undefined;

        return new Promise(function (resolve) {
            if (activeResolver) {
                const prevResolve = activeResolver;
                activeResolver = null;
                prevResolve(mode === "prompt" ? null : false);
            }
            activeResolver = resolve;
            const instance = bootstrap.Modal.getOrCreateInstance(el, {
                backdrop: true,
                keyboard: true,
            });
            instance.show();
        });
    }

    window.IskoFindsDialog = {
        confirm(options) {
            return openDialog("confirm", options);
        },
        alert(options) {
            return openDialog("alert", options);
        },
        prompt(options) {
            return openDialog("prompt", options);
        },
    };
})();
