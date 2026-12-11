<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($pageTitle ?? "Admin Control Panel | IskoFinds") ?></title>
    <link rel="icon" type="image/png" href="images/iskofinds-logo.png">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="assets/css/custom.css?v=33">
</head>
<body class="admin-panel-body">

<div id="adminPanelApp"
     class="admin-shell"
     data-csrf-token="<?= htmlspecialchars($csrfToken) ?>"
     data-current-user-id="<?= (int) $currentUserId ?>">

    <aside class="admin-sidebar" id="adminSidebar" aria-label="Admin navigation">
        <div class="admin-sidebar-brand">
            <img src="images/iskofinds-logo.png" alt="IskoFinds" width="32" height="32" class="rounded">
            <div>
                <div class="fw-bold text-white lh-1">IskoFinds</div>
                <small class="text-warning-emphasis fw-semibold" style="color: var(--pup-gold) !important;">Admin Control</small>
            </div>
        </div>

        <?php
            $pendingListingsCount = (int) ($stats["listings"]["pending"] ?? 0);
            $pendingForumCount = (int) ($stats["forum_posts"]["pending"] ?? 0);
        ?>
        <nav class="admin-nav">
            <button type="button" class="admin-nav-link active" data-admin-section="overview">
                <i class="bi bi-speedometer2"></i>
                <span>Dashboard</span>
            </button>
            <button type="button" class="admin-nav-link" data-admin-section="approvals">
                <i class="bi bi-patch-check-fill"></i>
                <span class="flex-grow-1">Listing Approvals</span>
                <span class="badge rounded-pill text-bg-warning text-dark <?= $pendingListingsCount > 0 ? "" : "d-none" ?>"
                      id="adminPendingApprovalsBadge"><?= $pendingListingsCount ?></span>
            </button>
            <button type="button" class="admin-nav-link" data-admin-section="forum_approvals">
                <i class="bi bi-megaphone-fill"></i>
                <span class="flex-grow-1">Forum Approvals</span>
                <span class="badge rounded-pill text-bg-warning text-dark <?= $pendingForumCount > 0 ? "" : "d-none" ?>"
                      id="adminPendingForumBadge"><?= $pendingForumCount ?></span>
            </button>
            <button type="button" class="admin-nav-link" data-admin-section="listings">
                <i class="bi bi-bag-check-fill"></i>
                <span>Listings</span>
            </button>
            <button type="button" class="admin-nav-link" data-admin-section="categories">
                <i class="bi bi-tags-fill"></i>
                <span>Categories</span>
            </button>
            <button type="button" class="admin-nav-link" data-admin-section="users">
                <i class="bi bi-people-fill"></i>
                <span>Users &amp; Accounts</span>
            </button>
            <button type="button" class="admin-nav-link" data-admin-section="transactions">
                <i class="bi bi-receipt-cutoff"></i>
                <span>Transactions</span>
            </button>
            <button type="button" class="admin-nav-link" data-admin-section="inquiries">
                <i class="bi bi-envelope-paper-fill"></i>
                <span>Contact Inquiries</span>
            </button>
            <a href="moderation.php" class="admin-nav-link">
                <i class="bi bi-shield-check"></i>
                <span>Moderation Queue</span>
            </a>
        </nav>

        <div class="admin-sidebar-footer">
            <a href="index.php" class="btn btn-sm btn-outline-light w-100 mb-2">
                <i class="bi bi-shop"></i> View Storefront
            </a>
            <form method="POST" action="admin-logout.php">
                <button type="submit" class="btn btn-sm btn-warning w-100 fw-semibold">
                    <i class="bi bi-box-arrow-right"></i> Secure Logout
                </button>
            </form>
        </div>
    </aside>

    <div class="admin-main">
        <header class="admin-topbar">
            <div class="d-flex align-items-center gap-3">
                <button type="button"
                        class="btn btn-outline-secondary d-lg-none"
                        id="adminSidebarToggle"
                        aria-label="Toggle admin menu">
                    <i class="bi bi-list"></i>
                </button>
                <div>
                    <h1 class="h5 fw-bold mb-0" id="adminSectionTitle">Dashboard Overview</h1>
                    <small class="text-muted">Manage marketplace listings, categories, users, and transactions</small>
                </div>
            </div>
            <div class="d-flex align-items-center gap-3">
                <div class="text-end d-none sm-block d-sm-block">
                    <div class="fw-semibold small"><?= htmlspecialchars($adminName) ?></div>
                    <div class="text-muted" style="font-size: 0.75rem;">@<?= htmlspecialchars($adminUsername) ?> &middot; Admin</div>
                </div>
                <span class="badge rounded-pill text-bg-dark px-3 py-2">
                    <i class="bi bi-shield-fill-check text-warning me-1"></i> Admin
                </span>
            </div>
        </header>

        <div class="admin-content">
            <div id="adminGlobalAlert" class="alert d-none" role="status" aria-live="polite"></div>

            <!-- OVERVIEW SECTION -->
            <section class="admin-section" data-section-panel="overview">
                <div class="row g-3 mb-4">
                    <div class="col-sm-6 col-xl-3">
                        <div class="admin-stat-card">
                            <div class="admin-stat-icon bg-primary-subtle text-primary">
                                <i class="bi bi-people-fill"></i>
                            </div>
                            <div>
                                <div class="admin-stat-label">Registered Users</div>
                                <div class="admin-stat-value" id="statUsersTotal"><?= (int) ($stats["users"]["total"] ?? 0) ?></div>
                                <div class="admin-stat-sub" id="statUsersSub">
                                    <?= (int) ($stats["users"]["admins"] ?? 0) ?> admins &middot; <?= (int) ($stats["users"]["students"] ?? 0) ?> students
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="col-sm-6 col-xl-3">
                        <div class="admin-stat-card">
                            <div class="admin-stat-icon bg-success-subtle text-success">
                                <i class="bi bi-bag-fill"></i>
                            </div>
                            <div>
                                <div class="admin-stat-label">Live Approved Listings</div>
                                <div class="admin-stat-value" id="statListingsTotal"><?= (int) ($stats["listings"]["approved"] ?? $stats["listings"]["total"] ?? 0) ?></div>
                                <div class="admin-stat-sub" id="statListingsSub">
                                    <?= $pendingListingsCount ?> pending &middot; &#8369;<?= number_format((float) ($stats["listings"]["total_value"] ?? 0), 2) ?>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="col-sm-6 col-xl-3">
                        <div class="admin-stat-card">
                            <div class="admin-stat-icon bg-warning-subtle text-warning-emphasis">
                                <i class="bi bi-receipt"></i>
                            </div>
                            <div>
                                <div class="admin-stat-label">Transactions</div>
                                <div class="admin-stat-value" id="statTxTotal"><?= (int) ($stats["transactions"]["total"] ?? 0) ?></div>
                                <div class="admin-stat-sub" id="statTxSub">
                                    <?= (int) ($stats["transactions"]["completed"] ?? 0) ?> completed &middot; &#8369;<?= number_format((float) ($stats["transactions"]["completed_volume"] ?? 0), 2) ?>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="col-sm-6 col-xl-3">
                        <div class="admin-stat-card">
                            <div class="admin-stat-icon bg-danger-subtle text-danger">
                                <i class="bi bi-flag-fill"></i>
                            </div>
                            <div>
                                <div class="admin-stat-label">Pending Attention</div>
                                <div class="admin-stat-value" id="statPendingTotal">
                                    <?= (int) ($pendingListingsCount + $pendingForumCount + ($stats["moderation"]["pending_reports"] ?? 0) + ($stats["moderation"]["pending_chat_flags"] ?? 0)) ?>
                                </div>
                                <div class="admin-stat-sub" id="statPendingSub">
                                    <?= $pendingListingsCount ?> listings &middot; <?= $pendingForumCount ?> forum &middot; <?= (int) ($stats["moderation"]["pending_reports"] ?? 0) ?> reports &middot; <?= (int) ($stats["moderation"]["pending_chat_flags"] ?? 0) ?> flags
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div id="adminPendingApprovalBanner"
                     class="admin-approval-callout mb-3 <?= $pendingListingsCount > 0 ? "" : "d-none" ?>">
                    <div class="d-flex flex-wrap align-items-center justify-content-between gap-3">
                        <div class="d-flex align-items-center gap-3">
                            <span class="admin-approval-callout__icon" aria-hidden="true">
                                <i class="bi bi-hourglass-split"></i>
                            </span>
                            <div>
                                <div class="fw-bold" id="adminPendingApprovalBannerTitle">
                                    <?= $pendingListingsCount ?> new listing<?= $pendingListingsCount === 1 ? "" : "s" ?> awaiting approval
                                </div>
                                <div class="small text-muted">
                                    New student listings remain hidden from the public marketplace until reviewed and approved.
                                </div>
                            </div>
                        </div>
                        <button type="button" class="btn btn-sm btn-pup fw-semibold" data-jump-section="approvals">
                            <i class="bi bi-patch-check me-1"></i> Review Listings
                        </button>
                    </div>
                </div>

                <div id="adminPendingForumBanner"
                     class="admin-approval-callout mb-4 <?= $pendingForumCount > 0 ? "" : "d-none" ?>">
                    <div class="d-flex flex-wrap align-items-center justify-content-between gap-3">
                        <div class="d-flex align-items-center gap-3">
                            <span class="admin-approval-callout__icon" aria-hidden="true">
                                <i class="bi bi-megaphone-fill"></i>
                            </span>
                            <div>
                                <div class="fw-bold" id="adminPendingForumBannerTitle">
                                    <?= $pendingForumCount ?> new forum post<?= $pendingForumCount === 1 ? "" : "s" ?> awaiting approval
                                </div>
                                <div class="small text-muted">
                                    New Looking For forum posts stay hidden from the public forum until approved by an administrator.
                                </div>
                            </div>
                        </div>
                        <button type="button" class="btn btn-sm btn-pup fw-semibold" data-jump-section="forum_approvals">
                            <i class="bi bi-megaphone me-1"></i> Review Forum Posts
                        </button>
                    </div>
                </div>

                <div class="row g-4">
                    <div class="col-lg-6">
                        <div class="admin-card h-100">
                            <div class="admin-card-header">
                                <h2 class="h6 fw-bold mb-0">Recent Listings</h2>
                                <button type="button" class="btn btn-sm btn-outline-pup" data-jump-section="listings">Manage All</button>
                            </div>
                            <div class="table-responsive">
                                <table class="table table-hover align-middle mb-0 small">
                                    <thead>
                                        <tr>
                                            <th>Item</th>
                                            <th>Status</th>
                                            <th>Price</th>
                                            <th>Seller</th>
                                        </tr>
                                    </thead>
                                    <tbody id="recentListingsBody">
                                        <?php if (empty($recent["listings"])): ?>
                                            <tr><td colspan="4" class="text-muted text-center py-3">No listings yet.</td></tr>
                                        <?php else: ?>
                                            <?php foreach ($recent["listings"] as $item):
                                                $recentStatus = (string) ($item["approval_status"] ?? "approved");
                                                $recentBadgeClass = $recentStatus === "pending"
                                                    ? "text-bg-warning text-dark"
                                                    : ($recentStatus === "rejected" ? "text-bg-danger" : "text-bg-success");
                                            ?>
                                                <tr>
                                                    <td>
                                                        <div class="fw-semibold"><?= htmlspecialchars((string) $item["name"]) ?></div>
                                                        <span class="small text-muted"><?= htmlspecialchars((string) $item["category"]) ?></span>
                                                    </td>
                                                    <td><span class="badge <?= $recentBadgeClass ?> text-capitalize"><?= htmlspecialchars($recentStatus) ?></span></td>
                                                    <td>&#8369;<?= number_format((float) $item["price"], 2) ?></td>
                                                    <td>@<?= htmlspecialchars((string) $item["seller_username"]) ?></td>
                                                </tr>
                                            <?php endforeach; ?>
                                        <?php endif; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>

                    <div class="col-lg-6">
                        <div class="admin-card h-100">
                            <div class="admin-card-header">
                                <h2 class="h6 fw-bold mb-0">Recent Transactions</h2>
                                <button type="button" class="btn btn-sm btn-outline-pup" data-jump-section="transactions">Manage All</button>
                            </div>
                            <div class="table-responsive">
                                <table class="table table-hover align-middle mb-0 small">
                                    <thead>
                                        <tr>
                                            <th>Item</th>
                                            <th>Buyer &rarr; Seller</th>
                                            <th>Amount</th>
                                            <th>Status</th>
                                        </tr>
                                    </thead>
                                    <tbody id="recentTransactionsBody">
                                        <?php if (empty($recent["transactions"])): ?>
                                            <tr><td colspan="4" class="text-muted text-center py-3">No transactions yet.</td></tr>
                                        <?php else: ?>
                                            <?php foreach ($recent["transactions"] as $tx): ?>
                                                <tr>
                                                    <td class="fw-semibold"><?= htmlspecialchars((string) $tx["listing_name_snapshot"]) ?></td>
                                                    <td>@<?= htmlspecialchars((string) $tx["buyer_username_snapshot"]) ?> &rarr; @<?= htmlspecialchars((string) $tx["seller_username_snapshot"]) ?></td>
                                                    <td>&#8369;<?= number_format((float) $tx["price_snapshot"], 2) ?></td>
                                                    <td><span class="badge text-bg-secondary text-uppercase"><?= htmlspecialchars((string) $tx["status"]) ?></span></td>
                                                </tr>
                                            <?php endforeach; ?>
                                        <?php endif; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>
            </section>

            <!-- LISTING APPROVALS SECTION -->
            <section class="admin-section d-none" data-section-panel="approvals">
                <div class="admin-card">
                    <div class="admin-card-header flex-wrap gap-2">
                        <div class="d-flex flex-wrap align-items-center gap-2 flex-grow-1">
                            <div class="btn-group btn-group-sm" id="approvalStatusTabs" role="group" aria-label="Approval status filter">
                                <button type="button" class="btn btn-pup active" data-approval-tab="pending">Pending</button>
                                <button type="button" class="btn btn-outline-secondary" data-approval-tab="rejected">Rejected</button>
                                <button type="button" class="btn btn-outline-secondary" data-approval-tab="approved">Approved</button>
                                <button type="button" class="btn btn-outline-secondary" data-approval-tab="all">All</button>
                            </div>
                            <input type="search" class="form-control form-control-sm" id="approvalSearchInput" placeholder="Search item, description, seller..." style="max-width: 240px;">
                            <select class="form-select form-select-sm" id="approvalCategoryFilter" style="max-width: 160px;">
                                <option value="all">All Categories</option>
                                <?php foreach ($categories as $cat): ?>
                                    <option value="<?= htmlspecialchars($cat) ?>"><?= htmlspecialchars($cat) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <button type="button" class="btn btn-sm btn-outline-secondary" id="refreshApprovalsBtn">
                            <i class="bi bi-arrow-clockwise"></i> Refresh
                        </button>
                    </div>
                    <div class="p-3" id="adminApprovalsList"></div>
                    <div class="admin-card-footer" id="adminApprovalsPagination"></div>
                </div>
            </section>

            <!-- FORUM POST APPROVALS SECTION -->
            <section class="admin-section d-none" data-section-panel="forum_approvals">
                <div class="admin-card">
                    <div class="admin-card-header flex-wrap gap-2">
                        <div class="d-flex flex-wrap align-items-center gap-2 flex-grow-1">
                            <div class="btn-group btn-group-sm" id="forumApprovalStatusTabs" role="group" aria-label="Forum approval status filter">
                                <button type="button" class="btn btn-pup active" data-forum-approval-tab="pending">Pending</button>
                                <button type="button" class="btn btn-outline-secondary" data-forum-approval-tab="rejected">Rejected</button>
                                <button type="button" class="btn btn-outline-secondary" data-forum-approval-tab="approved">Approved</button>
                                <button type="button" class="btn btn-outline-secondary" data-forum-approval-tab="all">All</button>
                            </div>
                            <input type="search" class="form-control form-control-sm" id="forumApprovalSearchInput" placeholder="Search title, details, author..." style="max-width: 240px;">
                            <select class="form-select form-select-sm" id="forumApprovalCategoryFilter" style="max-width: 160px;">
                                <option value="all">All Categories</option>
                                <?php foreach ($categories as $cat): ?>
                                    <option value="<?= htmlspecialchars($cat) ?>"><?= htmlspecialchars($cat) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <button type="button" class="btn btn-sm btn-outline-secondary" id="refreshForumApprovalsBtn">
                            <i class="bi bi-arrow-clockwise"></i> Refresh
                        </button>
                    </div>
                    <div class="p-3" id="adminForumApprovalsList"></div>
                    <div class="admin-card-footer" id="adminForumApprovalsPagination"></div>
                </div>
            </section>

            <!-- LISTINGS SECTION -->
            <section class="admin-section d-none" data-section-panel="listings">
                <div class="admin-card">
                    <div class="admin-card-header flex-wrap gap-2">
                        <div class="d-flex flex-wrap gap-2 flex-grow-1">
                            <input type="search" class="form-control form-control-sm" id="listingSearchInput" placeholder="Search item, description, seller..." style="max-width: 240px;">
                            <select class="form-select form-select-sm" id="listingApprovalFilter" style="max-width: 165px;">
                                <option value="all">All Approval Statuses</option>
                                <option value="pending">Pending Approval</option>
                                <option value="approved">Approved</option>
                                <option value="rejected">Rejected</option>
                            </select>
                            <select class="form-select form-select-sm" id="listingCategoryFilter" style="max-width: 160px;">
                                <option value="all">All Categories</option>
                                <?php foreach ($categories as $cat): ?>
                                    <option value="<?= htmlspecialchars($cat) ?>"><?= htmlspecialchars($cat) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <select class="form-select form-select-sm" id="listingTypeFilter" style="max-width: 145px;">
                                <option value="all">All Types</option>
                                <?php foreach ($transactionTypes as $type): ?>
                                    <option value="<?= htmlspecialchars($type) ?>"><?= htmlspecialchars($type) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <button type="button" class="btn btn-sm btn-pup fw-semibold" id="addListingBtn">
                            <i class="bi bi-plus-circle"></i> Add Listing
                        </button>
                    </div>
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0 small">
                            <thead>
                                <tr>
                                    <th>ID</th>
                                    <th>Item</th>
                                    <th>Category</th>
                                    <th>Type / Cond.</th>
                                    <th>Price</th>
                                    <th>Seller</th>
                                    <th>Approval</th>
                                    <th class="text-end">Actions</th>
                                </tr>
                            </thead>
                            <tbody id="adminListingsBody"></tbody>
                        </table>
                    </div>
                    <div class="admin-card-footer" id="adminListingsPagination"></div>
                </div>
            </section>

            <!-- CATEGORIES SECTION -->
            <section class="admin-section d-none" data-section-panel="categories">
                <div class="row g-4">
                    <div class="col-lg-8">
                        <div class="admin-card">
                            <div class="admin-card-header">
                                <h2 class="h6 fw-bold mb-0">Marketplace Categories</h2>
                            </div>
                            <div class="table-responsive">
                                <table class="table table-hover align-middle mb-0 small">
                                    <thead>
                                        <tr>
                                            <th>Category</th>
                                            <th>Listings</th>
                                            <th>Average Price</th>
                                            <th>Total Catalog Value</th>
                                        </tr>
                                    </thead>
                                    <tbody id="adminCategoriesBody"></tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                    <div class="col-lg-4">
                        <div class="admin-card p-3">
                            <h2 class="h6 fw-bold mb-2">Bulk Reassign Category</h2>
                            <p class="text-muted small mb-3">Move all listings from one category into another.</p>
                            <form id="reassignCategoryForm">
                                <div class="mb-3">
                                    <label class="form-label small fw-semibold" for="fromCategorySelect">From Category</label>
                                    <select class="form-select form-select-sm" id="fromCategorySelect" required>
                                        <?php foreach ($categories as $cat): ?>
                                            <option value="<?= htmlspecialchars($cat) ?>"><?= htmlspecialchars($cat) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label small fw-semibold" for="toCategorySelect">To Category</label>
                                    <select class="form-select form-select-sm" id="toCategorySelect" required>
                                        <?php foreach ($categories as $cat): ?>
                                            <option value="<?= htmlspecialchars($cat) ?>"><?= htmlspecialchars($cat) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <button type="submit" class="btn btn-sm btn-pup w-100 fw-semibold">
                                    <i class="bi bi-arrow-left-right"></i> Reassign Listings
                                </button>
                            </form>
                        </div>
                    </div>
                </div>
            </section>

            <!-- USERS SECTION -->
            <section class="admin-section d-none" data-section-panel="users">
                <div class="admin-card">
                    <div class="admin-card-header flex-wrap gap-2">
                        <div class="d-flex flex-wrap gap-2 flex-grow-1">
                            <input type="search" class="form-control form-control-sm" id="userSearchInput" placeholder="Search name, email, username..." style="max-width: 260px;">
                            <select class="form-select form-select-sm" id="userRoleFilter" style="max-width: 160px;">
                                <option value="all">All Roles</option>
                                <option value="admin">Administrators</option>
                                <option value="student">Students</option>
                            </select>
                        </div>
                        <button type="button" class="btn btn-sm btn-pup fw-semibold" id="addUserBtn">
                            <i class="bi bi-person-plus-fill"></i> Add User
                        </button>
                    </div>
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0 small">
                            <thead>
                                <tr>
                                    <th>ID</th>
                                    <th>Full Name</th>
                                    <th>Email &amp; Username</th>
                                    <th>Course / Year</th>
                                    <th>Role</th>
                                    <th class="text-end">Actions</th>
                                </tr>
                            </thead>
                            <tbody id="adminUsersBody"></tbody>
                        </table>
                    </div>
                    <div class="admin-card-footer" id="adminUsersPagination"></div>
                </div>
            </section>

            <!-- TRANSACTIONS SECTION -->
            <section class="admin-section d-none" data-section-panel="transactions">
                <div class="admin-card">
                    <div class="admin-card-header flex-wrap gap-2">
                        <div class="d-flex flex-wrap gap-2 flex-grow-1">
                            <input type="search" class="form-control form-control-sm" id="txSearchInput" placeholder="Search item, buyer, seller..." style="max-width: 260px;">
                            <select class="form-select form-select-sm" id="txStatusFilter" style="max-width: 160px;">
                                <option value="all">All Statuses</option>
                                <?php foreach ($transactionStatuses as $st): ?>
                                    <option value="<?= htmlspecialchars($st) ?>"><?= ucfirst(htmlspecialchars($st)) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0 small">
                            <thead>
                                <tr>
                                    <th>ID</th>
                                    <th>Item</th>
                                    <th>Buyer</th>
                                    <th>Seller</th>
                                    <th>Amount</th>
                                    <th>Status</th>
                                    <th class="text-end">Actions</th>
                                </tr>
                            </thead>
                            <tbody id="adminTransactionsBody"></tbody>
                        </table>
                    </div>
                    <div class="admin-card-footer" id="adminTransactionsPagination"></div>
                </div>
            </section>

            <!-- INQUIRIES SECTION -->
            <section class="admin-section d-none" data-section-panel="inquiries">
                <div class="admin-card">
                    <div class="admin-card-header flex-wrap gap-2">
                        <input type="search" class="form-control form-control-sm" id="inquirySearchInput" placeholder="Search sender, email, subject..." style="max-width: 280px;">
                    </div>
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0 small">
                            <thead>
                                <tr>
                                    <th>ID</th>
                                    <th>Sender</th>
                                    <th>Subject</th>
                                    <th>Message</th>
                                    <th>Submitted</th>
                                    <th class="text-end">Actions</th>
                                </tr>
                            </thead>
                            <tbody id="adminInquiriesBody"></tbody>
                        </table>
                    </div>
                    <div class="admin-card-footer" id="adminInquiriesPagination"></div>
                </div>
            </section>
        </div>
    </div>
