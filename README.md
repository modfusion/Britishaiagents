# British AI Agents

The britishaiagents.com platform: AI agents for UK small businesses (Mark, social media; Ray, email; Scout, leads; Brian, WhatsApp; Grace, receptionist; Max, call centre), with Stripe subscriptions and an admin console.

PHP 8 and MySQL, hosted on 20i. The `public_html` folder in this repository is the website's `public_html`.

## Deploying

Upload the contents of `public_html` to the server, keeping the server's own `public_html/system/.env` (database login and APP_KEY). The database upgrades itself on the first visit. See `public_html/system/DEPLOY.md` for full setup and release notes.

### Automatic deploys (20i Git Version Control)

20i pulls this repository from GitHub into the hosting **home folder** (the one that contains `public_html`), branch `main`, signed in with a fine-grained GitHub token that can only read this repository. Merge into `main`, then 20i pulls the update. Git leaves the server-only files alone because they are ignored: `system/.env`, `system/storage/` and uploaded pictures in `media/brands/` and `media/posts/`. Do not edit tracked files on the server, or the next pull can fail.

## Not in this repository (on purpose)

- `public_html/system/.env`: database password and APP_KEY. Copy `.env.example` to `.env` on a new server, or run the installer on a brand-new site only.
- Uploaded pictures, logs and sessions.

Current version: see `public_html/system/VERSION`.
