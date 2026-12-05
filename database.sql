-- KutusConnect Services Marketplace
-- Database setup

CREATE DATABASE IF NOT EXISTS kutusconnect_db
CHARACTER SET utf8mb4
COLLATE utf8mb4_unicode_ci;

USE kutusconnect_db;

-- 1. Users table
CREATE TABLE users (
    user_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    full_name VARCHAR(100) NOT NULL,
    email VARCHAR(150) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    role ENUM('visitor', 'provider', 'admin')
        NOT NULL DEFAULT 'visitor',
    account_status ENUM('active', 'inactive', 'suspended')
        NOT NULL DEFAULT 'active',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- 2. Providers table
CREATE TABLE providers (
    provider_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL UNIQUE,
    business_name VARCHAR(150) NOT NULL,
    description TEXT,
    phone VARCHAR(20),
    location VARCHAR(150),
    verification_status ENUM('pending', 'verified', 'rejected')
        NOT NULL DEFAULT 'pending',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    CONSTRAINT fk_providers_user
        FOREIGN KEY (user_id)
        REFERENCES users(user_id)
        ON DELETE CASCADE
);

-- 3. Listings table
CREATE TABLE listings (
    listing_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    provider_id INT UNSIGNED NOT NULL,
    title VARCHAR(150) NOT NULL,
    description TEXT,
    category ENUM('accommodation', 'food', 'transport', 'experience')
        NOT NULL,
    price DECIMAL(10,2) NOT NULL,
    location VARCHAR(150),
    image_path VARCHAR(255),
    availability_status ENUM('available', 'unavailable')
        NOT NULL DEFAULT 'available',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    CONSTRAINT fk_listings_provider
        FOREIGN KEY (provider_id)
        REFERENCES providers(provider_id)
        ON DELETE CASCADE
);

-- 4. Bookings table
CREATE TABLE bookings (
    booking_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    booking_reference VARCHAR(30) NOT NULL UNIQUE,
    booking_date TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    booking_status ENUM('pending', 'confirmed', 'cancelled', 'completed')
        NOT NULL DEFAULT 'pending',
    total_amount DECIMAL(10,2) NOT NULL DEFAULT 0.00,

    CONSTRAINT fk_bookings_user
        FOREIGN KEY (user_id)
        REFERENCES users(user_id)
        ON DELETE RESTRICT
);

-- 5. Booking items table
CREATE TABLE booking_items (
    booking_item_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    booking_id INT UNSIGNED NOT NULL,
    listing_id INT UNSIGNED NOT NULL,
    quantity INT UNSIGNED NOT NULL DEFAULT 1,
    unit_price DECIMAL(10,2) NOT NULL,
    subtotal DECIMAL(10,2) NOT NULL,

    CONSTRAINT fk_booking_items_booking
        FOREIGN KEY (booking_id)
        REFERENCES bookings(booking_id)
        ON DELETE CASCADE,

    CONSTRAINT fk_booking_items_listing
        FOREIGN KEY (listing_id)
        REFERENCES listings(listing_id)
        ON DELETE RESTRICT
);


-- 6. Payments table
CREATE TABLE payments (
    payment_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    booking_id INT UNSIGNED NOT NULL,
    payment_method ENUM('mpesa', 'cash', 'other')
        NOT NULL DEFAULT 'mpesa',
    phone_number VARCHAR(20) NULL,
    transaction_code VARCHAR(100) UNIQUE,
    merchant_request_id VARCHAR(100) NULL,
    checkout_request_id VARCHAR(100) NULL,
    result_code VARCHAR(20) NULL,
    result_description TEXT NULL,
    mpesa_receipt_number VARCHAR(100) NULL,
    amount DECIMAL(10,2) NOT NULL,
    payment_status ENUM('pending', 'completed', 'failed', 'refunded')
        NOT NULL DEFAULT 'pending',
    payment_date TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    CONSTRAINT fk_payments_booking
        FOREIGN KEY (booking_id)
        REFERENCES bookings(booking_id)
        ON DELETE RESTRICT
);


-- 7. Commissions table
CREATE TABLE commissions (
    commission_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    booking_id INT UNSIGNED NOT NULL,
    provider_id INT UNSIGNED NOT NULL,
    commission_rate DECIMAL(5,2) NOT NULL DEFAULT 10.00,
    commission_amount DECIMAL(10,2) NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    CONSTRAINT fk_commissions_booking
        FOREIGN KEY (booking_id)
        REFERENCES bookings(booking_id)
        ON DELETE RESTRICT,

    CONSTRAINT fk_commissions_provider
        FOREIGN KEY (provider_id)
        REFERENCES providers(provider_id)
        ON DELETE RESTRICT
);


-- 8. Reviews table
CREATE TABLE reviews (
    review_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    listing_id INT UNSIGNED NOT NULL,
    rating TINYINT UNSIGNED NOT NULL,
    comment TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    CONSTRAINT chk_review_rating
        CHECK (rating BETWEEN 1 AND 5),

    CONSTRAINT fk_reviews_user
        FOREIGN KEY (user_id)
        REFERENCES users(user_id)
        ON DELETE RESTRICT,

    CONSTRAINT fk_reviews_listing
        FOREIGN KEY (listing_id)
        REFERENCES listings(listing_id)
        ON DELETE RESTRICT
);

-- Demo seed users
INSERT INTO users (full_name, email, password_hash, role, account_status)
VALUES
('Demo Visitor', 'visitor@kutusconnect.site',
'$2y$12$rrh8h1ZYJpVbo0QQQb0wvePML9GFmroycllFXTial8lKVhm2knZmi',
'visitor', 'active'),

('Demo Provider', 'provider@kutusconnect.site',
'$2y$12$fOjJ3NGDnbjdP6ZOxOpAOucXG4nNkxdcr./y99bPirnG.sxGZ3rMW',
'provider', 'active'),

('Demo Admin', 'admin@kutusconnect.site',
'$2y$12$zTP8J/1a9lOV7R8kebKFXeZtDw2gfbnwWnMFZoWAWZqrrDeqHiwM2',
'admin', 'active');