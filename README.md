# British AI Agents

The britishaiagents.com platform: AI agents for UK small businesses (Mark, social media; Ray, email; Scout, leads; Brian, WhatsApp; Grace, receptionist; Max, call centre), with Stripe subscriptions and an admin console.

PHP 8 and MySQL, hosted on 20i. The `public_html` folder in this repository is the website's `public_html`.

## Deploying

Upload the contents of `public_html` to the server, keeping the server's own `public_html/system/.env` (database login and APP_KEY). The database upgrades itself on the first visit. See `public_html/system/DEPLOY.md` for full setup and release notes.

### Automatic deploys

`.github/workflows/deploy.yml` uploads `public_html/` to 20i over SSH (rsync) on every push to `main` that touches `public_html/`. It never uploads or deletes the server-only files: `system/.env`, `system/storage/` (installed.lock, logs, cache, comms) and uploaded pictures in `media/brands/` and `media/posts/`.

Set these repository secrets first: `DEPLOY_HOST`, `DEPLOY_USER`, `DEPLOY_KEY` (private key), `DEPLOY_PATH` (full path to `public_html` on the server), and optionally `DEPLOY_PORT` and `DEPLOY_KNOWN_HOSTS`.

To test safely, open Actions → "Deploy to 20i" → Run workflow with **Dry run** ticked: it lists what would change and uploads nothing.

## Not in this repository (on purpose)

- `public_html/system/.env`: database password and APP_KEY. Copy `.env.example` to `.env` on a new server, or run the installer on a brand-new site only.
- Uploaded pictures, logs and sessions.

Current version: see `public_html/system/VERSION`.
