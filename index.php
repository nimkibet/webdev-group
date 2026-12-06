<?php
// Load the existing database connection.
require_once __DIR__ . '/config/db_connect.php';

// Get the selected category from the URL.
$category = $_GET['category'] ?? '';

// Get the search keyword entered by the visitor.
$keyword = trim($_GET['keyword'] ?? '');

// Get the maximum budget entered by the visitor.
$maxBudget = $_GET['max_budget'] ?? '';

// Check whether the visitor wants verified providers only.
$verifiedOnly = isset($_GET['verified']) && $_GET['verified'] === '1';

// Start building the services database query.
$sql = "
    SELECT
        l.*,
        p.business_name,
        p.verification_status,
        COALESCE(r.average_rating, 0) AS average_rating
    FROM listings l
    JOIN providers p ON l.provider_id = p.provider_id
    LEFT JOIN (
        SELECT listing_id, AVG(rating) AS average_rating
        FROM reviews
        GROUP BY listing_id
    ) r ON l.listing_id = r.listing_id
    WHERE l.availability_status = 'available'
";

// Store filter values for the prepared statement.
$params = [];

// Filter services by category.
if (in_array($category, ['accommodation', 'food', 'transport', 'experience'], true)) {
    $sql .= " AND l.category = :category";
    $params['category'] = $category;
}

// Filter services by keyword.
if ($keyword !== '') {
    $sql .= " AND (
        l.title LIKE :keyword_title
        OR l.description LIKE :keyword_description
        OR p.business_name LIKE :keyword_business
    )";

    $searchTerm = "%$keyword%";
    $params['keyword_title'] = $searchTerm;
    $params['keyword_description'] = $searchTerm;
    $params['keyword_business'] = $searchTerm;
}

// Filter services by maximum budget.
if ($maxBudget !== '' && is_numeric($maxBudget) && $maxBudget >= 0) {
    $sql .= " AND l.price <= :max_budget";
    $params['max_budget'] = $maxBudget;
}

// Show verified providers only when requested.
if ($verifiedOnly) {
    $sql .= " AND p.verification_status = 'verified'";
}

// Arrange services from newest to oldest.
$sql .= " ORDER BY l.created_at DESC";

// Execute the prepared query.
$stmt = $pdo->prepare($sql);
$stmt->execute($params);

// Retrieve matching services.
$listings = $stmt->fetchAll();

// Set the title displayed in the browser tab.
$pageTitle = 'Explore Services';

// Load the shared website header.
require_once __DIR__ . '/includes/header.php';

// Load the navigation bar.
require_once __DIR__ . '/includes/navbar.php';
?>

<!-- Main homepage content. -->
<main>

    <!-- Welcome section. -->
    <section class="container py-5 text-center">

        <h1 class="display-4 fw-bold">
            Welcome to KutusConnect
        </h1>

        <p class="lead mt-3">
            Discover accommodation, delicious food, reliable transport
            and exciting experiences around Kutus.
        </p>

        <a href="#services" class="btn btn-warning btn-lg mt-3">
            Explore Services
        </a>

    </section>

    <!-- Services search and filter section. -->
<section id="services" class="container py-4">

    <h2 class="section-title text-center">Explore Our Services</h2>

    <!-- Search and filter form. -->
    <form method="GET" action="index.php" class="card p-4 shadow-sm mb-4">

        <div class="row g-3">

            <!-- Keyword search. -->
            <div class="col-md-6">
                <label for="keyword" class="form-label">Search services</label>
                <input
                    type="text"
                    name="keyword"
                    id="keyword"
                    class="form-control"
                    placeholder="Search accommodation, food..."
                    value="<?= htmlspecialchars($keyword, ENT_QUOTES, 'UTF-8'); ?>"
                >
            </div>

            <!-- Maximum budget. -->
            <div class="col-md-3">
                <label for="max_budget" class="form-label">Maximum budget (KES)</label>
                <input
                    type="number"
                    name="max_budget"
                    id="max_budget"
                    class="form-control"
                    min="0"
                    step="0.01"
                    value="<?= htmlspecialchars($maxBudget, ENT_QUOTES, 'UTF-8'); ?>"
                >
            </div>

            <!-- Category selection. -->
            <div class="col-md-3">
                <label for="category" class="form-label">Category</label>
                <select name="category" id="category" class="form-select">
                    <option value="">All categories</option>
                    <option value="accommodation" <?= $category === 'accommodation' ? 'selected' : ''; ?>>Accommodation</option>
                    <option value="food" <?= $category === 'food' ? 'selected' : ''; ?>>Food</option>
                    <option value="transport" <?= $category === 'transport' ? 'selected' : ''; ?>>Transport</option>
                    <option value="experience" <?= $category === 'experience' ? 'selected' : ''; ?>>Experiences</option>
                </select>
            </div>

            <!-- Verified provider filter. -->
            <div class="col-12">
                <div class="form-check">
                    <input
                        type="checkbox"
                        name="verified"
                        value="1"
                        id="verified"
                        class="form-check-input"
                        <?= $verifiedOnly ? 'checked' : ''; ?>
                    >
                    <label for="verified" class="form-check-label">
                        Show verified providers only
                    </label>
                </div>
            </div>

            <!-- Form buttons. -->
            <div class="col-12">
                <button type="submit" class="btn btn-warning">
                    Search Services
                </button>

                <a href="index.php" class="btn btn-outline-secondary">
                    Clear Filters
                </a>
            </div>

        </div>

    </form>

