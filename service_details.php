<?php
// Load the database connection.
require_once __DIR__ . '/config/db_connect.php';

// Get the service ID from the URL.
$listingId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

// Check whether a valid service ID was provided.
if (!$listingId || $listingId < 1) {
    http_response_code(400);
    exit('Invalid service ID.');
}

// Retrieve the selected service and provider details.
$sql = "
    SELECT
        l.*,
        p.business_name,
        p.description AS provider_description,
        p.phone,
        p.location AS provider_location,
        p.verification_status
    FROM listings l
    JOIN providers p ON l.provider_id = p.provider_id
    WHERE l.listing_id = :listing_id
    LIMIT 1
";

// Prepare and execute the database query.
$stmt = $pdo->prepare($sql);
$stmt->execute(['listing_id' => $listingId]);

// Fetch the selected service.
$listing = $stmt->fetch();

// Stop if the service does not exist.
if (!$listing) {
    http_response_code(404);
    exit('Service not found.');
}

// Retrieve customer reviews for this service.
$reviewSql = "
    SELECT r.rating, r.comment, u.full_name
    FROM reviews r
    JOIN users u ON r.user_id = u.user_id
    WHERE r.listing_id = :listing_id
    ORDER BY r.review_id DESC
";

// Prepare and execute the reviews query.
$reviewStmt = $pdo->prepare($reviewSql);
$reviewStmt->execute(['listing_id' => $listingId]);

// Store all reviews for display.
$reviews = $reviewStmt->fetchAll();

// Set the browser page title.
$pageTitle = $listing['title'];

// Load the shared header and navigation bar.
require_once __DIR__ . '/includes/header.php';
require_once __DIR__ . '/includes/navbar.php';
?>

<!-- Main service details section. -->
<main class="container py-5">

    <div class="card shadow-sm service-card">

        <div class="card-body p-4">

            <!-- Service title and category. -->
            <h1 class="section-title">
                <?= htmlspecialchars($listing['title'], ENT_QUOTES, 'UTF-8'); ?>
            </h1>

            <span class="badge bg-success">
                <?= htmlspecialchars(ucfirst($listing['category']), ENT_QUOTES, 'UTF-8'); ?>
            </span>

            <!-- Service description. -->
            <h4 class="mt-4">About this service</h4>

            <p>
                <?= nl2br(htmlspecialchars($listing['description'] ?? '', ENT_QUOTES, 'UTF-8')); ?>
            </p>

            <!-- Service price and location. -->
            <p>
                <strong>Price:</strong>
                KES <?= number_format((float) $listing['price'], 2); ?>
            </p>

            <p>
                <strong>Location:</strong>
                <?= htmlspecialchars($listing['location'] ?? 'Not specified', ENT_QUOTES, 'UTF-8'); ?>
            </p>

            <!-- Provider information. -->
            <hr>

            <h4>Service Provider</h4>

            <p>
                <strong>Business:</strong>
                <?= htmlspecialchars($listing['business_name'], ENT_QUOTES, 'UTF-8'); ?>
            </p>

            <p>
                <strong>Provider location:</strong>
                <?= htmlspecialchars($listing['provider_location'] ?? 'Not specified', ENT_QUOTES, 'UTF-8'); ?>
            </p>

            <?php if ($listing['verification_status'] === 'verified'): ?>
                <span class="badge bg-success">Verified Provider</span>
            <?php else: ?>
                <span class="badge bg-secondary">Not Verified</span>
            <?php endif; ?>

        </div>

    </div>

<!-- Customer reviews section. -->
<section class="mt-5">

    <h3 class="section-title">Customer Reviews</h3>

    <?php if (count($reviews) > 0): ?>

        <?php foreach ($reviews as $review): ?>

            <div class="card mb-3 p-3">

                <h6>
                    <?= htmlspecialchars($review['full_name'], ENT_QUOTES, 'UTF-8'); ?>
                </h6>

                <p class="mb-2">
                    <strong>Rating:</strong>
                    <?= (int) $review['rating']; ?> / 5 ⭐
                </p>

                <p class="mb-0">
                    <?= nl2br(htmlspecialchars($review['comment'] ?? '', ENT_QUOTES, 'UTF-8')); ?>
                </p>

            </div>

        <?php endforeach; ?>

    <?php else: ?>

        <p>No customer reviews yet.</p>

    <?php endif; ?>

</section>    

<!-- Add service to itinerary cart. -->
<section class="mt-5">

    <h3 class="section-title">Add to Itinerary Cart</h3>

    <form action="<?= BASE_URL ?>/cart_checkout.php" method="POST" class="card p-4">

        <!-- Security token for validating the cart request. -->
         <input
            type="hidden"
            name="csrf_token"
            value="<?= htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8'); ?>"
         >

        <!-- Tell the cart system to add this service. -->
        <input type="hidden" name="action" value="add">

        <!-- Send the selected service ID to the cart system. -->
        <input
            type="hidden"
            name="listing_id"
            value="<?= (int) $listing['listing_id']; ?>"
        >

        <div class="row g-3 mb-3">
            <div class="col-md-4">
                <label for="quantity" class="form-label fw-semibold">Quantity</label>
                <input
                    type="number"
                    name="quantity"
                    id="quantity"
                    class="form-control"
                    value="1"
                    min="1"
                    max="20"
                    required
                >
            </div>
            <div class="col-md-8">
                <label for="service_date" class="form-label fw-semibold">Preferred Service Date</label>
                <input
                    type="date"
                    name="service_date"
                    id="service_date"
                    class="form-control"
                    min="<?= date('Y-m-d'); ?>"
                    value="<?= date('Y-m-d', strtotime('+1 day')); ?>"
                >
            </div>
        </div>

        <button type="submit" class="btn btn-warning">
             Add to Itinerary Cart
        </button>

    </form>

</section>

</main>

<?php
// Load the shared website footer.
require_once __DIR__ . '/includes/footer.php';
?>