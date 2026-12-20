# EventEase PRO
Advanced PHP + MySQL event discovery and seat booking starter project.

## Requirements
- PHP 8.1+ with PDO MySQL
- MySQL/MariaDB
- Apache (Laragon is suitable)

## Install with Laragon
1. Extract this folder to `C:\laragon\www\EventEase_Pro`.
2. Start Apache and MySQL.
3. Open phpMyAdmin and import `database/schema.sql`.
4. Import `database/seed_events.sql` after schema import. It inserts 110 sample event listings.
5. Check `config/config.php`: DB name `eventease_pro`, user `root`, blank password by default.
6. Open `http://localhost/EventEase_Pro/public/`.

## Admin account
1. Register an account through the website.
2. In phpMyAdmin select `eventease_pro`, open SQL and run:
   `UPDATE users SET role='admin' WHERE email='your-email@example.com';`
3. Log out and log in again.

## Included
- Modern responsive interface
- 110 seeded event listings
- Search and category filtering
- Event details and interactive seat selection
- Booking records with transaction-based seat conflict checks
- Demo checkout (no real payment is charged)
- User dashboard and booking history
- Admin dashboard and event publishing
- CSRF protection, password hashing, prepared statements

## Important scope notes
This is an educational local-development build, not production-ready. Checkout is a demo simulation, not Razorpay. Email, QR tickets, real-time seat holds, refunds, review moderation, advanced recommendations and production deployment/security hardening are not implemented yet. Seat codes are generated for up to 80 seats per event. Test all flows locally before presenting.
