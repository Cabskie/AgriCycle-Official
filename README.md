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

POST requests require session-bound CSRF tokens, and database writes use prepared statements. Image uploads are authenticated where required, MIME-checked, limited to 5 MB and 40 megapixels, and saved with random names as JPG, PNG, or WebP. `uploads/.htaccess` blocks script extensions on Apache, and `uploads/camera-inbox/.htaccess` denies direct access to private camera captures. Nginx and other servers must be configured separately to deny script execution under `/uploads/` and direct HTTP access to `/uploads/camera-inbox/`. Keep PHP and dependencies current, and back up the database before applying schema changes.

## ESP32-CAM local live view and photo inbox

The local prototype uses the AI-Thinker camera sketch at `firmware/agricycle_camera/agricycle_camera.ino`. It replaces the manufacturer's 4WD program with a camera-only access point and live JPEG stream. Save the original source first if you may want the robot functions back. In Arduino IDE, select **AI Thinker ESP32-CAM**, set a private AP password of at least 8 characters in the sketch, and upload it. The board creates a `AgriCycle-Camera` Wi-Fi network at `192.168.4.1`.

With the computer connected to that Wi-Fi, open **Listings → Camera inbox → Live camera** at the local AgriCycle site, connect to the camera, and use **Take and save photo**. Saved photos appear in the inbox, where you can attach or delete them. The browser sends saved frames using your signed-in provider session; this flow does not need a device token.

Verified providers can also create a device token in **Listings → Camera inbox** for firmware that uploads directly. Copy it when displayed; it is shown only once. Rotating or revoking the token disables the previous value. Direct firmware uploads send JPEG bytes to `https://YOUR_SITE/camera_upload.php` with these headers:

```text
Content-Type: image/jpeg
X-AgriCycle-Device-Token: YOUR_DEVICE_TOKEN
```

The direct-upload endpoint accepts JPEG images up to 5 MB and 40 megapixels. Device-captured listing photos are marked with a “Captured with AgriCycle device” badge; the image itself is not altered. To use a capture for a new listing, create the listing first, then attach the photo from the inbox. Keep device tokens secret and configure hosted servers to accept request bodies of at least 5 MB over HTTPS.

Some free hosts may place a browser-only JavaScript challenge in front of PHP routes. ESP32 firmware cannot complete that challenge, so test direct device uploads on the actual host before relying on them. The Android Chrome BLE demo below instead sends the final listing through the signed-in browser form.

For local ESP32 testing only, the PHP development server can accept HTTP uploads from private network addresses when `AGRICYCLE_ALLOW_LOCAL_CAMERA_HTTP=1` is set. For example, in PowerShell run this from the project directory:

```powershell
$env:AGRICYCLE_ALLOW_LOCAL_CAMERA_HTTP = '1'
php -S 0.0.0.0:8080
```

This option is honored only when `AGRICYCLE_ENV=development`; hosted production still requires HTTPS. HTTP does not encrypt the device token, so use this only on a trusted private Wi-Fi network and rotate the token after testing. Stop the server with Ctrl+C and remove the environment variable when finished.

Open `http://localhost:8080` in the computer's browser. For the ESP32, use the computer's Wi-Fi IPv4 address (find it with `ipconfig`) in the endpoint URL, for example `http://192.168.1.20:8080/camera_upload.php`; `localhost` on the ESP32 refers to the ESP32 itself. Keep both devices on the same trusted Wi-Fi network. The existing manufacturer firmware still needs upload support before it can send photos.

## Temporary Render camera endpoint test

`render-camera-test/` contains a stateless Node.js API for checking whether the ESP32 can make an authenticated HTTPS upload to Render instead of InfinityFree. It validates JPEG content up to 5 MB and returns a test ID, but deliberately discards every image. It is not connected to the AgriCycle inbox and is not suitable for keeping photos.

To deploy it, create a Render **Web Service** from this repository and set **Root Directory** to `render-camera-test`, **Build Command** to `npm install`, and **Start Command** to `npm start`. Choose the Free instance for the test and add an `AGRICYCLE_TEST_DEVICE_TOKEN` environment variable containing a random secret of at least 32 characters. Keep the token out of Git and do not send it in chat. Render provides an HTTPS `onrender.com` URL; the test upload route is `/api/camera-test` and the health route is `/health`.

The test upload requires `Content-Type: image/jpeg` and `X-AgriCycle-Device-Token`. A successful response has `stored: false`. Free Render services sleep when idle and have an ephemeral filesystem, so this test does not persist images. After connectivity works, persistent uploads require object storage such as R2 and a separate integration with the AgriCycle PHP inbox.
