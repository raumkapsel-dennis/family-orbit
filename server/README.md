# Family Orbit API deployment (not active yet)

The public GitHub Pages site stays usable locally while the API is unconfigured. PHP must run on STRATO, not GitHub Pages.

1. Create a new, empty MariaDB database in the existing Hosting Starter package. Do not reuse the existing database.
2. Upload server/api.php as a PHP file to its own directory on a confirmed HTTPS STRATO hostname. Do not change other sites' roots or DNS.
3. Create a private orbit-config.php **one directory above the web document root**, with owner-only access if available. Never upload secrets to GitHub. Example content:
```php
<?php
return [
  'dsn' => 'mysql:host=YOUR_DATABASE_HOST;dbname=YOUR_DATABASE_NAME;charset=utf8mb4',
  'user' => 'YOUR_DATABASE_USER',
  'password' => 'YOUR_PRIVATE_DATABASE_PASSWORD',
  'invite' => 'YOUR_RANDOM_PRIVATE_INVITATION_CODE'
];
```
4. Check HTTPS, configuration and a registration/login/sync/logout test with disposable test data. API creates three orbit_* tables only in the configured database. Delete test account via authorized DB administration when finished. Do not expose the setup config or a database management tool publicly.
5. Set FAMILY_ORBIT_API in sync-config.js after the endpoint has been verified. The frontend stays local with the setting blank. CORS allows familyorbit.de and the existing GitHub Pages origin only. Registration is invitation-only for the prototype.

Accounts use password hashing and expiring hashed session tokens. The API uses per-family authorization, request size limits, prepared statements, authentication rate limiting and optimistic revision locking. This prototype does not implement email verification or password recovery yet; do not promote it as a public production service until those are added and the live deployment has been tested. The client preserves local state and merges concurrent edits; the server validates state format and balances. Members of one family share one account and are trusted to edit its tasks and rewards.