</div>

<!-- User Modal -->
<div class="modal fade" id="adminUserModal" tabindex="-1" aria-labelledby="adminUserModalTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <form id="adminUserForm">
                <div class="modal-header">
                    <h5 class="modal-title fw-bold" id="adminUserModalTitle">Add User</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div id="userFormError" class="alert alert-danger py-2 px-3 small d-none mb-3" role="alert"></div>
                    <input type="hidden" id="userFormId" value="">
                    <div class="mb-3">
                        <label class="form-label small fw-semibold" for="userFormFullName">Full Name</label>
                        <input type="text" class="form-control" id="userFormFullName" maxlength="100" required>
                    </div>
                    <div class="row g-2 mb-3">
                        <div class="col-sm-6">
                            <label class="form-label small fw-semibold" for="userFormEmail">Email</label>
                            <input type="email"
                                   class="form-control"
                                   id="userFormEmail"
                                   maxlength="100"
                                   placeholder="name@iskolarngbayan.pup.edu.ph"
                                   pattern="[^@\s]+@iskolarngbayan\.pup\.edu\.ph"
                                   title="Must end with @iskolarngbayan.pup.edu.ph"
                                   required>
                            <div class="form-text small">Must end with <strong>@iskolarngbayan.pup.edu.ph</strong></div>
                        </div>
                        <div class="col-sm-6">
                            <label class="form-label small fw-semibold" for="userFormUsername">Username</label>
                            <input type="text" class="form-control" id="userFormUsername" maxlength="50" required>
                        </div>
                    </div>
                    <div class="row g-2 mb-3">
                        <div class="col-sm-7">
                            <label class="form-label small fw-semibold" for="userFormCourse">Course / Program</label>
                            <select class="form-select" id="userFormCourse">
                                <option value="">Select course / program</option>
                                <?php foreach (\App\Models\User::VALID_COURSES as $courseOption): ?>
                                    <option value="<?= htmlspecialchars($courseOption) ?>"><?= htmlspecialchars($courseOption) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-sm-5">
                            <label class="form-label small fw-semibold" for="userFormYearLevel">Year Level</label>
                            <select class="form-select" id="userFormYearLevel">
                                <option value="">Select year</option>
                                <?php foreach ($yearLevels ?? [] as $yl): ?>
                                    <option value="<?= htmlspecialchars($yl) ?>"><?= htmlspecialchars($yl) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold" for="userFormContact">Contact Info</label>
                        <input type="text" class="form-control" id="userFormContact" maxlength="100">
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold" for="userFormPassword">Password <span class="text-muted fw-normal" id="userPasswordHint">(min. 6 chars)</span></label>
                        <input type="password" class="form-control" id="userFormPassword" minlength="6">
                    </div>
                    <div class="form-check form-switch">
                        <input class="form-check-input" type="checkbox" id="userFormIsAdmin">
                        <label class="form-check-label small fw-semibold" for="userFormIsAdmin">Grant Administrator Privileges</label>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-pup fw-semibold">Save Account</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Listing Modal -->
