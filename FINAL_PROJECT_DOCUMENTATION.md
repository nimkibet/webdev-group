# FINAL_PROJECT_DOCUMENTATION.md — KutusConnect (SPI 2301)

## 1. Title Page & Group Members
- **Project Title:** KutusConnect — General Tourism & Visitor Services Marketplace Platform
- **Institution:** Kirinyaga University — School of Pure and Applied Sciences
- **Unit:** SPI 2301: Web Application Development II (BSc. IT Year 3, Semester 1)
- **Lecturer:** Mr. David Gichohi Maina
- **GitHub Repository:** `https://github.com/nimkibet/webdev-group`
- **Live Hosted URL:** `https://kutusconnect.duckdns.org/`

| Member Name | Registration Number | Role / Contribution |
| :--- | :--- | :--- |
| Dennkinzer Maina | `CT100/G/22600/24` | Team Lead, 3NF MySQL Schema, PDO Config & Security Core |
| Francis Mwangi | `CT100/G/21804/24` | Shared UI Layout, Theme, SVG Assets, Catalog & Service Details |
| Faith Mutitu | `CT100/G/22041/24` | Authentication (`password_hash`/`verify`), Cookies & Client-Side JS |
| Peter Mwangi | `CT100/G/22157/24` | Unified Itinerary Cart, M-Pesa Daraja STK Push & Printable Receipt |
| Patience Njoki | `CT100/G/22580/24` | Visitor Dashboard (Reviews/Bookings) & Provider CRUD Dashboard |
| Nimrod Kibet | `CT100/G/22434/24` | Admin Dashboard, 3 Printable SQL Reports, Hosting & Final QA |

---

## 2. Problem Statement, Justification & Objectives
- **Problem Statement:** Visitors to Kutus, Kirinyaga County face fragmented, unverified local hospitality, food, boda/taxi transport, and tour services relying on manual phone calls and scattered cash/M-Pesa payments without service guarantees.
- **Justification:** Centralizing verified Kutus providers into one mobile-first marketplace gives visitors transparent pricing and unified checkout, gives local businesses digital visibility and order management, and supports county tourism growth.
- **General Objective:** Design, develop, and deploy a dynamic, responsive multi-provider tourism web application using HTML5, CSS3 (Bootstrap 5), JavaScript, PHP 8, and MySQL.
- **Specific Objectives:**
  1. Build a responsive front-end catalog for accommodation, food, transport, and experiences with client-side validation.
  2. Implement modular PHP 8 back-end logic for sessions, cookies, RBAC, CSRF/XSS/SQLi protection, and M-Pesa STK Push validation.
  3. Architect a normalized 3NF MySQL database (`kutusconnect_db`) storing users, providers, listings, bookings, items, payments, commissions, and reviews.
  4. Build 3 dedicated dashboards (Visitor, Provider, Admin) with 3 printable SQL aggregation reports and deploy live.

---

## 3. Methodology & System Analysis
- **Methodology:** Agile iterative sprints (Requirements -> 3NF Schema -> UI/UX -> PHP Auth/CRUD -> M-Pesa & Reports -> QA & InfinityFree Deployment).
- **3-Tier Architecture:**
  - *Presentation Tier:* HTML5, CSS3 (`assets/css/style.css`), Bootstrap 5 CDN, Vanilla JS (`assets/js/app.js`).
  - *Application Tier:* Modular PHP 8 (`config/`, `includes/`, `mpesa/`, `dashboards/`).
  - *Data Tier:* MySQL / MariaDB (`kutusconnect_db`) accessed strictly via PDO prepared statements.

---

## 4. System Design (UML, Flowcharts & 3NF ERD)

### 4.1 High-Level Use Case Overview
```mermaid
flowchart LR
    Visitor((Visitor)) --> UC1[Browse & Filter Services]
    Visitor --> UC2[Manage Unified Cart & M-Pesa Checkout]
    Visitor --> UC3[View Receipts & Submit Star Reviews]
    Provider((Service Provider)) --> UC4[Manage Listings CRUD & Availability]
    Provider --> UC5[Accept / Complete / Reject Bookings]
    Admin((Administrator)) --> UC6[Verify Providers & Govern Users]
    Admin --> UC7[Generate 3 Printable SQL Reports]
```

### 4.2 Visitor Booking & M-Pesa Checkout Flowchart
```mermaid
flowchart TD
    A[Browse index.php] --> B[Add Services to Session Cart]
    B --> C{Logged in as Visitor?}
    C -- No --> D[Redirect to login.php]
    D --> C
    C -- Yes --> E[Submit Checkout on cart_checkout.php]
    E --> F[PDO Transaction: Create booking, booking_items, pending payment]
    F --> G{Payment Mode}
    G -- Sandbox Simulation --> H[Simulate M-Pesa PIN Entry]
    G -- Live Daraja --> I[Send OAuth + STK Push cURL]
    H --> J[Mark payment completed, confirm booking, insert 10%/90% commissions]
    I --> J
    J --> K[Redirect to Printable receipt.php]
```

