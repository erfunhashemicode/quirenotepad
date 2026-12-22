# Quire Notepad

A quiet, paper-style notepad for the web. Write on lined, grid or plain pages, in light or dark mode, on your phone or computer.

## Features

- Sign up and log in, so your notes follow you between devices
- Lined, grid and plain paper
- Serif, sans, handwriting and mono fonts in three sizes
- Bold, italic, underline, strikethrough, headings, lists, alignment and text colour
- Autosave, search and multiple notes
- Copy a note or download it as a text file
- Light and dark mode

## How to use

1. Create an account with a username and password. Email is optional.
2. Click **+ New note** and start writing.
3. Your note saves automatically. You can also press **Save** or Ctrl/Cmd + S.

## Good to know

- There is no password reset yet, so keep your password safe.
- Passwords are stored as hashes, not as plain text.
- Notes are not encrypted, and whoever runs the site can read them.
- If you edit the same note on two devices at once, the last save wins.

## Run your own copy

You need PHP 7.4 or newer with `pdo_sqlite`, and HTTPS.

1. Upload `index.html` and `api.php` to the same folder on your host.
2. Open that folder in your browser and create an account. The database is created automatically.

The database is stored in a `quire_data_…` folder above the public web folder, or in `data/` next to `api.php` if the server does not allow that. Back it up regularly, and never commit it to a repository. If you move the site to another folder, rename the `quire_data_…` folder to match.

GitHub Pages cannot run this version because it does not support PHP.

## License

[Mozilla Public License 2.0](LICENSE)
