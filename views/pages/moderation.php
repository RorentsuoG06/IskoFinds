<section class="page-header">
    <div class="container">
        <h1 class="fw-bold mb-2">Moderation Reports</h1>
        <p>Review reports submitted about marketplace listings and sellers.</p>
    </div>
</section>

<main class="py-5">
    <div class="container">
        <div id="moderationReportsApp"
             data-csrf-token="<?= htmlspecialchars($csrfToken) ?>">
            <div class="row align-items-end g-3 mb-4">
                <div class="col-sm-6 col-md-4">
                    <label class="form-label" for="moderationStatusFilter">Report status</label>
                    <select class="form-select" id="moderationStatusFilter">
                        <option value="pending" selected>Pending</option>
                        <option value="reviewed">Reviewed</option>
                        <option value="actioned">Actioned</option>
                        <option value="dismissed">Dismissed</option>
                        <option value="all">All reports</option>
                    </select>
                </div>
            </div>

            <p id="moderationStatus"
               class="alert d-none"
               role="status"
               aria-live="polite"></p>
            <div id="moderationReports" class="moderation-reports-list"></div>

            <nav id="moderationPagination"
                 class="d-none mt-4"
                 aria-label="Moderation report pages">
                <div class="d-flex align-items-center justify-content-center gap-3">
                    <button type="button"
                            class="btn btn-outline-pup"
                            id="moderationPrevious"
                            aria-label="Previous page">Previous</button>
                    <span id="moderationPageStatus"
                          class="small text-muted"
                          aria-live="polite"></span>
                    <button type="button"
                            class="btn btn-outline-pup"
                            id="moderationNext"
                            aria-label="Next page">Next</button>
                </div>
            </nav>
        </div>

        <hr class="my-5">

        <div id="chatFlagsApp"
             data-csrf-token="<?= htmlspecialchars($csrfToken) ?>">
            <h2 class="h4 fw-bold mb-1">Auto-Flagged Chat Messages</h2>
            <p class="text-muted mb-4">Messages automatically flagged for profanity or suspicious keywords.</p>
            <div class="row align-items-end g-3 mb-4">
                <div class="col-sm-6 col-md-4">
                    <label class="form-label" for="chatFlagStatusFilter">Flag status</label>
                    <select class="form-select" id="chatFlagStatusFilter">
                        <option value="pending" selected>Pending</option>
                        <option value="reviewed">Reviewed</option>
                        <option value="actioned">Actioned</option>
                        <option value="dismissed">Dismissed</option>
                        <option value="all">All flags</option>
                    </select>
                </div>
            </div>

            <p id="chatFlagStatus"
               class="alert d-none"
               role="status"
               aria-live="polite"></p>
            <div id="chatFlagsList" class="moderation-reports-list"></div>

            <nav id="chatFlagsPagination"
                 class="d-none mt-4"
                 aria-label="Flagged chat pages">
                <div class="d-flex align-items-center justify-content-center gap-3">
                    <button type="button"
                            class="btn btn-outline-pup"
                            id="chatFlagsPrevious"
                            aria-label="Previous page">Previous</button>
                    <span id="chatFlagsPageStatus"
                          class="small text-muted"
                          aria-live="polite"></span>
                    <button type="button"
                            class="btn btn-outline-pup"
                            id="chatFlagsNext"
                            aria-label="Next page">Next</button>
                </div>
            </nav>
        </div>
    </div>
</main>

