# SUBMISSION_GUIDE.md — KutusConnect Tourism Platform

**Institution:** Kirinyaga University  
**Course:** SPI 2301 — Web Application Development II  
**Lecturer:** Mr. David Gichohi Maina  
**GitHub Repository:** `https://github.com/nimkibet/webdev-group`  
**Live Hosted URL:** `https://kutusconnect.duckdns.org/`  
**Local XAMPP URL:** `http://localhost/webdev-group/`

**Project Group Members:**
- Dennkinzer Maina — `CT100/G/22600/24`
- Francis Mwangi — `CT100/G/21804/24`
- Faith Mutitu — `CT100/G/22041/24`
- Peter Mwangi — `CT100/G/22157/24`
- Patience Njoki — `CT100/G/22580/24`
- Nimrod Kibet — `CT100/G/22434/24`

---

## 1. Step-by-Step Deployment Method Followed (Ubuntu Cloud VM + HTTPS)
*(Note: InfinityFree's `cpanel.infinityfree.com` was unreachable during deployment, so the group deployed to an Ubuntu 22.04 Azure VM with Nginx, PHP 8.1-FPM, MySQL 8.0, and Let's Encrypt SSL.)*

1. **Provision Server Packages:** Installed `php-fpm`, `php-mysql`, `php-curl`, `php-mbstring`, `mysql-server`, and `nginx` on Ubuntu 22.04.
2. **Clone Repository:** Cloned `https://github.com/nimkibet/webdev-group.git` into `/var/www/kutusconnect`.
3. **Database Setup & Least-Privilege User:** Created a dedicated MySQL user `kutus_app` with privileges on `kutusconnect_db`, and imported `database.sql`.
4. **Environment Configuration (`config/env.php`):** Copied `config/env.example.php` to gitignored `config/env.php` and configured `DB_HOST`, `DB_NAME`, `DB_USER`, `DB_PASS`, `APP_BASE_URL` (`https://kutusconnect.duckdns.org`), and Safaricom Daraja Sandbox credentials + `DARAJA_CALLBACK_URL`.
5. **Domain & Reverse Proxy (DuckDNS + Nginx):** Mapped `kutusconnect.duckdns.org` to the VM public IP (`4.224.81.245`) and configured an Nginx server block routing PHP requests to `unix:/run/php/php8.1-fpm.sock`.
6. **HTTPS SSL Certificate (Certbot):** Installed `certbot` + `python3-certbot-nginx` and issued a Let's Encrypt SSL certificate for `https://kutusconnect.duckdns.org`.
7. **Automated CI/CD Webhook:** Configured a GitHub `push` webhook (`payload-hmac-sha256`) triggering `/home/azureuser/deploy-kutus.sh` (`git fetch origin main && git reset --hard origin/main`) on every push to `main`.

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
2. **Unified Cart & Live M-Pesa Daraja STK Push (`cart_checkout.php`, `mpesa/mpesa_stk.php`, `mpesa/mpesa_callback.php`, `receipt.php`):** Bundle services, enter an M-Pesa phone number, dispatch Safaricom Daraja STK Push, and view/print `receipt.php` upon callback settlement.
3. **Visitor & Provider Dashboards (`dashboards/visitor_dashboard.php`, `dashboards/provider_dashboard.php`):** Manage listings (`INSERT`/`UPDATE`/`DELETE`/Toggle), accept/complete bookings, and submit 1–5 star reviews on completed trips.
4. **Admin Dashboard & 3 Printable Reports (`dashboards/admin_dashboard.php`):** Verify/reject providers, activate/suspend users, and print:
   - **Report 1:** Financial Revenue & Commission Report (10% fee / 90% payout by category)
   - **Report 2:** Booking Conversion & Status Report (with Conversion Rate %)
   - **Report 3:** Provider Activity & Performance Report (listings, completed orders, revenue, average rating)
