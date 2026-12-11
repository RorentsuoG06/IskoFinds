<?php if (empty($sellerFound)): ?>
<section class="py-5">
    <div class="container text-center py-5">
        <div class="mb-3 text-muted" style="font-size: 3.5rem;">
            <i class="bi bi-person-slash" aria-hidden="true"></i>
        </div>
        <h1 class="h3 fw-bold mb-2">Seller Profile Unavailable</h1>
        <p class="text-muted mb-4">
            <?= htmlspecialchars($unavailableReason ?? "This seller profile could not be found.") ?>
        </p>
        <a href="listings.php" class="btn btn-pup">
            <i class="bi bi-arrow-left me-1" aria-hidden="true"></i>
            Back to Listings
        </a>
    </div>
</section>
<?php else: ?>
<div class="profile-hero seller-profile-hero">
    <div class="container position-relative">
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-4">
            <div class="profile-hero__body">
                <div class="profile-hero__avatar-wrap">
                    <?php if (!empty($avatarPath)): ?>
                        <img src="<?= htmlspecialchars($avatarPath) ?>"
                             alt="<?= htmlspecialchars($fullName) ?>'s profile photo"
                             class="profile-hero__avatar">
                    <?php else: ?>
                        <div class="profile-hero__avatar profile-hero__avatar--placeholder">
                            <i class="bi bi-person-fill" aria-hidden="true"></i>
                        </div>
                    <?php endif; ?>
                </div>
                <div class="profile-hero__identity">
                    <h1 class="profile-hero__name"><?= htmlspecialchars($fullName) ?></h1>
                    <p class="profile-hero__handle">@<?= htmlspecialchars($username) ?></p>
                    <div class="profile-hero__chips">
                        <span class="profile-chip profile-chip--verified">
                            <i class="bi bi-patch-check-fill" aria-hidden="true"></i>
                            Verified PUP Student
                        </span>
                        <?php if (!empty($courseYear)): ?>
                            <span class="profile-chip">
                                <i class="bi bi-mortarboard-fill" aria-hidden="true"></i>
                                <?= htmlspecialchars($courseYear) ?>
                            </span>
                        <?php endif; ?>
                        <?php if (!empty($memberSince)): ?>
                            <span class="profile-chip">
                                <i class="bi bi-calendar3" aria-hidden="true"></i>
                                Member since <?= htmlspecialchars($memberSince) ?>
                            </span>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <div class="d-flex flex-wrap gap-2">
                <?php if (!empty($isOwnProfile)): ?>
                    <a href="profile.php" class="btn btn-warning fw-semibold">
                        <i class="bi bi-pencil-square me-1" aria-hidden="true"></i>
                        Edit Profile
                    </a>
                    <a href="my_listings.php" class="btn btn-outline-light">
                        <i class="bi bi-bag-check me-1" aria-hidden="true"></i>
                        My Listings
                    </a>
                <?php elseif (!empty($isAuthenticated)): ?>
                    <a href="chats.php?user=<?= (int) $sellerId ?>" class="btn btn-warning fw-semibold">
                        <i class="bi bi-chat-dots-fill me-1" aria-hidden="true"></i>
                        Chat Seller
                    </a>
                    <a href="listings.php" class="btn btn-outline-light">
                        <i class="bi bi-arrow-left me-1" aria-hidden="true"></i>
                        All Listings
                    </a>
                <?php else: ?>
                    <a href="login.php" class="btn btn-warning fw-semibold">
                        <i class="bi bi-box-arrow-in-right me-1" aria-hidden="true"></i>
                        Sign In to Chat
                    </a>
                    <a href="listings.php" class="btn btn-outline-light">
                        <i class="bi bi-arrow-left me-1" aria-hidden="true"></i>
                        All Listings
                    </a>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<div class="container profile-content">
    <div class="row g-4">
        <!-- LEFT: Seller Profile Info, Stats, Rating Summary & Reviews -->
        <div class="col-lg-4">
            <div class="profile-card profile-identity-card mb-4">
                <div class="px-4 pt-4 pb-2">
                    <h2 class="h6 fw-bold mb-0">
                        <i class="bi bi-person-vcard-fill text-pup me-1" aria-hidden="true"></i>
                        Seller Profile
                    </h2>
                </div>

                <div class="profile-identity-card__bio">
                    <i class="bi bi-quote profile-identity-card__quote-icon" aria-hidden="true"></i>
                    <div>
                        <div class="small fw-semibold text-muted mb-1">Bio</div>
                        <?php if (!empty($bio)): ?>
                            <p class="mb-0"><?= nl2br(htmlspecialchars($bio)) ?></p>
                        <?php else: ?>
                            <p class="mb-0 text-muted fst-italic">No bio added yet.</p>
                        <?php endif; ?>
                    </div>
                </div>

                <ul class="profile-meta-list">
                    <li class="profile-meta-list__item">
                        <span class="profile-meta-list__icon"><i class="bi bi-person-fill" aria-hidden="true"></i></span>
                        <span class="profile-meta-list__label">Full Name</span>
                        <span class="profile-meta-list__value"><?= htmlspecialchars($fullName) ?></span>
                    </li>
                    <li class="profile-meta-list__item">
                        <span class="profile-meta-list__icon"><i class="bi bi-at" aria-hidden="true"></i></span>
                        <span class="profile-meta-list__label">Username</span>
                        <span class="profile-meta-list__value">@<?= htmlspecialchars($username) ?></span>
                    </li>
                    <li class="profile-meta-list__item">
                        <span class="profile-meta-list__icon"><i class="bi bi-mortarboard-fill" aria-hidden="true"></i></span>
                        <span class="profile-meta-list__label">Course / Section</span>
                        <span class="profile-meta-list__value"><?= !empty($course) ? htmlspecialchars($course) : '<span class="text-muted">Not specified</span>' ?></span>
                    </li>
                    <li class="profile-meta-list__item">
                        <span class="profile-meta-list__icon"><i class="bi bi-layers-fill" aria-hidden="true"></i></span>
                        <span class="profile-meta-list__label">Year Level</span>
                        <span class="profile-meta-list__value"><?= !empty($yearLevel) ? htmlspecialchars($yearLevel) : '<span class="text-muted">Not specified</span>' ?></span>
                    </li>
                    <li class="profile-meta-list__item">
                        <span class="profile-meta-list__icon"><i class="bi bi-geo-alt-fill" aria-hidden="true"></i></span>
                        <span class="profile-meta-list__label">Contact / Meetup</span>
                        <span class="profile-meta-list__value"><?= !empty($contactInfo) ? htmlspecialchars($contactInfo) : '<span class="text-muted">Not specified</span>' ?></span>
                    </li>
                    <?php if (!empty($memberSince)): ?>
                        <li class="profile-meta-list__item">
                            <span class="profile-meta-list__icon"><i class="bi bi-calendar3" aria-hidden="true"></i></span>
                            <span class="profile-meta-list__label">Member since</span>
                            <span class="profile-meta-list__value"><?= htmlspecialchars($memberSince) ?></span>
                        </li>
                    <?php endif; ?>
                </ul>

                <div class="seller-stats-grid border-top">
                    <div class="seller-stat-tile">
                        <div class="seller-stat-tile__value"><?= (int) $activeListingsCount ?></div>
                        <div class="seller-stat-tile__label">Active Listing<?= (int) $activeListingsCount === 1 ? "" : "s" ?></div>
                    </div>
                    <div class="seller-stat-tile">
                        <div class="seller-stat-tile__value"><?= (int) $completedDealsCount ?></div>
                        <div class="seller-stat-tile__label">Completed Deal<?= (int) $completedDealsCount === 1 ? "" : "s" ?></div>
                    </div>
                </div>
            </div>

            <div class="profile-card p-4 mb-4">
                <div class="d-flex align-items-center justify-content-between mb-3">
                    <h2 class="h6 fw-bold mb-0">
                        <i class="bi bi-star-fill text-warning me-1" aria-hidden="true"></i>
                        Seller Rating
                    </h2>
                    <span class="small text-muted">
                        <?= (int) $totalRatings ?> review<?= (int) $totalRatings === 1 ? "" : "s" ?>
                    </span>
                </div>

                <?php if ($averageRating !== null && (int) $totalRatings > 0): ?>
                    <div class="seller-rating-overview mb-3">
                        <div class="seller-rating-overview__score"><?= number_format((float) $averageRating, 1) ?></div>
                        <div>
                            <div class="seller-rating-overview__stars" aria-label="<?= number_format((float) $averageRating, 1) ?> out of 5 stars">
                                <?php for ($i = 1; $i <= 5; $i++): ?>
                                    <?php
                                    $iconClass = $averageRating >= $i
                                        ? "bi-star-fill"
                                        : ($averageRating >= $i - 0.5 ? "bi-star-half" : "bi-star");
                                    ?>
                                    <i class="bi <?= $iconClass ?> text-warning" aria-hidden="true"></i>
                                <?php endfor; ?>
                            </div>
                            <div class="small text-muted">Based on <?= (int) $totalRatings ?> buyer rating<?= (int) $totalRatings === 1 ? "" : "s" ?></div>
                        </div>
                    </div>

                    <div class="seller-star-bars mb-3">
                        <?php for ($star = 5; $star >= 1; $star--): ?>
                            <?php
                            $countForStar = (int) ($starBreakdown[$star] ?? 0);
                            $pct = $totalRatings > 0 ? round(($countForStar / $totalRatings) * 100) : 0;
                            ?>
                            <div class="seller-star-bar-row">
                                <span class="seller-star-bar-label"><?= $star ?> <i class="bi bi-star-fill text-warning" aria-hidden="true"></i></span>
                                <div class="progress flex-grow-1" style="height: 7px;">
                                    <div class="progress-bar bg-warning" role="progressbar" style="width: <?= $pct ?>%;" aria-valuenow="<?= $pct ?>" aria-valuemin="0" aria-valuemax="100"></div>
                                </div>
                                <span class="seller-star-bar-count"><?= $countForStar ?></span>
                            </div>
                        <?php endfor; ?>
                    </div>
                <?php else: ?>
                    <p class="small text-muted mb-3">
                        This seller has not received any buyer ratings yet.
                    </p>
                <?php endif; ?>

                <hr class="my-3">
                <h3 class="h6 fw-bold mb-3">Buyer Reviews</h3>
                <?php if (!empty($reviews)): ?>
                    <div class="seller-profile-reviews">
                        <?php foreach ($reviews as $rev): ?>
                            <div class="seller-review-item">
                                <div class="d-flex align-items-center justify-content-between gap-2 mb-1">
                                    <div class="fw-semibold small text-truncate">
                                        <?= htmlspecialchars($rev["raterName"]) ?>
                                        <span class="text-muted fw-normal">@<?= htmlspecialchars($rev["raterUsername"]) ?></span>
                                    </div>
                                    <span class="text-warning small flex-shrink-0" aria-label="<?= (int) $rev["rating"] ?> stars">
                                        <?= str_repeat("★", (int) $rev["rating"]) . str_repeat("☆", 5 - (int) $rev["rating"]) ?>
                                    </span>
                                </div>
                                <?php if ($rev["reviewText"] !== ""): ?>
                                    <p class="small mb-1"><?= htmlspecialchars($rev["reviewText"]) ?></p>
                                <?php endif; ?>
                                <div class="text-muted" style="font-size: 0.75rem;"><?= htmlspecialchars($rev["createdAt"]) ?></div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <p class="small text-muted mb-0">No written reviews yet.</p>
                <?php endif; ?>
            </div>
        </div>

        <!-- RIGHT: Seller's Other Listings -->
        <div class="col-lg-8">
            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
                <div>
                    <h2 class="h4 fw-bold mb-0">Listings by <?= htmlspecialchars($fullName) ?></h2>
                    <p class="small text-muted mb-0">Click any listing to view details, comment, or request a transaction.</p>
                </div>
                <span class="badge rounded-pill text-bg-light border px-3 py-2">
                    <?= (int) $activeListingsCount ?> active
                </span>
            </div>

            <div class="row g-4"
                 id="productContainer"
                 data-seller-id="<?= (int) $sellerId ?>">
            </div>

            <div id="productLoadError" class="alert alert-warning mt-4 d-none" role="alert"></div>

            <div id="noResults" class="text-center py-5 d-none">
                <i class="bi bi-bag-x fs-1 text-muted" aria-hidden="true"></i>
                <h3 class="h5 mt-3">No active listings</h3>
                <p class="text-muted small mb-0">This seller doesn't have any active listings right now.</p>
            </div>

            <nav id="productsPagination"
                 class="d-none mt-4"
                 aria-label="Seller listing pages">
                <div class="d-flex align-items-center justify-content-center gap-3">
                    <button type="button"
                            class="btn btn-outline-pup"
                            id="productsPrevious"
                            aria-label="Previous page">
                        Previous
                    </button>
                    <span id="productsPageStatus"
                          class="small text-muted"
                          aria-live="polite"></span>
                    <button type="button"
                            class="btn btn-outline-pup"
                            id="productsNext"
                            aria-label="Next page">
                        Next
                    </button>
                </div>
            </nav>
        </div>
    </div>
</div>

<?php require VIEWS_PATH . "/partials/product_modal.php"; ?>
<?php endif; ?>
