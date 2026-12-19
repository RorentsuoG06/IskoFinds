<!-- ================= PRODUCT DETAIL MODAL ================= -->

<div class="modal fade" id="productModal" tabindex="-1" aria-labelledby="productName" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header product-modal__header">
                <div class="d-flex align-items-center gap-2 flex-wrap">
                    <div>
                        <span class="product-modal__eyebrow">ISKOFINDS LISTING</span>
                        <div class="d-flex align-items-center gap-2 flex-wrap mt-1">
                            <h5 class="modal-title mb-0" id="productName">Listing</h5>
                            <span class="badge tx-badge" id="productTransactionBadge">For Sale</span>
                            <span class="badge listing-modal-in-process-badge d-none" id="productInProcessBadge">
                                <i class="bi bi-hourglass-split me-1" aria-hidden="true"></i>Pending
                            </span>
                        </div>
                    </div>
                </div>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>

            <div class="modal-body product-modal-details">
                <div class="row g-4">
                    <div class="col-md-6">
                        <div class="product-gallery-main">
                            <img id="productImage"
                                 src=""
                                 class="img-fluid product-modal-image mb-0"
                                 alt="Listing image"
                                 title="Click to zoom">
                            <button type="button"
                                    id="productImageZoomBtn"
                                    class="product-zoom-trigger"
                                    aria-label="Zoom listing image">
                                <i class="bi bi-zoom-in"></i>
                                <span>Zoom</span>
                            </button>
                        </div>
                        <div id="productImageThumbnails" class="product-gallery-thumbs d-none mt-3"></div>
                    </div>

                    <div class="col-md-6">
                        <div class="product-modal__summary">
                            <span class="product-modal__eyebrow">LISTING PRICE / TERMS</span>
                            <p class="product-modal__price mb-3" id="productPrice"></p>
                            <div class="d-flex flex-wrap gap-2">
                                <span class="product-detail-chip">
                                    <i class="bi bi-tag"></i> <span id="productCategory"></span>
                                </span>
                                <span class="product-detail-chip">
                                    <i class="bi bi-stars"></i> <span id="productCondition"></span>
                                </span>
                                <span class="product-detail-chip" id="productViewCountChip">
                                    <i class="bi bi-eye"></i> <span id="productViewCount">0 views</span>
                                </span>
                            </div>
                        </div>

                        <div class="product-description-card mt-3">
                            <span class="product-modal__eyebrow">ABOUT THIS ITEM</span>
                            <p class="mb-0 mt-2" id="productDescription"></p>
                        </div>

                        <div class="seller-info-box mt-3">
                            <div class="seller-info-box__icon" id="productSellerIcon" aria-hidden="true">
                                <i class="bi bi-person"></i>
                            </div>
                            <div class="flex-grow-1 min-w-0">
                                <span class="product-modal__eyebrow">LISTED BY</span>
                                <a id="productSellerLink" href="listings.php" class="seller-profile-link d-block mt-1">
                                    <strong id="productSeller"></strong>
                                </a>
                            </div>
                            <div class="d-flex align-items-center gap-2 flex-wrap">
                                <div id="productSellerRating" class="seller-rating-pill small"></div>
                                <a id="viewSellerProfileBtn"
                                   href="listings.php"
                                   class="btn btn-sm btn-outline-pup d-none">
                                    <i class="bi bi-person-lines-fill me-1" aria-hidden="true"></i>View Profile
                                </a>
                            </div>
                        </div>

                        <div id="productInProcessNotice" class="product-modal__in-process-note d-none mt-3" role="status"></div>

                        <div class="product-modal__trust-note mt-3">
                            <i class="bi bi-shield-check" aria-hidden="true"></i>
                            <span>Agree on a safe campus meetup and confirm the item details with the owner.</span>
                        </div>
                    </div>
                </div>

                <section id="sellerRatingSection" class="product-community-section mt-4">
                    <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-2">
                        <h6 class="fw-bold mb-0">
                            <i class="bi bi-star-fill text-warning me-1"></i>
                            Seller ratings
                        </h6>
                        <span class="small text-muted" id="sellerRatingMeta"></span>
                    </div>

                    <?php if (isset($_SESSION["user_id"])): ?>
                        <p id="sellerRatingGateNote" class="small text-muted mb-2 d-none">
                            <i class="bi bi-lock me-1" aria-hidden="true"></i>
                            You can rate this seller once you have an accepted agreement or completed transaction with them.
                        </p>
                        <form id="sellerRatingForm"
                              class="seller-rating-form p-3 rounded-3 border mb-3 d-none"
                              data-csrf-token="<?= htmlspecialchars(csrfToken()) ?>">
                            <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-2">
                                <span class="small fw-semibold">Rate this seller:</span>
                                <div class="star-picker-wrap">
                                    <span id="sellerStarLabel" class="star-picker__label" aria-live="polite">Select stars</span>
                                    <div class="star-picker" id="sellerStarPicker" role="radiogroup" aria-label="Seller rating">
                                        <?php for ($s = 1; $s <= 5; $s++): ?>
                                            <button type="button"
                                                    class="star-picker__btn"
                                                    role="radio"
                                                    aria-checked="false"
                                                    data-star="<?= $s ?>"
                                                    aria-label="Rate <?= $s ?> star<?= $s > 1 ? 's' : '' ?>">
                                                <i class="bi bi-star"></i>
                                            </button>
                                        <?php endfor; ?>
                                    </div>
                                </div>
                            </div>
                            <div class="input-group input-group-sm">
                                <input type="text"
                                       class="form-control"
                                       id="sellerReviewInput"
                                       maxlength="500"
                                       placeholder="Optional feedback (e.g. Fast meetup, trustworthy)...">
                                <button type="submit" class="btn btn-pup">Save Rating</button>
                            </div>
                            <div id="sellerRatingStatus" class="small mt-2 d-none" role="status"></div>
                        </form>
                    <?php else: ?>
                        <p class="small text-muted mb-2">
                            <a href="login.php" class="text-decoration-underline">Sign in</a> to rate this seller.
                        </p>
                    <?php endif; ?>

                    <div id="sellerReviewsList" class="seller-reviews-list"></div>
                </section>

                <section id="listingCommentsSection" class="product-community-section mt-4">
                    <div class="listing-discussion__heading mb-3">
                        <div class="listing-discussion__icon" aria-hidden="true">
                            <i class="bi bi-chat-square-text"></i>
                        </div>
                        <div class="flex-grow-1">
                            <div class="d-flex align-items-center flex-wrap gap-2">
                                <h6 class="fw-bold mb-0">Questions &amp; discussion</h6>
                                <span id="listingCommentCount" class="listing-discussion__count">0 posts</span>
                            </div>
                            <p class="small text-muted mb-0 mt-1">Ask the owner about condition, availability, or meetup details.</p>
                        </div>
                    </div>

                    <div id="listingCommentsList" class="listing-comments-list mb-3"></div>

                    <?php if (isset($_SESSION["user_id"])): ?>
                        <form id="listingCommentForm"
                              class="listing-comment-composer"
                              data-csrf-token="<?= htmlspecialchars(csrfToken()) ?>">
                            <div class="listing-comment-composer__avatar" aria-hidden="true">
                                <i class="bi bi-person"></i>
                            </div>
                            <div class="listing-comment-composer__body">
                                <label class="form-label small fw-semibold mb-2" for="listingCommentInput">Join the conversation</label>
                                <textarea class="form-control"
                                          id="listingCommentInput"
                                          maxlength="1000"
                                          rows="2"
                                          placeholder="Ask a question or share a helpful detail..."
                                          required></textarea>
                                <div id="listingCommentImagePreviewWrap" class="comment-image-preview d-none mt-2">
                                    <img id="listingCommentImagePreview" src="" alt="Attached photo preview">
                                    <button type="button"
                                            id="listingCommentImageClear"
                                            class="btn btn-sm btn-outline-danger py-0 px-2"
                                            aria-label="Remove attached photo">&times;</button>
                                </div>
                                <div class="listing-comment-composer__footer">
                                    <div class="d-flex align-items-center gap-2 flex-wrap">
                                        <label class="btn btn-sm btn-outline-secondary mb-0" for="listingCommentImage">
                                            <i class="bi bi-image me-1"></i>Add Photo
                                        </label>
                                        <input type="file"
                                               id="listingCommentImage"
                                               name="image"
                                               accept="image/jpeg,image/png,image/webp"
                                               class="d-none">
                                        <span class="small text-muted">Keep it kind and relevant to this listing.</span>
                                    </div>
                                    <button type="submit" class="btn btn-pup">
                                        <i class="bi bi-send"></i> Post
                                    </button>
                                </div>
                            </div>
                            <div id="listingCommentStatus" class="small mt-2 d-none" role="status"></div>
                        </form>
                    <?php else: ?>
                        <div class="listing-discussion__signin">
                            <i class="bi bi-chat-dots" aria-hidden="true"></i>
                            <span>Have a question? <a href="login.php">Sign in to join the discussion.</a></span>
                        </div>
                    <?php endif; ?>
                </section>
            </div>

            <div class="modal-footer product-modal__footer">
                <div class="w-100 d-flex flex-wrap align-items-center gap-2">
                    <button type="button"
                            class="btn btn-warning fw-bold"
                            id="requestTransactionBtn"
                            data-authenticated="<?= isset($_SESSION['user_id']) ? 'true' : 'false' ?>"
                            data-csrf-token="<?= isset($_SESSION['user_id']) ? htmlspecialchars(csrfToken()) : '' ?>">
                        <i class="bi bi-receipt"></i>
                        Request Transaction
                    </button>
                    <p id="transactionRequestStatus"
                       class="small text-muted mb-0"
                       role="status"
                       aria-live="polite"></p>
                </div>
                <button type="button"
                        class="btn btn-pup product-modal__primary-action"
                        id="contactSellerBtn"
                        data-authenticated="<?= isset($_SESSION['user_id']) ? 'true' : 'false' ?>">
                    <i class="bi bi-chat"></i>
                    Chat with Seller
                </button>
                <button type="button"
                        class="btn btn-outline-danger"
                        id="reportListingBtn"
                        data-authenticated="<?= isset($_SESSION['user_id']) ? 'true' : 'false' ?>">
                    <i class="bi bi-flag"></i>
                    Report
                </button>
                <p id="sellerChatStatus" class="small text-muted mb-0" aria-live="polite"></p>
            </div>
        </div>
    </div>
