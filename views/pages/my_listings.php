<section class="page-header">
    <div class="container d-flex flex-wrap align-items-center justify-content-between gap-3">
        <div>
            <h1 class="fw-bold mb-2">My Listings</h1>
            <p class="mb-0">Update or remove items you have posted.</p>
        </div>
        <button type="button"
                class="btn btn-warning fw-bold"
                data-bs-toggle="modal"
                data-bs-target="#postItemModal">
            <i class="bi bi-plus-circle"></i>
            Post an Item
        </button>
    </div>
</section>

<main class="py-5">
    <div class="container">
        <div class="my-listings-filter-bar mb-4" id="myListingsFilterBar" role="tablist" aria-label="Filter your listings by approval status">
            <button type="button" class="my-listings-filter-pill active" data-my-status-filter="all" role="tab" aria-selected="true">
                All <span class="my-listings-filter-count" data-status-count="all">0</span>
            </button>
            <button type="button" class="my-listings-filter-pill" data-my-status-filter="pending" role="tab" aria-selected="false">
                <i class="bi bi-hourglass-split"></i> Pending Approval <span class="my-listings-filter-count" data-status-count="pending">0</span>
            </button>
            <button type="button" class="my-listings-filter-pill" data-my-status-filter="approved" role="tab" aria-selected="false">
                <i class="bi bi-check-circle"></i> Approved <span class="my-listings-filter-count" data-status-count="approved">0</span>
            </button>
            <button type="button" class="my-listings-filter-pill" data-my-status-filter="rejected" role="tab" aria-selected="false">
                <i class="bi bi-x-circle"></i> Rejected <span class="my-listings-filter-count" data-status-count="rejected">0</span>
            </button>
        </div>

        <p id="myListingsStatus"
           class="alert d-none"
           role="status"
           aria-live="polite"></p>

        <div id="myListingsEmpty" class="text-center py-5 d-none">
            <i class="bi bi-bag fs-1 text-muted" aria-hidden="true"></i>
            <h2 class="h4 mt-3" id="myListingsEmptyTitle">You have no listings yet</h2>
            <p class="text-muted" id="myListingsEmptySubtitle">Post an item to see it here.</p>
            <button type="button"
                    class="btn btn-pup"
                    id="myListingsEmptyCta"
                    data-bs-toggle="modal"
                    data-bs-target="#postItemModal">
                <i class="bi bi-plus-circle"></i>
                Post an Item
            </button>
        </div>

        <div id="myListingsContainer" class="row g-4"></div>

        <nav id="myListingsPagination"
             class="d-none mt-4"
             aria-label="Your listing pages">
            <div class="d-flex align-items-center justify-content-center gap-3">
                <button type="button"
                        class="btn btn-outline-pup"
                        id="myListingsPrevious"
                        aria-label="Previous page">
                    Previous
                </button>
                <span id="myListingsPageStatus"
                      class="small text-muted"
                      aria-live="polite"></span>
                <button type="button"
                        class="btn btn-outline-pup"
                        id="myListingsNext"
                        aria-label="Next page">
                    Next
                </button>
            </div>
        </nav>
    </div>
</main>

