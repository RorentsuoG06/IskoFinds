(function () {
    let products = [];
    let productPage = 1;
    let productLoadSequence = 0;
    let productSearchTimer = null;
    let activeProduct = null;
    let selectedSellerRating = 0;

    function transactionLabel(type) {
        return {
            Selling: "For Sale",
            Trading: "For Trade",
            Renting: "For Rent",
            Borrowing: "Borrow / Lend"
        }[type] || "For Sale";
    }

    function productPriceLabel(product) {
        if (Number(product.price) > 0) {
            return `₱${Number(product.price).toLocaleString()}`;
        }
        return product.transactionType === "Trading"
            ? "Open to trade"
            : product.transactionType === "Borrowing"
                ? "Free to borrow"
                : "Price on request";
    }

    function createProductCard(product, colClass = "col-6 col-lg-3") {
        const column = document.createElement("div");
        column.className = colClass;

        const card = document.createElement("article");
        card.className = `card product-card h-100${product.isInProcess ? " position-relative product-card--in-process" : ""}`;
        card.dataset.productId = product.id;
        card.setAttribute("role", "button");
        card.tabIndex = 0;
        card.setAttribute("aria-label", `View details for ${product.name}`);

        if (product.isInProcess) {
            const inProcessBadge = document.createElement("span");
            inProcessBadge.className = "listing-in-process-pill";
            inProcessBadge.innerHTML = '<i class="bi bi-hourglass-split" aria-hidden="true"></i> Pending';
            card.append(inProcessBadge);
        }

        const image = document.createElement("img");
        image.className = "product-image";
        image.loading = "lazy";
        image.decoding = "async";
        image.alt = product.name;
        image.src = product.image || "images/no-image.jpg";
        image.addEventListener("error", function useFallback() {
            image.removeEventListener("error", useFallback);
            image.src = "images/no-image.jpg";
        });

        const body = document.createElement("div");
        body.className = "card-body";

        const category = document.createElement("span");
        category.className = "badge";
        category.textContent = product.category;

        const title = document.createElement("h2");
        title.className = "card-title";
        title.textContent = product.name;

        const transaction = document.createElement("span");
        transaction.className = "badge transaction-badge";
        transaction.textContent = transactionLabel(product.transactionType);

        const price = document.createElement("p");
        price.className = "product-price";
        price.textContent = productPriceLabel(product);

        const condition = document.createElement("p");
        condition.className = "small text-muted product-condition";
        condition.textContent = `${product.condition} condition`;

        const button = document.createElement("button");
        button.className = "btn btn-pup w-100";
        button.type = "button";
        button.dataset.productId = product.id;
        button.textContent = "View Details";

        body.append(category, transaction, title, price, condition, button);
        card.append(image, body);
        column.append(card);
        return column;
    }

    function displayProducts(productList) {
        const container = document.getElementById("productContainer");
        if (!container) {
            return;
        }

        container.replaceChildren();
        const noResults = document.getElementById("noResults");
        noResults?.classList.toggle("d-none", productList.length > 0);

        const isSellerGrid = Boolean(container.dataset.sellerId);
        const colClass = isSellerGrid ? "col-6 col-md-4" : "col-6 col-lg-3";
        productList.forEach(function (product) {
            container.append(createProductCard(product, colClass));
        });
    }

    function displayFeaturedProducts() {
        const container = document.getElementById("featuredProducts");
        if (!container) {
            return;
        }

        container.replaceChildren();
        products.slice(0, 4).forEach(function (product) {
            container.append(createProductCard(product));
        });
    }

    function renderGallery(product) {
        const image = document.getElementById("productImage");
        const thumbnails = document.getElementById("productImageThumbnails");
        if (!image) {
            return;
        }

        const images = Array.isArray(product.images) && product.images.length
            ? product.images
            : [product.image || "images/no-image.jpg"];

        function selectImage(path) {
            image.onerror = function () {
                image.onerror = null;
                image.src = "images/no-image.jpg";
            };
            image.src = path || "images/no-image.jpg";
            thumbnails?.querySelectorAll("[data-gallery-image]").forEach(function (button) {
                button.classList.toggle("is-active", button.dataset.galleryImage === path);
            });
        }

        selectImage(images[0]);
        if (!thumbnails) {
            return;
        }
        thumbnails.replaceChildren();
        thumbnails.classList.toggle("d-none", images.length < 2);
        images.forEach(function (path, index) {
            const button = document.createElement("button");
            button.type = "button";
            button.className = "product-gallery-thumb";
            button.dataset.galleryImage = path;
            button.setAttribute("aria-label", `View product photo ${index + 1}`);
            const thumbnail = document.createElement("img");
            thumbnail.src = path;
            thumbnail.alt = "";
            thumbnail.onerror = function () {
                thumbnail.onerror = null;
                thumbnail.src = "images/no-image.jpg";
            };
            button.append(thumbnail);
            button.addEventListener("click", function () {
                selectImage(path);
            });
            thumbnails.append(button);
        });
    }

    function setFeatureStatus(element, message, isError = false) {
        if (!element) {
            return;
        }
        element.textContent = message;
        element.classList.toggle("d-none", !message);
        element.classList.toggle("text-danger", isError);
        element.classList.toggle("text-muted", !isError);
    }

    async function requestFeatureJson(url, options) {
        const response = await fetch(url, options);
        const result = await response.json();
        if (!response.ok || !result.success) {
            throw new Error(result.message || "Unable to complete this request.");
        }
        return result;
    }

    function renderRatingSummary(result, product) {
        const pill = document.getElementById("productSellerRating");
        const meta = document.getElementById("sellerRatingMeta");
        const reviewsList = document.getElementById("sellerReviewsList");
        const ratingForm = document.getElementById("sellerRatingForm");
        const ratingGateNote = document.getElementById("sellerRatingGateNote");
        const ratingInput = document.getElementById("sellerReviewInput");
        const average = result.averageRating;
        const count = Number(result.totalRatings) || 0;

        if (pill) {
            pill.textContent = count
                ? `★ ${Number(average).toFixed(1)} (${count})`
                : "No ratings yet";
        }
        if (meta) {
            meta.textContent = count ? `${count} community rating${count === 1 ? "" : "s"}` : "";
        }
        if (reviewsList) {
            reviewsList.replaceChildren();
            if (!result.reviews?.length) {
                const empty = document.createElement("p");
                empty.className = "small text-muted mb-0";
                empty.textContent = "No seller reviews yet.";
                reviewsList.append(empty);
            } else {
                result.reviews.forEach(function (review) {
                    const row = document.createElement("article");
                    row.className = "seller-review";
                    const heading = document.createElement("div");
                    heading.className = "d-flex justify-content-between gap-2";
                    const author = document.createElement("strong");
                    author.textContent = review.raterName;
                    const stars = document.createElement("span");
                    stars.className = "text-warning";
                    stars.textContent = `${"★".repeat(Number(review.rating))}${"☆".repeat(5 - Number(review.rating))}`;
                    heading.append(author, stars);
                    const date = document.createElement("span");
                    date.className = "small text-muted";
                    date.textContent = review.createdAt;
                    row.append(heading, date);
                    if (review.reviewText) {
                        const text = document.createElement("p");
                        text.className = "small mb-0 mt-1";
                        text.textContent = review.reviewText;
                        row.append(text);
                    }
                    reviewsList.append(row);
                });
            }
        }

        if (ratingForm) {
            const isSignedInBuyer = ratingForm.dataset.authenticated === "true" &&
                !product.isOwnListing && Boolean(product.listingId);
            const mayRate = isSignedInBuyer && Boolean(result.canRate);
            ratingForm.classList.toggle("d-none", !mayRate);
            if (ratingGateNote) {
                ratingGateNote.classList.toggle("d-none", !(isSignedInBuyer && !mayRate));
            }
            selectedSellerRating = Number(result.viewerRating?.rating) || 0;
            if (ratingInput) {
                ratingInput.value = result.viewerRating?.reviewText || "";
            }
            updateStarPicker();
        }
    }

    const STAR_RATING_LABELS = {
        1: "1/5 · Poor",
        2: "2/5 · Fair",
        3: "3/5 · Good",
        4: "4/5 · Great",
        5: "5/5 · Excellent"
    };

    function updateStarPicker(previewValue = 0) {
        const displayValue = previewValue > 0 ? previewValue : selectedSellerRating;
        document.querySelectorAll("#sellerStarPicker [data-star]").forEach(function (button) {
            const value = Number(button.dataset.star);
            const filled = value <= displayValue;
            const isHoverFill = previewValue > 0 && value <= previewValue;
            const isSelectedFill = value <= selectedSellerRating;
            button.setAttribute("aria-checked", value === selectedSellerRating ? "true" : "false");
            button.classList.toggle("is-active", isSelectedFill);
            button.classList.toggle("is-hover", isHoverFill);
            const icon = button.querySelector("i");
            if (icon) {
                icon.className = filled ? "bi bi-star-fill" : "bi bi-star";
            }
        });
        const label = document.getElementById("sellerStarLabel");
        if (label) {
            label.textContent = STAR_RATING_LABELS[displayValue] || "Select stars";
            label.classList.toggle("has-value", displayValue > 0);
        }
    }

    async function loadSellerRatings(product) {
        const status = document.getElementById("sellerRatingStatus");
        const list = document.getElementById("sellerReviewsList");
        if (!product.sellerId) {
            return;
        }
        try {
            const result = await requestFeatureJson(
                `api/ratings.php?seller_user_id=${encodeURIComponent(product.sellerId)}`
            );
            if (activeProduct?.id === product.id) {
                renderRatingSummary(result, product);
            }
        } catch (error) {
            console.error("Seller ratings could not be loaded.", error);
            if (activeProduct?.id === product.id) {
                setFeatureStatus(status, error.message || "Unable to load seller ratings.", true);
                if (list) {
                    list.replaceChildren();
                }
            }
        }
    }

    function createEmptyCommentsState() {
        const empty = document.createElement("div");
        empty.className = "listing-comments-empty";
        const icon = document.createElement("i");
        icon.className = "bi bi-chat-heart";
        icon.setAttribute("aria-hidden", "true");
        const title = document.createElement("strong");
        title.textContent = "Start the conversation";
        const description = document.createElement("span");
        description.textContent = "Ask a question or share a helpful detail about this listing.";
        empty.append(icon, title, description);
        return empty;
    }

    function updateListingCommentCount() {
        const list = document.getElementById("listingCommentsList");
        const countLabel = document.getElementById("listingCommentCount");
        if (!list || !countLabel) {
            return;
        }
        const count = list.querySelectorAll(".listing-comment").length;
        countLabel.textContent = `${count} ${count === 1 ? "post" : "posts"}`;
    }

    function renderComment(comment, container, isReply = false) {
        const row = document.createElement("article");
        row.className = `listing-comment${isReply ? " listing-comment--reply" : ""}`;
        row.dataset.commentId = String(comment.commentId);
        const avatar = document.createElement("span");
        avatar.className = "listing-comment__avatar";
        avatar.setAttribute("aria-hidden", "true");
        avatar.textContent = String(comment.authorName || "IskoFinds")
            .trim()
            .split(/\s+/)
            .slice(0, 2)
            .map((part) => part.charAt(0))
            .join("")
            .toUpperCase();

        const content = document.createElement("div");
        content.className = "listing-comment__content";
        const heading = document.createElement("div");
        heading.className = "listing-comment__header";
        const authorDetails = document.createElement("div");
        authorDetails.className = "listing-comment__author";
        const author = document.createElement("strong");
        author.textContent = comment.authorName;
        authorDetails.append(author);
        if (comment.isSeller) {
            const sellerBadge = document.createElement("span");
            sellerBadge.className = "listing-comment__seller";
            sellerBadge.textContent = "Seller";
            authorDetails.append(sellerBadge);
        }
        const date = document.createElement("span");
        date.className = "listing-comment__date";
        date.textContent = comment.createdAt;
        heading.append(authorDetails, date);

        const text = document.createElement("p");
        text.className = "listing-comment__text";
        text.textContent = comment.commentText;
        content.append(heading, text);

        if (comment.imagePath) {
            const imgLink = document.createElement("a");
            imgLink.href = comment.imagePath;
            imgLink.target = "_blank";
            imgLink.rel = "noopener noreferrer";
            imgLink.className = "comment-attached-image-link";
            const attachedImg = document.createElement("img");
            attachedImg.src = comment.imagePath;
            attachedImg.alt = "Comment attachment";
            attachedImg.className = "comment-attached-image";
            attachedImg.loading = "lazy";
            imgLink.append(attachedImg);
            content.append(imgLink);
        }

        const replies = document.createElement("div");
        replies.className = "listing-comment__replies";
        (comment.replies || []).forEach((reply) => renderComment(reply, replies, true));

        const actions = document.createElement("div");
        actions.className = "listing-comment__actions";
        if (!isReply && comment.canReply) {
            const replyButton = document.createElement("button");
            replyButton.type = "button";
            replyButton.className = "listing-comment__action";
            const replyIcon = document.createElement("i");
            replyIcon.className = "bi bi-reply";
            replyIcon.setAttribute("aria-hidden", "true");
            replyButton.append(replyIcon, document.createTextNode(" Reply"));
            replyButton.setAttribute("aria-expanded", "false");
            replyButton.addEventListener("click", function () {
                const existingForm = replies.querySelector(".listing-reply-form");
                if (existingForm) {
                    existingForm.remove();
                    replyButton.setAttribute("aria-expanded", "false");
                    return;
                }

                const replyForm = document.createElement("form");
                replyForm.className = "listing-reply-form mt-2";
                replyForm.dataset.csrfToken =
                    document.getElementById("listingCommentForm")?.dataset.csrfToken || "";
                const replyInput = document.createElement("input");
                replyInput.type = "text";
                replyInput.className = "form-control form-control-sm";
                replyInput.maxLength = 1000;
                replyInput.placeholder = "Write a reply...";
                replyInput.required = true;
                const replyFileInput = document.createElement("input");
                replyFileInput.type = "file";
                replyFileInput.accept = "image/jpeg,image/png,image/webp";
                replyFileInput.className = "d-none";
                const replyPhotoBtn = document.createElement("button");
                replyPhotoBtn.type = "button";
                replyPhotoBtn.className = "btn btn-sm btn-outline-secondary";
                replyPhotoBtn.innerHTML = '<i class="bi bi-image me-1"></i>Photo';
                replyPhotoBtn.addEventListener("click", () => replyFileInput.click());
                const replyPhotoName = document.createElement("span");
                replyPhotoName.className = "small text-muted align-self-center d-none";
                replyFileInput.addEventListener("change", () => {
                    const f = replyFileInput.files?.[0];
                    if (f) {
                        replyPhotoName.textContent = f.name;
                        replyPhotoName.classList.remove("d-none");
                    } else {
                        replyPhotoName.textContent = "";
                        replyPhotoName.classList.add("d-none");
                    }
                });
                const controls = document.createElement("div");
                controls.className = "d-flex flex-wrap gap-2 mt-2";
                const submit = document.createElement("button");
                submit.type = "submit";
                submit.className = "btn btn-sm btn-pup";
                submit.textContent = "Post Reply";
                const cancel = document.createElement("button");
                cancel.type = "button";
                cancel.className = "btn btn-sm btn-outline-secondary";
                cancel.textContent = "Cancel";
                cancel.addEventListener("click", function () {
                    replyForm.remove();
                    replyButton.setAttribute("aria-expanded", "false");
                });
                const status = document.createElement("span");
                status.className = "small d-none";
                status.setAttribute("role", "status");
                controls.append(submit, replyPhotoBtn, replyFileInput, replyPhotoName, cancel);
                replyForm.append(replyInput, controls, status);
                replyForm.addEventListener("submit", async function (event) {
                    event.preventDefault();
                    const commentText = replyInput.value.trim();
                    if (!commentText || !activeProduct) {
                        return;
                    }
                    submit.disabled = true;
                    setFeatureStatus(status, "Posting your reply…");
                    const formData = new FormData();
                    formData.set("action", "reply");
                    formData.set("listing_id", String(activeProduct.listingId));
                    formData.set("parent_comment_id", String(comment.commentId));
                    formData.set("comment_text", commentText);
                    if (replyFileInput.files?.[0]) {
                        formData.set("image", replyFileInput.files[0]);
                    }
                    try {
                        const result = await requestFeatureJson("api/comments.php", {
                            method: "POST",
                            headers: { "X-CSRF-Token": replyForm.dataset.csrfToken },
                            body: formData
                        });
                        renderComment(result.reply, replies, true);
                        replyForm.remove();
                        replyButton.setAttribute("aria-expanded", "false");
                        updateListingCommentCount();
                    } catch (error) {
                        console.error("Comment reply could not be posted.", error);
                        setFeatureStatus(status, error.message || "Unable to post your reply.", true);
                        submit.disabled = false;
                    }
                });
                replies.append(replyForm);
                replyButton.setAttribute("aria-expanded", "true");
                replyInput.focus();
            });
            actions.append(replyButton);
        }

        if (comment.canDelete) {
            const remove = document.createElement("button");
            remove.type = "button";
            remove.className = "listing-comment__action listing-comment__action--delete";
            const deleteIcon = document.createElement("i");
            deleteIcon.className = "bi bi-trash3";
            deleteIcon.setAttribute("aria-hidden", "true");
            remove.append(deleteIcon, document.createTextNode(" Delete"));
            remove.addEventListener("click", async function () {
                remove.disabled = true;
                const formData = new FormData();
                formData.set("action", "delete");
                formData.set("comment_id", String(comment.commentId));
                try {
                    await requestFeatureJson("api/comments.php", {
                        method: "POST",
                        headers: { "X-CSRF-Token": document.getElementById("listingCommentForm")?.dataset.csrfToken || "" },
                        body: formData
                    });
                    row.remove();
                    if (container.id === "listingCommentsList" &&
                        !container.querySelector(".listing-comment")) {
                        container.append(createEmptyCommentsState());
                    }
                    updateListingCommentCount();
                } catch (error) {
                    console.error("Listing comment could not be deleted.", error);
                    remove.disabled = false;
                    await window.IskoFindsDialog.alert({
                        title: "Unable to Delete Comment",
                        message: error.message || "Unable to delete this comment.",
                        variant: "danger"
                    });
                }
            });
            actions.append(remove);
        }
        if (actions.childElementCount) {
            content.append(actions);
        }
        content.append(replies);
        row.append(avatar, content);
        container.append(row);
    }

    async function loadListingComments(product) {
        const list = document.getElementById("listingCommentsList");
        if (!list || !product.listingId) {
            return;
        }
        list.replaceChildren();
        const loading = document.createElement("p");
        loading.className = "small text-muted mb-0";
        loading.textContent = "Loading comments…";
        list.append(loading);

        try {
            const result = await requestFeatureJson(
                `api/comments.php?listing_id=${encodeURIComponent(product.listingId)}`
            );
            if (activeProduct?.id !== product.id) {
                return;
            }
            list.replaceChildren();
            if (!result.comments.length) {
                list.append(createEmptyCommentsState());
            } else {
                result.comments.forEach((comment) => renderComment(comment, list));
            }
            updateListingCommentCount();
        } catch (error) {
            console.error("Listing comments could not be loaded.", error);
            if (activeProduct?.id === product.id) {
                list.replaceChildren();
                const message = document.createElement("p");
                message.className = "small text-danger mb-0";
                message.textContent = error.message || "Unable to load comments.";
                list.append(message);
            }
        }
    }

    function showProductById(id) {
        const product = products.find((item) => String(item.id) === String(id));
        if (!product) {
            return;
        }

        const productName = document.getElementById("productName");
        const productPrice = document.getElementById("productPrice");
        const productCategory = document.getElementById("productCategory");
        const productCondition = document.getElementById("productCondition");
        const productDescription = document.getElementById("productDescription");
        const productSeller = document.getElementById("productSeller");
        const modalElement = document.getElementById("productModal");
        const contactSellerButton = document.getElementById("contactSellerBtn");
        const reportListingButton = document.getElementById("reportListingBtn");
        const requestTransactionButton = document.getElementById("requestTransactionBtn");
        const sellerChatStatus = document.getElementById("sellerChatStatus");

        if (!productName || !productPrice || !productCategory || !productCondition ||
            !productDescription || !productSeller || !modalElement) {
            return;
        }

        activeProduct = product;
        productName.textContent = product.name;
        productPrice.textContent = productPriceLabel(product);
        productCategory.textContent = product.category;
        productCondition.textContent = product.condition;
        productDescription.textContent = product.description;
        productSeller.textContent = product.seller;

        const viewCountChip = document.getElementById("productViewCountChip");
        const viewCountLabel = document.getElementById("productViewCount");
        const formatViewCount = (count) => `${count} ${count === 1 ? "view" : "views"}`;
        if (viewCountChip && viewCountLabel) {
            if (product.isServerListing && product.listingId) {
                const currentViews = Number(product.viewCount || 0);
                viewCountLabel.textContent = formatViewCount(currentViews);
                viewCountChip.classList.remove("d-none");

                const viewData = new FormData();
                viewData.append("action", "record_view");
                viewData.append("listing_id", String(product.listingId));
                fetch("api/products.php", {
                    method: "POST",
                    body: viewData
                })
                    .then((res) => (res.ok ? res.json() : null))
                    .then((result) => {
                        if (result && result.success && typeof result.viewCount === "number") {
                            product.viewCount = result.viewCount;
                            if (activeProduct && activeProduct.listingId === product.listingId) {
                                viewCountLabel.textContent = formatViewCount(result.viewCount);
                            }
                        }
                    })
                    .catch(() => {});
            } else {
                viewCountChip.classList.add("d-none");
            }
        }

        const sellerIcon = document.getElementById("productSellerIcon");
        if (sellerIcon) {
            if (product.sellerAvatar) {
                const avatarImg = document.createElement("img");
                avatarImg.src = product.sellerAvatar;
                avatarImg.alt = product.seller || "Seller";
                avatarImg.className = "seller-info-box__avatar";
                avatarImg.addEventListener("error", function () {
                    sellerIcon.innerHTML = '<i class="bi bi-person"></i>';
                }, { once: true });
                sellerIcon.replaceChildren(avatarImg);
            } else {
                sellerIcon.innerHTML = '<i class="bi bi-person"></i>';
            }
        }

        const sellerProfileUrl = product.sellerId
            ? `seller.php?id=${encodeURIComponent(String(product.sellerId))}`
            : "";
        const sellerLink = document.getElementById("productSellerLink");
        if (sellerLink) {
            if (sellerProfileUrl) {
                sellerLink.href = sellerProfileUrl;
                sellerLink.classList.remove("pe-none");
            } else {
                sellerLink.removeAttribute("href");
                sellerLink.classList.add("pe-none");
            }
        }
        const viewProfileBtn = document.getElementById("viewSellerProfileBtn");
        if (viewProfileBtn) {
            if (sellerProfileUrl) {
                viewProfileBtn.href = sellerProfileUrl;
                viewProfileBtn.classList.remove("d-none");
            } else {
                viewProfileBtn.classList.add("d-none");
            }
        }
        renderGallery(product);
        const transactionBadge = document.getElementById("productTransactionBadge");
        if (transactionBadge) {
            transactionBadge.textContent = transactionLabel(product.transactionType);
        }
        const inProcessBadge = document.getElementById("productInProcessBadge");
        const inProcessNotice = document.getElementById("productInProcessNotice");
        if (inProcessBadge) {
            inProcessBadge.classList.toggle("d-none", !product.isInProcess);
        }
        if (inProcessNotice) {
            if (product.isInProcess) {
                const activeCount = Number(product.activeTransactionCount || 1);
                let noticeText = "This item already has a pending transaction. You can still submit a backup request — you'll be notified whether the ongoing transaction is completed or not.";
                if (product.isOwnListing) {
                    noticeText = activeCount > 1
                        ? `There are currently ${activeCount} active transaction requests on this item. Manage them in Transactions.`
                        : "A buyer currently has a pending transaction for this item. Manage it in Transactions.";
                } else if (product.viewerHasActiveTransaction) {
                    if (product.activeTransactionStatus === "accepted") {
                        noticeText = "Your transaction for this item is pending completion. Confirm completion in Transactions once done.";
                    } else if (product.viewerTransactionQueued) {
                        noticeText = "Your backup transaction request is queued. You will be notified whether the ongoing transaction is completed or falls through.";
                    } else {
                        noticeText = "You have a pending transaction request on this item. Waiting for the seller to respond.";
                    }
                }
                inProcessNotice.innerHTML = `<i class="bi bi-hourglass-split" aria-hidden="true"></i><span></span>`;
                inProcessNotice.querySelector("span").textContent = noticeText;
                inProcessNotice.classList.remove("d-none");
            } else {
                inProcessNotice.textContent = "";
                inProcessNotice.classList.add("d-none");
            }
        }
        const ratingForm = document.getElementById("sellerRatingForm");
        if (ratingForm) {
            ratingForm.dataset.authenticated = document.getElementById("contactSellerBtn")?.dataset.authenticated || "false";
            ratingForm.classList.add("d-none");
        }
        document.getElementById("sellerRatingGateNote")?.classList.add("d-none");
        const ratingStatus = document.getElementById("sellerRatingStatus");
        setFeatureStatus(ratingStatus, "");
        setFeatureStatus(document.getElementById("listingCommentStatus"), "");
        const commentForm = document.getElementById("listingCommentForm");
        if (commentForm) {
            commentForm.dataset.listingId = String(product.listingId || "");
            commentForm.reset();
        }
        loadSellerRatings(product);
        loadListingComments(product);

        const transactionRequestStatus = document.getElementById("transactionRequestStatus");
        setFeatureStatus(transactionRequestStatus, "");
        if (requestTransactionButton) {
            const isAuthenticated = requestTransactionButton.dataset.authenticated === "true";
            requestTransactionButton.dataset.listingId = product.listingId || "";
            requestTransactionButton.disabled = !product.listingId || Boolean(product.isOwnListing) || Boolean(product.viewerHasActiveTransaction);
            if (product.isOwnListing) {
                requestTransactionButton.innerHTML = '<i class="bi bi-person-check"></i> Your Listing';
            } else if (product.transactionsEnabled === false) {
                requestTransactionButton.innerHTML = '<i class="bi bi-exclamation-circle"></i> Transactions Not Set Up';
                requestTransactionButton.disabled = true;
                setFeatureStatus(
                    transactionRequestStatus,
                    "Apply the marketplace transaction migration to enable transaction requests.",
                    true
                );
            } else if (!product.listingId) {
                requestTransactionButton.innerHTML = '<i class="bi bi-receipt"></i> Request Unavailable';
            } else if (product.viewerHasActiveTransaction) {
                requestTransactionButton.innerHTML = product.viewerTransactionQueued
                    ? '<i class="bi bi-hourglass-split"></i> Backup Request Queued'
                    : '<i class="bi bi-hourglass-split"></i> Request Pending';
            } else if (!isAuthenticated) {
                requestTransactionButton.innerHTML = '<i class="bi bi-box-arrow-in-right"></i> Sign In to Request';
                requestTransactionButton.disabled = false;
            } else if (product.isInProcess) {
                requestTransactionButton.innerHTML = '<i class="bi bi-hourglass-split"></i> Request Backup Transaction';
                requestTransactionButton.disabled = false;
            } else {
                requestTransactionButton.innerHTML = '<i class="bi bi-receipt"></i> Request Transaction';
            }
        }

        if (contactSellerButton) {
            const isAuthenticated = contactSellerButton.dataset.authenticated === "true";
            contactSellerButton.dataset.listingId = product.listingId || "";
            contactSellerButton.dataset.canContact = product.canContactSeller ? "true" : "false";
            contactSellerButton.disabled = !product.listingId || Boolean(product.isOwnListing);

            if (product.isOwnListing) {
                contactSellerButton.innerHTML = '<i class="bi bi-person-check"></i> Your Listing';
                if (sellerChatStatus) {
                    sellerChatStatus.textContent = "You cannot start a chat with yourself.";
                }
            } else if (!product.listingId) {
                contactSellerButton.innerHTML = '<i class="bi bi-chat"></i> Chat Unavailable';
                if (sellerChatStatus) {
                    sellerChatStatus.textContent = "This demo item is not linked to a IskoFinds seller account.";
                }
            } else if (!isAuthenticated) {
                contactSellerButton.innerHTML = '<i class="bi bi-box-arrow-in-right"></i> Sign In to Chat';
                contactSellerButton.disabled = false;
                if (sellerChatStatus) {
                    sellerChatStatus.textContent = "Sign in to contact this seller.";
                }
            } else {
                contactSellerButton.innerHTML = '<i class="bi bi-chat"></i> Chat with Seller';
                if (sellerChatStatus) {
                    sellerChatStatus.textContent = "";
                }
            }
        }

        if (reportListingButton) {
            reportListingButton.dataset.listingId = product.listingId || "";
            reportListingButton.disabled = !product.listingId || Boolean(product.isOwnListing);
            reportListingButton.title = product.isOwnListing
                ? "You cannot report your own listing."
                : "";
        }

        const modalBody = modalElement.querySelector(".modal-body");
        if (modalBody) {
            modalBody.scrollTop = 0;
            if (!modalElement.dataset.resetScrollOnShow) {
                modalElement.addEventListener("shown.bs.modal", function () {
                    this.querySelector(".modal-body").scrollTop = 0;
                });
                modalElement.dataset.resetScrollOnShow = "true";
            }
        }
        bootstrap.Modal.getOrCreateInstance(modalElement).show();
    }

    async function loadProducts(page = 1) {
        const searchInput = document.getElementById("searchInput");
        const categoryFilter = document.getElementById("categoryFilter");
        const transactionFilter = document.getElementById("transactionFilter");
        const conditionFilter = document.getElementById("conditionFilter");
        const sortFilter = document.getElementById("sortFilter");
        const productContainer = document.getElementById("productContainer");
        const featuredContainer = document.getElementById("featuredProducts");
        const productLoadError = document.getElementById("productLoadError");

        if (!productContainer && !featuredContainer) {
            return;
        }

        const sequence = ++productLoadSequence;
        const params = new URLSearchParams({
            page: String(page),
            per_page: "12"
        });
        const search = searchInput?.value.trim() || "";
        const category = categoryFilter?.value || "all";
        const transactionType = transactionFilter?.value || "all";
        const condition = conditionFilter?.value || "all";
        const sort = sortFilter?.value || "default";
        const sellerIdFilter = productContainer?.dataset.sellerId || "";
        if (search) {
            params.set("q", search);
        }
        if (category !== "all") {
            params.set("category", category);
        }
        if (transactionType !== "all") {
            params.set("transaction_type", transactionType);
        }
        if (condition !== "all") {
            params.set("condition", condition);
        }
        if (sellerIdFilter) {
            params.set("seller_id", sellerIdFilter);
        }
        if (sort !== "default") {
            params.set("sort", sort);
        }

        try {
            const response = await fetch(`api/products.php?${params.toString()}`, {
                headers: { "Accept": "application/json" }
            });
            const result = await response.json();
            if (
                !response.ok ||
                !result.success ||
                !Array.isArray(result.products) ||
                !result.pagination
            ) {
                throw new Error(result.message || "Unable to load marketplace listings.");
            }
            if (sequence !== productLoadSequence) {
                return;
            }

            products = result.products;
            productPage = Number(result.pagination.page);
            productLoadError?.classList.add("d-none");

            if (productContainer) {
                displayProducts(products);
            }
            if (featuredContainer) {
                displayFeaturedProducts();
            }

            const pagination = document.getElementById("productsPagination");
            const pageStatus = document.getElementById("productsPageStatus");
            const previousButton = document.getElementById("productsPrevious");
            const nextButton = document.getElementById("productsNext");
            const totalPages = Number(result.pagination.totalPages);
            pagination?.classList.toggle("d-none", totalPages <= 1);
            if (pageStatus) {
                pageStatus.textContent =
                    `Page ${productPage} of ${totalPages} · ${Number(result.pagination.total)} items`;
            }
            if (previousButton) {
                previousButton.disabled = productPage <= 1;
            }
            if (nextButton) {
                nextButton.disabled = productPage >= totalPages;
            }
        } catch (error) {
            if (sequence !== productLoadSequence) {
                return;
            }
            console.error("Marketplace listings could not be loaded.", error);
            if (productLoadError) {
                productLoadError.textContent = error instanceof Error
                    ? error.message
                    : "Unable to load marketplace listings.";
                productLoadError.classList.remove("d-none");
            }
        }
    }

    function setupProductFeatures() {
        const productContainer = document.getElementById("productContainer");
        const featuredContainer = document.getElementById("featuredProducts");

        if (!productContainer && !featuredContainer) {
            return;
        }

        const searchInput = document.getElementById("searchInput");
        const categoryFilter = document.getElementById("categoryFilter");
        const transactionFilter = document.getElementById("transactionFilter");
        const conditionFilter = document.getElementById("conditionFilter");
        const sortFilter = document.getElementById("sortFilter");

        searchInput?.addEventListener("input", function () {
            window.clearTimeout(productSearchTimer);
            productSearchTimer = window.setTimeout(() => loadProducts(1), 250);
        });
        categoryFilter?.addEventListener("change", () => loadProducts(1));
        transactionFilter?.addEventListener("change", () => loadProducts(1));
        conditionFilter?.addEventListener("change", () => loadProducts(1));
        sortFilter?.addEventListener("change", () => loadProducts(1));
        document.getElementById("productsPrevious")?.addEventListener("click", function () {
            if (productPage > 1) {
                loadProducts(productPage - 1);
            }
        });
        document.getElementById("productsNext")?.addEventListener("click", function () {
            loadProducts(productPage + 1);
        });

        const initialParams = new URLSearchParams(window.location.search);
        const initialSearch = initialParams.get("search") || initialParams.get("q");
        if (initialSearch && searchInput) {
            searchInput.value = initialSearch;
        }
        const category = initialParams.get("category");
        if (category && categoryFilter) {
            categoryFilter.value = category;
        }
        const transactionType = initialParams.get("transaction_type");
        if (transactionType && transactionFilter) {
            transactionFilter.value = transactionType;
        }
        const condition = initialParams.get("condition");
        if (condition && conditionFilter) {
            conditionFilter.value = condition;
        }

        document.addEventListener("click", function (event) {
            const trigger = event.target.closest("[data-product-id]");
            if (trigger) {
                showProductById(trigger.dataset.productId);
            }
        });

        document.addEventListener("keydown", function (event) {
            if (event.key !== "Enter" && event.key !== " ") {
                return;
            }
            const card = event.target.closest(".product-card[data-product-id]");
            if (card && event.target === card) {
                event.preventDefault();
                showProductById(card.dataset.productId);
            }
        });

        document.getElementById("contactSellerBtn")?.addEventListener("click", function () {
            const contactButton = document.getElementById("contactSellerBtn");
            const listingId = contactButton?.dataset.listingId;
            if (!listingId || contactButton?.disabled) {
                return;
            }
            if (contactButton.dataset.authenticated !== "true") {
                window.location.href = "login.php";
                return;
            }
            if (contactButton.dataset.canContact !== "true") {
                return;
            }

            window.location.href = `chats.php?product=${encodeURIComponent(listingId)}`;
        });

        document.getElementById("requestTransactionBtn")?.addEventListener("click", async function () {
            const button = document.getElementById("requestTransactionBtn");
            const status = document.getElementById("transactionRequestStatus");
            const listingId = button?.dataset.listingId;
            if (!listingId || button?.disabled) {
                return;
            }
            if (button.dataset.authenticated !== "true") {
                window.location.href = "login.php";
                return;
            }
            if (!activeProduct || activeProduct.isOwnListing) {
                return;
            }
            const alreadyPending = Boolean(activeProduct.isInProcess && !activeProduct.viewerHasActiveTransaction);
            const confirmed = await window.IskoFindsDialog.confirm(
                alreadyPending
                    ? {
                        title: "Item Already Pending",
                        message: "This item already has an ongoing transaction with another buyer. Do you still want to request a backup transaction?",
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

            button.disabled = true;
            setFeatureStatus(status, "Sending your request…");
            const formData = new FormData();
            formData.set("action", "create");
            formData.set("listing_id", listingId);
            try {
                const result = await requestFeatureJson("api/transactions.php", {
                    method: "POST",
                    headers: { "X-CSRF-Token": button.dataset.csrfToken || "" },
                    body: formData
                });
                const isQueued = Boolean(result.isQueued);
                activeProduct.isInProcess = true;
                activeProduct.activeTransactionStatus = "pending";
                activeProduct.viewerHasActiveTransaction = true;
                activeProduct.viewerTransactionQueued = isQueued;
                activeProduct.activeTransactionCount = Math.max(
                    isQueued ? 2 : 1,
                    Number(activeProduct.activeTransactionCount || 0) + 1
                );
                document.getElementById("productInProcessBadge")?.classList.remove("d-none");
                const inProcessNotice = document.getElementById("productInProcessNotice");
                if (inProcessNotice) {
                    inProcessNotice.innerHTML = `<i class="bi bi-hourglass-split" aria-hidden="true"></i><span></span>`;
                    inProcessNotice.querySelector("span").textContent = isQueued
                        ? "Your backup transaction request is queued. You will be notified whether the ongoing transaction is completed or falls through."
                        : "You have a pending transaction request on this item. Waiting for the seller to respond.";
                    inProcessNotice.classList.remove("d-none");
                }
                button.innerHTML = isQueued
                    ? '<i class="bi bi-hourglass-split"></i> Backup Request Queued'
                    : '<i class="bi bi-hourglass-split"></i> Request Pending';
                setFeatureStatus(status, result.message || "Transaction request sent.");
                await loadProducts(productPage);
            } catch (error) {
                console.error("Transaction request could not be sent.", error);
                button.disabled = false;
                setFeatureStatus(status, error.message || "Unable to send the request.", true);
            }
        });

        const starPicker = document.getElementById("sellerStarPicker");
        starPicker?.addEventListener("mouseleave", function () {
            updateStarPicker(0);
        });
        document.querySelectorAll("#sellerStarPicker [data-star]").forEach(function (button) {
            button.addEventListener("mouseenter", function () {
                updateStarPicker(Number(button.dataset.star));
            });
            button.addEventListener("focus", function () {
                updateStarPicker(Number(button.dataset.star));
            });
            button.addEventListener("blur", function () {
                updateStarPicker(0);
            });
            button.addEventListener("click", function () {
                selectedSellerRating = Number(button.dataset.star);
                updateStarPicker(0);
            });
        });

        document.getElementById("sellerRatingForm")?.addEventListener("submit", async function (event) {
            event.preventDefault();
            const form = event.currentTarget;
            const status = document.getElementById("sellerRatingStatus");
            if (!activeProduct || selectedSellerRating < 1) {
                setFeatureStatus(status, "Choose a star rating before saving.", true);
                return;
            }

            const submitButton = form.querySelector('button[type="submit"]');
            submitButton.disabled = true;
            setFeatureStatus(status, "Saving your rating…");
            const formData = new FormData();
            formData.set("seller_user_id", String(activeProduct.sellerId));
            formData.set("listing_id", String(activeProduct.listingId));
            formData.set("rating", String(selectedSellerRating));
            formData.set("review_text", document.getElementById("sellerReviewInput")?.value.trim() || "");

            try {
                const result = await requestFeatureJson("api/ratings.php", {
                    method: "POST",
                    headers: { "X-CSRF-Token": form.dataset.csrfToken || "" },
                    body: formData
                });
                renderRatingSummary(result, activeProduct);
                setFeatureStatus(status, result.message || "Rating saved.");
                const updated = products.find((item) => item.id === activeProduct.id);
                if (updated) {
                    updated.sellerRatingAvg = result.averageRating;
                    updated.sellerRatingCount = result.totalRatings;
                }
            } catch (error) {
                console.error("Seller rating could not be saved.", error);
                setFeatureStatus(status, error.message || "Unable to save your rating.", true);
            } finally {
                submitButton.disabled = false;
            }
        });

        const commentImageInput = document.getElementById("listingCommentImage");
        const commentImagePreviewWrap = document.getElementById("listingCommentImagePreviewWrap");
        const commentImagePreview = document.getElementById("listingCommentImagePreview");
        const commentImageClear = document.getElementById("listingCommentImageClear");
        let commentPreviewUrl = null;

        function clearCommentImageSelection() {
            if (commentPreviewUrl) {
                URL.revokeObjectURL(commentPreviewUrl);
                commentPreviewUrl = null;
            }
            if (commentImageInput) {
                commentImageInput.value = "";
            }
            if (commentImagePreview) {
                commentImagePreview.src = "";
            }
            commentImagePreviewWrap?.classList.add("d-none");
        }

        commentImageInput?.addEventListener("change", function () {
            if (commentPreviewUrl) {
                URL.revokeObjectURL(commentPreviewUrl);
                commentPreviewUrl = null;
            }
            const file = commentImageInput.files?.[0];
            if (!file) {
                clearCommentImageSelection();
                return;
            }
            commentPreviewUrl = URL.createObjectURL(file);
            if (commentImagePreview) {
                commentImagePreview.src = commentPreviewUrl;
            }
            commentImagePreviewWrap?.classList.remove("d-none");
        });
        commentImageClear?.addEventListener("click", clearCommentImageSelection);

        document.getElementById("listingCommentForm")?.addEventListener("submit", async function (event) {
            event.preventDefault();
            const form = event.currentTarget;
            const input = document.getElementById("listingCommentInput");
            const list = document.getElementById("listingCommentsList");
            const status = document.getElementById("listingCommentStatus");
            if (!activeProduct || !input || !list || !input.value.trim()) {
                return;
            }

            const submitButton = form.querySelector('button[type="submit"]');
            submitButton.disabled = true;
            setFeatureStatus(status, "Posting your comment…");
            const formData = new FormData();
            formData.set("listing_id", String(activeProduct.listingId));
            formData.set("comment_text", input.value.trim());
            if (commentImageInput?.files?.[0]) {
                formData.set("image", commentImageInput.files[0]);
            }

            try {
                const result = await requestFeatureJson("api/comments.php", {
                    method: "POST",
                    headers: { "X-CSRF-Token": form.dataset.csrfToken || "" },
                    body: formData
                });
                const emptyMessage = list.querySelector(".listing-comments-empty");
                emptyMessage?.remove();
                renderComment(result.comment, list);
                updateListingCommentCount();
                input.value = "";
                clearCommentImageSelection();
                setFeatureStatus(status, "Comment posted.");
            } catch (error) {
                console.error("Listing comment could not be posted.", error);
                setFeatureStatus(status, error.message || "Unable to post your comment.", true);
            } finally {
                submitButton.disabled = false;
            }
        });

        loadProducts(1);
    }

    function createListingPhotoManager(options) {
        const {
            rootEl,
            inputEl,
            emptyEl,
            gridEl,
            toolbarEl,
            addBtnEl,
            clearBtnEl,
            resetBtnEl,
            countEl,
            feedbackEl,
            maxPhotos = 5,
            mode = "create"
        } = options;

        const allowedTypes = ["image/jpeg", "image/png", "image/webp"];
        const maxFileBytes = 2 * 1024 * 1024;
        let items = [];
        let originalExistingPaths = [];
        let nextId = 1;
        let dragSourceIndex = null;

        function setFeedback(message, variant = "warning") {
            if (!feedbackEl) {
                return;
            }
            if (!message) {
                feedbackEl.textContent = "";
                feedbackEl.className = "photo-uploader__feedback d-none";
                return;
            }
            feedbackEl.textContent = message;
            feedbackEl.className = `photo-uploader__feedback photo-uploader__feedback--${variant}`;
        }

        function revokeItemUrl(item) {
            if (item && item.kind === "new" && item.src && item.src.startsWith("blob:")) {
                URL.revokeObjectURL(item.src);
            }
        }

        function clearAllItems() {
            items.forEach(revokeItemUrl);
            items = [];
        }

        function hasChangedFromOriginal() {
            if (mode !== "edit") {
                return false;
            }
            if (items.length !== originalExistingPaths.length) {
                return true;
            }
            return items.some((item, idx) => item.kind !== "existing" || item.path !== originalExistingPaths[idx]);
        }

        function openPicker() {
            if (!inputEl || items.length >= maxPhotos) {
                return;
            }
            inputEl.value = "";
            inputEl.click();
        }

        function addFiles(fileList) {
            const incoming = Array.from(fileList || []);
            if (!incoming.length) {
                return;
            }

            let remaining = maxPhotos - items.length;
            if (remaining <= 0) {
                setFeedback(`Maximum ${maxPhotos} photos reached. Remove a photo first to add another.`, "warning");
                return;
            }

            const skippedInvalid = [];
            let skippedOverflow = 0;
            let addedCount = 0;

            incoming.forEach(function (file) {
                if (!allowedTypes.includes(file.type) || file.size < 1 || file.size > maxFileBytes) {
                    skippedInvalid.push(file.name || "file");
                    return;
                }
                if (remaining <= 0) {
                    skippedOverflow += 1;
                    return;
                }
                items.push({
                    id: nextId++,
                    kind: "new",
                    file,
                    src: URL.createObjectURL(file)
                });
                remaining -= 1;
                addedCount += 1;
            });

            const notes = [];
            if (skippedInvalid.length > 0) {
                const sample = skippedInvalid.slice(0, 2).join(", ");
                const more = skippedInvalid.length > 2 ? ` +${skippedInvalid.length - 2} more` : "";
                notes.push(`Skipped ${sample}${more} (must be JPG, PNG, or WEBP under 2MB).`);
            }
            if (skippedOverflow > 0) {
                notes.push(`Limit is ${maxPhotos} photos — ${skippedOverflow} extra photo${skippedOverflow === 1 ? "" : "s"} skipped.`);
            }

            if (notes.length > 0) {
                setFeedback(notes.join(" "), addedCount > 0 ? "warning" : "danger");
            } else {
                setFeedback("");
            }

            render();
        }

        function removeAt(index) {
            if (index < 0 || index >= items.length) {
                return;
            }
            const [removed] = items.splice(index, 1);
            revokeItemUrl(removed);
            setFeedback("");
            render();
        }

        function setAsCover(index) {
            if (index <= 0 || index >= items.length) {
                return;
            }
            const [selected] = items.splice(index, 1);
            items.unshift(selected);
            render();
        }

        function moveItem(fromIndex, toIndex) {
            if (
                fromIndex === toIndex ||
                fromIndex < 0 ||
                toIndex < 0 ||
                fromIndex >= items.length ||
                toIndex >= items.length
            ) {
                return;
            }
            const [moved] = items.splice(fromIndex, 1);
            items.splice(toIndex, 0, moved);
            render();
        }

        function render() {
            if (countEl) {
                countEl.textContent = `${items.length} / ${maxPhotos}`;
                countEl.classList.toggle("is-full", items.length >= maxPhotos);
            }

            const hasPhotos = items.length > 0;
            emptyEl?.classList.toggle("d-none", hasPhotos);
            gridEl?.classList.toggle("d-none", !hasPhotos);
            toolbarEl?.classList.toggle("d-none", !hasPhotos);

            if (addBtnEl) {
                addBtnEl.classList.toggle("d-none", items.length >= maxPhotos);
            }
            if (clearBtnEl) {
                clearBtnEl.classList.toggle("d-none", items.length === 0);
            }
            if (resetBtnEl) {
                resetBtnEl.classList.toggle("d-none", !hasChangedFromOriginal());
            }

            if (!gridEl) {
                return;
            }

            gridEl.replaceChildren();
            if (!hasPhotos) {
                return;
            }

            items.forEach(function (item, index) {
                const tile = document.createElement("div");
                tile.className = `photo-uploader__tile${index === 0 ? " is-cover" : ""}`;
                tile.dataset.photoIndex = String(index);
                if (items.length > 1) {
                    tile.draggable = true;
                }

                const img = document.createElement("img");
                img.src = item.src;
                img.alt = index === 0 ? "Cover photo preview" : `Product photo ${index + 1}`;
                img.draggable = false;
                img.addEventListener("error", function onErr() {
                    img.removeEventListener("error", onErr);
                    img.src = "images/no-image.jpg";
                });

                const topBar = document.createElement("div");
                topBar.className = "photo-uploader__tile-top";

                if (index === 0) {
                    const coverBadge = document.createElement("span");
                    coverBadge.className = "photo-uploader__cover-badge";
                    coverBadge.innerHTML = '<i class="bi bi-star-fill" aria-hidden="true"></i> Cover';
                    topBar.append(coverBadge);
                } else {
                    const coverBtn = document.createElement("button");
                    coverBtn.type = "button";
                    coverBtn.className = "photo-uploader__set-cover";
                    coverBtn.title = "Set as cover photo";
                    coverBtn.setAttribute("aria-label", `Set photo ${index + 1} as cover`);
                    coverBtn.innerHTML = '<i class="bi bi-star" aria-hidden="true"></i> Set Cover';
                    coverBtn.addEventListener("click", function (event) {
                        event.stopPropagation();
                        setAsCover(index);
                    });
                    topBar.append(coverBtn);
                }

                const removeBtn = document.createElement("button");
                removeBtn.type = "button";
                removeBtn.className = "photo-uploader__remove";
                removeBtn.title = "Remove photo";
                removeBtn.setAttribute("aria-label", `Remove photo ${index + 1}`);
                removeBtn.innerHTML = '<i class="bi bi-x-lg" aria-hidden="true"></i>';
                removeBtn.addEventListener("click", function (event) {
                    event.stopPropagation();
                    removeAt(index);
                });
                topBar.append(removeBtn);

                const bottomBar = document.createElement("div");
                bottomBar.className = "photo-uploader__tile-bottom";
                const orderBadge = document.createElement("span");
                orderBadge.className = "photo-uploader__order";
                orderBadge.textContent = `#${index + 1}`;
                bottomBar.append(orderBadge);

                if (mode === "edit" && item.kind === "new") {
                    const newTag = document.createElement("span");
                    newTag.className = "photo-uploader__new-tag";
                    newTag.textContent = "New";
                    bottomBar.append(newTag);
                }

                if (items.length > 1) {
                    tile.addEventListener("dragstart", function (event) {
                        dragSourceIndex = index;
                        tile.classList.add("is-dragging");
                        if (event.dataTransfer) {
                            event.dataTransfer.effectAllowed = "move";
                            event.dataTransfer.setData("text/plain", String(index));
                        }
                    });
                    tile.addEventListener("dragend", function () {
                        dragSourceIndex = null;
                        tile.classList.remove("is-dragging");
                        gridEl.querySelectorAll(".is-drop-target").forEach((el) => el.classList.remove("is-drop-target"));
                    });
                    tile.addEventListener("dragover", function (event) {
                        if (dragSourceIndex === null) {
                            return;
                        }
                        event.preventDefault();
                        if (dragSourceIndex !== index) {
                            tile.classList.add("is-drop-target");
                        }
                    });
                    tile.addEventListener("dragleave", function () {
                        tile.classList.remove("is-drop-target");
                    });
                    tile.addEventListener("drop", function (event) {
                        if (dragSourceIndex === null) {
                            return;
                        }
                        event.preventDefault();
                        event.stopPropagation();
                        tile.classList.remove("is-drop-target");
                        const from = dragSourceIndex;
                        dragSourceIndex = null;
                        moveItem(from, index);
                    });
                }

                tile.append(img, topBar, bottomBar);
                gridEl.append(tile);
            });

            if (items.length < maxPhotos) {
                const remaining = maxPhotos - items.length;
                const secondaryCount = Math.max(0, items.length - 1);
                const spanFullRow = secondaryCount % 2 === 0;
                const addTile = document.createElement("button");
                addTile.type = "button";
                addTile.className = `photo-uploader__add-tile${spanFullRow ? " is-wide" : ""}`;
                addTile.innerHTML = spanFullRow
                    ? `<i class="bi bi-plus-circle-fill" aria-hidden="true"></i><span>Add another photo</span><small>${remaining} slot${remaining === 1 ? "" : "s"} left</small>`
                    : `<i class="bi bi-plus-circle-fill" aria-hidden="true"></i><span>Add photo</span><small>${remaining} left</small>`;
                addTile.addEventListener("click", openPicker);
                gridEl.append(addTile);
            }
        }

        if (inputEl) {
            inputEl.addEventListener("change", function () {
                if (inputEl.files && inputEl.files.length > 0) {
                    addFiles(inputEl.files);
                }
                inputEl.value = "";
            });
        }

        if (emptyEl) {
            emptyEl.addEventListener("click", openPicker);
            emptyEl.addEventListener("keydown", function (event) {
                if (event.key === "Enter" || event.key === " ") {
                    event.preventDefault();
                    openPicker();
                }
            });
        }

        addBtnEl?.addEventListener("click", openPicker);

        clearBtnEl?.addEventListener("click", function () {
            clearAllItems();
            setFeedback("");
            render();
        });

        resetBtnEl?.addEventListener("click", function () {
            loadExisting(originalExistingPaths);
        });

        if (rootEl) {
            const isExternalFileDrag = function (event) {
                if (dragSourceIndex !== null) {
                    return false;
                }
                const types = Array.from(event.dataTransfer?.types || []);
                return types.includes("Files");
            };

            ["dragenter", "dragover"].forEach(function (evtName) {
                rootEl.addEventListener(evtName, function (event) {
                    if (!isExternalFileDrag(event)) {
                        return;
                    }
                    event.preventDefault();
                    rootEl.classList.add("is-dragover");
                });
            });

            rootEl.addEventListener("dragleave", function (event) {
                if (!rootEl.contains(event.relatedTarget)) {
                    rootEl.classList.remove("is-dragover");
                }
            });

            rootEl.addEventListener("drop", function (event) {
                rootEl.classList.remove("is-dragover");
                if (!isExternalFileDrag(event)) {
                    return;
                }
                event.preventDefault();
                if (event.dataTransfer?.files?.length) {
                    addFiles(event.dataTransfer.files);
                }
            });
        }

        function loadExisting(paths) {
            clearAllItems();
            const cleanPaths = Array.isArray(paths)
                ? paths.filter((p) => typeof p === "string" && p.trim() !== "" && p !== "images/no-image.jpg").slice(0, maxPhotos)
                : [];
            originalExistingPaths = cleanPaths.slice();
            items = cleanPaths.map(function (path) {
                return {
                    id: nextId++,
                    kind: "existing",
                    path,
                    src: path
                };
            });
            setFeedback("");
            render();
        }

        function reset() {
            clearAllItems();
            originalExistingPaths = [];
            if (inputEl) {
                inputEl.value = "";
            }
            setFeedback("");
            render();
        }

        function appendToFormData(formData) {
            formData.delete("images[]");
            formData.delete("photo_manifest");

            if (mode === "edit") {
                const manifest = [];
                let newIndex = 0;
                items.forEach(function (item) {
                    if (item.kind === "existing") {
                        manifest.push({ type: "existing", path: item.path });
                    } else if (item.kind === "new" && item.file) {
                        formData.append("images[]", item.file);
                        manifest.push({ type: "new", index: newIndex });
                        newIndex += 1;
                    }
                });
                formData.set("photo_manifest", JSON.stringify(manifest));
            } else {
                items.forEach(function (item) {
                    if (item.kind === "new" && item.file) {
                        formData.append("images[]", item.file);
                    }
                });
            }
        }

        render();

        return {
            getCount: () => items.length,
            loadExisting,
            reset,
            setFeedback,
            appendToFormData
        };
    }

    function setupItemListing() {
        const descriptionInput = document.getElementById("itemDescription");
        const descriptionCount = document.getElementById("itemDescriptionCount");
        const status = document.getElementById("itemSubmitStatus");
        const modalElement = document.getElementById("postItemModal");
        const form = document.getElementById("postItemForm");
        const transactionTypeInput = document.getElementById("itemTransactionType");
        const priceInput = document.getElementById("itemPrice");
        const priceLabel = document.getElementById("itemPriceLabel");
        const priceHint = document.getElementById("itemPriceHint");

        const photoManager = document.getElementById("postPhotoUploader")
            ? createListingPhotoManager({
                rootEl: document.getElementById("postPhotoUploader"),
                inputEl: document.getElementById("itemImage"),
                emptyEl: document.getElementById("postPhotoEmpty"),
                gridEl: document.getElementById("postPhotoGrid"),
                toolbarEl: document.getElementById("postPhotoToolbar"),
                addBtnEl: document.getElementById("postPhotoAddBtn"),
                clearBtnEl: document.getElementById("postPhotoClearBtn"),
                countEl: document.getElementById("itemPhotoCount"),
                feedbackEl: document.getElementById("postPhotoFeedback"),
                maxPhotos: 5,
                mode: "create"
            })
            : null;

        function updatePriceRequirement() {
            const txType = transactionTypeInput?.value || "Selling";
            const optionalPrice = ["Trading", "Borrowing"].includes(txType);
            if (priceInput) {
                priceInput.required = !optionalPrice;
                priceInput.min = optionalPrice ? "0" : "0.01";
                priceInput.placeholder = optionalPrice ? "Optional" : "0.00";
            }
            if (priceLabel) {
                if (txType === "Renting") {
                    priceLabel.textContent = "Rental Fee";
                } else if (optionalPrice) {
                    priceLabel.textContent = "Fee / Value (optional)";
                } else {
                    priceLabel.textContent = "Price";
                }
                priceLabel.classList.toggle("text-muted", optionalPrice);
            }
            priceHint?.classList.toggle("d-none", !optionalPrice);
        }

        function setItemStatus(message, variant) {
            if (!status) {
                return;
            }
            if (!message) {
                status.textContent = "";
                status.className = "alert d-none mt-3 mb-0";
                return;
            }
            status.textContent = message;
            status.className = `alert alert-${variant} mt-3 mb-0`;
        }

        transactionTypeInput?.addEventListener("change", updatePriceRequirement);
        updatePriceRequirement();

        if (descriptionInput && descriptionCount) {
            const updateCount = function () {
                descriptionCount.textContent = `${descriptionInput.value.length} / 5000`;
            };
            descriptionInput.addEventListener("input", updateCount);
            updateCount();
        }

        modalElement?.addEventListener("show.bs.modal", function () {
            setItemStatus("", "info");
        });

        if (!form) {
            return;
        }

        form.addEventListener("submit", async function (event) {
            event.preventDefault();

            const name = document.getElementById("itemName").value.trim();
            const category = document.getElementById("itemCategory").value;
            const price = priceInput.value.trim();
            const condition = document.getElementById("itemCondition").value;
            const description = document.getElementById("itemDescription").value.trim();
            const transactionType = transactionTypeInput?.value || "Selling";
            const submitButton = form.querySelector('button[type="submit"]');

            if (!name || !category || (!price && !["Trading", "Borrowing"].includes(transactionType)) ||
                !condition || !description) {
                setItemStatus("Please fill in all required fields.", "danger");
                return;
            }

            const numericPrice = price === "" ? 0 : Number(price);
            const priceMustBePositive = ["Selling", "Renting"].includes(transactionType);
            if (!Number.isFinite(numericPrice) || numericPrice < 0 ||
                (priceMustBePositive && numericPrice <= 0)) {
                setItemStatus(priceMustBePositive ? "Price must be greater than 0." : "Price cannot be negative.", "danger");
                return;
            }

            if (!photoManager || photoManager.getCount() < 1) {
                setItemStatus("Please add at least one product photo.", "danger");
                return;
            }

            setItemStatus("Submitting your listing for admin approval…", "info");
            if (submitButton) {
                submitButton.disabled = true;
            }

            const formData = new FormData(form);
            photoManager.appendToFormData(formData);

            try {
                const response = await fetch("api/products.php", {
                    method: "POST",
                    headers: { "X-CSRF-Token": form.dataset.csrfToken || "" },
                    body: formData
                });
                const rawBody = await response.text();
                let result = null;
                try {
                    result = JSON.parse(rawBody);
                } catch {
                    throw new Error("Server returned an unexpected response while saving your listing.");
                }
                if (!response.ok || !result.success || !result.product) {
                    throw new Error(result.message || "Your listing could not be submitted.");
                }

                const confirmationMessage = result.message ||
                    "Your listing has been submitted and is pending admin approval before appearing in the marketplace.";

                form.reset();
                photoManager.reset();
                updatePriceRequirement();
                if (descriptionCount) {
                    descriptionCount.textContent = "0 / 5000";
                }
                setItemStatus("", "info");

                if (modalElement) {
                    bootstrap.Modal.getInstance(modalElement)?.hide();
                }

                if (document.getElementById("myListingsContainer")) {
                    window.dispatchEvent(new CustomEvent("pupmarket:listing-created", {
                        detail: { message: confirmationMessage }
                    }));
                } else {
                    window.location.href = "my_listings.php?submitted=1";
                }
            } catch (error) {
                console.error("Marketplace listing could not be saved.", error);
                setItemStatus(
                    error instanceof Error ? error.message : "Your listing could not be submitted.",
                    "danger"
                );
            } finally {
                if (submitButton) {
                    submitButton.disabled = false;
                }
            }
        });
    }

    function setupMyListings() {
        const container = document.getElementById("myListingsContainer");
        const editForm = document.getElementById("editListingForm");
        if (!container || !editForm) {
            return;
        }

        const status = document.getElementById("myListingsStatus");
        const emptyState = document.getElementById("myListingsEmpty");
        const emptyTitle = document.getElementById("myListingsEmptyTitle");
        const emptySubtitle = document.getElementById("myListingsEmptySubtitle");
        const emptyCta = document.getElementById("myListingsEmptyCta");
        const filterBar = document.getElementById("myListingsFilterBar");
        const pagination = document.getElementById("myListingsPagination");
        const pageStatus = document.getElementById("myListingsPageStatus");
        const previousButton = document.getElementById("myListingsPrevious");
        const nextButton = document.getElementById("myListingsNext");
        const modalElement = document.getElementById("editListingModal");
        const editTransactionType = document.getElementById("editListingTransactionType");
        const editPrice = document.getElementById("editListingPrice");
        const editPriceLabel = document.getElementById("editListingPriceLabel");
        const editPriceHint = document.getElementById("editListingPriceHint");
        const editDescription = document.getElementById("editListingDescription");
        const editDescriptionCount = document.getElementById("editListingDescriptionCount");
        const editSubmitStatus = document.getElementById("editListingSubmitStatus");
        const editRejectionNotice = document.getElementById("editListingRejectionNotice");
        const editSubmitBtn = document.getElementById("editListingSubmitBtn");
        let listings = [];
        let currentPage = 1;
        let totalPages = 1;
        let activeStatusFilter = "all";

        const editPhotoManager = document.getElementById("editPhotoUploader")
            ? createListingPhotoManager({
                rootEl: document.getElementById("editPhotoUploader"),
                inputEl: document.getElementById("editListingImage"),
                emptyEl: document.getElementById("editPhotoEmpty"),
                gridEl: document.getElementById("editPhotoGrid"),
                toolbarEl: document.getElementById("editPhotoToolbar"),
                addBtnEl: document.getElementById("editPhotoAddBtn"),
                resetBtnEl: document.getElementById("editPhotoResetBtn"),
                countEl: document.getElementById("editListingPhotoCount"),
                feedbackEl: document.getElementById("editPhotoFeedback"),
                maxPhotos: 5,
                mode: "edit"
            })
            : null;

        function setEditModalStatus(message, type = "info") {
            if (!editSubmitStatus) {
                return;
            }
            if (!message) {
                editSubmitStatus.textContent = "";
                editSubmitStatus.className = "alert d-none mt-3 mb-0";
                return;
            }
            editSubmitStatus.textContent = message;
            editSubmitStatus.className = `alert alert-${type} mt-3 mb-0`;
        }

        function updateEditDescriptionCount() {
            if (editDescription && editDescriptionCount) {
                editDescriptionCount.textContent = `${editDescription.value.length} / 5000`;
            }
        }

        function updateEditPriceRequirement() {
            const txType = editTransactionType?.value || "Selling";
            const optionalPrice = ["Trading", "Borrowing"].includes(txType);
            if (editPrice) {
                editPrice.required = !optionalPrice;
                editPrice.min = optionalPrice ? "0" : "0.01";
            }
            if (editPriceLabel) {
                if (txType === "Renting") {
                    editPriceLabel.textContent = "Rental Fee";
                } else if (optionalPrice) {
                    editPriceLabel.textContent = "Fee / Value (optional)";
                } else {
                    editPriceLabel.textContent = "Price";
                }
            }
            editPriceHint?.classList.toggle("d-none", !optionalPrice);
        }

        editTransactionType?.addEventListener("change", updateEditPriceRequirement);
        editDescription?.addEventListener("input", updateEditDescriptionCount);
        modalElement?.addEventListener("hidden.bs.modal", function () {
            editPhotoManager?.reset();
            setEditModalStatus("");
            if (editRejectionNotice) {
                editRejectionNotice.textContent = "";
                editRejectionNotice.classList.add("d-none");
            }
        });
        updateEditPriceRequirement();

        function setStatus(message, type = "info") {
            if (!status) {
                return;
            }
            status.textContent = message;
            status.className = `alert alert-${type}`;
        }

        function updateStatusCountBadges(counts) {
            if (!counts || !filterBar) {
                return;
            }
            ["all", "pending", "approved", "rejected"].forEach(function (key) {
                const badge = filterBar.querySelector(`[data-status-count="${key}"]`);
                if (badge) {
                    badge.textContent = String(Number(counts[key] || 0));
                }
            });
        }

        function makeManagedCard(product) {
            const column = createProductCard(product);
            const card = column.querySelector(".product-card");
            const body = column.querySelector(".card-body");
            body.querySelector("button[data-product-id]")?.remove();

            const photoCount = Array.isArray(product.images) ? product.images.length : 1;
            if (card && photoCount > 1) {
                card.classList.add("position-relative");
                const photoBadge = document.createElement("span");
                photoBadge.className = "listing-photo-count-pill";
                photoBadge.innerHTML = `<i class="bi bi-images" aria-hidden="true"></i> ${photoCount}`;
                card.prepend(photoBadge);
            }

            const approvalStatus = product.approvalStatus || "approved";
            const statusMeta = {
                pending: {
                    cls: "listing-approval-badge--pending",
                    icon: "bi-hourglass-split",
                    label: "Pending Approval"
                },
                approved: {
                    cls: "listing-approval-badge--approved",
                    icon: "bi-check-circle-fill",
                    label: "Approved · Live"
                },
                rejected: {
                    cls: "listing-approval-badge--rejected",
                    icon: "bi-x-circle-fill",
                    label: "Rejected"
                }
            }[approvalStatus] || {
                cls: "listing-approval-badge--approved",
                icon: "bi-check-circle-fill",
                label: "Approved"
            };

            const statusRow = document.createElement("div");
            statusRow.className = "listing-approval-row mb-2";
            const statusPill = document.createElement("span");
            statusPill.className = `listing-approval-badge ${statusMeta.cls}`;
            statusPill.innerHTML = `<i class="bi ${statusMeta.icon}" aria-hidden="true"></i> ${statusMeta.label}`;
            statusRow.append(statusPill);
            body.prepend(statusRow);

            if (approvalStatus === "pending") {
                const pendingNote = document.createElement("p");
                pendingNote.className = "listing-status-note listing-status-note--pending";
                pendingNote.textContent = "Waiting for admin approval before appearing in the public marketplace.";
                body.append(pendingNote);
            } else if (approvalStatus === "rejected") {
                const rejectionNote = document.createElement("p");
                rejectionNote.className = "listing-status-note listing-status-note--rejected";
                rejectionNote.textContent = product.approvalNote
                    ? `Admin note: ${product.approvalNote}`
                    : "This listing was not approved. Edit and save to resubmit for review.";
                body.append(rejectionNote);
            }

            const actions = document.createElement("div");
            actions.className = "listing-management-actions";

            const editButton = document.createElement("button");
            editButton.type = "button";
            editButton.className = approvalStatus === "rejected" ? "btn btn-pup" : "btn btn-outline-pup";
            editButton.dataset.editListing = String(product.listingId);
            editButton.textContent = approvalStatus === "rejected" ? "Edit & Resubmit" : "Edit";

            const deleteButton = document.createElement("button");
            deleteButton.type = "button";
            deleteButton.className = "btn btn-outline-danger";
            deleteButton.dataset.deleteListing = String(product.listingId);
            deleteButton.textContent = "Delete";

            actions.append(editButton, deleteButton);
            body.append(actions);
            return column;
        }

        async function loadListings(page = currentPage, successMessage = "") {
            setStatus("Loading your listings…", "info");
            try {
                const params = new URLSearchParams({
                    mine: "1",
                    page: String(page),
                    per_page: "12"
                });
                if (activeStatusFilter !== "all") {
                    params.set("approval_status", activeStatusFilter);
                }
                const response = await fetch(`api/products.php?${params.toString()}`, {
                    headers: { "Accept": "application/json" }
                });
                const result = await response.json();
                if (
                    !response.ok ||
                    !result.success ||
                    !Array.isArray(result.products) ||
                    !result.pagination
                ) {
                    throw new Error(result.message || "Unable to load your listings.");
                }

                listings = result.products;
                currentPage = Number(result.pagination.page);
                totalPages = Number(result.pagination.totalPages);
                updateStatusCountBadges(result.statusCounts);
                container.replaceChildren(...listings.map(makeManagedCard));
                const isEmpty = Number(result.pagination.total) === 0;
                if (emptyState) {
                    emptyState.classList.toggle("d-none", !isEmpty);
                    if (isEmpty && emptyTitle && emptySubtitle) {
                        const emptyCopy = {
                            all: ["You have no listings yet", "Post an item to submit it for admin approval.", true],
                            pending: ["No listings pending approval", "Any new listing you submit will appear here while awaiting review.", true],
                            approved: ["No approved listings yet", "Once an admin approves your submitted listings, they will appear here.", false],
                            rejected: ["No rejected listings", "Listings that need changes from an admin review appear here.", false]
                        }[activeStatusFilter] || ["No listings found", "", false];
                        emptyTitle.textContent = emptyCopy[0];
                        emptySubtitle.textContent = emptyCopy[1];
                        emptyCta?.classList.toggle("d-none", !emptyCopy[2]);
                    }
                }
                pagination?.classList.toggle("d-none", totalPages <= 1);
                if (pageStatus) {
                    pageStatus.textContent =
                        `Page ${currentPage} of ${totalPages} · ${Number(result.pagination.total)} listings`;
                }
                if (previousButton) {
                    previousButton.disabled = currentPage <= 1;
                }
                if (nextButton) {
                    nextButton.disabled = currentPage >= totalPages;
                }
                if (successMessage) {
                    setStatus(successMessage, "success");
                } else {
                    status?.classList.add("d-none");
                }
            } catch (error) {
                console.error("Your marketplace listings could not be loaded.", error);
                setStatus(
                    error instanceof Error ? error.message : "Unable to load your listings.",
                    "danger"
                );
            }
        }

        filterBar?.addEventListener("click", function (event) {
            const btn = event.target.closest("[data-my-status-filter]");
            if (!btn) {
                return;
            }
            const nextFilter = btn.dataset.myStatusFilter || "all";
            if (nextFilter === activeStatusFilter) {
                return;
            }
            activeStatusFilter = nextFilter;
            filterBar.querySelectorAll("[data-my-status-filter]").forEach(function (pill) {
                const active = pill.dataset.myStatusFilter === activeStatusFilter;
                pill.classList.toggle("active", active);
                pill.setAttribute("aria-selected", active ? "true" : "false");
            });
            loadListings(1);
        });

        function sendListingAction(formData) {
            return fetch("api/products.php", {
                method: "POST",
                headers: { "X-CSRF-Token": editForm.dataset.csrfToken || "" },
                body: formData
            }).then(async function (response) {
                const result = await response.json();
                if (!response.ok || !result.success) {
                    throw new Error(result.message || "Unable to save the listing.");
                }
                return result;
            });
        }

        container.addEventListener("click", async function (event) {
            const editButton = event.target.closest("[data-edit-listing]");
            if (editButton) {
                const listing = listings.find(
                    (item) => String(item.listingId) === editButton.dataset.editListing
                );
                if (!listing) {
                    return;
                }

                editForm.querySelector('[name="listing_id"]').value = String(listing.listingId);
                editForm.querySelector('[name="name"]').value = listing.name;
                editForm.querySelector('[name="transaction_type"]').value = listing.transactionType || "Selling";
                editForm.querySelector('[name="category"]').value = listing.category;
                editForm.querySelector('[name="price"]').value = String(listing.price);
                editForm.querySelector('[name="condition"]').value = listing.condition;
                editForm.querySelector('[name="description"]').value = listing.description;

                const existingImages = Array.isArray(listing.images) && listing.images.length
                    ? listing.images
                    : (listing.image ? [listing.image] : []);
                editPhotoManager?.loadExisting(existingImages);

                const isRejected = listing.approvalStatus === "rejected";
                if (editRejectionNotice) {
                    if (isRejected) {
                        editRejectionNotice.textContent = listing.approvalNote
                            ? `Rejected by admin: ${listing.approvalNote} — Save your changes to resubmit for approval.`
                            : "This listing was rejected. Save your changes to resubmit it for admin approval.";
                        editRejectionNotice.classList.remove("d-none");
                    } else {
                        editRejectionNotice.textContent = "";
                        editRejectionNotice.classList.add("d-none");
                    }
                }
                if (editSubmitBtn) {
                    editSubmitBtn.innerHTML = isRejected
                        ? '<i class="bi bi-send-check me-1"></i> Save &amp; Resubmit'
                        : '<i class="bi bi-check-lg me-1"></i> Save Changes';
                }

                updateEditDescriptionCount();
                updateEditPriceRequirement();
                setEditModalStatus("");
                bootstrap.Modal.getOrCreateInstance(modalElement).show();
                return;
            }

            const deleteButton = event.target.closest("[data-delete-listing]");
            if (!deleteButton) {
                return;
            }

            const listingId = deleteButton.dataset.deleteListing;
            const listing = listings.find((item) => String(item.listingId) === listingId);
            if (!listing) {
                return;
            }
            const confirmed = await window.IskoFindsDialog.confirm({
                title: "Delete Listing",
                message: `Delete "${listing.name}"?`,
                detail: "This listing and its photos will be permanently removed. This cannot be undone.",
                confirmText: "Delete Listing",
                variant: "danger",
                icon: "bi-trash3-fill"
            });
            if (!confirmed) {
                return;
            }

            deleteButton.disabled = true;
            setStatus("Removing listing…", "info");
            const formData = new FormData();
            formData.set("action", "delete");
            formData.set("listing_id", listingId);
            try {
                await sendListingAction(formData);
                await loadListings(currentPage, "Listing removed.");
            } catch (error) {
                console.error("Marketplace listing could not be removed.", error);
                setStatus(
                    error instanceof Error ? error.message : "Unable to remove the listing.",
                    "danger"
                );
                deleteButton.disabled = false;
            }
        });

        editForm.addEventListener("submit", async function (event) {
            event.preventDefault();
            if (!editForm.reportValidity()) {
                return;
            }
            if (!editPhotoManager || editPhotoManager.getCount() < 1) {
                setEditModalStatus("Please keep or add at least one product photo.", "danger");
                return;
            }

            const submitButton = editForm.querySelector('button[type="submit"]');
            submitButton.disabled = true;
            setEditModalStatus("Saving changes…", "info");
            const formData = new FormData(editForm);
            formData.set("action", "update");
            editPhotoManager.appendToFormData(formData);
            try {
                const result = await sendListingAction(formData);
                bootstrap.Modal.getInstance(modalElement)?.hide();
                editForm.reset();
                editPhotoManager.reset();
                await loadListings(currentPage, result.message || "Listing updated.");
            } catch (error) {
                console.error("Marketplace listing could not be updated.", error);
                setEditModalStatus(
                    error instanceof Error ? error.message : "Unable to update the listing.",
                    "danger"
                );
            } finally {
                submitButton.disabled = false;
            }
        });

        previousButton?.addEventListener("click", function () {
            if (currentPage > 1) {
                loadListings(currentPage - 1);
            }
        });
        nextButton?.addEventListener("click", function () {
            if (currentPage < totalPages) {
                loadListings(currentPage + 1);
            }
        });

        window.addEventListener("pupmarket:listing-created", function (event) {
            if (activeStatusFilter === "approved" || activeStatusFilter === "rejected") {
                activeStatusFilter = "all";
                filterBar?.querySelectorAll("[data-my-status-filter]").forEach(function (pill) {
                    const active = pill.dataset.myStatusFilter === "all";
                    pill.classList.toggle("active", active);
                    pill.setAttribute("aria-selected", active ? "true" : "false");
                });
            }
            const msg = event.detail?.message ||
                "Listing submitted for admin approval. It will appear in the marketplace once approved.";
            loadListings(1, msg);
        });

        const urlParams = new URLSearchParams(window.location.search);
        let initialBanner = "";
        if (urlParams.get("submitted") === "1") {
            initialBanner = "Your listing has been submitted for admin approval! It will appear in the public marketplace once approved.";
            urlParams.delete("submitted");
            const nextQuery = urlParams.toString();
            const cleanUrl = window.location.pathname + (nextQuery ? `?${nextQuery}` : "") + window.location.hash;
            window.history.replaceState({}, "", cleanUrl);
        }

        loadListings(1, initialBanner);
    }

    function createOtpRequester({ button, emailInput, statusEl, otpInput, endpoint, defaultLabel, resendLabel }) {
        let cooldownTimer = null;

        function setStatus(text, isError) {
            if (!statusEl) {
                return;
            }
            statusEl.textContent = text;
            statusEl.className = `form-text mt-2 ${isError ? "text-danger" : "text-success"}`;
        }

        function startCooldown(seconds) {
            if (!button) {
                return;
            }
            if (cooldownTimer) {
                clearInterval(cooldownTimer);
            }
            let remaining = seconds;
            button.disabled = true;
            button.textContent = `Resend (${remaining}s)`;

            cooldownTimer = setInterval(function () {
                remaining -= 1;
                if (remaining <= 0) {
                    clearInterval(cooldownTimer);
                    cooldownTimer = null;
                    button.disabled = false;
                    button.textContent = resendLabel;
                } else {
                    button.textContent = `Resend (${remaining}s)`;
                }
            }, 1000);
        }

        async function requestOtp() {
            if (!emailInput) {
                return false;
            }

            const email = emailInput.value.trim().toLowerCase();
            if (!email || !email.endsWith("@iskolarngbayan.pup.edu.ph")) {
                setStatus("Enter a valid @iskolarngbayan.pup.edu.ph email first.", true);
                emailInput.focus();
                return false;
            }

            if (button) {
                button.disabled = true;
                button.textContent = "Sending...";
            }
            setStatus("Sending verification code...", false);

            try {
                const response = await fetch(endpoint, {
                    method: "POST",
                    headers: { "Content-Type": "application/json" },
                    body: JSON.stringify({ email })
                });

                const data = await response.json();
                if (!response.ok || !data.success) {
                    setStatus(data.message || "Failed to send verification code.", true);
                    if (data.retry_after && Number(data.retry_after) > 0) {
                        startCooldown(Number(data.retry_after));
                    } else if (button) {
                        button.disabled = false;
                        button.textContent = defaultLabel;
                    }
                    return false;
                }

                setStatus(data.message || "Verification code sent to your PUP Webmail.", false);
                startCooldown(60);
                otpInput?.focus();
                return true;
            } catch (error) {
                setStatus("Network error while sending verification code. Please try again.", true);
                if (button) {
                    button.disabled = false;
                    button.textContent = defaultLabel;
                }
                return false;
            }
        }

        button?.addEventListener("click", requestOtp);
        return { requestOtp, setStatus };
    }

    function bindPasswordMatch(passwordInput, confirmInput) {
        if (!passwordInput || !confirmInput) {
            return function () {};
        }

        function validate() {
            confirmInput.setCustomValidity(
                confirmInput.value && confirmInput.value !== passwordInput.value
                    ? "Passwords do not match."
                    : ""
            );
        }

        passwordInput.addEventListener("input", validate);
        confirmInput.addEventListener("input", validate);
        return validate;
    }

    function setupAuthForms() {
        document.querySelectorAll("[data-password-toggle]").forEach(function (button) {
            button.addEventListener("click", function () {
                const input = document.getElementById(button.dataset.passwordToggle);
                if (!input) {
                    return;
                }

                const isPassword = input.type === "password";
                input.type = isPassword ? "text" : "password";
                button.setAttribute(
                    "aria-label",
                    `${isPassword ? "Hide" : "Show"} ${input.id.toLowerCase().includes("confirm") ? "confirm password" : "password"}`
                );
                button.innerHTML = `<i class="bi ${isPassword ? "bi-eye-slash" : "bi-eye"}"></i>`;
            });
        });

        const registerForm = document.getElementById("registerForm");
        if (registerForm) {
            const otpBox = document.getElementById("otpVerificationBox");
            const otpInput = document.getElementById("otpCode");
            const registerSubmitBtn = document.getElementById("registerSubmitBtn");
            const validateRegMatch = bindPasswordMatch(
                document.getElementById("registerPassword"),
                document.getElementById("confirmPassword")
            );
            const registerOtp = createOtpRequester({
                button: document.getElementById("sendOtpBtn"),
                emailInput: document.getElementById("registerEmail"),
                statusEl: document.getElementById("otpStatus"),
                otpInput,
                endpoint: "api/send_otp.php",
                defaultLabel: "Send OTP",
                resendLabel: "Resend OTP"
            });

            registerForm.addEventListener("submit", function (event) {
                validateRegMatch();

                if (otpBox && otpBox.classList.contains("d-none")) {
                    event.preventDefault();
                    if (!registerForm.reportValidity()) {
                        return;
                    }

                    otpBox.classList.remove("d-none");
                    if (otpInput) {
                        otpInput.required = true;
                    }
                    if (registerSubmitBtn) {
                        registerSubmitBtn.innerHTML = '<i class="bi bi-person-check-fill"></i> Verify &amp; Register Account';
                    }
                    registerOtp.requestOtp();
                }
            });
        }

        const forgotForm = document.getElementById("forgotPasswordForm");
        if (forgotForm) {
            const resetFieldsBox = document.getElementById("resetFieldsBox");
            const resetOtpInput = document.getElementById("resetOtpCode");
            const resetNewPassword = document.getElementById("resetNewPassword");
            const resetConfirmPassword = document.getElementById("resetConfirmPassword");
            const resetSubmitBtn = document.getElementById("resetSubmitBtn");
            const validateResetMatch = bindPasswordMatch(resetNewPassword, resetConfirmPassword);
            const resetOtp = createOtpRequester({
                button: document.getElementById("sendResetOtpBtn"),
                emailInput: document.getElementById("resetEmail"),
                statusEl: document.getElementById("resetOtpStatus"),
                otpInput: resetOtpInput,
                endpoint: "api/send_reset_otp.php",
                defaultLabel: "Send Code",
                resendLabel: "Resend Code"
            });

            forgotForm.addEventListener("submit", async function (event) {
                validateResetMatch();

                if (resetFieldsBox && resetFieldsBox.classList.contains("d-none")) {
                    event.preventDefault();
                    if (!forgotForm.reportValidity()) {
                        return;
                    }

                    resetFieldsBox.classList.remove("d-none");
                    if (resetOtpInput) {
                        resetOtpInput.required = true;
                    }
                    if (resetNewPassword) {
                        resetNewPassword.required = true;
                    }
                    if (resetConfirmPassword) {
                        resetConfirmPassword.required = true;
                    }
                    if (resetSubmitBtn) {
                        resetSubmitBtn.innerHTML = '<i class="bi bi-arrow-repeat"></i> Reset Password';
                    }
                    await resetOtp.requestOtp();
                }
            });
        }
    }

    function setupAuthTabAnimation() {
        const authCard = document.querySelector(".auth-card");
        const authSwitch = authCard?.querySelector(".auth-switch");
        if (!authCard || !authSwitch) {
            return;
        }

        const activeTab = authSwitch.querySelector(".active");
        const inactiveLink = authSwitch.querySelector("a");
        if (!activeTab || !inactiveLink) {
            return;
        }

        const pill = document.createElement("div");
        pill.className = "auth-switch-pill";
        pill.setAttribute("aria-hidden", "true");
        authSwitch.prepend(pill);
        authSwitch.classList.add("has-pill");

        function placePill(targetEl, animate) {
            if (!animate) {
                pill.style.transition = "none";
            }
            pill.style.width = `${targetEl.offsetWidth}px`;
            pill.style.transform = `translateX(${targetEl.offsetLeft}px)`;
            if (!animate) {
                pill.getBoundingClientRect();
                pill.style.transition = "";
            }
        }

        const contentEls = Array.from(authCard.children).filter(
            (el) => el !== authSwitch
        );

        const pendingDir = sessionStorage.getItem("iskofindsAuthTabDir");
        if (pendingDir === "to-register" || pendingDir === "to-login") {
            sessionStorage.removeItem("iskofindsAuthTabDir");
            placePill(inactiveLink, false);
            requestAnimationFrame(function () {
                placePill(activeTab, true);
            });
            const enterClass = pendingDir === "to-register" ? "auth-anim-enter-right" : "auth-anim-enter-left";
            contentEls.forEach((el) => el.classList.add(enterClass));
        } else {
            placePill(activeTab, false);
        }

        window.addEventListener("resize", function () {
            placePill(activeTab, false);
        });

        const switchLinks = authCard.querySelectorAll('.auth-switch a, p a[href="register.php"], p a[href="login.php"]');
        switchLinks.forEach(function (link) {
            link.addEventListener("click", function (event) {
                if (event.metaKey || event.ctrlKey || event.shiftKey || event.altKey || event.button !== 0) {
                    return;
                }
                if (window.matchMedia("(prefers-reduced-motion: reduce)").matches) {
                    return;
                }

                event.preventDefault();
                const href = link.getAttribute("href") || "";
                const goingToRegister = href.includes("register.php");

                sessionStorage.setItem(
                    "iskofindsAuthTabDir",
                    goingToRegister ? "to-register" : "to-login"
                );

                activeTab.classList.remove("active");
                inactiveLink.classList.add("active");
                placePill(inactiveLink, true);

                const exitClass = goingToRegister ? "auth-anim-exit-left" : "auth-anim-exit-right";
                contentEls.forEach((el) => el.classList.add(exitClass));

                setTimeout(function () {
                    window.location.href = link.href;
                }, 180);
            });
        });
    }

    function setupLoginHeroAnimation() {
        const hero = document.querySelector('.hero-section[data-login-success="true"]');
        if (!hero) {
            return;
        }

        const reduceMotion = window.matchMedia("(prefers-reduced-motion: reduce)").matches;
        const welcome = document.createElement("section");
        welcome.className = `login-welcome${reduceMotion ? " is-reduced-motion" : ""}`;
        welcome.setAttribute("role", "status");
        welcome.setAttribute("aria-live", "polite");
        welcome.innerHTML = `
            <div class="login-welcome__content">
                <p class="login-welcome__eyebrow">PUP BIÑAN STUDENT MARKETPLACE</p>
                <div class="login-welcome__visual" aria-hidden="true">
                    <img src="images/login-welcome.png" alt="">
                    <span class="login-welcome__item login-welcome__item--book"><i class="bi bi-book-half"></i></span>
                    <span class="login-welcome__item login-welcome__item--bag"><i class="bi bi-bag-heart-fill"></i></span>
                    <span class="login-welcome__item login-welcome__item--calculator"><i class="bi bi-calculator-fill"></i></span>
                    <span class="login-welcome__item login-welcome__item--journal"><i class="bi bi-journal-bookmark-fill"></i></span>
                </div>
                <h1>Welcome back, <span>Iskolar!</span></h1>
                <p class="login-welcome__message">Your campus marketplace is ready.</p>
            </div>
        `;

        document.body.classList.add("login-welcome-active");
        document.body.appendChild(welcome);
        window.requestAnimationFrame(function () {
            welcome.classList.add("is-visible");
        });

        window.setTimeout(function () {
            welcome.classList.add("is-leaving");
        }, reduceMotion ? 1100 : 2700);
        window.setTimeout(function () {
            welcome.remove();
            document.body.classList.remove("login-welcome-active");
        }, reduceMotion ? 1400 : 3250);
    }

    function setupRememberMeOption() {
        const checkbox = document.getElementById("rememberMe");
        const microsoftLink = document.querySelector("[data-remember-me-link]");
        if (!checkbox || !microsoftLink) {
            return;
        }

        const loginUrl = new URL(microsoftLink.href, window.location.href);
        microsoftLink.addEventListener("click", function () {
            if (checkbox.checked) {
                loginUrl.searchParams.set("remember", "1");
            } else {
                loginUrl.searchParams.delete("remember");
            }
            microsoftLink.href = loginUrl.href;
        });
    }

    function transactionStatusLabel(status) {
        return {
            pending: "Awaiting seller",
            accepted: "Accepted",
            declined: "Declined",
            cancelled: "Cancelled",
            completed: "Completed"
        }[status] || status;
    }

    function transactionDate(value) {
        if (!value) {
            return "—";
        }
        const date = new Date(String(value).replace(" ", "T") + (String(value).endsWith("Z") ? "" : "Z"));
        return Number.isNaN(date.getTime())
            ? String(value)
            : date.toLocaleString("en-PH", { dateStyle: "medium", timeStyle: "short" });
    }

    function transactionPrice(transaction) {
        if (Number(transaction.price) > 0) {
            return Number(transaction.price).toLocaleString("en-PH", {
                style: "currency",
                currency: "PHP",
                minimumFractionDigits: 2
            });
        }
        return transaction.transactionType === "Trading"
            ? "No cash amount listed"
            : transaction.transactionType === "Borrowing"
                ? "No fee listed"
                : "No amount listed";
    }

    function appendTransactionDetail(container, label, value) {
        const detail = document.createElement("div");
        detail.className = "col-sm-6";
        const labelElement = document.createElement("div");
        labelElement.className = "small text-muted";
        labelElement.textContent = label;
        const valueElement = document.createElement("div");
        valueElement.className = "fw-semibold text-break";
        valueElement.textContent = value;
        detail.append(labelElement, valueElement);
        container.append(detail);
    }

    function createTransactionAction(label, action, transaction, csrfToken, onUpdated, variant, confirmOptions = null) {
        const button = document.createElement("button");
        button.type = "button";
        button.className = `btn btn-sm ${variant}`;
        button.textContent = label;
        button.addEventListener("click", async function () {
            if (confirmOptions) {
                const confirmed = await window.IskoFindsDialog.confirm(confirmOptions);
                if (!confirmed) {
                    return;
                }
            }
            button.disabled = true;
            const formData = new FormData();
            formData.set("action", action);
            formData.set("transaction_id", String(transaction.transactionId));
            try {
                const result = await requestFeatureJson("api/transactions.php", {
                    method: "POST",
                    headers: { "X-CSRF-Token": csrfToken },
                    body: formData
                });
                await onUpdated(result.message);
            } catch (error) {
                console.error("Transaction could not be updated.", error);
                await window.IskoFindsDialog.alert({
                    title: "Transaction Update Failed",
                    message: error.message || "Unable to update this transaction.",
                    variant: "danger"
                });
                button.disabled = false;
            }
        });
        return button;
    }

    function renderTransaction(transaction, csrfToken, onUpdated) {
        const column = document.createElement("div");
        column.className = "col-12";
        const card = document.createElement("article");
        card.className = "card transaction-card";
        card.dataset.transactionId = String(transaction.transactionId);

        const body = document.createElement("div");
        body.className = "card-body p-4";
        const heading = document.createElement("div");
        heading.className = "d-flex flex-wrap justify-content-between align-items-start gap-3 mb-3";
        const titleGroup = document.createElement("div");
        const title = document.createElement("h2");
        title.className = "h5 fw-bold mb-1";
        title.textContent = transaction.listingName;
        const reference = document.createElement("div");
        reference.className = "small text-muted";
        reference.textContent = transaction.status === "completed"
            ? `Digital receipt · Transaction #${transaction.transactionId}`
            : `Transaction #${transaction.transactionId}`;
        titleGroup.append(title, reference);
        const status = document.createElement("span");
        const statusStyle = {
            pending: "text-bg-warning",
            accepted: "text-bg-primary",
            declined: "text-bg-secondary",
            cancelled: "text-bg-secondary",
            completed: "text-bg-success"
        }[transaction.status] || "text-bg-secondary";
        status.className = `badge ${statusStyle}`;
        status.textContent = transactionStatusLabel(transaction.status);
        heading.append(titleGroup, status);

        const details = document.createElement("div");
        details.className = "row g-3";
        appendTransactionDetail(details, "Transaction type", transaction.transactionType);
        appendTransactionDetail(details, "Listed amount", transactionPrice(transaction));
        appendTransactionDetail(
            details,
            "Buyer",
            `${transaction.buyerName} (@${transaction.buyerUsername})`
        );
        appendTransactionDetail(
            details,
            "Seller",
            `${transaction.sellerName} (@${transaction.sellerUsername})`
        );
        appendTransactionDetail(details, "Requested", transactionDate(transaction.createdAt));
        if (transaction.acceptedAt) {
            appendTransactionDetail(details, "Accepted", transactionDate(transaction.acceptedAt));
        }
        if (transaction.completedAt) {
            appendTransactionDetail(details, "Completed", transactionDate(transaction.completedAt));
        }
        body.append(heading, details);

        const queuedBehindCount = Number(transaction.queuedBehindCount || 0);
        const backupWaitingCount = Number(transaction.backupWaitingCount || 0);
        if (transaction.status === "pending" && queuedBehindCount > 0) {
            const queueNotice = document.createElement("div");
            queueNotice.className = "alert alert-warning py-2 px-3 small mt-3 mb-0 no-print";
            if (transaction.viewerRole === "buyer") {
                queueNotice.innerHTML =
                    '<i class="bi bi-hourglass-split me-1" aria-hidden="true"></i>' +
                    '<strong>Queued Backup Request:</strong> Another transaction for this item is currently ongoing. You will be notified whether it is completed or falls through.';
            } else if (transaction.otherAcceptedActive) {
                queueNotice.innerHTML =
                    '<i class="bi bi-hourglass-split me-1" aria-hidden="true"></i>' +
                    '<strong>Backup Request:</strong> Another transaction for this item is currently accepted. Complete or cancel it before accepting this request.';
            } else {
                queueNotice.innerHTML =
                    '<i class="bi bi-people-fill me-1" aria-hidden="true"></i>' +
                    '<strong>Backup Request:</strong> Submitted while an earlier pending request already existed for this item.';
            }
            body.append(queueNotice);
        } else if (transaction.status === "accepted" && backupWaitingCount > 0) {
            const waitNotice = document.createElement("div");
            waitNotice.className = "alert alert-light border py-2 px-3 small mt-3 mb-0 no-print";
            const plural = backupWaitingCount === 1 ? "backup buyer is" : "backup buyers are";
            waitNotice.innerHTML =
                `<i class="bi bi-people-fill text-warning me-1" aria-hidden="true"></i>` +
                `<strong>${backupWaitingCount} ${plural} waiting:</strong> They will automatically be notified once this transaction is completed or cancelled.`;
            body.append(waitNotice);
        }

        const actions = document.createElement("div");
        actions.className = "d-flex flex-wrap align-items-center gap-2 mt-4 no-print";
        const buyerConfirmed = Boolean(transaction.buyerConfirmedAt);
        const sellerConfirmed = Boolean(transaction.sellerConfirmedAt);
        if (transaction.status === "pending" && transaction.viewerRole === "seller") {
            const acceptButton = createTransactionAction("Accept", "accept", transaction, csrfToken, onUpdated, "btn-success");
            if (transaction.otherAcceptedActive) {
                acceptButton.disabled = true;
                acceptButton.title = "Complete or cancel the accepted transaction for this listing first.";
            }
            actions.append(
                acceptButton,
                createTransactionAction("Decline", "decline", transaction, csrfToken, onUpdated, "btn-outline-secondary")
            );
        } else if (transaction.status === "pending" && transaction.viewerRole === "buyer") {
            actions.append(
                createTransactionAction("Cancel request", "cancel", transaction, csrfToken, onUpdated, "btn-outline-secondary")
            );
        } else if (transaction.status === "accepted") {
            const confirmation = document.createElement("span");
            confirmation.className = "small text-muted";
            confirmation.textContent =
                `Buyer ${buyerConfirmed ? "confirmed" : "has not confirmed"} · ` +
                `Seller ${sellerConfirmed ? "confirmed" : "has not confirmed"}`;
            actions.append(confirmation);
            const viewerConfirmed = transaction.viewerRole === "buyer" ? buyerConfirmed : sellerConfirmed;
            if (!viewerConfirmed) {
                actions.append(
                    createTransactionAction(
                        "Confirm completion",
                        "confirm_completion",
                        transaction,
                        csrfToken,
                        onUpdated,
                        "btn-pup"
                    )
                );
            }
            actions.append(
                createTransactionAction(
                    "Cancel transaction",
                    "cancel",
                    transaction,
                    csrfToken,
                    onUpdated,
                    "btn-outline-danger",
                    {
                        title: "Cancel Ongoing Transaction",
                        message: "Cancel this accepted transaction?",
                        detail: backupWaitingCount > 0
                            ? "The other participant will be notified, and waiting backup buyers will be notified that the item is available again."
                            : "The other participant will be notified that this transaction was cancelled.",
                        confirmText: "Cancel Transaction",
                        variant: "danger",
                        icon: "bi-x-circle-fill"
                    }
                )
            );
        } else if (transaction.status === "completed") {
            const printButton = document.createElement("button");
            printButton.type = "button";
            printButton.className = "btn btn-sm btn-outline-pup";
            printButton.innerHTML = '<i class="bi bi-printer"></i> Print / Save receipt';
            printButton.addEventListener("click", function () {
                card.dataset.printing = "true";
                document.body.classList.add("printing-transaction-receipt");
                const cleanup = function () {
                    card.removeAttribute("data-printing");
                    document.body.classList.remove("printing-transaction-receipt");
                };
                window.addEventListener("afterprint", cleanup, { once: true });
                window.print();
                window.setTimeout(cleanup, 1000);
            });
            actions.append(printButton);
        }
        if (transaction.canChat && transaction.counterpartyUserId) {
            const chatLink = document.createElement("a");
            chatLink.href = `chats.php?transaction=${encodeURIComponent(String(transaction.transactionId))}`;
            chatLink.className = "btn btn-sm btn-outline-pup";
            const peerRoleLabel = transaction.viewerRole === "buyer" ? "Seller" : "Buyer";
            chatLink.innerHTML = `<i class="bi bi-chat-dots-fill me-1" aria-hidden="true"></i>Chat ${peerRoleLabel}`;
            actions.append(chatLink);
        }
        if (actions.childElementCount > 0) {
            body.append(actions);
        }
        const receiptNote = document.createElement("p");
        receiptNote.className = "small text-muted mb-0 mt-3";
        receiptNote.textContent = transaction.status === "completed"
            ? "This receipt records the parties’ completion confirmations; it is not proof of payment."
            : "No payment is processed or held by IskoFinds.";
        body.append(receiptNote);
        card.append(body);
        column.append(card);
        return column;
    }

    function setupTransactionsPage() {
        const app = document.getElementById("transactionsApp");
        if (!app) {
            return;
        }
        const list = document.getElementById("transactionsList");
        const empty = document.getElementById("transactionsEmpty");
        const status = document.getElementById("transactionsStatus");
        const pagination = document.getElementById("transactionsPagination");
        const pageStatus = document.getElementById("transactionsPageStatus");
        const previousButton = document.getElementById("transactionsPrevious");
        const nextButton = document.getElementById("transactionsNext");
        let currentPage = 1;
        let totalPages = 1;

        async function loadTransactions(page = 1, message = "") {
            list.replaceChildren();
            empty.classList.add("d-none");
            setFeatureStatus(status, "Loading your transactions…");
            try {
                const result = await requestFeatureJson(`api/transactions.php?page=${page}`, {
                    headers: { "Accept": "application/json" }
                });
                if (!Array.isArray(result.transactions) || !result.pagination) {
                    throw new Error("The transaction history response was invalid.");
                }
                currentPage = Number(result.pagination.page);
                totalPages = Number(result.pagination.totalPages);
                if (result.transactions.length === 0) {
                    empty.classList.remove("d-none");
                } else {
                    result.transactions.forEach((transaction) => {
                        list.append(
                            renderTransaction(
                                transaction,
                                app.dataset.csrfToken || "",
                                async (updatedMessage) => loadTransactions(currentPage, updatedMessage)
                            )
                        );
                    });
                }
                pagination?.classList.toggle("d-none", totalPages <= 1);
                if (pageStatus) {
                    pageStatus.textContent =
                        `Page ${currentPage} of ${totalPages} · ${Number(result.pagination.total)} transactions`;
                }
                if (previousButton) {
                    previousButton.disabled = currentPage <= 1;
                }
                if (nextButton) {
                    nextButton.disabled = currentPage >= totalPages;
                }
                setFeatureStatus(status, message);
            } catch (error) {
                console.error("Transaction history could not be loaded.", error);
                pagination?.classList.add("d-none");
                setFeatureStatus(
                    status,
                    error.message || "Unable to load transaction history.",
                    true
                );
            }
        }

        previousButton?.addEventListener("click", function () {
            if (currentPage > 1) {
                loadTransactions(currentPage - 1);
            }
        });
        nextButton?.addEventListener("click", function () {
            if (currentPage < totalPages) {
                loadTransactions(currentPage + 1);
            }
        });

        loadTransactions();
    }

    function setupImageZoomLightbox() {
        const lightbox = document.getElementById("imageZoomLightbox");
        const stage = document.getElementById("imageZoomStage");
        const img = document.getElementById("imageZoomTarget");
        const counter = document.getElementById("imageZoomCounter");
        const zoomInBtn = document.getElementById("imageZoomInBtn");
        const zoomOutBtn = document.getElementById("imageZoomOutBtn");
        const zoomResetBtn = document.getElementById("imageZoomResetBtn");
        const closeBtn = document.getElementById("imageZoomCloseBtn");
        const prevBtn = document.getElementById("imageZoomPrevBtn");
        const nextBtn = document.getElementById("imageZoomNextBtn");
        const productImageEl = document.getElementById("productImage");
        const zoomTriggerBtn = document.getElementById("productImageZoomBtn");

        if (!lightbox || !stage || !img || !productImageEl) {
            return;
        }

        let galleryImages = [];
        let currentIndex = 0;
        let scale = 1;
        let offsetX = 0;
        let offsetY = 0;
        let isDragging = false;
        let dragStartX = 0;
        let dragStartY = 0;
        let movedDuringDrag = false;

        function applyTransform() {
            img.style.transform = `translate(${offsetX}px, ${offsetY}px) scale(${scale})`;
            img.classList.toggle("is-zoomed", scale > 1);
            if (zoomResetBtn) {
                zoomResetBtn.textContent = `${Math.round(scale * 100)}%`;
            }
        }

        function resetZoom() {
            scale = 1;
            offsetX = 0;
            offsetY = 0;
            applyTransform();
        }

        function setScale(nextScale) {
            scale = Math.min(4, Math.max(1, Math.round(nextScale * 100) / 100));
            if (scale === 1) {
                offsetX = 0;
                offsetY = 0;
            }
            applyTransform();
        }

        function showIndex(index) {
            if (!galleryImages.length) {
                return;
            }
            currentIndex = (index + galleryImages.length) % galleryImages.length;
            img.src = galleryImages[currentIndex];
            resetZoom();
            if (counter) {
                counter.textContent = `${currentIndex + 1} / ${galleryImages.length}`;
            }
            const hasMultiple = galleryImages.length > 1;
            prevBtn?.classList.toggle("d-none", !hasMultiple);
            nextBtn?.classList.toggle("d-none", !hasMultiple);
        }

        function openLightbox() {
            const thumbs = Array.from(document.querySelectorAll("#productImageThumbnails [data-gallery-image]"))
                .map((btn) => btn.dataset.galleryImage)
                .filter(Boolean);
            const currentSrc = productImageEl.getAttribute("src") || "";
            galleryImages = thumbs.length ? thumbs : (currentSrc ? [currentSrc] : []);
            if (!galleryImages.length) {
                return;
            }
            const idx = galleryImages.findIndex((src) => currentSrc.endsWith(src) || src === currentSrc);
            lightbox.classList.remove("d-none");
            showIndex(idx >= 0 ? idx : 0);
        }

        function closeLightbox() {
            lightbox.classList.add("d-none");
            resetZoom();
        }

        productImageEl.addEventListener("click", openLightbox);
        zoomTriggerBtn?.addEventListener("click", openLightbox);
        closeBtn?.addEventListener("click", closeLightbox);
        zoomInBtn?.addEventListener("click", () => setScale(scale + 0.5));
        zoomOutBtn?.addEventListener("click", () => setScale(scale - 0.5));
        zoomResetBtn?.addEventListener("click", resetZoom);
        prevBtn?.addEventListener("click", () => showIndex(currentIndex - 1));
        nextBtn?.addEventListener("click", () => showIndex(currentIndex + 1));

        stage.addEventListener("click", (e) => {
            if (e.target === stage) {
                closeLightbox();
            }
        });

        stage.addEventListener("wheel", (e) => {
            e.preventDefault();
            setScale(scale + (e.deltaY < 0 ? 0.25 : -0.25));
        }, { passive: false });

        img.addEventListener("pointerdown", (e) => {
            if (scale <= 1) {
                return;
            }
            isDragging = true;
            movedDuringDrag = false;
            dragStartX = e.clientX - offsetX;
            dragStartY = e.clientY - offsetY;
            img.classList.add("is-dragging");
            img.setPointerCapture(e.pointerId);
        });

        img.addEventListener("pointermove", (e) => {
            if (!isDragging) {
                return;
            }
            movedDuringDrag = true;
            offsetX = e.clientX - dragStartX;
            offsetY = e.clientY - dragStartY;
            applyTransform();
        });

        img.addEventListener("pointerup", () => {
            if (!isDragging) {
                return;
            }
            isDragging = false;
            img.classList.remove("is-dragging");
        });

        img.addEventListener("click", (e) => {
            e.stopPropagation();
            if (movedDuringDrag) {
                movedDuringDrag = false;
                return;
            }
            setScale(scale > 1 ? 1 : 2);
        });

        document.addEventListener("keydown", (e) => {
            if (lightbox.classList.contains("d-none")) {
                return;
            }
            if (e.key === "Escape") {
                closeLightbox();
            } else if (e.key === "ArrowLeft" && galleryImages.length > 1) {
                showIndex(currentIndex - 1);
            } else if (e.key === "ArrowRight" && galleryImages.length > 1) {
                showIndex(currentIndex + 1);
            } else if (e.key === "+" || e.key === "=") {
                setScale(scale + 0.5);
            } else if (e.key === "-") {
                setScale(scale - 0.5);
            } else if (e.key === "0") {
                resetZoom();
            }
        });
    }

    function setupEmailCodeLogin() {
        const toggleBtn = document.getElementById("toggleEmailCodeLoginBtn");
        const form = document.getElementById("emailCodeLoginForm");
        const emailInput = document.getElementById("otpLoginEmail");
        const mainEmailInput =
            document.getElementById("loginEmail") ||
            document.getElementById("registerEmail");
        const sendBtn = document.getElementById("sendLoginOtpBtn");
        const statusEl = document.getElementById("loginOtpStatus");
        const rememberCheckbox = document.getElementById("rememberMe");
        const rememberHidden = document.getElementById("otpLoginRememberMe");
        const codeInput = document.getElementById("otpLoginCode");

        if (!toggleBtn || !form || !emailInput || !sendBtn) {
            return;
        }

        let cooldownTimer = null;

        function setOtpStatus(message, isError = false) {
            if (!statusEl) {
                return;
            }
            statusEl.textContent = message;
            statusEl.className = `small mb-2 ${isError ? "text-danger" : "text-success"}`;
        }

        function startCooldown(seconds) {
            let remaining = Math.max(1, Number(seconds) || 60);
            sendBtn.disabled = true;
            sendBtn.textContent = `Resend (${remaining}s)`;
            if (cooldownTimer) {
                window.clearInterval(cooldownTimer);
            }
            cooldownTimer = window.setInterval(() => {
                remaining -= 1;
                if (remaining <= 0) {
                    window.clearInterval(cooldownTimer);
                    cooldownTimer = null;
                    sendBtn.disabled = false;
                    sendBtn.textContent = "Send Code";
                } else {
                    sendBtn.textContent = `Resend (${remaining}s)`;
                }
            }, 1000);
        }

        function syncRemember() {
            if (rememberHidden && rememberCheckbox) {
                rememberHidden.value = rememberCheckbox.checked ? "1" : "0";
            }
        }

        rememberCheckbox?.addEventListener("change", syncRemember);
        syncRemember();

        toggleBtn.addEventListener("click", () => {
            const willShow = form.classList.contains("d-none");
            form.classList.toggle("d-none", !willShow);
            if (willShow) {
                if (!emailInput.value.trim() && mainEmailInput?.value.trim()) {
                    emailInput.value = mainEmailInput.value.trim();
                }
                emailInput.focus();
            }
        });

        sendBtn.addEventListener("click", async () => {
            const email = emailInput.value.trim().toLowerCase();
            if (!email || !email.endsWith("@iskolarngbayan.pup.edu.ph")) {
                setOtpStatus("Enter your valid @iskolarngbayan.pup.edu.ph webmail first.", true);
                emailInput.focus();
                return;
            }

            sendBtn.disabled = true;
            sendBtn.textContent = "Sending…";
            try {
                const response = await fetch("api/send_login_otp.php", {
                    method: "POST",
                    headers: { "Content-Type": "application/json" },
                    body: JSON.stringify({ email })
                });
                const result = await response.json();
                if (!response.ok || !result.success) {
                    setOtpStatus(result.message || "Could not send sign-in code.", true);
                    if (result.retry_after) {
                        startCooldown(result.retry_after);
                    } else {
                        sendBtn.disabled = false;
                        sendBtn.textContent = "Send Code";
                    }
                    return;
                }
                setOtpStatus(result.message || "Sign-in code sent to your PUP Webmail.", false);
                startCooldown(60);
                codeInput?.focus();
            } catch {
                setOtpStatus("Network error while sending sign-in code.", true);
                sendBtn.disabled = false;
                sendBtn.textContent = "Send Code";
            }
        });

        form.addEventListener("submit", syncRemember);
    }

    document.addEventListener("DOMContentLoaded", function () {
        setupProductFeatures();
        setupImageZoomLightbox();
        setupItemListing();
        setupMyListings();
        setupTransactionsPage();
        setupAuthForms();
        setupEmailCodeLogin();
        setupAuthTabAnimation();
        setupLoginHeroAnimation();
        setupRememberMeOption();
    });
})();
