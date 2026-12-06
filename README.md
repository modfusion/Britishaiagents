# British AI Agents

The britishaiagents.com platform: AI agents for UK small businesses (Mark, social media; Ray, email; Scout, leads; Brian, WhatsApp; Grace, receptionist; Max, call centre), with Stripe subscriptions and an admin console.

PHP 8 and MySQL, hosted on 20i. The `public_html` folder in this repository is the website's `public_html`.

## Deploying

Upload the contents of `public_html` to the server, keeping the server's own `public_html/system/.env` (database login and APP_KEY). The database upgrades itself on the first visit. See `public_html/system/DEPLOY.md` for full setup and release notes.

### Automatic deploys (20i)

20i Git Version Control cloned this repository into the hosting home folder as `Britishaiagents`, and the domain's document root is `Britishaiagents/public_html`. A 20i Scheduled Task runs `deploy/pull.sh` every few minutes: when `main` on GitHub has new commits, it brings the server copy in line with it and adds a line to `deploy/deploy.log`. Push to `main` and the site updates within minutes.

Git leaves the server-only files alone because they are ignored: `system/.env`, `system/storage/` and uploaded pictures in `media/brands/` and `media/posts/`. The app also keeps a safe copy of `.env` and pictures in `~/britishaiagents-keep` (do not delete it). Do not edit tracked files on the server: the next deploy overwrites them.

## Not in this repository (on purpose)

- `public_html/system/.env`: database password and APP_KEY. Copy `.env.example` to `.env` on a new server, or run the installer on a brand-new site only.
- Uploaded pictures, logs and sessions.

Current version: see `public_html/system/VERSION`.
