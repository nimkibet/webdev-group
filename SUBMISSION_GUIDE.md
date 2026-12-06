# SUBMISSION_GUIDE.md — KutusConnect Tourism Platform

**Institution:** Kirinyaga University  
**Course:** SPI 2301 — Web Application Development II  
**Lecturer:** Mr. David Gichohi Maina  
**GitHub Repository:** `https://github.com/nimkibet/webdev-group`  
**Primary Live Hosting Platform:** InfinityFree (`https://<your-subdomain>.infinityfreeapp.com/`)  
**Local XAMPP URL:** `http://localhost/webdev-group/`

**Project Group Members:**
- Dennkinzer Maina — `CT100/G/22600/24`
- Francis Mwangi — `CT100/G/21804/24`
- Faith Mutitu — `CT100/G/22041/24`
- Peter Mwangi — `CT100/G/22157/24`
- Patience Njoki — `CT100/G/22580/24`
- Nimrod Kibet — `CT100/G/22434/24`

---

## 1. Primary Deployment: InfinityFree.net (Free PHP 8 + MySQL)
1. Sign in to **InfinityFree** and create a free hosting account + subdomain (e.g., `kutusconnect.infinityfreeapp.com`).
2. Open **MySQL Databases** in the InfinityFree panel and create a database (note your assigned `DB_HOST` like `sqlXXX.infinityfree.com`, `DB_NAME`, `DB_USER`, and `DB_PASS`).
3. Open **phpMyAdmin** for that database and import **`database_infinityfree.sql`** *(this file omits `DROP/CREATE DATABASE` statements so InfinityFree imports cleanly on the first try)*.
4. Copy `config/env.example.php` to **`config/env.php`** locally and fill in your InfinityFree `DB_HOST`, `DB_NAME`, `DB_USER`, `DB_PASS` (leave `APP_BASE_URL` empty `''` to auto-detect root `/`).
5. Upload all project files (excluding `.git/`) into InfinityFree's **`htdocs/`** folder via FileZilla FTP or the online File Manager.
6. Open `https://<your-subdomain>.infinityfreeapp.com/` and verify `index.php` loads with seeded Kutus services.

*(Note: A backup deployment guide for Ubuntu VM + Nginx/PHP-FPM/MySQL is also supported via `config/env.php` or `fastcgi_param` environment variables.)*

---

## 2. Demo Login Accounts (Password: `Password123`)

| Role | Email | Dashboard Destination |
| :--- | :--- | :--- |
| **Visitor** | `visitor@kutusconnect.test` | `dashboards/visitor_dashboard.php` |
| **Provider** | `provider@kutusconnect.test` | `dashboards/provider_dashboard.php` |
| **Admin** | `admin@kutusconnect.test` | `dashboards/admin_dashboard.php` |

*(Click the **Demo Quick-Fill** buttons on `login.php` during presentation, and check **"Remember my email"** to demonstrate `setcookie()` alongside `$_SESSION`.)*

---

## 3. Lecturer Demonstration Walkthrough
1. **Service Catalog & Filtering (`index.php`, `service_details.php`):** Filter by category (`accommodation`, `food`, `transport`, `experience`), keyword, max KES budget, and verified providers.
2. **Unified Itinerary Cart & M-Pesa Checkout (`cart_checkout.php`, `mpesa/mpesa_stk.php`, `receipt.php`):** Add multiple services into one cart, select **Sandbox Simulation Mode**, enter a demo PIN (e.g., `1234`), and print the receipt.
3. **Visitor & Provider Dashboards (`dashboards/visitor_dashboard.php`, `dashboards/provider_dashboard.php`):** Manage listings (`INSERT`/`UPDATE`/`DELETE`/Toggle), accept/complete bookings, and submit 1–5 star reviews on completed trips.
4. **Admin Dashboard & 3 Printable Reports (`dashboards/admin_dashboard.php`):** Verify/reject providers, activate/suspend users, and print:
   - **Report 1:** Financial Revenue & Commission Report (10% fee / 90% payout by category)
   - **Report 2:** Booking Conversion & Status Report (with Conversion Rate %)
   - **Report 3:** Provider Activity & Performance Report (listings, completed orders, revenue, average rating)
