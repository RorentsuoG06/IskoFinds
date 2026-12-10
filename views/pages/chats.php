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
                <div class="d-flex flex-wrap align-items-center gap-2">
                    <p id="nexconnUnreadSummary"
                       class="chat-unread-summary mb-0"
                       role="status"
                       aria-live="polite">Loading unread conversations…</p>
                    <a id="chatActivePeerBadge"
                       href="#"
                       class="chat-active-peer-badge d-none text-decoration-none"
                       title="View seller profile"></a>
                </div>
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

            <section id="chatListingContext" class="chat-listing-context d-none" aria-label="Inquired listing">
                <div class="chat-listing-context-header">
                    <div class="chat-listing-seller-label">
                        <i class="bi bi-person-badge-fill text-pup"></i>
                        <a id="chatListingSellerName" href="#" class="fw-semibold text-decoration-none text-reset"></a>
                        <span id="chatListingContextSubtitle" class="text-muted small">· You're inquiring about this item</span>
                    </div>
                    <div class="d-flex align-items-center gap-2">
                        <button type="button"
                                id="chatListingCollapseBtn"
                                class="btn btn-sm btn-link text-muted text-decoration-none p-0">
                            Collapse <i class="bi bi-chevron-up"></i>
                        </button>
                        <button type="button"
                                id="chatListingDismissBtn"
                                class="btn-close btn-close-sm"
                                aria-label="Dismiss listing banner"></button>
                    </div>
                </div>
                <div id="chatListingContextBody" class="chat-listing-context-body">
                    <img id="chatListingThumb"
                         src="images/no-image.jpg"
                         alt="Inquired item"
                         class="chat-listing-thumb">
                    <div class="chat-listing-meta">
                        <div id="chatListingTitle" class="chat-listing-title"></div>
                        <div class="chat-listing-tags">
                            <span id="chatListingContextBadge" class="chat-listing-tag chat-listing-tag-inquired">
                                <i class="bi bi-chat-dots-fill"></i> Inquired
                            </span>
                            <span id="chatListingTxType" class="chat-listing-tag"></span>
                            <span id="chatListingCondition" class="chat-listing-tag"></span>
                        </div>
                        <div id="chatListingPrice" class="chat-listing-price"></div>
                    </div>
                    <div class="chat-listing-actions">
                        <button type="button"
                                id="chatSendListingBtn"
                                class="btn btn-sm btn-pup">
                            <i class="bi bi-send-fill me-1"></i>Send Item to Chat
                        </button>
                        <button type="button"
                                id="chatRequestTxBtn"
                                class="btn btn-sm btn-warning fw-semibold">
                            <i class="bi bi-bag-check-fill me-1"></i>Request Transaction
                        </button>
                        <a id="chatViewListingLink"
                           href="listings.php"
                           class="btn btn-sm btn-outline-pup">View Listing</a>
                    </div>
                </div>
            </section>

            <div class="chat-safety-tip" role="note">
                <i class="bi bi-exclamation-circle-fill"></i>
                <span>
                    <strong>Safety Tip:</strong> Stay safe! Meet up on campus at PUP Biñan and inspect items in person before paying.
                </span>
            </div>

            <div id="nexconnChatApp"
                 class="nexconn-chat-app"
                 data-csrf-token="<?= htmlspecialchars($csrfToken) ?>"
                 data-product-id="<?= $productId === null ? "" : (int) $productId ?>"
                 data-transaction-id="<?= ($transactionId ?? null) === null ? "" : (int) $transactionId ?>"
                 data-peer-user-id="<?= ($peerUserId ?? null) === null ? "" : (int) $peerUserId ?>"></div>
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
                <h2 class="modal-title fs-5" id="blockedUsersModalLabel">Blocked Users</h2>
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

<script type="module" src="assets/js/nexconn-chat.bundle.js?v=19"></script>