<div class="modal fade" id="adminListingModal" tabindex="-1" aria-labelledby="adminListingModalTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content">
            <form id="adminListingForm">
                <div class="modal-header">
                    <h5 class="modal-title fw-bold" id="adminListingModalTitle">Add Listing</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" id="listingFormId" value="">
                    <div class="row g-3 mb-3">
                        <div class="col-md-7">
                            <label class="form-label small fw-semibold" for="listingFormName">Item Name</label>
                            <input type="text" class="form-control" id="listingFormName" maxlength="120" required>
                        </div>
                        <div class="col-md-5">
                            <label class="form-label small fw-semibold" for="listingFormSeller">Seller</label>
                            <select class="form-select" id="listingFormSeller" required>
                                <?php foreach ($usersBrief as $u): ?>
                                    <option value="<?= (int) $u["user_id"] ?>">
                                        <?= htmlspecialchars((string) $u["full_name"]) ?> (@<?= htmlspecialchars((string) $u["username"]) ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    <div class="row g-3 mb-3">
                        <div class="col-sm-3">
                            <label class="form-label small fw-semibold" for="listingFormPrice">Price (&#8369;)</label>
                            <input type="number" step="0.01" min="0" class="form-control" id="listingFormPrice" required>
                        </div>
                        <div class="col-sm-3">
                            <label class="form-label small fw-semibold" for="listingFormCategory">Category</label>
                            <select class="form-select" id="listingFormCategory" required>
                                <?php foreach ($categories as $cat): ?>
                                    <option value="<?= htmlspecialchars($cat) ?>"><?= htmlspecialchars($cat) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-sm-3">
                            <label class="form-label small fw-semibold" for="listingFormType">Option</label>
                            <select class="form-select" id="listingFormType" required>
                                <?php foreach ($transactionTypes as $type): ?>
                                    <option value="<?= htmlspecialchars($type) ?>"><?= htmlspecialchars($type) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-sm-3">
                            <label class="form-label small fw-semibold" for="listingFormCondition">Condition</label>
                            <select class="form-select" id="listingFormCondition" required>
                                <?php foreach ($conditions as $cond): ?>
                                    <option value="<?= htmlspecialchars($cond) ?>"><?= htmlspecialchars($cond) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    <div class="row g-3 mb-3">
                        <div class="col-md-5">
                            <label class="form-label small fw-semibold" for="listingFormApprovalStatus">Approval Status</label>
                            <select class="form-select" id="listingFormApprovalStatus">
                                <option value="approved">Approved (Live)</option>
                                <option value="pending">Pending Approval</option>
                                <option value="rejected">Rejected</option>
                            </select>
                        </div>
                        <div class="col-md-7">
                            <label class="form-label small fw-semibold" for="listingFormApprovalNote">Review / Rejection Note <span class="text-muted fw-normal">(optional)</span></label>
                            <input type="text" class="form-control" id="listingFormApprovalNote" maxlength="500" placeholder="Shown to seller if rejected...">
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold" for="listingFormImage">Image Path</label>
                        <input type="text" class="form-control" id="listingFormImage" placeholder="images/iskofinds-logo.png">
                    </div>
                    <div>
                        <label class="form-label small fw-semibold" for="listingFormDescription">Description</label>
                        <textarea class="form-control" id="listingFormDescription" rows="3" required></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-pup fw-semibold">Save Listing</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="assets/js/dialogs.js?v=1"></script>
<script src="assets/js/admin.js?v=10"></script>
</body>
</html>
