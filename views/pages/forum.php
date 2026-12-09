<section class="page-header">
    <div class="container d-flex flex-wrap align-items-center justify-content-between gap-3">
        <div>
            <h1 class="fw-bold mb-2">Looking For (LF) Forum</h1>
            <p class="mb-0">Post items you need on campus — sellers can reply with offers or attach their listings directly.</p>
        </div>
        <?php if ($isAuthenticated): ?>
            <button type="button"
                    class="btn btn-warning fw-bold"
                    data-bs-toggle="modal"
                    data-bs-target="#createForumPostModal">
                <i class="bi bi-megaphone-fill me-1"></i>
                Post a Request
            </button>
        <?php else: ?>
            <a href="login.php" class="btn btn-warning fw-bold">
                <i class="bi bi-box-arrow-in-right me-1"></i>
                Sign in to Post
            </a>
        <?php endif; ?>
    </div>
</section>

<main class="py-5">
    <div class="container">
        <div id="forumApp"
             data-authenticated="<?= $isAuthenticated ? 'true' : 'false' ?>"
             data-csrf-token="<?= htmlspecialchars($csrfToken) ?>">

            <div class="forum-toolbar card p-3 mb-4">
                <div class="row g-2 align-items-center">
                    <div class="col-md-5">
                        <div class="input-group">
                            <span class="input-group-text"><i class="bi bi-search"></i></span>
                            <input type="search"
                                   id="forumSearchInput"
                                   class="form-control"
                                   placeholder="Search requests (e.g. scientific calculator, uniform)...">
                        </div>
                    </div>
                    <div class="col-6 col-md-3">
                        <select id="forumCategoryFilter" class="form-select" aria-label="Filter by category">
                            <option value="all">All Categories</option>
                            <option value="Books">Books</option>
                            <option value="Uniforms">Uniforms</option>
                            <option value="Electronics">Electronics</option>
                            <option value="School Supplies">School Supplies</option>
                            <option value="Others">Others</option>
                        </select>
                    </div>
                    <div class="col-6 col-md-2">
                        <select id="forumStatusFilter" class="form-select" aria-label="Filter by status">
                            <option value="open" selected>Open</option>
                            <option value="fulfilled">Fulfilled</option>
                            <option value="all">All Posts</option>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <?php if ($isAuthenticated): ?>
                            <div class="form-check form-switch mb-0 d-flex align-items-center gap-2">
                                <input class="form-check-input" type="checkbox" id="forumMineToggle">
                                <label class="form-check-label small fw-semibold" for="forumMineToggle">My Posts</label>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <p id="forumStatus" class="alert d-none" role="status" aria-live="polite"></p>
            <div id="forumPostsContainer" class="forum-posts-list"></div>

            <nav id="forumPagination" class="d-none mt-4" aria-label="Forum pages">
                <div class="d-flex align-items-center justify-content-center gap-3">
                    <button type="button" class="btn btn-outline-pup" id="forumPrevBtn">Previous</button>
                    <span id="forumPageStatus" class="small text-muted" aria-live="polite"></span>
                    <button type="button" class="btn btn-outline-pup" id="forumNextBtn">Next</button>
                </div>
            </nav>
        </div>
    </div>
</main>

<?php if ($isAuthenticated): ?>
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

                    <div id="forumPostSubmitStatus" class="alert d-none mt-3 mb-0" role="status" aria-live="polite"></div>

                    <div class="post-item-modal__footer mt-4 pt-3">
                        <span class="post-item-modal__seller">
                            <i class="bi bi-person-check-fill"></i>
                            Posting as <strong><?= htmlspecialchars($_SESSION["full_name"] ?? "your account") ?></strong>
                        </span>
                        <div class="d-flex gap-2">
                            <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                            <button type="submit" class="btn btn-pup px-4">
                                <i class="bi bi-send-fill me-1"></i> Publish Request
                            </button>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>

<script src="assets/js/forum.js?v=2"></script>
