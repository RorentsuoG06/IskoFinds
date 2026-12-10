<?php if (!empty($isAuthenticated)): ?>
<div class="modal fade" id="createForumPostModal" tabindex="-1" aria-labelledby="createForumPostModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content post-item-modal">
            <div class="modal-header post-item-modal__header">
                <div class="d-flex align-items-center gap-3">
                    <span class="post-item-modal__icon" aria-hidden="true">
                        <i class="bi bi-megaphone-fill"></i>
                    </span>
                    <div>
                        <h5 class="modal-title fw-bold" id="createForumPostModalLabel">Post a "Looking For" Request</h5>
                        <p class="post-item-modal__subtitle mb-0">Tell fellow Iskolars what you need so sellers can send offers.</p>
                    </div>
                </div>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body post-item-modal__body">
                <form id="createForumPostForm" novalidate>
                    <div class="mb-3">
                        <label class="form-label fw-semibold" for="forumPostTitle">Request Title</label>
                        <input type="text"
                               class="form-control"
                               id="forumPostTitle"
                               name="title"
                               placeholder="e.g. LF: CASIO fx-991ES Plus Calculator or PE Uniform Medium"
                               maxlength="150"
                               required>
                    </div>

                    <div class="row g-3 mb-3">
                        <div class="col-sm-4">
                            <label class="form-label fw-semibold" for="forumPostCategory">Category</label>
                            <select class="form-select" id="forumPostCategory" name="category" required>
                                <option value="">Select category</option>
                                <option value="Books">Books</option>
                                <option value="Uniforms">Uniforms</option>
                                <option value="Electronics">Electronics</option>
                                <option value="School Supplies">School Supplies</option>
                                <option value="Others">Others</option>
                            </select>
                        </div>
                        <div class="col-sm-4">
                            <label class="form-label fw-semibold" for="forumPostTxType">Looking To</label>
                            <select class="form-select" id="forumPostTxType" name="transaction_type" required>
                                <option value="Selling">Buy</option>
                                <option value="Trading">Trade / Swap</option>
                                <option value="Renting">Rent</option>
                                <option value="Borrowing">Borrow</option>
                            </select>
                        </div>
                        <div class="col-sm-4">
                            <label class="form-label fw-semibold" for="forumPostBudget">Max Budget (optional)</label>
                            <div class="input-group">
                                <span class="input-group-text fw-semibold">₱</span>
                                <input type="number"
                                       class="form-control"
                                       id="forumPostBudget"
                                       name="budget"
                                       min="0"
                                       step="0.01"
                                       placeholder="0.00">
                            </div>
                        </div>
                    </div>

                    <div class="mb-2">
                        <label class="form-label fw-semibold" for="forumPostBody">Details</label>
                        <textarea class="form-control"
                                  id="forumPostBody"
                                  name="body"
                                  rows="4"
                                  maxlength="3000"
                                  placeholder="Include preferred condition, meetup time/spot at PUP Biñan, size, or edition..."
                                  required></textarea>
                    </div>

                    <div class="post-item-approval-note mt-3">
                        <i class="bi bi-shield-check" aria-hidden="true"></i>
                        <span>New forum posts require admin approval before appearing in the public forum. Track status anytime in <strong>My Forum Posts</strong>.</span>
                    </div>

                    <div id="forumPostSubmitStatus" class="alert d-none mt-3 mb-0" role="status" aria-live="polite"></div>

                    <div class="post-item-modal__footer mt-4 pt-3">
                        <span class="post-item-modal__seller">
                            <i class="bi bi-person-check-fill"></i>
                            Posting as <strong><?= htmlspecialchars($_SESSION["full_name"] ?? "your account") ?></strong>
                        </span>
                        <div class="d-flex gap-2">
                            <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                            <button type="submit" class="btn btn-pup px-4">
                                <i class="bi bi-send-check me-1"></i> Submit for Approval
                            </button>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="editForumPostModal" tabindex="-1" aria-labelledby="editForumPostModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content post-item-modal">
            <div class="modal-header post-item-modal__header">
                <div class="d-flex align-items-center gap-3">
                    <span class="post-item-modal__icon" aria-hidden="true">
                        <i class="bi bi-pencil-square"></i>
                    </span>
                    <div>
                        <h5 class="modal-title fw-bold" id="editForumPostModalLabel">Edit Forum Post</h5>
                        <p class="post-item-modal__subtitle mb-0">Update your Looking For request details or budget.</p>
                    </div>
                </div>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body post-item-modal__body">
                <form id="editForumPostForm" novalidate>
                    <input type="hidden" name="post_id" id="editForumPostId">

                    <div id="editForumPostRejectionNotice" class="alert alert-warning d-none mb-3" role="note"></div>

                    <div class="mb-3">
                        <label class="form-label fw-semibold" for="editForumPostTitle">Request Title</label>
                        <input type="text"
                               class="form-control"
                               id="editForumPostTitle"
                               name="title"
                               maxlength="150"
                               required>
                    </div>

                    <div class="row g-3 mb-3">
                        <div class="col-sm-4">
                            <label class="form-label fw-semibold" for="editForumPostCategory">Category</label>
                            <select class="form-select" id="editForumPostCategory" name="category" required>
                                <option value="Books">Books</option>
                                <option value="Uniforms">Uniforms</option>
                                <option value="Electronics">Electronics</option>
                                <option value="School Supplies">School Supplies</option>
                                <option value="Others">Others</option>
                            </select>
                        </div>
                        <div class="col-sm-4">
                            <label class="form-label fw-semibold" for="editForumPostTxType">Looking To</label>
                            <select class="form-select" id="editForumPostTxType" name="transaction_type" required>
                                <option value="Selling">Buy</option>
                                <option value="Trading">Trade / Swap</option>
                                <option value="Renting">Rent</option>
                                <option value="Borrowing">Borrow</option>
                            </select>
                        </div>
                        <div class="col-sm-4">
                            <label class="form-label fw-semibold" for="editForumPostBudget">Max Budget (optional)</label>
                            <div class="input-group">
                                <span class="input-group-text fw-semibold">₱</span>
                                <input type="number"
                                       class="form-control"
                                       id="editForumPostBudget"
                                       name="budget"
                                       min="0"
                                       step="0.01"
                                       placeholder="0.00">
                            </div>
                        </div>
                    </div>

                    <div class="mb-2">
                        <label class="form-label fw-semibold" for="editForumPostBody">Details</label>
                        <textarea class="form-control"
                                  id="editForumPostBody"
                                  name="body"
                                  rows="4"
                                  maxlength="3000"
                                  required></textarea>
                    </div>

                    <div id="editForumPostSubmitStatus" class="alert d-none mt-3 mb-0" role="status" aria-live="polite"></div>

                    <div class="post-item-modal__footer mt-4 pt-3">
                        <span class="post-item-modal__seller">
                            <i class="bi bi-person-check-fill"></i>
                            Editing as <strong><?= htmlspecialchars($_SESSION["full_name"] ?? "your account") ?></strong>
                        </span>
                        <div class="d-flex gap-2">
                            <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                            <button type="submit" class="btn btn-pup px-4" id="editForumPostSubmitBtn">
                                <i class="bi bi-check-lg me-1"></i> Save Changes
                            </button>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>
