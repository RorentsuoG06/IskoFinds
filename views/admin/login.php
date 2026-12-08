<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($pageTitle ?? "Admin Login | IskoFinds") ?></title>
    <link rel="icon" type="image/png" href="images/iskofinds-logo.png">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="assets/css/custom.css?v=27">
</head>
<body class="admin-login-body">
    <main class="admin-login-shell">
        <div class="admin-login-card">
            <div class="text-center mb-4">
                <div class="admin-login-badge mb-3">
                    <i class="bi bi-shield-lock-fill"></i>
                </div>
                <h1 class="h3 fw-bold mb-1">IskoFinds Admin Panel</h1>
                <p class="text-muted small mb-0">Authorized administrator access only</p>
            </div>

            <?php if (!empty($message)): ?>
                <div class="alert alert-<?= htmlspecialchars($messageType ?: "info") ?> small" role="alert">
                    <?= htmlspecialchars($message) ?>
                </div>
            <?php endif; ?>

            <?php if (!empty($isSignedInNonAdmin)): ?>
                <div class="alert alert-warning small" role="alert">
                    Currently signed in as <strong><?= htmlspecialchars($currentUserName) ?></strong> (standard user).
                    Sign in with an administrator account below to access the control panel.
                </div>
            <?php endif; ?>

            <form method="POST" action="admin-login.php" novalidate>
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">

                <div class="mb-3">
                    <label class="form-label fw-semibold" for="adminIdentifier">Admin Email or Username</label>
                    <div class="input-group">
                        <span class="input-group-text"><i class="bi bi-person-badge-fill"></i></span>
                        <input type="text"
                               class="form-control"
                               id="adminIdentifier"
                               name="identifier"
                               placeholder="admin@iskolarngbayan.pup.edu.ph"
                               autocomplete="username"
                               required>
                    </div>
                </div>

                <div class="mb-4">
                    <label class="form-label fw-semibold" for="adminPassword">Password</label>
                    <div class="input-group">
                        <span class="input-group-text"><i class="bi bi-key-fill"></i></span>
                        <input type="password"
                               class="form-control"
                               id="adminPassword"
                               name="password"
                               placeholder="Enter administrator password"
                               autocomplete="current-password"
                               required>
                    </div>
                </div>

                <button type="submit" class="btn btn-pup w-100 fw-bold mb-3">
                    <i class="bi bi-box-arrow-in-right"></i>
                    Sign In to Admin Panel
                </button>
            </form>

            <div class="text-center pt-2 border-top">
                <a href="index.php" class="text-decoration-none small text-muted">
                    <i class="bi bi-arrow-left"></i> Return to IskoFinds Storefront
                </a>
            </div>
        </div>
    </main>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
