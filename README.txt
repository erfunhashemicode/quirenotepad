QUIRE NOTEPAD - PHP + SQLite

Needs: PHP 7.4 or newer with pdo_sqlite, and HTTPS.

Install
1. Upload index.html and api.php to one folder, for example public_html/notepad/
2. Open https://yourwebsite.com/notepad/ and create an account.
   The database is created automatically.

Where the data is
- Normally in a folder named quire_data_xxxxxxxx one level above your public web folder.
- If the server does not allow that, in a "data" folder next to api.php.
- Back up that folder regularly. Do not delete it when you update the files.
- Moving the notepad to another folder changes the data folder name (rename it to match).

Tables
- users: username, email (optional), password hash, created_at, last_login
- notes: one row per note, linked to its user
- attempts: recent sign up and failed login attempts, for rate limiting

Notes
- There is no password reset yet.
- If the same note is edited on two devices at once, the last save wins.
