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

<?php require VIEWS_PATH . "/partials/forum_post_modals.php"; ?>

<script src="assets/js/forum.js?v=5"></script>
