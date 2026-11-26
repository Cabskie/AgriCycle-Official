# AgriCycle

A community crop-waste exchange platform for Tanauan, Leyte.

## Run locally

The included development database uses SQLite automatically, so no setup is required:

```powershell
php -S localhost:8080
```

Open http://localhost:8080

## XAMPP / MySQL

1. Create a database in the hosting control panel, select it in phpMyAdmin, then import `schema.mysql.sql` to create its tables.
2. If the host doesn't support environment variables, create `includes/agricycle-secrets.php` using the following content. The `includes/.htaccess` file blocks direct web access to this directory; upload that `.htaccess` file too. Never commit the secrets file:

   ```php
   <?php
   return [
       'AGRICYCLE_DB_DSN' => 'mysql:host=YOUR_MYSQL_HOST;dbname=YOUR_FULL_DATABASE_NAME;charset=utf8mb4',
       'AGRICYCLE_DB_USER' => 'YOUR_MYSQL_USERNAME',
       'AGRICYCLE_DB_PASS' => 'YOUR_MYSQL_PASSWORD',
       'AGRICYCLE_ENV' => 'production',
       'AGRICYCLE_SMTP_USER' => 'agricycleofficial2026@gmail.com',
       'AGRICYCLE_SMTP_PASS' => 'YOUR_GMAIL_APP_PASSWORD',
   ];
   ```

   Use the exact MySQL host, full database name, username, and password from the hosting panel. The app reads this private file automatically. If the file is absent in production, the app stops rather than falling back to SQLite.
3. After HTTPS is enabled and correctly detected by PHP, add `'AGRICYCLE_FORCE_HTTPS' => '1'` to the private config to reject non-HTTPS requests. Add `'AGRICYCLE_SECURE_COOKIES' => '1'` if HTTPS terminates at a reverse proxy.
4. Use a fresh production database. Development demo accounts and listings are seeded only when `AGRICYCLE_ENV=development`; if unset, only PHP's built-in local server defaults to development.
5. Register the initial administrator through the site, then promote that account using a database console:

   ```sql
   UPDATE users
   SET role='admin', status='verified', email_verified=1
   WHERE email='your-admin-email@example.com';
   ```

   Registration stores only a `password_hash()` result. Confirm that exactly one account was updated, then sign in and review the account.

If a registration is still pending and its email has not been verified, submitting registration again with its email or phone updates that incomplete registration and issues a new PIN. Verified accounts and accounts already reviewed by a moderator cannot be replaced this way.

Users can add an optional backup email during registration or from their profile. The backup address must be PIN-verified before it can be used to reset a password or recover a primary email. Recovery PINs expire after 10 minutes and have request and attempt limits.

Never put database or SMTP passwords in source control. Rotate any app password shared in chat or source files, then supply the replacement only through server environment variables or the protected private configuration file. Configure TLS and an HTTP-to-HTTPS redirect at the web server or hosting provider; if TLS terminates at a proxy, configure PHP so HTTPS is correctly detected before enabling `AGRICYCLE_FORCE_HTTPS`.

POST requests require session-bound CSRF tokens, and database writes use prepared statements. Image uploads are authenticated where required, MIME-checked, limited to 5 MB and 40 megapixels, and saved with random names as JPG, PNG, or WebP. `uploads/.htaccess` blocks script extensions on Apache; Nginx and other servers must be configured separately to deny script execution under `/uploads/`. Keep PHP and dependencies current, and back up the database before applying schema changes.
