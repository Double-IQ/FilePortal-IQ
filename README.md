# FilePortal-IQ

Private, password-protected PHP file portal for PHP 8.1+.

## Install
1. Upload the contents of the `private-file-portal` directory to your PHP-enabled hosting account.
2. Create a `files` directory beside `index.php` and upload the files you want to share.
3. Ensure PHP can write to the application directory and to `data`.
4. Open the portal and create the initial password.

## Automatic updates
After each successful push or merge to `main`, GitHub Actions validates PHP syntax. Only after validation succeeds does it package the application and publish a versioned GitHub Release with a SHA-256 checksum.

Sign in and choose **Check for updates**. The updater downloads only official FilePortal-IQ release assets, verifies the checksum and manifest, stages the permitted application files, and creates a rollback copy before installing.

Releases never include or overwrite `files/`, `data/` activity logs, `.portal-auth.php`, or local hosting configuration. PHP cURL and ZIP extensions are required for updates.

Designed by BTM-SA (Border Technology Maintenance).
