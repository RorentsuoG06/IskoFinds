<footer class="footer">
    <div class="container">
        <div class="row align-items-center">

            <div class="col-md-6">
                <h5 class="d-inline-flex align-items-center gap-2">
                    <img src="images/iskofinds-logo.png"
                         alt="IskoFinds logo"
                         class="footer-brand-logo"
                         width="24"
                         height="24">
                    IskoFinds
                </h5>

                <p class="mb-0">
                    A student-to-student marketplace
                    for PUP Biñan.
                </p>
            </div>

            <div class="col-md-6 text-md-end mt-3 mt-md-0">
                <p class="small mb-0">
                    © 2026 IskoFinds. Student Project.
                </p>
            </div>

        </div>
    </div>
</footer>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="assets/js/dialogs.js?v=1"></script>
<script src="assets/js/main.js?v=35"></script>
<script src="assets/js/reports.js?v=4"></script>
<?php if (isset($_SESSION['user_id'])): ?>
<script src="assets/js/notifications.js?v=4"></script>
<?php endif; ?>
<?php if (isset($_SESSION['user_id']) && ($currentPage ?? '') !== 'chats'): ?>
<script type="module" src="assets/js/nav-chat-notifier.bundle.js?v=8"></script>
<?php endif; ?>

</body>
</html>
