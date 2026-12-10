<?php
require_once SRC_PATH . "/Middleware/auth.php";
isAuthenticated();

if (!isset($pageTitle)) {
    $pageTitle = "IskoFinds";
}
if (!isset($currentPage)) {
    $currentPage = "";
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title><?= htmlspecialchars($pageTitle) ?></title>

    <link rel="icon" type="image/png" href="images/iskofinds-logo.png">

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
          rel="stylesheet">

    <link rel="stylesheet"
          href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">

    <link rel="stylesheet"
          href="assets/css/custom.css?v=39">
</head>
<body>

<?php
$isLoggedIn = isset($_SESSION['user_id']);
$isAdminUser = $isLoggedIn && isAdmin();
$navCsrfToken = $isLoggedIn ? csrfToken() : "";
$navFullName = trim((string) ($_SESSION['full_name'] ?? ''));
$navUsername = trim((string) ($_SESSION['username'] ?? ''));
$navDisplayName = $navFullName !== '' ? $navFullName : ($navUsername !== '' ? $navUsername : 'Account');
$navFirstName = $navFullName !== '' ? (explode(' ', $navFullName)[0] ?? $navFullName) : $navDisplayName;
if (function_exists('mb_strlen') && function_exists('mb_substr') && function_exists('mb_strtoupper')) {
    if (mb_strlen($navFirstName, 'UTF-8') > 14) {
        $navFirstName = mb_substr($navFirstName, 0, 13, 'UTF-8') . '…';
    }
    $navInitial = mb_strtoupper(mb_substr($navDisplayName, 0, 1, 'UTF-8'), 'UTF-8');
} else {
    if (strlen($navFirstName) > 14) {
        $navFirstName = substr($navFirstName, 0, 13) . '...';
    }
    $navInitial = strtoupper(substr($navDisplayName, 0, 1));
}
$isAccountSection = in_array($currentPage, ['profile', 'my_listings', 'my_forum_posts', 'transactions', 'admin', 'moderation'], true);
?>

<nav class="navbar navbar-expand-lg navbar-dark pup-navbar sticky-top"
     id="pupMainNavbar"
     data-authenticated="<?= $isLoggedIn ? 'true' : 'false' ?>"
     data-current-page="<?= htmlspecialchars($currentPage) ?>"
     data-csrf-token="<?= htmlspecialchars($navCsrfToken) ?>">
    <div class="container">

        <a class="navbar-brand pup-brand" href="index.php">
            <img src="images/iskofinds-logo.png"
                 alt="IskoFinds logo"
                 class="pup-brand-logo"
                 width="34"
                 height="34">
            <span class="pup-brand-text">Isko<span>Finds</span></span>
        </a>

        <div class="d-flex align-items-center gap-2 d-lg-none">
            <?php if ($isLoggedIn): ?>
                <div class="dropdown pup-nav-notif-wrap">
                    <button class="pup-mobile-chat-btn"
                            type="button"
                            id="navNotifToggleMobile"
                            data-bs-toggle="dropdown"
                            data-bs-auto-close="outside"
                            data-nav-notif-toggle
                            aria-expanded="false"
                            aria-label="Notifications">
                        <i class="bi bi-bell-fill" aria-hidden="true"></i>
                        <span class="nav-chat-badge d-none" data-nav-notif-badge aria-live="polite">0</span>
                    </button>
                    <div class="dropdown-menu dropdown-menu-end pup-notif-menu"
                         aria-labelledby="navNotifToggleMobile">
                        <div class="pup-notif-header">
                            <div class="d-flex align-items-center gap-2">
                                <span class="fw-bold">Notifications</span>
                                <span class="pup-notif-unread-pill d-none" data-notif-unread-pill>0 unread</span>
                            </div>
                            <button type="button" class="pup-notif-header-btn d-none" data-notif-mark-all>
                                Mark all read
                            </button>
                        </div>
                        <div class="pup-notif-list" data-notif-list>
                            <div class="pup-notif-empty small text-muted">Loading notifications…</div>
                        </div>
                        <div class="pup-notif-footer d-none" data-notif-footer>
                            <button type="button" class="pup-notif-footer-btn" data-notif-clear-read>
                                Clear read notifications
                            </button>
                        </div>
                    </div>
                </div>
                <a class="pup-mobile-chat-btn <?= $currentPage === 'chats' ? 'active' : '' ?>"
                   href="chats.php"
                   aria-label="Chats">
                    <i class="bi bi-chat-dots-fill"></i>
                    <span class="nav-chat-badge d-none" data-nav-chat-badge aria-live="polite">0</span>
                </a>
            <?php endif; ?>
            <button class="navbar-toggler pup-toggler"
                    type="button"
                    data-bs-toggle="collapse"
                    data-bs-target="#navbarNav"
                    aria-controls="navbarNav"
                    aria-expanded="false"
                    aria-label="Toggle navigation">
                <span class="navbar-toggler-icon"></span>
            </button>
        </div>

        <div class="collapse navbar-collapse" id="navbarNav">

            <ul class="navbar-nav pup-nav-primary mx-lg-auto">

                <li class="nav-item">
                    <a class="nav-link <?= $currentPage === 'home' ? 'active' : '' ?>"
                       href="index.php">
                        Home
                    </a>
                </li>

                <li class="nav-item">
                    <a class="nav-link <?= $currentPage === 'listings' ? 'active' : '' ?>"
                       href="listings.php">
                        Listings
                    </a>
                </li>

                <li class="nav-item">
                    <a class="nav-link <?= $currentPage === 'forum' ? 'active' : '' ?>"
                       href="forum.php">
                        Forum
                    </a>
                </li>

                <li class="nav-item">
                    <a class="nav-link <?= $currentPage === 'about' ? 'active' : '' ?>"
                       href="about.php">
                        About
                    </a>
                </li>

                <li class="nav-item">
                    <a class="nav-link <?= $currentPage === 'contact' ? 'active' : '' ?>"
                       href="contact.php">
                        Contact
                    </a>
                </li>

            </ul>

            <ul class="navbar-nav pup-nav-actions align-items-lg-center">

                <?php if ($isLoggedIn): ?>

                    <li class="nav-item dropdown d-none d-lg-block pup-nav-notif-wrap">
                        <button class="nav-link pup-nav-icon-btn pup-nav-chat-link"
                                type="button"
                                id="navNotifToggle"
                                data-bs-toggle="dropdown"
                                data-bs-auto-close="outside"
                                data-nav-notif-toggle
                                aria-expanded="false"
                                title="Notifications"
                                aria-label="Notifications">
                            <i class="bi bi-bell-fill" aria-hidden="true"></i>
                            <span class="nav-chat-badge d-none"
                                  id="navNotifBadge"
                                  data-nav-notif-badge
                                  aria-live="polite"
                                  aria-label="Unread notifications">0</span>
                        </button>
                        <div class="dropdown-menu dropdown-menu-end pup-notif-menu"
                             aria-labelledby="navNotifToggle">
                            <div class="pup-notif-header">
                                <div class="d-flex align-items-center gap-2">
                                    <span class="fw-bold">Notifications</span>
                                    <span class="pup-notif-unread-pill d-none" data-notif-unread-pill>0 unread</span>
                                </div>
                                <button type="button" class="pup-notif-header-btn d-none" data-notif-mark-all>
                                    Mark all read
                                </button>
                            </div>
                            <div class="pup-notif-list" data-notif-list>
                                <div class="pup-notif-empty small text-muted">Loading notifications…</div>
                            </div>
                            <div class="pup-notif-footer d-none" data-notif-footer>
                                <button type="button" class="pup-notif-footer-btn" data-notif-clear-read>
                                    Clear read notifications
                                </button>
                            </div>
                        </div>
                    </li>

                    <li class="nav-item d-none d-lg-block">
                        <a class="nav-link pup-nav-icon-btn pup-nav-chat-link <?= $currentPage === 'chats' ? 'active' : '' ?>"
                           href="chats.php"
                           id="navChatsLink"
                           title="Chats"
                           aria-label="Chats">
                            <i class="bi bi-chat-dots-fill" aria-hidden="true"></i>
                            <span class="nav-chat-badge d-none"
                                  id="navChatBadge"
                                  data-nav-chat-badge
                                  aria-live="polite"
                                  aria-label="Unread chat messages">0</span>
                        </a>
                    </li>

                    <li class="nav-item dropdown pup-nav-account">
                        <a class="nav-link dropdown-toggle pup-nav-pill pup-nav-account-toggle <?= $isAccountSection ? 'active' : '' ?>"
                           href="#"
                           id="navAccountDropdown"
                           role="button"
                           data-bs-toggle="dropdown"
                           aria-expanded="false">
                            <span class="pup-nav-avatar" aria-hidden="true"><?= htmlspecialchars($navInitial) ?></span>
                            <span class="pup-nav-account-label"><?= htmlspecialchars($navFirstName) ?></span>
                        </a>

                        <ul class="dropdown-menu dropdown-menu-end pup-account-menu"
                            aria-labelledby="navAccountDropdown">
                            <li class="pup-account-menu-header">
                                <div class="pup-account-menu-name"><?= htmlspecialchars($navDisplayName) ?></div>
                                <?php if ($navUsername !== '' || $isAdminUser): ?>
                                    <div class="pup-account-menu-meta">
                                        <?php if ($navUsername !== ''): ?>
                                            <span>@<?= htmlspecialchars($navUsername) ?></span>
                                        <?php endif; ?>
                                        <?php if ($isAdminUser): ?>
                                            <span class="pup-account-admin-badge">Admin</span>
                                        <?php endif; ?>
                                    </div>
                                <?php endif; ?>
                            </li>

                            <li><hr class="dropdown-divider"></li>

                            <li>
                                <a class="dropdown-item <?= $currentPage === 'profile' ? 'active' : '' ?>"
                                   href="profile.php">
                                    <i class="bi bi-person-circle" aria-hidden="true"></i>
                                    <span>My Profile</span>
                                </a>
                            </li>

                            <li>
                                <a class="dropdown-item <?= $currentPage === 'my_listings' ? 'active' : '' ?>"
                                   href="my_listings.php">
                                    <i class="bi bi-bag-check" aria-hidden="true"></i>
                                    <span>My Listings</span>
                                </a>
                            </li>

                            <li>
                                <a class="dropdown-item <?= $currentPage === 'my_forum_posts' ? 'active' : '' ?>"
                                   href="my_forum_posts.php">
                                    <i class="bi bi-megaphone" aria-hidden="true"></i>
                                    <span>My Forum Posts</span>
                                </a>
                            </li>

                            <li>
                                <a class="dropdown-item <?= $currentPage === 'transactions' ? 'active' : '' ?>"
                                   href="transactions.php">
                                    <i class="bi bi-receipt" aria-hidden="true"></i>
                                    <span>Transactions</span>
                                </a>
                            </li>

                            <?php if ($isAdminUser): ?>
                                <li><hr class="dropdown-divider"></li>
                                <li class="dropdown-header pup-dropdown-section-label">Administration</li>
                                <li>
                                    <a class="dropdown-item <?= $currentPage === 'admin' ? 'active' : '' ?>"
                                       href="admin.php">
                                        <i class="bi bi-speedometer2" aria-hidden="true"></i>
                                        <span>Admin Panel</span>
                                    </a>
                                </li>
                                <li>
                                    <a class="dropdown-item <?= $currentPage === 'moderation' ? 'active' : '' ?>"
                                       href="moderation.php">
                                        <i class="bi bi-shield-check" aria-hidden="true"></i>
                                        <span>Moderation Queue</span>
                                    </a>
                                </li>
                            <?php endif; ?>

                            <li><hr class="dropdown-divider"></li>

                            <li>
                                <a class="dropdown-item pup-dropdown-danger"
                                   href="logout.php">
                                    <i class="bi bi-box-arrow-right" aria-hidden="true"></i>
                                    <span>Sign Out</span>
                                </a>
                            </li>
                        </ul>
                    </li>

                <?php else: ?>

                    <li class="nav-item ms-lg-1">
                        <a class="btn pup-nav-cta fw-bold"
                           href="login.php">
                            <i class="bi bi-person-fill"></i>
                            <span>Login</span>
                        </a>
                    </li>

                <?php endif; ?>

            </ul>

        </div>
    </div>
</nav>

<?php if ($isLoggedIn): ?>
<div class="pup-chat-toast-container" id="navChatToastContainer" aria-live="polite" aria-atomic="true"></div>
<?php endif; ?>
