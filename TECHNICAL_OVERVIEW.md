# AgriCycle Technical Overview

AgriCycle is a community crop-waste marketplace for Tanauan, Leyte. Members can offer agricultural materials, request materials from other members, and coordinate exchanges.

This document describes the current implementation in this repository. It is a code-based overview, not a security audit or a guarantee about the live deployment.

## Technology stack

- **Backend:** PHP with server-rendered HTML pages and form submissions.
- **Database:** PDO with SQLite for local development and MySQL for production.
- **Frontend:** HTML, custom CSS, and vanilla JavaScript.
- **UI library:** Bootstrap 5.3.3, loaded from jsDelivr.
- **Fonts:** DM Sans and Manrope, loaded from Google Fonts.
- **Local development:** PHP's built-in development server.

The application uses a traditional request/response pattern: PHP handles requests, reads or updates the database, and renders HTML. There is no apparent separate frontend application or JSON-based REST API.

## APIs and external services

The project does not appear to integrate with external REST APIs. It does use these external services and interfaces:

| Service or interface | Purpose | Notes |
| --- | --- | --- |
| Gmail SMTP | Sends email verification PINs | Uses SMTP with STARTTLS, normally on port 587. This is SMTP, not the Gmail REST API. |
| jsDelivr CDN | Delivers Bootstrap CSS and JavaScript | A browser fetches these assets from the CDN. |
| Google Fonts | Delivers DM Sans and Manrope | A browser fetches font files from Google. |
| PHP PDO | Reads and writes SQLite or MySQL data | Database access interface, not a third-party hosted API. |
| Internal PHP routes | Handle application actions and image delivery | For example, `listing_image.php`, `profile_picture.php`, and `profile_gallery_image.php` serve images under route-specific access checks; `camera_upload.php` accepts token-authenticated JPEG uploads from a registered ESP32-CAM when the host permits direct device requests. |

No map, payment, SMS, social-login, or third-party authentication integration was found in the project files reviewed.

## Application features

- Registration, login, email verification, and moderator account review.
- Optional verified backup email, password reset by email PIN, and primary email recovery through the verified backup address.
- User roles: `member`, `provider`, `requester`, `both`, `moderator`, and `admin`.
- Marketplace listings with search, material filters, availability dates, and optional images.
- ESP32-CAM photo inbox for verified providers; photos can be attached to a listing after upload.
- Marketplace search suggestions drawn from current approved listing names.
- Requests for listings with numeric quantities in kg, grams, or sacks, provider accept/decline actions, and completion confirmation by both parties.
- Notifications, comments, reports, and moderation tools.
- User profiles with privacy controls and a profile image gallery.
- Responsive navigation and a light/dark theme preference.

Users begin as members. Verified users can acquire provider or requester capabilities by using those features; using both makes the account `both`. Moderators and administrators can publish their listings without the normal approval queue.

## Main request flows

### Registration and verification

1. The registration form validates the supplied account details.
2. The password is stored as a password hash.
3. The application creates a six-digit email PIN, stores a hash of it with an expiry, and attempts to send it using Gmail SMTP.
4. After the email is verified, moderators can review the account.
5. A moderator-approved, verified account can use the protected marketplace features.
6. A backup email supplied at registration or added from the profile must be verified with its own PIN before it can be used for recovery.

Password recovery sends a short-lived PIN to either the verified primary email or the verified backup email. Recovering a forgotten primary address requires a PIN to the verified backup, followed by verification of the replacement address. Changing email while signed in requires the current password and verification of the new address.

If registration was submitted with a mistyped email and remains pending with email verification incomplete, submitting registration again with the same email or phone updates that incomplete account and issues a fresh PIN. Verified or moderator-reviewed accounts are not replaceable through this retry path.

### Listings and images

1. A verified provider submits a listing.
2. Listing fields, dates, and optional images are validated.
3. Ordinary member listings are submitted for review; moderator/admin listings are published directly.
4. The marketplace shows approved, currently available listings.
5. Listing images are delivered through `listing_image.php`, which checks the listing and image path before returning the image.

An authenticated ESP32-CAM can upload a JPEG to `camera_upload.php` using its device token when the host accepts non-browser POST requests. The photo is stored in the provider's private camera inbox and served through `camera_capture_image.php` only to its owner. The provider can attach or delete inbox photos from `camera_inbox.php`. Device-captured listing photos are identified by their private inbox storage path and marked with a site badge; the image itself is unchanged. Device tokens are shown only when generated and are stored as hashes; rotating a token invalidates the previous one. Some free hosts may intercept direct device requests with a JavaScript challenge, which ESP32 firmware cannot complete.

