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
        <p id="myListingsStatus"
           class="alert d-none"
           role="status"
           aria-live="polite"></p>

        <div id="myListingsEmpty" class="text-center py-5 d-none">
            <i class="bi bi-bag fs-1 text-muted" aria-hidden="true"></i>
            <h2 class="h4 mt-3">You have no listings yet</h2>
            <p class="text-muted">Post an item to see it here.</p>
            <button type="button"
                    class="btn btn-pup"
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
                            Update your item details, pricing, or product photos.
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

                    <div class="row g-4">
                        <div class="col-md-5">
                            <div class="d-flex justify-content-between align-items-center mb-1">
                                <label class="form-label fw-semibold mb-0" for="editListingImage">
                                    Product Photos
                                </label>
                                <span class="small text-muted" id="editListingPhotoCount">0 / 5</span>
                            </div>

                            <label class="post-item-dropzone" id="editListingDropzone" for="editListingImage">
                                <input type="file"
                                       class="post-item-dropzone__input"
                                       id="editListingImage"
                                       name="images[]"
                                       accept="image/jpeg,image/png,image/webp"
                                       multiple>

                                <div class="post-item-dropzone__placeholder" id="editImageDropPlaceholder">
                                    <span class="post-item-dropzone__badge" aria-hidden="true">
                                        <i class="bi bi-cloud-arrow-up"></i>
                                    </span>
                                    <span class="fw-semibold">Click or drop new photos</span>
                                    <span class="small text-muted">Leave blank to keep current photos · Up to 5 · Max 2MB each</span>
                                </div>

                                <div class="post-item-dropzone__preview d-none" id="editImagePreviewContainer">
                                    <img id="editImagePreview" src="" class="img-fluid" alt="Listing photo preview">
                                    <span class="post-item-dropzone__change">
                                        <i class="bi bi-arrow-repeat"></i> Replace photos
                                    </span>
                                </div>
                            </label>

                            <div id="editImageThumbnailsPreview" class="post-item-thumbs d-none mt-2"></div>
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
                            <button type="submit" class="btn btn-pup px-4">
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
