<section class="page-header">
    <div class="container">
        <h1 class="fw-bold mb-2">Your Chats</h1>
        <p>Message PUP Biñan students about their marketplace listings.</p>
    </div>
</section>

<main class="py-5">
    <div class="container">
        <div class="chat-panel">
            <p id="nexconnChatStatus"
               class="chat-status"
               role="status"
               aria-live="polite"
               data-state="loading">Connecting to Nexconn…</p>
            <div class="chat-safety-bar">
                <p id="nexconnUnreadSummary"
                   class="chat-unread-summary mb-0"
                   role="status"
                   aria-live="polite">Loading unread conversations…</p>
                <div class="chat-safety-actions">
                    <button type="button"
                            id="chatBlockToggleBtn"
                            class="btn btn-sm btn-outline-danger d-none">Block User</button>
                    <button type="button"
                            id="chatBlockedListBtn"
                            class="btn btn-sm btn-outline-pup"
                            data-bs-toggle="modal"
                            data-bs-target="#blockedUsersModal">
                        Blocked Users (<span id="chatBlockedCount">0</span>)
                    </button>
                </div>
            </div>
            <div id="nexconnSafetyBanner"
                 class="alert alert-warning chat-safety-banner d-none"
                 role="alert"
                 aria-live="polite"></div>
            <div id="nexconnChatApp"
                 class="nexconn-chat-app"
                 data-csrf-token="<?= htmlspecialchars($csrfToken) ?>"
                 data-product-id="<?= $productId === null ? "" : (int) $productId ?>"></div>
        </div>
    </div>
</main>

<div class="modal fade"
     id="blockedUsersModal"
     tabindex="-1"
     aria-labelledby="blockedUsersModalLabel"
     aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title fs-5" id="blockedUsersModalLabel">Blocked Chat Users</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <p id="blockedUsersModalStatus" class="small text-muted mb-2 d-none"></p>
                <div id="blockedUsersList" class="blocked-users-list">
                    <p class="text-muted small mb-0">You have not blocked any users.</p>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-pup" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

<script type="module" src="assets/js/nexconn-chat.bundle.js?v=6"></script>