For the local prototype, `camera_live.php` displays the ESP32-CAM stream from the AI-Thinker firmware sketch and saves browser-captured frames through the signed-in provider session. This local browser capture flow does not use a device token.

### Requests and exchange completion

1. A user requests an available listing and provides a quantity and message.
2. The provider can accept or decline the request.
3. For an accepted exchange, both provider and requester must confirm completion before its status changes to completed.
4. Notifications inform the relevant participants about updates.

## Data model

The MySQL schema is in `schema.mysql.sql`. The primary tables are:

- `users`: account information, roles, verification status, and profile privacy fields.
- `listings`: provider offers, material details, availability, image path, and approval status.
- `camera_devices` and `camera_captures`: provider-bound device token hashes and pending camera photos.
- `requests`: requests for listings and exchange status/confirmation fields.
- `profile_gallery`: profile gallery image references and captions.
- `notifications`: user and moderation notifications.
- `comments`: discussions attached to listings or requests.
- `reports`: user-submitted reports and moderation status.
- `otp_codes`: hashed email verification PINs, expiry, attempt count, and usage status.
- `login_attempts`: hashed identifiers and timestamps used for login throttling.

For local development, `includes/db.php` creates or updates the SQLite tables and seeds development data when appropriate. For production, the application expects a configured MySQL DSN rather than silently falling back to SQLite.

## Security and reliability techniques

The current code includes these protections:

- Parameterized PDO queries for database operations.
- Password hashing and verification using PHP's password API.
- Hashed, expiring email PINs with verification attempt limits and resend throttling.
- Separate hashed, expiring recovery PINs for backup email verification, password reset, and primary email changes.
- Session-bound CSRF tokens on POST forms.
- Session cookie settings including `HttpOnly`, `SameSite`, strict session mode, and secure cookies when HTTPS is detected or configured.
- Session ID regeneration at authentication transitions and a 30-minute inactivity timeout.
- Login attempt limits based on hashed email and IP identifiers.
- Authorization checks for login, verification status, role, record ownership, and request participants.
- HTML escaping for user-provided content rendered into pages.
- Image upload validation using MIME and image metadata checks, a 5 MB file-size limit, a 40-megapixel limit, and random generated filenames.
- ESP32-CAM upload authorization using a per-provider token hash, JPEG validation, and owner-checked inbox image delivery.
- Image response headers including the detected content type, `X-Content-Type-Options: nosniff`, and private/no-store caching.
- Apache upload-directory rules intended to prevent script execution in `uploads/`.

These are implementation details, not a substitute for deployment configuration, updates, backups, and a full security review. Non-Apache hosting should separately prevent script execution inside the uploads directory.

## Important files

- `README.md`: local run and production setup instructions.
- `schema.mysql.sql`: MySQL table definitions.
- `includes/config.php`: environment and private configuration loading.
- `includes/db.php`: PDO connection and database initialization.
- `includes/functions.php`: shared session, authorization, CSRF, validation, notification, and upload helpers.
- `includes/email.php`: Gmail SMTP PIN delivery.
- `account_email.php`, `forgot_password.php`, and `recover_email.php`: verified email management and account recovery.
- `includes/header.php` and `includes/footer.php`: shared navigation, Bootstrap assets, and theme behavior.
- `index.php`: public marketplace and listing search.
- `listings.php`: listing creation and management.
- `requests.php`: listing requests and exchange workflow.
- `listing_image.php`: controlled listing image delivery.
- `camera_live.php`, `camera_save_capture.php`, `camera_inbox.php`, `camera_upload.php`, and `camera_capture_image.php`: local live camera, browser/device uploads, and private capture review.
- `profile_picture.php`: controlled profile picture delivery, including public display for providers with active approved listings.
- `profile_gallery_image.php`: profile gallery image delivery.
- `admin.php`, `account_review.php`, and `review_reports.php`: moderation workflows.
- `assets/styles.css`: application styling and responsive layouts.

## Running and deployment

For local development, run the following command from the project directory:

```powershell
php -S localhost:8080
```

Then open `http://localhost:8080`.

For production, configure the MySQL connection and SMTP settings through environment variables or the protected private configuration file described in `README.md`. Do not commit database credentials, SMTP passwords, the local SQLite database, or uploaded user files. Enable HTTPS at the hosting provider and configure PHP's HTTPS detection before enabling the application's HTTPS enforcement options.
