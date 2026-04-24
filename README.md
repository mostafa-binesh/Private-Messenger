# Private Messenger

A lightweight PHP private messenger with:

- account registration and login
- one-to-one chats
- file uploads
- hidden one-time media
- reactions
- pinned messages
- simple online status

The app is intentionally small and file-based. Runtime data is stored in `livedesk_data/`, so you can run it without a database.

## Project Structure

```text
.
|-- assets/          # Frontend CSS and JS
|-- includes/        # Bootstrap, request handlers, view helpers
|-- templates/       # HTML template
|-- livedesk_data/   # File-based app storage
|-- Dockerfile
|-- docker-compose.yml
`-- index.php
```

## Run With Docker

### Requirements

- Docker
- Docker Compose

### Start

```bash
docker compose up --build
```

Then open:

```text
http://localhost:8080
```

### Stop

```bash
docker compose down
```

### Reset App Data

This deletes all stored users, chats, uploads, and session data:

```bash
docker compose down -v
```

## Run Locally Without Docker

### Requirements

- PHP 8.1 or newer

### Start the built-in server

```bash
php -S 127.0.0.1:8000
```

Then open:

```text
http://127.0.0.1:8000
```

## Storage Notes

- The app automatically creates missing folders and JSON files.
- Docker keeps app data in a named volume: `messenger_data`.
- Local development stores data in `livedesk_data/`.

## GitHub Notes

Runtime files under `livedesk_data/` are ignored by `.gitignore`, except for placeholder `.gitkeep` files that preserve the folder structure.

If you already have local chat data in that folder, it will stay on disk but will not be picked up by Git by default.

## Development Notes

- Main entry point: [index.php](./index.php)
- Request handling: [includes/actions.php](./includes/actions.php)
- App bootstrap and shared helpers: [includes/bootstrap.php](./includes/bootstrap.php)
- Template: [templates/page.php](./templates/page.php)
- Frontend logic: [assets/app.js](./assets/app.js)
- Frontend styles: [assets/app.css](./assets/app.css)

## Quick Troubleshooting

### Port `8080` is already in use

Change the port mapping in `docker-compose.yml`:

```yml
ports:
  - "8090:80"
```

### Uploads or data are not writable in Docker

The container entrypoint prepares `livedesk_data/` and assigns it to `www-data`. Restarting the stack usually fixes permission drift:

```bash
docker compose down
docker compose up --build
```

## License

Add your preferred license before publishing.
