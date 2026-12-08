# British AI Agents: setup guide for 20i

## Version 2.9.2

- The agents now run from the auto-deploy scheduled task (`deploy/pull.sh` calls `system/cron.php` every 5 minutes), so publishing, autopilot, inboxes and Lead Scout no longer depend on a separate web cron. Output: `deploy/agents.log` next to `public_html`.
- Clients get a confirmation email when their scheduled posts go out, with links to the live posts, and are told when a post could not be posted and why.
- The weekly autopilot email now lists each scheduled post with its platform, day and time.
- Fewer "The AI response could not be read" errors: a cut-off answer keeps the posts that arrived whole, or is asked again with twice the room. If autopilot still fails, it tries again an hour later the same day instead of waiting a week. The first part of an unreadable answer is written to the error log.

## Version 2.9.1

- Combines v2.9.0 (poster templates, platform filters, bulk actions, pictures in the database) with the Instagram sign-in fix: Facebook is asked again for permissions skipped earlier, and the error lists exactly which permissions Facebook gave.
- `.env` can list earlier keys in `APP_KEY_PREVIOUS` (comma-separated). Secrets saved before a reinstall (AI, Twilio, social media keys) keep working. Never delete either key line.

## Folder layout on your 20i server

Everything goes inside **public_html**. Leave the files in your home folder (.bash_profile, .htaccess) alone.

```
public_html/
  .htaccess        routing, redirects, blocks the system folder
  index.php
  assets/          CSS, JS, fonts, images
  favicon.svg ...
  system/          private code and settings, never served (403)
    .env           database details and APP_KEY
    src/  views/  database/  storage/
```

To install or update: open public_html in File Manager, delete any index.html,
upload britishaiagents-public_html.zip, extract it there and overwrite.
Then check https://britishaiagents.com/system/DEPLOY.md shows "Forbidden".

## Updating an existing site

Each update zip has a version number in its name, for example `britishaiagents-v1.7.0.zip`. After extracting, the version shows at the bottom of the admin menu, so you can check which one is live. Always install the highest number.

1. Back up your home folder in File Manager (or download it as a zip).
2. Upload `britishaiagents-update.zip` to the **home folder** (the one that
   contains `public_html`, not inside it) and choose **Extract**, replacing
   existing files.
3. The zip does not contain `.env` or `storage/installed.lock`, so your
   settings, secret key and database stay as they are.
4. You can delete the old `app` folder in your home folder; the code now lives
   in `src`.
5. Open the website. The database upgrades itself on the first page load and
   your leads are kept. Then sign in to /admin; the new menu items (Agents and
   plans, Customers, Payments, Our marketing, Integrations) appear.

## 1. Upload the files (new installation)

1. In My20i, open **Manage Hosting** for **britishaiagents.com**, then **File Manager**.
2. Upload `britishaiagents-update.zip` to your home folder and **Extract** it.
3. Copy `.env.example` to `.env` in the home folder and enter your database details.
4. Set permissions: the `storage` folder to **755** (or 775), and `.env` to **644**.

## 2. Choose the PHP version

My20i > Manage Hosting > **PHP Version Manager**: choose PHP 8.2 or 8.3.

## 3. Check the database password

In My20i > **MySQL Databases**, make sure you clicked **Save** after setting the
password for your database user. The installer will ask for it, so if you
are unsure, set a new one now.

## 4. Run the installer

Go to **https://britishaiagents.com/install** (any page sends you there until
setup is done). It checks the server, then asks for:

- Database: server `127.0.0.1`, name and username shown in My20i > MySQL Databases,
  and your password (pre-filled from the screenshot; correct it if needed).
- Main address: `https://britishaiagents.com`
- Your admin name, email and password (12 characters or more).

When it finishes, it locks itself and sends you to **/admin/login**.

## 5. SSL and HTTPS

1. My20i > Manage Hosting > **SSL/TLS**: make sure the free certificate is active
   for britishaiagents.com and www.britishaiagents.com.
