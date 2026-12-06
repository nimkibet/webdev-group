<!-- Main website footer section (mt-auto sticks footer to bottom; .no-print hides on print). -->
<footer class="site-footer mt-auto no-print">
    <div class="container py-4">
        <div class="row">
            <!-- Website branding and description. -->
            <div class="col-md-6 mb-3">
                <h5 class="fw-bold">KutusConnect</h5>
                <p class="mb-0">
                    Discover accommodation, food, transport and
                    exciting experiences around Kutus and beyond.
                </p>
            </div>

            <!-- Footer navigation links. -->
            <div class="col-md-6 mb-3">
                <h5>Quick Links</h5>
                <ul class="list-unstyled mb-0">
                    <li><a href="<?= e(BASE_URL) ?>/index.php">Home</a></li>
                    <li><a href="<?= e(BASE_URL) ?>/index.php#services">Services</a></li>
                    <li><a href="<?= e(BASE_URL) ?>/cart_checkout.php">Itinerary Cart</a></li>
                    <li><a href="<?= e(BASE_URL) ?>/login.php">Login</a></li>
                </ul>
            </div>
        </div>

        <hr>

        <!-- Copyright information. -->
        <div class="text-center">
            <p class="mb-0">
                &copy; <?= date('Y') ?> KutusConnect.
                All Rights Reserved.
            </p>
        </div>
    </div>
</footer>

<!-- Load Bootstrap JavaScript for interactive components. -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<!-- Load shared Vanilla JS validation & live catalog filtering once for all pages. -->
<script src="<?= e(BASE_URL) ?>/assets/js/app.js"></script>
</body>
</html>
