MitiHub Multi-User System Extension

Overview
- This repository extends the SB Admin 2 template with a PHP API and role-based UI for Admin, Sponsor, and School.
- Back end includes JWT auth with refresh tokens, OTP login (SMS/Email placeholder), sponsor/school self-registration with admin approval, and domain tables for species, adoptions, monitoring logs, announcements, and badges.

Stack
- Frontend: SB Admin 2 (HTML/CSS/JS)
- Backend: PHP 7.4+ (XAMPP), MySQL (PDO)

Environment Variables
- MITIHUB_DB_HOST (default 127.0.0.1)
- MITIHUB_DB_PORT (default 3306)
- MITIHUB_DB_NAME (default mitihub)
- MITIHUB_DB_USER (default root)
- MITIHUB_DB_PASS (default empty)
- MITIHUB_JWT_SECRET (required for production)

Initialize
1) Ensure MySQL is running and create a database: mitihub.
2) In a browser, visit /startbootstrap-sb-admin-2-master/api/setup.php to run migrations and seed a default Admin if none exists.
   - Default admin: admin@mitihub.local / ChangeMe123! (change this in production)

Authentication
- Self-registration (Sponsor/School): POST /api/auth.php?action=register
- OTP request: POST /api/auth.php?action=request-otp
- OTP verify (issues access + refresh tokens): POST /api/auth.php?action=verify-otp
- Password login (optional): POST /api/auth.php?action=login
- Refresh access token: POST /api/auth.php?action=refresh
- Logout (revoke refresh token): POST /api/auth.php?action=logout

Role-based access
- Protect routes using Bearer token (Authorization header).
- Admin-only endpoints: /api/admin.php?action=users|approve|species|badges|announcements
- Role-guard helpers in frontend (js/app/auth.js) redirect users to their dashboards.

Core domain endpoints (js/app/auth.js, js/app/api.js)
- Sponsor: POST /api/app.php?action=adopt, GET /api/app.php?action=my-adoptions
- School: POST /api/app.php?action=submit-log, GET /api/app.php?action=my-logs
- Leaderboards: GET /api/app.php?action=leaderboard&type=schools|sponsors

Localization
- Default Swahili with English fallback using js/app/i18n.js.
- Use data-i18n attributes to localize text.

Offline-first
- School log submissions use js/app/offline.js to queue data offline (localStorage) and sync automatically when back online or via the Sync button.

Security Notes
- Input is sanitized on the server; integrate real SMS/Email provider for OTP delivery.
- Use HTTPS and set a strong MITIHUB_JWT_SECRET.
- Only Admins can approve users and change roles.

Next enhancements
- Build full-featured admin pages for Users/Species/Badges/Announcements.
- Add CSV/PDF export endpoints.
- Add service worker for broader offline capability and caching.
- Integrate queue retries and conflict handling for offline sync.