2. Switch on **Force HTTPS** in the same place. (The app's own FORCE_HTTPS setting
   is left off to avoid redirect loops behind 20i's network.)

## 6. Redirect britishaiagents.co.uk

The `.htaccess` file already sends `britishaiagents.co.uk`, `www.britishaiagents.co.uk`
and `www.britishaiagents.com` to `https://britishaiagents.com` with a permanent
(301) redirect, keeping the page path.

For that to work, the .co.uk must reach this hosting package:

- My20i > Manage Hosting (britishaiagents.com) > **Domain Aliases** (or
  "Add domain"): add `britishaiagents.co.uk`.
- If the .co.uk is registered somewhere else, point its nameservers or A record
  to 20i first.
- Issue SSL for the .co.uk too, so visitors on https://britishaiagents.co.uk see
  no warning before they are redirected.

Alternatively, use 20i's domain **Redirect** feature on the .co.uk to
`https://britishaiagents.com`. Either way works.

## 7. Email (strongly recommended)

Out of the box the site sends email with the server's mail function. For reliable
delivery, create a mailbox and use SMTP:

1. My20i > **Email** for britishaiagents.com: create `hello@britishaiagents.com`.
2. Edit `.env` in File Manager:

```
MAIL_DRIVER=smtp
MAIL_HOST=smtp.stackmail.com
MAIL_PORT=465
MAIL_ENCRYPTION=ssl
MAIL_USERNAME=hello@britishaiagents.com
MAIL_PASSWORD=the-mailbox-password
MAIL_FROM_ADDRESS=hello@britishaiagents.com
```

   Check the SMTP server name and port shown in My20i for your mailbox; use them if
   they differ.
3. In the admin, go to **Settings > Send a test email**.

## 8. Before you share the site

In **Admin > Settings**:

- Add your registered company name, company number and registered office address.
  UK law requires these on a company website; they appear in the footer.
- Set the public email, phone and the address that receives new leads.

In the files (edit with File Manager):

- `src/Content/site.php`: prices, plan contents, process steps, FAQs and contract
  terms. These are sensible starting points; check every one matches what you
  will actually offer.
- `src/Content/agents.php`: the starting agent catalogue used on first install.
  After that, edit agents and plans in Admin > Agents and plans.
- `src/Content/industries.php`: industry pages.
- `views/pages/legal-privacy.php`, `legal-terms.php`, `legal-cookies.php`: have
  these reviewed before launch. They are written for this site but are not legal
  advice.

## 9. Start selling online (Stripe)

1. **Stripe key:** Admin > **Payments**. Paste your Stripe secret key. Start with
   a test key (`sk_test_...`) from Stripe > Developers > API keys. The site then:
   - checks the key,
   - creates the webhook (`https://britishaiagents.com/webhooks/stripe`) and
     stores its signing secret,
   - creates a Stripe product and prices for every plan.
2. **Customer portal:** in Stripe, open Settings > Billing > Customer portal,
   allow customers to update payment methods, cancel, and switch between your
   plans (add your products), then press Save. Customers reach it from
   Billing in their account.
3. **Test a purchase:** open /pricing, choose a plan, create an account and pay
   with card `4242 4242 4242 4242`, any future date and any CVC. You land in
   the customer area with the agent ready.
4. **Go live:** replace the key with your live key (`sk_live_...`) in Payments.
   Plans and the webhook are recreated in live mode automatically.
5. **VAT:** if you use Stripe Tax, set it up in Stripe first, then tick
   "Use Stripe Tax" in Payments.

Plans are managed in Admin > **Agents and plans**. Saving a plan updates Stripe.
Changing a price creates a new Stripe price for new customers; existing
subscribers keep the price they signed up on.

## 10. Switch on the agents

Admin > **Integrations**:

- **AI model:** choose Anthropic (Claude) or an OpenAI-compatible API, paste a
  key from a paid account, set the model (for example `claude-sonnet-5-5`), Save,
  then press "Test AI". Without this, Ava cannot write posts.
- **Companies House:** free key for the Lead Scout. Register at
  developer.company-information.service.gov.uk, create an application and a
  REST API key.
- **Scheduled publishing:** copy the `curl` line shown and add it in My20i >
  **Scheduled Tasks** to run every 10 minutes. It sends scheduled posts to each
  customer's Zapier, Make or n8n webhook.

## 11. Build and sell agents

- **New agent:** Admin > Agents and plans > New agent. Choose what powers it:
  - *Social Media Manager*: customers get the self-serve content app. Use the
    "Instructions for the AI" box to make a new flavour, for example a
    LinkedIn ghostwriter for solicitors.
  - *Done-for-you service*: shown on the website with "Book a review".
- **Plans:** open the agent and press "Add a plan". Set monthly and yearly
  prices, an optional setup fee and trial, features shown on the website, and
  limits (`brands`, `posts_per_month`). Published agents with plans appear on
  /pricing with Subscribe buttons.
- **Our own marketing:** Admin > Our marketing. Run Ava for the British AI
  Agent brand, and Oliver the Lead Scout to find newly registered companies and
  draft introductions.

## 12. Let the agents work on their own (autopilot)

Autopilot needs the scheduled task from step 10 (every 10 minutes). Check it is
running in Admin > Integrations ("Last run"), or press "Run autopilot now".

- **Ava:** open a brand > "Set up autopilot". Tick "Write next week's posts
  automatically", choose the day, and add themes to cover each week. You get an
  email when the posts are ready. Tick "Schedule them straight away" to skip
  approval (posts go out through the publishing webhook at their set times).
  Customers can switch on autopilot for their own brands too; it respects their
  monthly post allowance.
- **Lead Scout:** Admin > Our marketing > Lead Scout > Autopilot. Set the town or
  postcode, SIC codes and how many introductions to draft a day. Every morning
  Oliver fetches new companies from Companies House, drafts introductions and
  emails you a digest. You review and send them yourself.
- **Reliability:** if Claude is busy, requests are retried automatically. Each
  run does a small amount of work so the hosting never times out, two runs never
  overlap, and a failed brand shows the reason on its page instead of retrying
  endlessly.

## 13. Ella, the Email Manager

Ella reads a mailbox, sorts every new email, writes reply drafts in your tone, chases people who have not replied and sends a morning summary. She runs on the same 10-minute scheduled task as the other agents.

**Use her for our own inbox:** Admin > Our marketing > Ella > Connect a mailbox.

**Customers** buy her on the pricing page (Solo, Team, Business) and connect their own mailbox in their dashboard.

Mailbox settings by provider:

| Provider | Incoming (IMAP) | Outgoing (SMTP) | Password |
|---|---|---|---|
| 20i email | imap.stackmail.com, 993, SSL/TLS | smtp.stackmail.com, 465, SSL/TLS | The mailbox password |
| Gmail | imap.gmail.com, 993, SSL/TLS | smtp.gmail.com, 465, SSL/TLS | An app password (needs 2-Step Verification) |
| Zoho (UK/EU) | imap.zoho.eu, 993 | smtp.zoho.eu, 465 | App password if 2FA is on |
| iCloud | imap.mail.me.com, 993 | smtp.mail.me.com, 587, STARTTLS | App-specific password |

Not supported yet: Microsoft 365 and Outlook.com (Microsoft only allows OAuth sign-in), and Google Workspace accounts where the admin has switched off app passwords.

What Ella will and will not do:
- She never deletes, moves or marks your email as read. She only removes old drafts she wrote herself when you send the reply.
- She only sends without asking if you tick "Reply to new enquiries straight away", and then only for new enquiries.
- Email text is kept for 60 days, then deleted automatically. Mailbox passwords are stored encrypted with your APP_KEY.
- Newsletters, notifications and bulk mail are filed without using the AI, so they cost nothing.

## 14. Connect Facebook, Instagram, LinkedIn and X

Customers press "Connect Facebook" (and so on) in brand settings and sign in on the platform's own page. For those buttons to work, British AI Agents needs one app on each platform. You do this once. Paste each app's keys in **Admin > Integrations > Social media sign-in**; the page shows the exact return address to give each platform.

**Facebook and Instagram (Meta)**
1. Go to developers.facebook.com > My Apps > Create app. Choose the Business type and connect your Meta Business account.
2. Add **Facebook Login for Business**. In its settings, add the Valid OAuth Redirect URI shown in Integrations.
3. App settings > Basic: add the privacy policy URL https://britishaiagents.com/privacy and the terms URL https://britishaiagents.com/terms. Copy the App ID and App secret into Integrations.
4. It works straight away for you and anyone you add under App roles (good for your own pages and testing).
5. For customers: complete Business Verification, then request Advanced Access in App Review for pages_show_list, pages_manage_posts, pages_read_engagement, business_management, instagram_basic and instagram_content_publish. Meta asks for a short screen recording of the Connect button and a post going out.
6. Instagram must be a Business or Creator account linked to the Facebook Page.

**LinkedIn**
1. Go to linkedin.com/developers > Create app. It must be linked to the British AI Agents LinkedIn page.
2. Products tab: add **Sign In with LinkedIn using OpenID Connect** and **Share on LinkedIn** (both instant). This lets people post to their personal profile.
3. Auth tab: add the Authorized redirect URL shown in Integrations, then copy the Client ID and Client secret.
4. Company pages: request the **Community Management API** on the Products tab. When LinkedIn approves it, tick "approved for company pages" in Integrations and ask people to reconnect.
5. LinkedIn asks people to reconnect every 60 days; the brand settings page shows the date.

**TikTok**
1. Go to developers.tiktok.com > Manage apps > Connect an app. Fill in the basic information (name, icon, description, Terms https://britishaiagents.com/terms, Privacy https://britishaiagents.com/privacy, platform Web, website https://britishaiagents.com) and verify the website under URL properties.
2. Add **Login Kit** (redirect URI shown in Integrations: https://britishaiagents.com/oauth/tiktok/callback) and **Content Posting API**. Under Content Posting API, also verify the URL prefix https://britishaiagents.com/media/ (TikTok fetches the post pictures from there) and switch on **Direct Post** if you will post directly.
3. Scopes: **user.info.basic**, **video.upload** (drafts) and **video.publish** (direct posting).
4. Paste the Client key and Client secret in Integrations > TikTok, choose how posts reach TikTok, and press Test.
5. Until TikTok audits the app, direct posts only work on private TikTok accounts and at most 5 people a day can post. "Send to TikTok drafts" avoids the private-account rule: the post lands in the customer's TikTok inbox and they tap Post. Submit the app for review with a screen recording made in TikTok's sandbox.
6. In direct mode each brand chooses who can see its TikTok posts in brand settings (TikTok requires the choice). Connections refresh themselves; TikTok asks people to sign in again once a year.

**X (Twitter)**
1. Go to developer.x.com, create a project and app.
2. User authentication settings: OAuth 2.0, type **Web App**, permissions **Read and write**, callback URI from Integrations, website https://britishaiagents.com.
3. Keys and tokens: copy the OAuth 2.0 Client ID and Client secret.
4. X charges per post (pay-per-use): add credits in the X developer console.

Posting rules: posts go out at their scheduled time. Instagram always gets the branded picture. If a post fails twice it goes back to "Approved" with the reason shown on the post.

## 14b. Done-for-you set-up (customers do nothing technical)

1. Put your name in **Integrations > Team member customers add to their pages**.
2. The customer opens **Let us set it up for you** (linked from their brand settings) and adds that person to their Facebook Page (Content or full control) and LinkedIn page (Content admin), then presses **Ask our team to set it up**. You get an email.
3. In **Admin > Customers > [customer]**, press **Set up their agents**. You see their dashboard with a red bar at the top.
4. Open their brand settings and press **Connect Facebook** / **Connect LinkedIn**. Sign in with *your own* Facebook or LinkedIn: their page appears because they added you. Pick it.
5. Press **Back to admin**. Their posts now go to their page. They can remove you from their page at any time; the connection keeps working until they disconnect it in brand settings.

## 15. Talk to the agents, labels and custom agents

- **Talk to Ella / Talk to Ava**: at the bottom of each workspace. Type instructions in plain words. The agent shows "What I changed" with an Undo button. Anything it cannot do is emailed to you as a feature request.
- **Email labels**: in Ella's mailbox settings (or just tell her). Gmail shows them as real labels under "Ella/". For other mail, choose "a copy in an Ella folder" if you want them in the mail app.
- **Custom agents**: Admin > Agents > New agent, choose "Custom agent". Write the instructions and the knowledge (your prices, policies, FAQs), add plans with `messages_per_month` and `tasks`, publish. Customers chat with it and can schedule tasks that are emailed to them.

## 16. Oliver and BritishCRM (v2.2.0)

The built-in marketing CRM is gone. Oliver now finds and researches leads; BritishCRM keeps them organised and sends the first emails.

**What a customer gets when they buy Oliver**
1. They open **Oliver** in their account, add their towns or postcodes, tick industries, and say what they sell.
2. Every weekday morning Oliver checks Companies House for new limited companies and LLPs there, researches each one on the web (website, business email, phone, LinkedIn, likely need) and scores it out of 10.
3. One email a day lists the best leads. They can also see them all in Oliver and download a spreadsheet.
4. The email and the page suggest **BritishCRM**. Once connected, good leads go straight into BritishCRM, where AI writes a first email with their prices for them to approve.

**Where Oliver looks (v2.3.0)**: each customer ticks one or more sources:
- **Established local businesses**: Oliver searches the web for the business types they enter (for example "cafés, builders") in their towns, and keeps the ones that are limited companies or LLPs on Companies House. Most come with a website and phone, many with an email.
- **Companies with overdue filings**: established companies (1 to 6 years old) whose accounts or confirmation statement are overdue. Best for accountants and bookkeepers.
- **Newly registered companies**: as before.

With **Only send me leads I can contact** ticked (the default), a lead is only delivered, counted against the monthly allowance and sent to BritishCRM when it has an email or phone number. Companies without contact details are checked again after 3 weeks (up to twice). Each lead shows a link to find the director on LinkedIn, and a note when the registered office is a formation agent's address.

**Website reading and chat (v2.3.2)**: after the web search, Oliver opens each company's own website (home, contact and about pages) and takes the published email, phone and the social media profile links straight from it, including emails hidden by Cloudflare. Customers can also **Talk to Oliver** on his page ("look for cafés and gyms in Leeds and Bradford, 10 leads a day"); he shows what he changed and every change can be undone.

**Plans**: version 2.2.0 adds three Oliver plans (Starter £79, Growth £149, Pro £279 a month, with 100, 300 and 800 leads) if Oliver had none. Change them in **Agents and plans**. The limit name is `leads_per_month`.

**Needed once**: a Companies House key and the AI key in **Admin > Integrations** (one each, for all customers). Also set the **BritishCRM website** there, for the "Try BritishCRM free" links.

**Our own leads**: open **Our marketing > Oliver**, set our areas and offer, then in BritishCRM (our own company workspace) go to **Integrations > Create connection key**, and paste the address and key into Oliver's **BritishCRM** box. Website enquiries also go to that BritishCRM. Contacts from the old CRM can be moved with the **Move contacts from the old CRM** button that appears there.

**After updating**, you can delete these old files from `public_html/system`: `src/Controllers/AdminCrmController.php`, `src/Services/Crm.php`, `src/Services/LeadScout.php`, the folder `views/admin/crm`, and `views/admin/marketing/prospect.php` and `prospects.php`. Nothing uses them any more.

## What's included

- Website: home, 7 agent pages, 6 industry pages, how it works, pricing, ROI
  calculator, about, contact, booking form, privacy, terms, cookies, 404,
  sitemap.xml and robots.txt.
- Lead capture: booking, contact and ROI forms, with spam protection (hidden
  field, timer and rate limit), email to you and a confirmation to the visitor.
- Admin at /admin: overview, leads, agents and plans builder, customers,
  payments and revenue, our marketing (Ava for our brand, Lead Scout),
  integrations, team members and settings.
- Customer area at /app: sign up, sign in, password reset, subscriptions,
  invoices, Stripe billing portal, and the Social Media Manager workspace
  (brands, AI-written weekly posts, editing, approval, rewrites, scheduling,
  webhook publishing, CSV export).
- Stripe: checkout with trials and setup fees, signed webhooks, automatic
  product and price sync, failed-payment emails.
- Security: CSRF protection on every form, hashed passwords, login rate
  limiting, security headers, private files blocked from the web.

## Troubleshooting

- **500 error or blank page**: check `storage/logs/app.log` and
  `storage/logs/php-error.log`. Temporarily set `APP_DEBUG=true` in `.env` to see
  the error, then set it back to `false`.
- **Stuck on /install after setup**: make sure `storage/installed.lock` exists and
  the storage folder is writable.
- **Plans say "Not synced" or show a Stripe error**: open Admin > Payments and
  press "Sync all plans". The error message comes straight from Stripe.
- **Subscriptions do not appear after payment**: check Payments shows the
  webhook as connected, and press "Reconnect webhook". In Stripe > Developers >
  Webhooks you can resend failed events.
- **Ava says content generation is not switched on**: add the AI key in
  Integrations and press "Test AI".
- **Need to run the installer again**: delete `storage/installed.lock`. Existing
  data is kept; it only creates what is missing.
- **CSS not loading or pages show "404 Not Found nginx"**: confirm
  `public_html/.htaccess` and `public_html/index.php` exist, and that `src`
  sits next to `public_html` in your home folder, not inside it.

## 17. Professional post pictures (v2.1.0)

Brand settings now has **Contact details** and **Pictures**:
- Phone and email: shown in the picture footer ("Call us now!") and added to the end of every post with the website. Untick "Add the phone, email and website to the end of every post" to turn the text part off. Details already written in a post are not repeated. On X the contact lines are dropped if the post would go over 280 characters.
- Logo (PNG with a transparent background is best), tagline, main brand colour, accent colour, picture style (light, bold or a mix) and up to 12 photos (team, office or stock). Photos appear in a circle on the picture, rotating between posts.
- Tick "Redraw the pictures of upcoming posts" when saving to update pictures already made.
- On the post board, each picture can be edited: headline, second line and key points (separate with |).

Pictures are drawn on our own server (fonts: Poppins, OFL), so there is no cost per picture. Uploads are saved in public_html/media/brands, re-encoded and size-capped.
The database update (version 10) runs automatically on the first page load.

## 18. Keeping AI costs down (v2.4.1)

- **Research model:** Oliver now researches with a cheaper model (default `claude-haiku-5-5`). Ava, Ella and chat keep the main model. Change both in Admin → Integrations.
- **Website first:** if a company's website already shows an email or phone, Oliver summarises the website without a web search. He only searches the web when the website gives no way to reach them. Each search uses at most 2 lookups (was 3).
- **Fewer tries:** Oliver now tries at most 2 companies for every lead he needs per day (was 3).
- **Daily limit:** "Daily limit for Oliver's research" (default $3) stops Oliver's research for the day once the estimated spend for the whole platform reaches it. Ava and Ella keep working. Set 0 for no limit.
- **AI usage report:** Admin → Integrations shows requests, web searches, tokens and estimated cost per agent for the last 30 days. Usage is recorded from this version on.
- **Also set a hard limit in Anthropic:** console.anthropic.com → Settings → Limits → set a monthly spend limit, so a mistake can never run up a large bill.


## 19. Version 2.5.0: new brand, new names and three new agents

**What changed**

- New brand: an original lion crest and a classic English typeface (Caslon) for headings. It is our own drawing, not the Royal coat of arms, which may only be used with a Royal Warrant.
- New names: Ava is now **Mark – Social Media Manager**, Ella is now **Ray – Email Manager**, Oliver is now **Scout – Lead Manager**. Old links (for example /agents/ava) still work.
- Only working agents are shown. Arthur, Freya and Theo are hidden (set to draft in Admin > Agents, not deleted).
- **Luca – AI Bookkeeper** is featured on the home page and has his own agent page. His buttons go to https://luca.britishaiagents.com.
- Three new working agents, each with plans: **Isla – WhatsApp Agent** (renamed Brian in 2.6.0), **Grace – AI Receptionist** and **Max – Call Centre Agent**. (If you already had your own agent at /agents/max, Max uses /agents/call-centre instead.)
- Ray can now connect mailboxes with **Sign in with Google** and **Sign in with Microsoft**. App passwords still work, and spaces in Gmail app passwords are removed automatically.

Plans for the new agents are created in Admin > Agents and plans. Open each one and press **Sync to Stripe** before selling them. Change the prices there if you like.

## 20. Sign in with Google and Microsoft (for Ray)

**Google** (Gmail and Google Workspace)

1. Go to console.cloud.google.com and create a project called "British AI Agents".
2. APIs and Services > Library: enable **Gmail API**.
3. OAuth consent screen: choose External, app name "British AI Agents", your support email, logo, and your privacy page https://britishaiagents.com/privacy. Add the scope `https://mail.google.com/`.
4. Credentials > Create credentials > OAuth client ID > Web application. Authorised redirect URI: `https://britishaiagents.com/oauth/mail/google/callback`
5. Paste the client ID and secret in Admin > Integrations > Email sign-in.

Important: full Gmail access is a "restricted" scope. While the app is in **Testing**, only the test users you add (up to 100) can sign in, and they must sign in again every 7 days. To open it to all customers, submit the app for Google verification, which includes a yearly independent security assessment (CASA). Until then, Gmail customers can keep using app passwords.

**Microsoft** (Microsoft 365, Outlook.com and Hotmail)

1. Go to entra.microsoft.com > App registrations > New registration. Name "British AI Agents". Supported accounts: **any organisational directory and personal Microsoft accounts**. Redirect URI (Web): `https://britishaiagents.com/oauth/mail/microsoft/callback`
2. Certificates and secrets > New client secret (24 months). Copy the **Value**, and set a reminder to renew it.
3. API permissions > Add > APIs my organisation uses > **Office 365 Exchange Online** > Delegated: `IMAP.AccessAsUser.All` and `SMTP.Send`. Also add Microsoft Graph `offline_access`, `openid`, `email`, `profile`.
4. Paste the Application (client) ID and the secret value in Admin > Integrations.

Some company accounts need their IT admin to approve the app, or to switch on IMAP and "Authenticated SMTP" for the mailbox. Branding > Publisher verification (with a Microsoft Partner ID) removes the "unverified" label.

## 21. Phone calls and WhatsApp (Grace, Max and Isla)

All three run on one **Twilio** account that you own. Customers never need their own.

1. Sign up at twilio.com and **upgrade** the account (trial accounts can only call your own verified numbers).
2. Phone Numbers > Regulatory Compliance: create a UK bundle (business address and documents). UK numbers need this.
3. Buy a UK local number for each customer (about £1 to £2 a month each).
4. Copy the **Account SID** and **Auth Token** from the Twilio Console home page into Admin > Integrations > Twilio.
5. Open **Admin > Phone numbers**. Press **Connect** next to each number so calls come to the website, then type the number against the customer's Grace or Max and press Save. You get an email whenever a customer opens one of these agents and needs a number.
6. Customers fill in their business details on the agent's Settings page and test it by typing before going live.

Customers who want to keep their existing number can forward it to their new number (all calls, or only when busy or unanswered).

**Costs to expect** (check twilio.com/en-us/voice/pricing/gb): incoming calls about 1p a minute, outgoing calls to UK mobiles a few pence a minute, plus the AI. Plans include a monthly allowance of minutes, and agents stop at the limit.

**WhatsApp for Isla.** Choose one:

- **Through Twilio (simplest):** Twilio Console > Messaging > Senders > WhatsApp senders. Register the customer's number (this links to their Meta Business account and needs Meta business verification). Set "Webhook URL for incoming messages" to `https://britishaiagents.com/whatsapp/twilio`. Then type the number against the customer's Isla in Admin > Phone numbers.
- **Through Meta directly:** in your Meta app add the WhatsApp product. Set the callback URL to `https://britishaiagents.com/whatsapp/meta` with the verify token shown in Admin > Phone numbers, and subscribe to "messages". For each customer, enter the phone number ID and a permanent access token (from a System User) in Admin > Phone numbers, and choose "Meta".

WhatsApp only allows replies within 24 hours of the customer's last message, so Isla answers people who message first.

**Rules built in**

- Grace and Max always say they are a virtual assistant.
- If call recording is switched on, callers hear "This call may be recorded".
- Max only calls lists where the customer confirms they have permission, only between 08:00 and 21:00 (and within the hours they set), and never calls anyone on the do-not-call list. Anyone who says "don't call me" is added automatically. UK rules (PECR) do not allow automated marketing calls to people who have not agreed, so Max is for follow-ups, reminders and callbacks, not cold calling.
- Every Twilio and Meta message is checked for its security signature, and anything else is rejected.

The scheduled task (every 10 minutes) starts Max's call lists. Each finished call then starts the next one straight away.

## 22. Version 2.6.0

- **New crest:** a British heraldic shield in navy and gold, with a lion whose mane is joined up like a network of AI agents. It replaces the logo, browser icon, app icons, email header and share image.
- **Agents menu** now fits the screen: it lines up with the page width, shows three columns on a laptop, and cuts each description to two lines.
- **The WhatsApp agent is now Brian.** Old links to /agents/isla go to /agents/brian. Renamed only if the agent was still called Isla.
- **Mark's quick set-up:** on each brand's settings, choose "Whose brand is this?" (a business owner's personal brand, or the business) and "Type of business" (26 types, from accountants to salons). Press **Fill in the suggested set-up** to fill in the audience, voice, weekly themes, SEO keywords, platforms and posts a week. Everything stays editable.
- **SEO keywords** for each brand: Mark works one or two into each post and its hashtags.
- **AI: Google Gemini added.** Admin > Integrations > AI model: choose Anthropic, Google Gemini or OpenAI. Pick the main and fast models from the dropdowns (or "Other" to type any model), and save a key for each provider, so switching back and forth keeps your keys. **Use free Gemini models (for testing)** picks Gemini 3.8 Flash and Gemini 3.5 Flash-Lite. Get a free key at aistudio.google.com/app/apikey. Google may use free-tier prompts to improve its products, so move to a paid model before real customer data. Scout's live web search only works with Anthropic (Claude), so with Gemini he researches from Companies House data alone.
- **Forgotten admin password:** the admin sign-in page now has "Forgotten your password?". It emails a link that works once, for one hour. You can still change your password while signed in under Admin > Settings.

## Version 2.8.0

- **Ray chooses which emails to draft.** Mailbox settings > "Which emails Ray drafts replies for": kinds of email, urgent-only option, reply length, and senders/domains never to draft for. Newsletters, promotions, notifications and spam never get drafts. Any email can still get one with "Write a reply".
- **Better drafts:** Ray reads earlier messages in the conversation, writes in the owner's style (learned from their Sent folder, refreshed monthly, editable), says how sure it is and what to check. Sorting uses the fast model; only drafts use the main model, which lowers AI credit use.
- **Sending by itself** now only happens for the kinds of email ticked, and only when Ray is at least 85% sure with nothing to check.
- **Draft tracking:** "sent as written", changed, not used, sent by Ray, shown on Ray's pages.
- **Admin > Customers:** "Add an agent" gives any agent on any plan free, billed by us (agreed monthly price, outside Stripe), or by emailing a card payment link. Customer list and page show subscription value, AI cost this month (in pounds, rate set in Integrations > AI usage and credits) and margin.

## Updating by deleting public_html and uploading the new zip

From 2.7.1 the site keeps a safe copy of the files that exist only on the server in a folder ABOVE public_html called `britishaiagents-keep`: `system/.env` (database login and APP_KEY) and `media/` (customers' logos, brand photos and post pictures). After you delete public_html and upload a new version, the site copies them back automatically on the first visit. Never delete `britishaiagents-keep`, and never run the installer on a site that was already working: it would create a new APP_KEY and every saved key would stop working.

## Version 2.7.1: TikTok for Mark (see section 14)

Uploading is safe: the zip leaves out system/.env, system/storage and media/posts, and all keys live in the database, which upgrades are additive to.

## Version 2.7.0: per-section integrations, AI credits and agent switches

Upload the files as usual; the database upgrades itself on the first page load (schema 17 adds `agent_controls` and `agent_spend`).

- **Integrations**: every section now has its own **Save** and **Test**. Test checks the details typed in the form (an empty secret means the saved one), saves them only if the test passes, and records the result on the card.
- **AI credits**: every AI call made for a customer is costed and charged to that customer's agent. 1 credit = 1/100 of a US dollar by default (Integrations > AI usage and credits). Monthly allowance, first match wins: the amount set on the customer page > `ai_credits = N` in the plan's limits > the default in Integrations (0 = no limit). Customers get an email at 80% and 100%; your notify email gets one at 100%.
- **Pause / stop**: Admin > AI credits (or the customer page) pauses any agent for any customer; the customer cannot restart it. Customers can stop and start their own agents from their dashboard. A stopped or paused agent does no work: no AI, no inbox sync, no chasers, no scheduled tasks, no Scout research, no Max calls, no scheduled posts; incoming calls go to the transfer number and WhatsApp messages are handed to the team.

## Version 2.9.0: premium poster templates, pictures in the database, platform tabs

- **Pictures kept in the database.** Post posters, brand logos, brand photos and files customers send on WhatsApp are stored in the database (schema 19 adds the `media` table) and served from `/media/db/…` (inside the /media/ address TikTok already trusts). Existing files are copied in on the first page load. Deleting public_html can no longer lose them. The `britishaiagents-keep` safe copy of `system/.env` still works as before.
- **10 premium poster templates:** Smart, Deadline, Advisory, Spotlight, Rings, Trust, Arc, Corner, Growth and Banner. Logo top left, two-colour headline, supporting line, ticked points, a button such as "Book a Free Consultation", and a slim contact bar. Text never sits on the photo. Choose the template for the week above "Write next week's posts" (or "Mix all 10"); the choice is remembered and used by autopilot. Each post can change its template, highlighted words, button text and its own photo under its picture.
- **Photos make the posters:** upload 6 to 12 photos in brand settings (team, office, or free stock photos from Pexels or Unsplash). Set the accent colour to the colour for highlighted words, ticks and buttons.
- Posts not yet published are redrawn in the new style automatically, a few at a time when the brand is opened.
- **Platform tabs** on each brand's posts: All platforms, LinkedIn, Facebook, Instagram, X and TikTok, with counts and a green dot when connected. They combine with the status tabs. "Approve all drafts" and "Schedule all" act on the posts shown.
- **Our marketing** shows each agent with its own job title and description.
- Clearer AI messages when the AI service cannot be reached or is busy.
