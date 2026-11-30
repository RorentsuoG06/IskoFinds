<section class="page-header">
    <div class="container">
        <h1 class="fw-bold mb-2">Transactions</h1>
        <p class="mb-0">Manage requests and review your completed transaction receipts.</p>
    </div>
</section>

<main class="transactions-page py-5">
    <div class="container"
         id="transactionsApp"
         data-csrf-token="<?= htmlspecialchars($csrfToken) ?>">
        <div class="alert alert-info" role="note">
            IskoFinds records transaction agreements and completion confirmations. It does not process payments.
        </div>
        <p id="transactionsStatus" class="alert d-none" role="status" aria-live="polite"></p>
        <div id="transactionsEmpty" class="text-center py-5 d-none">
            <i class="bi bi-receipt fs-1 text-muted" aria-hidden="true"></i>
            <h2 class="h4 mt-3">No transactions yet</h2>
            <p class="text-muted">Request a transaction from a listing to start your history.</p>
            <a class="btn btn-pup" href="products.php">Browse listings</a>
        </div>
        <div id="transactionsList" class="row g-4"></div>
        <nav id="transactionsPagination" class="d-none mt-4" aria-label="Transaction history pages">
            <div class="d-flex align-items-center justify-content-center gap-3">
                <button type="button"
                        class="btn btn-outline-pup"
                        id="transactionsPrevious"
                        aria-label="Previous transaction history page">
                    Previous
                </button>
                <span id="transactionsPageStatus" class="small text-muted" aria-live="polite"></span>
                <button type="button"
                        class="btn btn-outline-pup"
                        id="transactionsNext"
                        aria-label="Next transaction history page">
                    Next
                </button>
            </div>
        </nav>
    </div>
</main>