### 4.3 3NF Entity-Relationship Diagram (ERD)
```mermaid
erDiagram
    USERS ||--o| PROVIDERS : owns
    USERS ||--o{ BOOKINGS : places
    USERS ||--o{ REVIEWS : writes
    PROVIDERS ||--o{ LISTINGS : offers
    PROVIDERS ||--o{ COMMISSIONS : earns
    BOOKINGS ||--|{ BOOKING_ITEMS : contains
    LISTINGS ||--o{ BOOKING_ITEMS : booked_in
    BOOKINGS ||--o{ PAYMENTS : settled_by
    PAYMENTS ||--o{ COMMISSIONS : generates
    BOOKINGS ||--o{ REVIEWS : authorizes
    LISTINGS ||--o{ REVIEWS : receives
```

---

## 5. Development Process & Security Controls
- **SQL Injection Prevention:** All database queries use PDO native prepared statements (`PDO::ATTR_EMULATE_PREPARES => false`).
- **XSS Defense:** All dynamic HTML output is escaped via `e()` (`htmlspecialchars(..., ENT_QUOTES, 'UTF-8')`).
- **CSRF Protection:** All state-changing POST forms validate a 64-char session token via `verify_csrf()` (`hash_equals`).
- **Authentication, Sessions & Cookies:** Passwords use `password_hash()`/`password_verify()`, `session_regenerate_id(true)` runs on login, `requireRole()` enforces RBAC, and `login.php` uses `setcookie('kutus_remember_email', ...)` alongside `$_SESSION`.

---

## 6. System Testing (Verified Test Cases)

| Test ID | Scenario | Steps | Expected Result | Status |
| :- | :--- | :--- | :--- | :--- |
| **TC-01** | Role-Based Login & Remember Cookie | Submit `visitor@kutusconnect.test` / `Password123` with *Remember my email* checked on `login.php`. | Redirects to `dashboards/visitor_dashboard.php` (HTTP 200) and sets `kutus_remember_email` cookie. | **PASS** |
| **TC-02** | Unified Cart & M-Pesa Sandbox Checkout | Add Listing #1 (KES 2,500) + Listing #3 (KES 850), checkout in Sandbox mode, confirm PIN `1234`. | Creates Booking (`confirmed`), Payment (`completed`), 10%/90% `commissions`, redirects to `receipt.php` showing `KES 3,350.00`. | **PASS** |
| **TC-03** | Provider Dashboard & RBAC | Log in as `provider@kutusconnect.test` and open `dashboards/provider_dashboard.php`. | Displays Kutus View Guest House verification badge, listings CRUD, incoming orders, and net payout with navbar. | **PASS** |
| **TC-04** | Admin Dashboard & 3 SQL Reports | Log in as `admin@kutusconnect.test` and open `dashboards/admin_dashboard.php`. | Renders Financial Revenue, Booking Conversion %, and Provider Performance reports cleanly with print support. | **PASS** |

---

## 7. User Manual (Quick Reference)
- **Visitors:** Browse `index.php`, filter by category/budget, click **Quick Add to Cart** or **View Details**, open **Cart**, enter M-Pesa phone (`2547...`), complete payment, and view/print receipts or rate completed trips in **Visitor Dashboard**.
- **Service Providers:** Register as a Provider or log in, add/edit/toggle/delete listings in **Provider Dashboard**, accept/complete incoming bookings, and monitor 90% net payouts.
- **Administrators:** Log in to **Admin Dashboard** to verify/reject Kutus providers, suspend/activate user accounts, and print the 3 operational reports.

---

## 8. Deployment Guide (Live Cloud VM + HTTPS & GitHub Links)
- **GitHub Repository:** `https://github.com/nimkibet/webdev-group`
- **Live Hosted Link:** `https://kutusconnect.duckdns.org/`

### Step-by-Step Deployment Method Followed
*(InfinityFree's `cpanel.infinityfree.com` was unreachable during deployment, so the application was deployed to an Ubuntu 22.04 cloud VM with Nginx, PHP 8.1-FPM, MySQL 8.0, and Let's Encrypt HTTPS.)*

1. **Install Server Stack:** Updated apt packages and installed `php-fpm`, `php-mysql`, `php-curl`, `php-mbstring`, `mysql-server`, and `nginx`.
2. **Clone Source Code:** Created `/var/www/kutusconnect` and cloned `https://github.com/nimkibet/webdev-group.git`.
3. **Database Provisioning:** Created a least-privilege MySQL user (`kutus_app`) with privileges on `kutusconnect_db` and imported `database.sql`.
4. **Environment Configuration:** Copied `config/env.example.php` to gitignored `config/env.php` with `DB_HOST`, `DB_NAME`, `DB_USER`, `DB_PASS`, `APP_BASE_URL` (`https://kutusconnect.duckdns.org`), and Safaricom Daraja Sandbox credentials + `DARAJA_CALLBACK_URL`.
5. **Domain & Nginx Virtual Host:** Pointed `kutusconnect.duckdns.org` to the VM public IP (`4.224.81.245`) and configured `/etc/nginx/sites-available/kutusconnect` to pass `.php` requests to `unix:/run/php/php8.1-fpm.sock`.
6. **SSL/TLS Certificate:** Ran `certbot --nginx -d kutusconnect.duckdns.org` to enable HTTPS and automatic certificate renewal.
7. **Automated GitHub Webhook CI/CD:** Configured a GitHub `push` webhook with `X-Hub-Signature-256` HMAC verification that runs `git fetch origin main && git reset --hard origin/main` on every push to `main`.