</div>

<!-- ================= IMAGE ZOOM LIGHTBOX ================= -->
<div id="imageZoomLightbox"
     class="image-zoom-lightbox d-none"
     role="dialog"
     aria-modal="true"
     aria-label="Zoomed listing image">
    <div class="image-zoom-lightbox__toolbar">
        <span id="imageZoomCounter" class="image-zoom-lightbox__counter">1 / 1</span>
        <div class="image-zoom-lightbox__controls">
            <button type="button" id="imageZoomOutBtn" class="image-zoom-btn" aria-label="Zoom out" title="Zoom out">
                <i class="bi bi-zoom-out"></i>
            </button>
            <button type="button" id="imageZoomResetBtn" class="image-zoom-btn image-zoom-btn--text" aria-label="Reset zoom" title="Reset zoom">
                100%
            </button>
            <button type="button" id="imageZoomInBtn" class="image-zoom-btn" aria-label="Zoom in" title="Zoom in">
                <i class="bi bi-zoom-in"></i>
            </button>
            <button type="button" id="imageZoomCloseBtn" class="image-zoom-btn" aria-label="Close zoom view" title="Close">
                <i class="bi bi-x-lg"></i>
            </button>
        </div>
    </div>

    <button type="button" id="imageZoomPrevBtn" class="image-zoom-nav image-zoom-nav--prev d-none" aria-label="Previous image">
        <i class="bi bi-chevron-left"></i>
    </button>

    <div id="imageZoomStage" class="image-zoom-lightbox__stage">
        <img id="imageZoomTarget" src="" alt="Zoomed listing photo" class="image-zoom-lightbox__img" draggable="false">
    </div>

    <button type="button" id="imageZoomNextBtn" class="image-zoom-nav image-zoom-nav--next d-none" aria-label="Next image">
        <i class="bi bi-chevron-right"></i>
    </button>
</div>
