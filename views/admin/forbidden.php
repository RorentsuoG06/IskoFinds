<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($pageTitle ?? "Access Denied | IskoFinds Admin") ?></title>
    <link rel="icon" type="image/png" href="images/iskofinds-logo.png">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="assets/css/custom.css?v=22">
</head>
<body class="admin-login-body">
    <main class="admin-login-shell">
        <div class="admin-login-card text-center">
            <div class="admin-login-badge mb-3 bg-danger-subtle text-danger">
                <i class="bi bi-shield-exclamation"></i>
            </div>
            <h1 class="h3 fw-bold mb-2">Administrator Access Required</h1>
            <p class="text-muted mb-4">
                Your current account does not have administrator permissions to view the Admin Control Panel.
            </p>
            <div class="d-grid gap-2">
                <a href="admin-logout.php" class="btn btn-pup fw-bold">
                    <i class="bi bi-box-arrow-in-right"></i> Sign In as Administrator
                </a>
                <a href="index.php" class="btn btn-outline-pup">
                    <i class="bi bi-house-door"></i> Back to Storefront
                </a>
            </div>
        </div>
    </main>
</body>
</html>
