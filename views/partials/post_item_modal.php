<!-- ================= POST ITEM MODAL ================= -->

<div class="modal fade" id="postItemModal" tabindex="-1" aria-labelledby="postItemModalLabel" aria-hidden="true">

    <div class="modal-dialog modal-dialog-centered modal-lg">

        <div class="modal-content post-item-modal">

            <div class="modal-header post-item-modal__header">

                <div class="d-flex align-items-center gap-3">
                    <span class="post-item-modal__icon" aria-hidden="true">
                        <i class="bi bi-bag-plus-fill"></i>
                    </span>
                    <div>
                        <h5 class="modal-title fw-bold" id="postItemModalLabel">
                            Post an Item
                        </h5>
                        <p class="post-item-modal__subtitle mb-0">
                            Sell, trade, rent, or lend school essentials for PUP Biñan Iskolars.
                        </p>
                    </div>
                </div>

                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close">
                </button>

            </div>

            <div class="modal-body post-item-modal__body">

                <?php if (isset($_SESSION["user_id"])): ?>
                    <form id="postItemForm" method="POST" enctype="multipart/form-data"
                        data-csrf-token="<?= htmlspecialchars(csrfToken()) ?>" novalidate>

                        <div class="row g-4">

                            <div class="col-md-5">
                                <div class="photo-uploader" id="postPhotoUploader">
                                    <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
                                        <div>
                                            <label class="form-label fw-semibold mb-0" for="itemImage">
                                                Listing Photos
                                            </label>
                                            <div class="photo-uploader__hint">First photo is the cover &middot; Drag to reorder</div>
                                        </div>
                                        <span class="photo-uploader__counter" id="itemPhotoCount">0 / 5</span>
                                    </div>

                                    <input type="file"
                                           class="d-none"
                                           id="itemImage"
                                           name="images[]"
                                           accept="image/jpeg,image/png,image/webp"
                                           multiple>

                                    <div class="photo-uploader__empty"
                                         id="postPhotoEmpty"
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

                                    <div class="photo-uploader__grid d-none" id="postPhotoGrid" aria-live="polite"></div>

                                    <div class="photo-uploader__toolbar d-none" id="postPhotoToolbar">
                                        <button type="button" class="btn btn-sm btn-outline-pup" id="postPhotoAddBtn">
                                            <i class="bi bi-plus-lg"></i> Add more photos
                                        </button>
                                        <button type="button" class="btn btn-sm btn-link text-danger text-decoration-none px-1" id="postPhotoClearBtn">
                                            Clear all
                                        </button>
                                    </div>

                                    <div class="photo-uploader__feedback d-none" id="postPhotoFeedback" role="alert"></div>
                                </div>
                            </div>

                            <div class="col-md-7">
                                <div class="mb-3">
                                    <label class="form-label fw-semibold" for="itemName">
                                        Item Name
                                    </label>
                                    <input type="text" class="form-control" id="itemName" name="name"
                                        placeholder="e.g. CASIO fx-991ES Plus Calculator" maxlength="120" required>
                                </div>

                                <div class="row g-3 mb-3">
                                    <div class="col-sm-6">
                                        <label class="form-label fw-semibold" for="itemTransactionType">
                                            Transaction Option
                                        </label>
                                        <select class="form-select" id="itemTransactionType" name="transaction_type" required>
                                            <option value="Selling">Sell</option>
                                            <option value="Trading">Trade / Swap</option>
                                            <option value="Renting">Rent</option>
                                            <option value="Borrowing">Borrow / Lend</option>
                                        </select>
                                    </div>

                                    <div class="col-sm-6">
                                        <label class="form-label fw-semibold" for="itemPrice" id="itemPriceLabel">
                                            Price
                                        </label>
                                        <div class="input-group">
                                            <span class="input-group-text fw-semibold">₱</span>
                                            <input type="number" class="form-control" id="itemPrice" name="price"
                                                placeholder="0.00" min="0" step="0.01" required>
                                        </div>
                                        <div class="form-text d-none" id="itemPriceHint">Optional for trade or borrowing; enter 0 when there is no fee.</div>
                                    </div>
                                </div>

                                <div class="row g-3 mb-3">
                                    <div class="col-sm-6">
                                        <label class="form-label fw-semibold" for="itemCategory">
                                            Category
                                        </label>
                                        <select class="form-select" id="itemCategory" name="category" required>
                                            <option value="">Select category</option>
                                            <option value="Books">Books</option>
                                            <option value="Uniforms">Uniforms</option>
                                            <option value="Electronics">Electronics</option>
                                            <option value="School Supplies">School Supplies</option>
                                            <option value="Others">Others</option>
                                        </select>
                                    </div>

                                    <div class="col-sm-6">
                                        <label class="form-label fw-semibold" for="itemCondition">
                                            Condition
                                        </label>
                                        <select class="form-select" id="itemCondition" name="condition" required>
                                            <option value="">Select condition</option>
                                            <option value="New">New — Brand new, unused</option>
                                            <option value="Like New">Like New — Barely used, no flaws</option>
                                            <option value="Good">Good — Lightly used, works great</option>
                                            <option value="Fair">Fair — Visible wear, still functional</option>
                                        </select>
                                    </div>
                                </div>

                                <div class="mb-2">
                                    <div class="d-flex justify-content-between align-items-center mb-1">
                                        <label class="form-label fw-semibold mb-0" for="itemDescription">
                                            Description
                                        </label>
                                        <span class="small text-muted" id="itemDescriptionCount">0 / 5000</span>
                                    </div>
                                    <textarea class="form-control" id="itemDescription" name="description" rows="4"
                                        placeholder="Include meetup spot (e.g., PUP Biñan lobby), inclusions, rental duration, or trade preferences..."
                                        maxlength="5000" required></textarea>
                                </div>
                            </div>

                        </div>

                        <div class="post-item-approval-note mt-3">
                            <i class="bi bi-shield-check" aria-hidden="true"></i>
                            <span>New listings require admin approval before appearing in the public marketplace. You can track status anytime in <strong>My Listings</strong>.</span>
                        </div>

                        <div id="itemSubmitStatus" class="alert d-none mt-3 mb-0" role="status" aria-live="polite"></div>

                        <div class="post-item-modal__footer mt-4 pt-3">
                            <span class="post-item-modal__seller">
                                <i class="bi bi-person-check-fill"></i>
                                Posting as
                                <strong><?= htmlspecialchars($_SESSION["full_name"] ?? "your account") ?></strong>
                            </span>

                            <div class="d-flex gap-2">
                                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">
                                    Cancel
                                </button>
                                <button type="submit" class="btn btn-pup px-4">
                                    <i class="bi bi-send-check"></i>
                                    Submit for Approval
                                </button>
                            </div>
                        </div>

                    </form>
                <?php else: ?>
                    <div class="text-center py-4">
                        <i class="bi bi-lock fs-1 text-muted" aria-hidden="true"></i>
                        <h6 class="fw-bold mt-3">Sign in to post an item</h6>
                        <p class="text-muted mb-3">Listings are linked to your verified PUP Biñan student account.</p>
                        <a class="btn btn-pup px-4" href="login.php">Sign In</a>
                    </div>
                <?php endif; ?>

            </div>

        </div>

    </div>

</div>