<div class="modal fade" id="editListingModal" tabindex="-1" aria-labelledby="editListingModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content post-item-modal">
            <div class="modal-header post-item-modal__header">
                <div class="d-flex align-items-center gap-3">
                    <span class="post-item-modal__icon" aria-hidden="true">
                        <i class="bi bi-pencil-square"></i>
                    </span>
                    <div>
                        <h5 class="modal-title fw-bold" id="editListingModalLabel">
                            Edit Listing
                        </h5>
                        <p class="post-item-modal__subtitle mb-0">
                            Update your item details, pricing, or listing photos.
                        </p>
                    </div>
                </div>
                <button type="button"
                        class="btn-close btn-close-white"
                        data-bs-dismiss="modal"
                        aria-label="Close"></button>
            </div>
            <div class="modal-body post-item-modal__body">
                <form id="editListingForm"
                      method="POST"
                      enctype="multipart/form-data"
                      data-csrf-token="<?= htmlspecialchars($csrfToken) ?>"
                      novalidate>
                    <input type="hidden" name="listing_id">

                    <div id="editListingRejectionNotice" class="alert alert-warning d-none mb-3" role="note"></div>

                    <div class="row g-4">
                        <div class="col-md-5">
                            <div class="photo-uploader" id="editPhotoUploader">
                                <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
                                    <div>
                                        <label class="form-label fw-semibold mb-0" for="editListingImage">
                                            Listing Photos
                                        </label>
                                        <div class="photo-uploader__hint">First photo is the cover &middot; Drag to reorder</div>
                                    </div>
                                    <span class="photo-uploader__counter" id="editListingPhotoCount">0 / 5</span>
                                </div>

                                <input type="file"
                                       class="d-none"
                                       id="editListingImage"
                                       name="images[]"
                                       accept="image/jpeg,image/png,image/webp"
                                       multiple>

                                <div class="photo-uploader__empty"
                                     id="editPhotoEmpty"
                                     role="button"
                                     tabindex="0"
                                     aria-label="Add listing photos">
                                    <span class="photo-uploader__empty-icon" aria-hidden="true">
                                        <i class="bi bi-images"></i>
                                    </span>
                                    <span class="fw-semibold">Add listing photos</span>
                                    <span class="small text-muted">Click to browse or drag &amp; drop here</span>
                                    <span class="photo-uploader__btn-pill mt-1">
                                        <i class="bi bi-plus-lg"></i> Choose Photos
                                    </span>
                                    <span class="photo-uploader__spec">JPG, PNG, or WEBP &middot; Up to 5 &middot; Max 2MB each</span>
                                </div>

                                <div class="photo-uploader__grid d-none" id="editPhotoGrid" aria-live="polite"></div>

                                <div class="photo-uploader__toolbar d-none" id="editPhotoToolbar">
                                    <button type="button" class="btn btn-sm btn-outline-pup" id="editPhotoAddBtn">
                                        <i class="bi bi-plus-lg"></i> Add more photos
                                    </button>
                                    <button type="button" class="btn btn-sm btn-link text-secondary text-decoration-none px-1 d-none" id="editPhotoResetBtn">
                                        Reset photos
                                    </button>
                                </div>

                                <div class="photo-uploader__feedback d-none" id="editPhotoFeedback" role="alert"></div>
                            </div>
                        </div>

                        <div class="col-md-7">
                            <div class="mb-3">
                                <label class="form-label fw-semibold" for="editListingName">
                                    Item Name
                                </label>
                                <input type="text"
                                       class="form-control"
                                       id="editListingName"
                                       name="name"
                                       placeholder="e.g. CASIO fx-991ES Plus Calculator"
                                       maxlength="120"
                                       required>
                            </div>

                            <div class="row g-3 mb-3">
                                <div class="col-sm-6">
                                    <label class="form-label fw-semibold" for="editListingTransactionType">
                                        Transaction Option
                                    </label>
                                    <select class="form-select" id="editListingTransactionType" name="transaction_type" required>
                                        <option value="Selling">Sell</option>
                                        <option value="Trading">Trade / Swap</option>
                                        <option value="Renting">Rent</option>
                                        <option value="Borrowing">Borrow / Lend</option>
                                    </select>
                                </div>

                                <div class="col-sm-6">
                                    <label class="form-label fw-semibold" for="editListingPrice" id="editListingPriceLabel">
                                        Price
                                    </label>
                                    <div class="input-group">
                                        <span class="input-group-text fw-semibold">₱</span>
                                        <input type="number"
                                               class="form-control"
                                               id="editListingPrice"
                                               name="price"
                                               placeholder="0.00"
                                               min="0"
                                               step="0.01"
                                               required>
                                    </div>
                                    <div class="form-text d-none" id="editListingPriceHint">Optional for trade or borrowing; enter 0 when there is no fee.</div>
                                </div>
                            </div>

                            <div class="row g-3 mb-3">
                                <div class="col-sm-6">
                                    <label class="form-label fw-semibold" for="editListingCategory">
                                        Category
                                    </label>
                                    <select class="form-select" id="editListingCategory" name="category" required>
                                        <option value="Books">Books</option>
                                        <option value="Uniforms">Uniforms</option>
                                        <option value="Electronics">Electronics</option>
                                        <option value="School Supplies">School Supplies</option>
                                        <option value="Others">Others</option>
                                    </select>
                                </div>

                                <div class="col-sm-6">
                                    <label class="form-label fw-semibold" for="editListingCondition">
                                        Condition
                                    </label>
                                    <select class="form-select" id="editListingCondition" name="condition" required>
                                        <option value="New">New — Brand new, unused</option>
                                        <option value="Like New">Like New — Barely used, no flaws</option>
                                        <option value="Good">Good — Lightly used, works great</option>
                                        <option value="Fair">Fair — Visible wear, still functional</option>
                                    </select>
                                </div>
                            </div>

                            <div class="mb-2">
                                <div class="d-flex justify-content-between align-items-center mb-1">
                                    <label class="form-label fw-semibold mb-0" for="editListingDescription">
                                        Description
                                    </label>
                                    <span class="small text-muted" id="editListingDescriptionCount">0 / 5000</span>
                                </div>
                                <textarea class="form-control"
                                          id="editListingDescription"
                                          name="description"
                                          rows="4"
                                          placeholder="Include meetup spot (e.g., PUP Biñan lobby), inclusions, rental duration, or trade preferences..."
                                          maxlength="5000"
                                          required></textarea>
                            </div>
                        </div>
                    </div>

                    <div id="editListingSubmitStatus" class="alert d-none mt-3 mb-0" role="status" aria-live="polite"></div>

                    <div class="post-item-modal__footer mt-4 pt-3">
                        <span class="post-item-modal__seller">
                            <i class="bi bi-person-check-fill"></i>
                            Editing as
                            <strong><?= htmlspecialchars($_SESSION["full_name"] ?? "your account") ?></strong>
                        </span>

                        <div class="d-flex gap-2">
                            <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">
                                Cancel
                            </button>
                            <button type="submit" class="btn btn-pup px-4" id="editListingSubmitBtn">
                                <i class="bi bi-check-lg me-1"></i> Save Changes
                            </button>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<?php require VIEWS_PATH . "/partials/post_item_modal.php"; ?>