</section>

<!-- Display available services. -->
<section class="container py-4">

    <div class="row g-4">

        <?php if (count($listings) > 0): ?>

            <?php foreach ($listings as $listing): ?>

                <div class="col-md-6 col-lg-4">

                    <div class="card service-card h-100 shadow-sm">

                        <!-- Service category illustration. -->
                        <img
                            src="<?= htmlspecialchars($listing['image_path'] ?: 'assets/images/experiences.svg', ENT_QUOTES, 'UTF-8'); ?>"
                            class="card-img-top p-3"
                            alt="<?= htmlspecialchars($listing['category'], ENT_QUOTES, 'UTF-8'); ?>"
                            style="height: 200px; object-fit: contain;"
                        >

                        <div class="card-body">

                            <h5 class="card-title">
                                <?= htmlspecialchars($listing['title'], ENT_QUOTES, 'UTF-8'); ?>
                            </h5>

                            <p class="card-text">
                                <?= htmlspecialchars($listing['description'] ?? '', ENT_QUOTES, 'UTF-8'); ?>
                            </p>

                            <p class="mb-2">
                                <strong>Provider:</strong>
                                <?= htmlspecialchars($listing['business_name'], ENT_QUOTES, 'UTF-8'); ?>
                            </p>

                            <p class="mb-2">
                                <strong>Location:</strong>
                                <?= htmlspecialchars($listing['location'] ?? 'Not specified', ENT_QUOTES, 'UTF-8'); ?>
                            </p>

                            <p class="mb-2">
                                <strong>Price:</strong>
                                KES <?= number_format((float) $listing['price'], 2); ?>
                            </p>

                            <p class="mb-2">
                                <strong>Rating:</strong>
                                <?= number_format((float) $listing['average_rating'], 1); ?> / 5
                                ⭐
                            </p>

                            <?php if ($listing['verification_status'] === 'verified'): ?>
                                <span class="badge bg-success">Verified Provider</span>
                            <?php else: ?>
                                <span class="badge bg-secondary">Not Verified</span>
                            <?php endif; ?>

                        </div>

                        <div class="card-footer bg-white border-0">

                            <a
                                href="service_details.php?id=<?= (int) $listing['listing_id']; ?>"
                                class="btn btn-success w-100"
                            >
                                View Details
                            </a>

                          <!-- Quick Add form for the itinerary cart. -->
                            <form action="<?= BASE_URL ?>/cart_checkout.php" method="POST" class="mt-2">

                                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8'); ?>">

                                <input type="hidden" name="action" value="add">

                                <input
                                    type="hidden"
                                     name="listing_id"
                                     value="<?= (int) $listing['listing_id']; ?>"
                                >

                                <button type="submit" class="btn btn-warning w-100">
                                    Quick Add to Cart
                                </button>

                            </form> 

                        </div>

                    </div>

                </div>

            <?php endforeach; ?>

        <?php else: ?>

            <div class="col-12 text-center py-5">
                <h4>No services found</h4>
                <p>Try changing your search or filter options.</p>
            </div>

        <?php endif; ?>

    </div>

</section>

</main>

<?php
// Load the shared website footer.
require_once __DIR__ . '/includes/footer.php';
?>