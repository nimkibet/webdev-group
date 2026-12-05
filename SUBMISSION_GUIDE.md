# SUBMISSION_GUIDE.md — KutusConnect Tourism Platform

**Institution:** Kirinyaga University  
**Course:** SPI 2301 — Web Application Development II  
**Lecturer:** Mr. David Gichohi Maina  
**Group Repository:** `https://github.com/nimkibet/webdev-group`

**Project Group Members:**
- Dennkinzer Maina — `CT100/G/22600/24`
- Francis Mwangi — `CT100/G/21804/24`
- Faith Mutitu — `CT100/G/22041/24`
- Peter Mwangi — `CT100/G/22157/24`
- Patience Njoki — `CT100/G/22580/24`
- Nimrod Kibet — `CT100/G/22434/24`

---

## 1. Local & Live Setup
- **Local XAMPP URL:** `http://localhost/webdev-group/` (place repo in `C:\xampp\htdocs\webdev-group`)
- **Database Name:** `kutusconnect_db`
- **Import Command:**
  ```cmd
  C:\xampp\mysql\bin\mysql.exe -u root < database.sql
  ```

---

## 2. Demo Login Accounts (Password: `Password123`)

| Role | Email | Dashboard Destination |
| :--- | :--- | :--- |
| **Visitor** | `visitor@kutusconnect.test` | `dashboards/visitor_dashboard.php` |
| **Provider** | `provider@kutusconnect.test` | `dashboards/provider_dashboard.php` |
| **Admin** | `admin@kutusconnect.test` | `dashboards/admin_dashboard.php` |

*(Use the **Demo Quick-Fill** buttons on `login.php` during presentation.)*

---

## 3. 3NF Database ER Summary (`kutusconnect_db`)
1. **`users`** (`user_id` PK) — Authentication, `role` (`visitor`, `provider`, `admin`), and `account_status`.
2. **`providers`** (`provider_id` PK, `user_id` FK -> `users`) — Business name, phone, location, `license_no`, `verification_status`.
3. **`listings`** (`listing_id` PK, `provider_id` FK -> `providers`) — Bookable services (`accommodation`, `food`, `transport`, `experience`), `price`, `availability_status`.
4. **`bookings`** (`booking_id` PK, `user_id` FK -> `users`) — Trip order header, `booking_reference`, `booking_status`, `total_amount`.
5. **`booking_items`** (`booking_item_id` PK, `booking_id` FK -> `bookings`, `listing_id` FK -> `listings`) — Line items (`quantity`, `unit_price`, `subtotal`, `service_date`) supporting unified multi-service carts in 3NF.
6. **`payments`** (`payment_id` PK, `booking_id` FK -> `bookings`) — M-Pesa STK Push tracking (`phone_number`, `checkout_request_id`, `transaction_code`, `payment_status`).
7. **`commissions`** (`commission_id` PK, `booking_id` FK -> `bookings`, `payment_id` FK -> `payments`, `provider_id` FK -> `providers`) — 10% platform commission & 90% provider payout split.
8. **`reviews`** (`review_id` PK, `booking_id` FK -> `bookings`, `user_id` FK -> `users`, `listing_id` FK -> `listings`) — 1–5 star ratings and comments for completed bookings.

---

## 4. Demonstration Walkthrough
1. **Explore & Search (`index.php`, `service_details.php`):** Filter services by category (`accommodation`, `food`, `transport`, `experience`), keyword, max KES budget, and verified providers.
2. **Unified Cart & M-Pesa Checkout (`cart_checkout.php`, `mpesa/mpesa_stk.php`, `receipt.php`):** Bundle multiple services, select **Sandbox Simulation Mode**, click **Simulate M-Pesa PIN Entry**, and print the receipt.
3. **Visitor & Provider Dashboards (`dashboards/visitor_dashboard.php`, `dashboards/provider_dashboard.php`):** Manage listings (CRUD + availability), accept/complete bookings, and submit 1–5 star reviews on completed trips.
4. **Admin Dashboard & 3 Printable Reports (`dashboards/admin_dashboard.php`):** Verify/reject providers, suspend/activate users, and print the 3 SQL aggregation reports:
   - **Report 1:** Financial Revenue & Commission Report (by category)
   - **Report 2:** Booking Conversion & Status Report (with Conversion Rate %)
   - **Report 3:** Provider Activity & Performance Report (active listings, completed orders, revenue, average rating)
