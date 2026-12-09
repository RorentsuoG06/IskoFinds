<?php
require_once SRC_PATH . "/Middleware/auth.php";
restoreRememberedSession();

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
          href="assets/css/custom.css?v=27">
</head>
<body>

<?php
$isLoggedIn = isset($_SESSION['user_id']);
$isAdminUser = $isLoggedIn && isAdmin();
$navCsrfToken = $isLoggedIn ? csrfToken() : "";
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
                    <a class="nav-link <?= $currentPage === 'products' ? 'active' : '' ?>"
                       href="products.php">
                        Products
                    </a>
                </li>

                <li class="nav-item">
                    <a class="nav-link <?= $currentPage === 'forum' ? 'active' : '' ?>"
                       href="forum.php">
                        Forum
                    </a>
                </li>

                <?php if ($isLoggedIn): ?>
                    <li class="nav-item">
                        <a class="nav-link <?= $currentPage === 'my_listings' ? 'active' : '' ?>"
                           href="my_listings.php">
                            My Listings
                        </a>
                    </li>

                    <li class="nav-item">
                        <a class="nav-link <?= $currentPage === 'transactions' ? 'active' : '' ?>"
                           href="transactions.php">
                            Transactions
                        </a>
                    </li>
                <?php endif; ?>

                <?php if ($isAdminUser): ?>
                    <li class="nav-item">
                        <a class="nav-link <?= $currentPage === 'admin' ? 'active' : '' ?>"
                           href="admin.php">
                            Admin Panel
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?= $currentPage === 'moderation' ? 'active' : '' ?>"
                           href="moderation.php">
                            Moderation
                        </a>
                    </li>
                <?php endif; ?>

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

                    <li class="nav-item">
                        <a class="nav-link pup-nav-pill pup-nav-chat-link <?= $currentPage === 'chats' ? 'active' : '' ?>"
                           href="chats.php"
                           id="navChatsLink">
                            <i class="bi bi-chat-dots-fill"></i>
                            <span>Chats</span>
                            <span class="nav-chat-badge d-none"
                                  id="navChatBadge"
                                  data-nav-chat-badge
                                  aria-live="polite"
                                  aria-label="Unread chat messages">0</span>
                        </a>
                    </li>

                    <li class="nav-item">
                        <a class="nav-link pup-nav-pill <?= $currentPage === 'profile' ? 'active' : '' ?>"
                           href="profile.php">
                            <i class="bi bi-person-circle"></i>
                            <span>Profile</span>
                        </a>
                    </li>

                    <li class="nav-item ms-lg-1">
                        <a class="btn pup-nav-cta fw-bold"
                           href="logout.php">
                            <i class="bi bi-box-arrow-right"></i>
                            <span>Sign Out</span>
                        </a>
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
