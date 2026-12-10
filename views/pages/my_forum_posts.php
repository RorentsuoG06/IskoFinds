<section class="page-header">
    <div class="container d-flex flex-wrap align-items-center justify-content-between gap-3">
        <div>
            <h1 class="fw-bold mb-2">My Forum Posts</h1>
            <p class="mb-0">Track approval status, update, or manage your Looking For requests.</p>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <a href="forum.php" class="btn btn-outline-light fw-semibold">
                <i class="bi bi-arrow-left me-1"></i> Browse Forum
            </a>
            <button type="button"
                    class="btn btn-warning fw-bold"
                    data-bs-toggle="modal"
                    data-bs-target="#createForumPostModal">
                <i class="bi bi-megaphone-fill me-1"></i>
                Post a Request
            </button>
        </div>
    </div>
</section>

<main class="py-5">
    <div class="container">
        <div id="forumApp"
             data-mode="mine"
             data-authenticated="true"
             data-csrf-token="<?= htmlspecialchars($csrfToken) ?>">

            <div class="my-listings-filter-bar mb-4"
                 id="myForumFilterBar"
                 role="tablist"
                 aria-label="Filter your forum posts by approval status">
                <button type="button" class="my-listings-filter-pill active" data-forum-approval-filter="all" role="tab" aria-selected="true">
                    All <span class="my-listings-filter-count" data-forum-status-count="all">0</span>
                </button>
                <button type="button" class="my-listings-filter-pill" data-forum-approval-filter="pending" role="tab" aria-selected="false">
                    <i class="bi bi-hourglass-split"></i> Pending Approval <span class="my-listings-filter-count" data-forum-status-count="pending">0</span>
                </button>
                <button type="button" class="my-listings-filter-pill" data-forum-approval-filter="approved" role="tab" aria-selected="false">
                    <i class="bi bi-check-circle"></i> Approved <span class="my-listings-filter-count" data-forum-status-count="approved">0</span>
                </button>
                <button type="button" class="my-listings-filter-pill" data-forum-approval-filter="rejected" role="tab" aria-selected="false">
                    <i class="bi bi-x-circle"></i> Rejected <span class="my-listings-filter-count" data-forum-status-count="rejected">0</span>
                </button>
            </div>

            <div class="forum-toolbar card p-3 mb-4">
                <div class="row g-2 align-items-center">
                    <div class="col-md-6">
                        <div class="input-group">
                            <span class="input-group-text"><i class="bi bi-search"></i></span>
                            <input type="search"
                                   id="forumSearchInput"
                                   class="form-control"
                                   placeholder="Search your forum posts...">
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
                    <div class="col-6 col-md-3">
                        <select id="forumStatusFilter" class="form-select" aria-label="Filter by post status">
                            <option value="all" selected>All States</option>
                            <option value="open">Open</option>
                            <option value="fulfilled">Fulfilled</option>
                        </select>
                    </div>
                </div>
            </div>

            <p id="forumStatus" class="alert d-none" role="status" aria-live="polite"></p>
            <div id="forumPostsContainer" class="forum-posts-list"></div>

            <nav id="forumPagination" class="d-none mt-4" aria-label="Your forum post pages">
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
