-- ============================================================================
-- database.sql — KutusConnect Services Marketplace (3NF Schema & Seed Data)
-- Kirinyaga University — SPI 2301: Web Application Development II
-- ============================================================================

-- Drop and recreate database cleanly for local XAMPP resets
-- (Note: On InfinityFree phpMyAdmin, select your assigned DB and skip these 3 lines)
DROP DATABASE IF EXISTS kutusconnect_db;
CREATE DATABASE kutusconnect_db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE kutusconnect_db;

-- ----------------------------------------------------------------------------
-- 1. USERS TABLE: Stores all visitor, service provider, and admin accounts
-- ----------------------------------------------------------------------------
CREATE TABLE users (
    -- Auto-incrementing primary key
    user_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    -- User's full display name
    full_name VARCHAR(100) NOT NULL,
    -- Unique email used for login
    email VARCHAR(150) NOT NULL UNIQUE,
    -- Bcrypt password hash generated via PHP password_hash()
    password_hash VARCHAR(255) NOT NULL,
    -- Role-Based Access Control (RBAC) role
    role ENUM('visitor', 'provider', 'admin') NOT NULL DEFAULT 'visitor',
    -- Account status managed by Admin
    account_status ENUM('active', 'inactive', 'suspended') NOT NULL DEFAULT 'active',
    -- Registration timestamp
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- ----------------------------------------------------------------------------
-- 2. PROVIDERS TABLE: Business profiles linked 1-to-1 with provider users
-- ----------------------------------------------------------------------------
CREATE TABLE providers (
    -- Auto-incrementing primary key
    provider_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    -- Foreign key referencing users.user_id
    user_id INT UNSIGNED NOT NULL UNIQUE,
    -- Registered trading name of the Kutus business
    business_name VARCHAR(150) NOT NULL,
    -- Optional business summary
    description TEXT,
    -- Contact phone number
    phone VARCHAR(20),
    -- Physical location in Kutus / Kirinyaga County
    location VARCHAR(150),
    -- Kirinyaga County permit / business license number
    license_no VARCHAR(80) NOT NULL DEFAULT 'KYG-PENDING',
    -- Admin verification state
    verification_status ENUM('pending', 'verified', 'rejected') NOT NULL DEFAULT 'pending',
    -- Profile creation timestamp
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    -- Cascade delete if owning user is removed
    CONSTRAINT fk_providers_user FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ----------------------------------------------------------------------------
-- 3. LISTINGS TABLE: Individual bookable services offered by providers
-- ----------------------------------------------------------------------------
CREATE TABLE listings (
    -- Auto-incrementing primary key
    listing_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    -- Foreign key referencing providers.provider_id
    provider_id INT UNSIGNED NOT NULL,
    -- Service listing title
    title VARCHAR(150) NOT NULL,
    -- Detailed service description
    description TEXT,
    -- Marketplace category
    category ENUM('accommodation', 'food', 'transport', 'experience') NOT NULL,
    -- Price in KES (DECIMAL avoids floating-point rounding errors)
    price DECIMAL(10, 2) NOT NULL,
    -- Optional service-specific location
    location VARCHAR(150),
    -- Relative path to local SVG/image asset
    image_path VARCHAR(255),
    -- Provider toggle for availability
    availability_status ENUM('available', 'unavailable') NOT NULL DEFAULT 'available',
    -- Creation timestamp
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    -- Cascade delete when provider is removed
    CONSTRAINT fk_listings_provider FOREIGN KEY (provider_id) REFERENCES providers(provider_id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ----------------------------------------------------------------------------
-- 4. BOOKINGS TABLE: Master trip itinerary orders placed by visitors
-- ----------------------------------------------------------------------------
CREATE TABLE bookings (
    -- Auto-incrementing primary key
    booking_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    -- Foreign key referencing visitor in users table
    user_id INT UNSIGNED NOT NULL,
    -- Unique human-readable booking reference (e.g., KUTUS-A1B2C3D4)
    booking_reference VARCHAR(30) NOT NULL UNIQUE,
    -- Booking creation timestamp
    booking_date TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    -- Lifecycle status of the booking
    booking_status ENUM('pending', 'confirmed', 'cancelled', 'completed') NOT NULL DEFAULT 'pending',
    -- Total amount in KES across all booking_items
    total_amount DECIMAL(10, 2) NOT NULL DEFAULT 0.00,
    -- Creation timestamp
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    -- Protect booking history if user deletion is attempted
    CONSTRAINT fk_bookings_user FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE RESTRICT
) ENGINE=InnoDB;

-- ----------------------------------------------------------------------------
-- 5. BOOKING_ITEMS TABLE: Line items linking bookings to listings in 3NF
-- ----------------------------------------------------------------------------
CREATE TABLE booking_items (
    -- Auto-incrementing primary key
    booking_item_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    -- Foreign key referencing parent booking
    booking_id INT UNSIGNED NOT NULL,
    -- Foreign key referencing booked listing
    listing_id INT UNSIGNED NOT NULL,
    -- Quantity booked
    quantity INT UNSIGNED NOT NULL DEFAULT 1,
    -- Price snapshot at booking time
    unit_price DECIMAL(10, 2) NOT NULL,
    -- Line subtotal (quantity * unit_price)
    subtotal DECIMAL(10, 2) NOT NULL,
    -- Optional preferred service date chosen in the cart
    service_date DATE NULL,
    -- Cascade when parent booking is deleted
    CONSTRAINT fk_booking_items_booking FOREIGN KEY (booking_id) REFERENCES bookings(booking_id) ON DELETE CASCADE,
    -- Prevent deleting listings that have historical bookings
    CONSTRAINT fk_booking_items_listing FOREIGN KEY (listing_id) REFERENCES listings(listing_id) ON DELETE RESTRICT
) ENGINE=InnoDB;

-- ----------------------------------------------------------------------------
-- 6. PAYMENTS TABLE: M-Pesa STK Push & settlement transaction records
-- ----------------------------------------------------------------------------
CREATE TABLE payments (
    -- Auto-incrementing primary key
    payment_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    -- Foreign key referencing booking
    booking_id INT UNSIGNED NOT NULL,
    -- Payment channel used
    payment_method ENUM('mpesa', 'cash', 'other') NOT NULL DEFAULT 'mpesa',
    -- Safaricom MSISDN formatted as 2547XXXXXXXX
    phone_number VARCHAR(20) NULL,
    -- Official or simulated M-Pesa receipt code
    transaction_code VARCHAR(100) UNIQUE,
    -- Daraja MerchantRequestID
    merchant_request_id VARCHAR(100) NULL,
    -- Daraja CheckoutRequestID used to match async callbacks
    checkout_request_id VARCHAR(100) NULL,
    -- Daraja callback result code & description
    result_code VARCHAR(20) NULL,
    result_description TEXT NULL,
    mpesa_receipt_number VARCHAR(100) NULL,
    -- Payment amount in KES
    amount DECIMAL(10, 2) NOT NULL,
    -- Settlement status
    payment_status ENUM('pending', 'completed', 'failed', 'refunded') NOT NULL DEFAULT 'pending',
    -- Payment timestamp
    payment_date TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    -- Link to booking
    CONSTRAINT fk_payments_booking FOREIGN KEY (booking_id) REFERENCES bookings(booking_id) ON DELETE RESTRICT
) ENGINE=InnoDB;

-- ----------------------------------------------------------------------------
-- 7. COMMISSIONS TABLE: 10% platform commission & 90% provider payout splits
-- ----------------------------------------------------------------------------
CREATE TABLE commissions (
    -- Auto-incrementing primary key
    commission_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    -- Foreign key referencing booking
    booking_id INT UNSIGNED NOT NULL,
    -- Foreign key referencing settled payment
    payment_id INT UNSIGNED NULL,
    -- Foreign key referencing provider
    provider_id INT UNSIGNED NOT NULL,
    -- Platform commission percentage (10.00%)
    commission_rate DECIMAL(5, 2) NOT NULL DEFAULT 10.00,
    -- Gross subtotal earned by this provider (100%)
    gross_amount DECIMAL(10, 2) NOT NULL DEFAULT 0.00,
    -- 10% platform fee retained
    commission_amount DECIMAL(10, 2) NOT NULL,
    -- 90% net payout owed to provider
    provider_payout DECIMAL(10, 2) NOT NULL DEFAULT 0.00,
    -- Creation timestamp
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    -- Foreign key constraints
    CONSTRAINT fk_commissions_booking FOREIGN KEY (booking_id) REFERENCES bookings(booking_id) ON DELETE RESTRICT,
    CONSTRAINT fk_commissions_payment FOREIGN KEY (payment_id) REFERENCES payments(payment_id) ON DELETE SET NULL,
    CONSTRAINT fk_commissions_provider FOREIGN KEY (provider_id) REFERENCES providers(provider_id) ON DELETE RESTRICT
) ENGINE=InnoDB;

-- ----------------------------------------------------------------------------
-- 8. REVIEWS TABLE: Verified visitor star ratings (1-5) on completed bookings
-- ----------------------------------------------------------------------------
CREATE TABLE reviews (
    -- Auto-incrementing primary key
    review_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    -- Foreign key referencing completed booking
    booking_id INT UNSIGNED NULL,
    -- Foreign key referencing reviewer in users
    user_id INT UNSIGNED NOT NULL,
    -- Foreign key referencing reviewed listing
    listing_id INT UNSIGNED NOT NULL,
    -- Star rating from 1 to 5
    rating TINYINT UNSIGNED NOT NULL,
    -- Written feedback
    comment TEXT,
    -- Creation timestamp
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    -- Enforce valid star range
    CONSTRAINT chk_review_rating CHECK (rating BETWEEN 1 AND 5),
    -- Prevent duplicate reviews for the same listing inside one booking
    UNIQUE KEY uq_review_booking_listing (booking_id, listing_id),
    -- Foreign keys
    CONSTRAINT fk_reviews_booking FOREIGN KEY (booking_id) REFERENCES bookings(booking_id) ON DELETE CASCADE,
    CONSTRAINT fk_reviews_user FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE RESTRICT,
    CONSTRAINT fk_reviews_listing FOREIGN KEY (listing_id) REFERENCES listings(listing_id) ON DELETE RESTRICT
) ENGINE=InnoDB;

-- ============================================================================
-- SEED DATA: Realistic Kutus, Kirinyaga County Users, Providers, Services & Orders
-- All seeded accounts use password: Password123
-- ============================================================================

INSERT INTO users (user_id, full_name, email, password_hash, role, account_status) VALUES
(1, 'David Kamau',    'visitor@kutusconnect.test',  '$2y$12$OZjQN7o45JL/pTmd5zy/BeN9ZVfxky/JvMuH0s0Ely0KyuMn1ws3W', 'visitor',  'active'),
(2, 'Kutus View Host','provider@kutusconnect.test', '$2y$12$OZjQN7o45JL/pTmd5zy/BeN9ZVfxky/JvMuH0s0Ely0KyuMn1ws3W', 'provider', 'active'),
(3, 'System Admin',   'admin@kutusconnect.test',    '$2y$12$OZjQN7o45JL/pTmd5zy/BeN9ZVfxky/JvMuH0s0Ely0KyuMn1ws3W', 'admin',    'active'),
(4, 'Peter Mwangi',   'eatery@kutusconnect.test',   '$2y$12$OZjQN7o45JL/pTmd5zy/BeN9ZVfxky/JvMuH0s0Ely0KyuMn1ws3W', 'provider', 'active'),
(5, 'Nimrod Kibet',   'transport@kutusconnect.test','$2y$12$OZjQN7o45JL/pTmd5zy/BeN9ZVfxky/JvMuH0s0Ely0KyuMn1ws3W', 'provider', 'active'),
(6, 'Patience Njoki', 'tours@kutusconnect.test',    '$2y$12$OZjQN7o45JL/pTmd5zy/BeN9ZVfxky/JvMuH0s0Ely0KyuMn1ws3W', 'provider', 'active'),
(7, 'Samuel Kariuki', 'mwea@kutusconnect.test',     '$2y$12$OZjQN7o45JL/pTmd5zy/BeN9ZVfxky/JvMuH0s0Ely0KyuMn1ws3W', 'provider', 'active'),
(8, 'Grace Wanjiku',  'grace@kutusconnect.test',    '$2y$12$OZjQN7o45JL/pTmd5zy/BeN9ZVfxky/JvMuH0s0Ely0KyuMn1ws3W', 'visitor',  'active');

INSERT INTO providers (provider_id, user_id, business_name, description, phone, location, license_no, verification_status) VALUES
(1, 2, 'Kutus View Guest House',     'Clean rooms overlooking Mt. Kenya near Kirinyaga University.', '254722111222', 'Kutus Town, Off Kerugoya Rd', 'KYG-ACC-2026-014', 'verified'),
(2, 4, 'Mt. Kenya Foothills Eatery', 'Authentic Kirinyaga tilapia, ugali, mukimo, and nyama choma.', '254722333444', 'Kutus Market Square',         'KYG-FD-2026-089',  'verified'),
(3, 5, 'Kutus Express Boda & Taxi',  'Vetted local taxi transfers and helmet-equipped boda riders.',   '254722555666', 'Kutus Main Stage',            'KYG-TR-2026-042',  'verified'),
(4, 6, 'Sagana & Kerugoya Trails',   'Guided waterfall hikes and highland tea farm excursions.',       '254722777888', 'Sagana & Kerugoya',           'KYG-EXP-2026-019', 'verified'),
(5, 7, 'Mwea Rice Fields Homestay',  'Countryside homestay awaiting final admin verification.',       '254733445566', 'Ngurubani-Kutus Junction',    'KYG-ACC-2026-105', 'pending');

INSERT INTO listings (listing_id, provider_id, title, description, category, price, location, image_path, availability_status) VALUES
(1, 1, 'Deluxe Mt. Kenya View Room',          'En-suite room with hot shower, Wi-Fi, and Kenyan tea breakfast.',          'accommodation', 2500.00, 'Kutus Town',        'assets/images/accommodation.svg', 'available'),
(2, 1, 'Executive Single Traveller Suite',    'Quiet private room ideal for visiting lecturers and solo travellers.',     'accommodation', 1600.00, 'Near KyU Gate',     'assets/images/accommodation.svg', 'available'),
(3, 2, 'Kirinyaga Tilapia & Ugali Platter',   'Crispy pan-fried lake tilapia served with hot ugali and kachumbari.',     'food',           850.00, 'Kutus Market',      'assets/images/food.svg',          'available'),
(4, 2, 'Foothills Nyama Choma & Mukimo (2p)', 'Charcoal-grilled goat meat platter with traditional Kirinyaga mukimo.',   'food',          1400.00, 'Kutus Market',      'assets/images/food.svg',          'available'),
(5, 3, 'Kutus to Kerugoya Private Taxi',      'Clean 4-seater saloon taxi with vetted local driver.',                     'transport',      700.00, 'Kutus Stage',       'assets/images/transport.svg',     'available'),
(6, 3, 'Kutus Town & KyU Express Boda',       'Helmet-equipped, NTSA-compliant boda rider around Kutus & KyU.',           'transport',      150.00, 'Kutus / KyU',       'assets/images/transport.svg',     'available'),
(7, 4, 'Kerugoya & Sagana Waterfall Tour',    'Half-day guided excursion to waterfalls near Sagana and Kerugoya.',        'experience',    2200.00, 'Sagana River',      'assets/images/experiences.svg',   'available'),
(8, 4, 'Kirinyaga Tea Farm & Forest Walk',    'Guided morning walk through emerald tea estates with highland tasting.',   'experience',    1800.00, 'Kamweti Forest',    'assets/images/experiences.svg',   'available');

INSERT INTO bookings (booking_id, user_id, booking_reference, booking_status, total_amount) VALUES
(1, 1, 'KUTUS-SEED1001', 'completed', 4050.00),
(2, 8, 'KUTUS-SEED1002', 'completed', 3600.00),
(3, 1, 'KUTUS-SEED1003', 'confirmed', 2100.00),
(4, 8, 'KUTUS-SEED1004', 'pending',   2500.00),
(5, 1, 'KUTUS-SEED1005', 'cancelled',  700.00);

INSERT INTO booking_items (booking_item_id, booking_id, listing_id, quantity, unit_price, subtotal, service_date) VALUES
(1, 1, 1, 1, 2500.00, 2500.00, '2026-11-10'),
(2, 1, 3, 1,  850.00,  850.00, '2026-11-10'),
(3, 1, 5, 1,  700.00,  700.00, '2026-11-10'),
(4, 2, 4, 1, 1400.00, 1400.00, '2026-11-14'),
(5, 2, 7, 1, 2200.00, 2200.00, '2026-11-14'),
(6, 3, 8, 1, 1800.00, 1800.00, '2026-12-10'),
(7, 3, 6, 2,  150.00,  300.00, '2026-12-10'),
(8, 4, 1, 1, 2500.00, 2500.00, '2026-12-15'),
(9, 5, 5, 1,  700.00,  700.00, '2026-11-05');

INSERT INTO payments (payment_id, booking_id, payment_method, phone_number, transaction_code, checkout_request_id, amount, payment_status) VALUES
(1, 1, 'mpesa', '254712345678', 'SBL4K81QRT', 'ws_CO_SEED_001', 4050.00, 'completed'),
(2, 2, 'mpesa', '254711987654', 'SBL6M29WXY', 'ws_CO_SEED_002', 3600.00, 'completed'),
(3, 3, 'mpesa', '254712345678', 'SBL9P44ZAB', 'ws_CO_SEED_003', 2100.00, 'completed'),
(4, 4, 'mpesa', '254711987654', NULL,         'ws_CO_SEED_004', 2500.00, 'pending'),
(5, 5, 'mpesa', '254712345678', NULL,         'ws_CO_SEED_005',  700.00, 'failed');

INSERT INTO commissions (commission_id, booking_id, payment_id, provider_id, commission_rate, gross_amount, commission_amount, provider_payout) VALUES
(1, 1, 1, 1, 10.00, 2500.00, 250.00, 2250.00),
(2, 1, 1, 2, 10.00,  850.00,  85.00,  765.00),
(3, 1, 1, 3, 10.00,  700.00,  70.00,  630.00),
(4, 2, 2, 2, 10.00, 1400.00, 140.00, 1260.00),
(5, 2, 2, 4, 10.00, 2200.00, 220.00, 1980.00),
(6, 3, 3, 4, 10.00, 1800.00, 180.00, 1620.00),
(7, 3, 3, 3, 10.00,  300.00,  30.00,  270.00);

INSERT INTO reviews (review_id, booking_id, user_id, listing_id, rating, comment) VALUES
(1, 1, 1, 1, 5, 'Spotless room with a clear view of Mt. Kenya and warm hospitality.'),
(2, 1, 1, 3, 5, 'Hot crispy tilapia and fresh ugali right on time. Best meal in Kutus!'),
(3, 1, 1, 5, 4, 'Driver arrived at the stage in 5 minutes and drove safely to Kerugoya.'),
(4, 2, 8, 7, 5, 'The Sagana waterfall trail was breathtaking. Guide knew every spot.');
