<section class="page-header">
    <div class="container text-center">
        <h1 class="fw-bold">Student Marketplace</h1>
        <p>Buy, trade, rent, or borrow items posted by PUP Biñan students.</p>
    </div>
</section>

<section class="py-5">
    <div class="container">

        <div class="row g-3 mb-5">

            <div class="col-lg-4 col-md-6">
                <div class="input-group">
                    <span class="input-group-text">
                        <i class="bi bi-search"></i>
                    </span>

                    <input type="text"
                           class="form-control"
                           id="searchInput"
                           maxlength="120"
                           placeholder="Search items...">
                </div>
            </div>

            <div class="col-lg-2 col-md-6">

                <select class="form-select"
                        id="categoryFilter"
                        aria-label="Filter by category">

                    <option value="all">All Categories</option>
                    <option value="Books">Books</option>
                    <option value="Uniforms">Uniforms</option>
                    <option value="Electronics">Electronics</option>
                    <option value="School Supplies">School Supplies</option>
                    <option value="Others">Others</option>

                </select>

            </div>

            <div class="col-lg-2 col-md-4">

                <select class="form-select"
                        id="transactionFilter"
                        aria-label="Filter by transaction option">

                    <option value="all">All Options</option>
                    <option value="Selling">For Sale</option>
                    <option value="Trading">For Trade</option>
                    <option value="Renting">For Rent</option>
                    <option value="Borrowing">Borrow</option>

                </select>

            </div>

            <div class="col-lg-2 col-md-4">

                <select class="form-select"
                        id="conditionFilter"
                        aria-label="Filter by item condition">

                    <option value="all">All Conditions</option>
                    <option value="New">New</option>
                    <option value="Like New">Like New</option>
                    <option value="Good">Good</option>
                    <option value="Fair">Fair</option>

                </select>

            </div>

            <div class="col-lg-2 col-md-4">

                <select class="form-select"
                        id="sortFilter"
                        aria-label="Sort listings">

                    <option value="default">Sort By</option>
                    <option value="low">Price: Low to High</option>
                    <option value="high">Price: High to Low</option>
                    <option value="condition_best">Condition: Best First</option>
                    <option value="condition_fair">Condition: Fair First</option>
                    <option value="name">Name: A-Z</option>

                </select>

            </div>

        </div>

        <div class="row g-4"
             id="productContainer">
        </div>
        <div id="productLoadError" class="alert alert-warning mt-4 d-none" role="alert"></div>

        <div id="noResults"
             class="text-center py-5 d-none">

            <i class="bi bi-search fs-1 text-muted"></i>

            <h4 class="mt-3">
                No items found
            </h4>

            <p class="text-muted">
                Try another search or category.
            </p>

        </div>

        <nav id="productsPagination"
             class="d-none mt-4"
             aria-label="Listing pages">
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
</section>

<?php require VIEWS_PATH . "/partials/product_modal.php"; ?>
<?php require VIEWS_PATH . "/partials/report_modal.php"; ?>
