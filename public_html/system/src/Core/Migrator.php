<?php
declare(strict_types=1);

namespace App\Core;

use PDO;

/**
 * Creates and upgrades the database schema. Safe to run more than once.
 * Add new steps to migrations() with the next version number.
 */
final class Migrator
{
    public const LATEST = 19;

    /** Run new migrations automatically after an upload of a newer version. */
    public static function upgradeIfNeeded(): void
    {
        try {
            if ((int) Settings::get('schema_version', '0') < self::LATEST) {
                self::run(DB::pdo(), DB::driver());
                Settings::flush();
            }
        } catch (\Throwable $e) {
            Log::error('Database upgrade failed: ' . $e->getMessage());
        }
    }

    public static function run(PDO $pdo, string $driver): int
    {
        $isMysql = $driver !== 'sqlite';
        $pk = $isMysql ? 'INT UNSIGNED AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT';
        $fk = $isMysql ? 'INT UNSIGNED' : 'INTEGER';
        $tail = $isMysql ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci' : '';

        $pdo->exec("CREATE TABLE IF NOT EXISTS settings (
            `key` VARCHAR(100) NOT NULL PRIMARY KEY,
            `value` TEXT NULL
        )$tail");

        $current = (int) ($pdo->query("SELECT `value` FROM settings WHERE `key` = 'schema_version'")->fetchColumn() ?: 0);

        $migrations = [
            1 => [
                "CREATE TABLE IF NOT EXISTS users (
                    id $pk,
                    name VARCHAR(120) NOT NULL,
                    email VARCHAR(190) NOT NULL UNIQUE,
                    password_hash VARCHAR(255) NOT NULL,
                    last_login_at DATETIME NULL,
                    created_at DATETIME NOT NULL
                )$tail",
                "CREATE TABLE IF NOT EXISTS leads (
                    id $pk,
                    type VARCHAR(20) NOT NULL DEFAULT 'booking',
                    status VARCHAR(20) NOT NULL DEFAULT 'new',
                    name VARCHAR(150) NOT NULL,
                    email VARCHAR(190) NOT NULL,
                    phone VARCHAR(50) NULL,
                    company VARCHAR(190) NULL,
                    website VARCHAR(255) NULL,
                    industry VARCHAR(80) NULL,
                    team_size VARCHAR(40) NULL,
                    agents_interest VARCHAR(255) NULL,
                    message TEXT NULL,
                    preferred_date DATE NULL,
                    preferred_time VARCHAR(40) NULL,
                    roi_data TEXT NULL,
                    source_page VARCHAR(255) NULL,
                    utm_source VARCHAR(100) NULL,
                    utm_medium VARCHAR(100) NULL,
                    utm_campaign VARCHAR(100) NULL,
                    consent_marketing TINYINT NOT NULL DEFAULT 0,
                    ip VARCHAR(45) NULL,
                    user_agent VARCHAR(255) NULL,
                    created_at DATETIME NOT NULL,
                    updated_at DATETIME NOT NULL
                )$tail",
                "CREATE INDEX idx_leads_status ON leads (status)",
                "CREATE INDEX idx_leads_created ON leads (created_at)",
                "CREATE TABLE IF NOT EXISTS lead_notes (
                    id $pk,
                    lead_id $fk NOT NULL,
                    user_id $fk NULL,
                    body TEXT NOT NULL,
                    created_at DATETIME NOT NULL
                )$tail",
                "CREATE INDEX idx_notes_lead ON lead_notes (lead_id)",
                "CREATE TABLE IF NOT EXISTS rate_limits (
                    id $pk,
                    bucket VARCHAR(190) NOT NULL,
                    created_at DATETIME NOT NULL
                )$tail",
                "CREATE INDEX idx_rate_bucket ON rate_limits (bucket, created_at)",
            ],
            2 => [
                "CREATE TABLE IF NOT EXISTS agents (
                    id $pk,
                    slug VARCHAR(80) NOT NULL UNIQUE,
                    name VARCHAR(80) NOT NULL,
                    role VARCHAR(120) NOT NULL,
                    kind VARCHAR(30) NOT NULL DEFAULT 'service',
                    hue VARCHAR(10) NOT NULL DEFAULT 'violet',
                    line VARCHAR(255) NOT NULL DEFAULT '',
                    summary TEXT NULL,
                    handles TEXT NULL,
                    approval TEXT NULL,
                    connects TEXT NULL,
                    day TEXT NULL,
                    instructions TEXT NULL,
                    status VARCHAR(20) NOT NULL DEFAULT 'draft',
                    sort INT NOT NULL DEFAULT 0,
                    created_at DATETIME NOT NULL,
                    updated_at DATETIME NOT NULL
                )$tail",
                "CREATE TABLE IF NOT EXISTS plans (
                    id $pk,
                    agent_id $fk NOT NULL,
                    name VARCHAR(80) NOT NULL,
                    description VARCHAR(255) NULL,
                    price_monthly INT NOT NULL DEFAULT 0,
                    price_yearly INT NOT NULL DEFAULT 0,
                    setup_fee INT NOT NULL DEFAULT 0,
                    currency VARCHAR(3) NOT NULL DEFAULT 'gbp',
                    features TEXT NULL,
                    limits TEXT NULL,
                    trial_days INT NOT NULL DEFAULT 0,
                    featured TINYINT NOT NULL DEFAULT 0,
                    status VARCHAR(20) NOT NULL DEFAULT 'active',
                    sort INT NOT NULL DEFAULT 0,
                    stripe_mode VARCHAR(4) NULL,
                    stripe_product_id VARCHAR(80) NULL,
                    stripe_price_monthly VARCHAR(80) NULL,
                    stripe_amount_monthly INT NULL,
                    stripe_price_yearly VARCHAR(80) NULL,
                    stripe_amount_yearly INT NULL,
                    stripe_price_setup VARCHAR(80) NULL,
                    stripe_amount_setup INT NULL,
                    synced_at DATETIME NULL,
                    sync_error VARCHAR(255) NULL,
                    created_at DATETIME NOT NULL,
                    updated_at DATETIME NOT NULL
                )$tail",
                "CREATE INDEX idx_plans_agent ON plans (agent_id)",
                "CREATE TABLE IF NOT EXISTS customers (
                    id $pk,
                    name VARCHAR(150) NOT NULL,
                    email VARCHAR(190) NOT NULL UNIQUE,
                    password_hash VARCHAR(255) NOT NULL,
                    company VARCHAR(190) NULL,
                    stripe_customer_id VARCHAR(80) NULL,
                    stripe_mode VARCHAR(4) NULL,
                    last_login_at DATETIME NULL,
                    created_at DATETIME NOT NULL,
                    updated_at DATETIME NOT NULL
                )$tail",
                "CREATE TABLE IF NOT EXISTS subscriptions (
                    id $pk,
                    customer_id $fk NOT NULL,
                    plan_id $fk NULL,
                    agent_id $fk NULL,
                    stripe_subscription_id VARCHAR(80) NOT NULL UNIQUE,
                    stripe_price_id VARCHAR(80) NULL,
                    billing_interval VARCHAR(10) NULL,
                    status VARCHAR(30) NOT NULL,
                    current_period_end DATETIME NULL,
                    cancel_at_period_end TINYINT NOT NULL DEFAULT 0,
                    created_at DATETIME NOT NULL,
                    updated_at DATETIME NOT NULL
                )$tail",
                "CREATE INDEX idx_subs_customer ON subscriptions (customer_id)",
                "CREATE TABLE IF NOT EXISTS payments (
                    id $pk,
                    customer_id $fk NULL,
                    stripe_invoice_id VARCHAR(80) NOT NULL UNIQUE,
                    amount INT NOT NULL DEFAULT 0,
                    currency VARCHAR(3) NOT NULL DEFAULT 'gbp',
                    status VARCHAR(20) NOT NULL,
                    description VARCHAR(255) NULL,
                    invoice_url VARCHAR(500) NULL,
                    created_at DATETIME NOT NULL
                )$tail",
                "CREATE TABLE IF NOT EXISTS webhook_events (
                    id $pk,
                    stripe_event_id VARCHAR(80) NOT NULL UNIQUE,
                    type VARCHAR(80) NOT NULL,
                    created_at DATETIME NOT NULL
                )$tail",
                "CREATE TABLE IF NOT EXISTS password_resets (
                    id $pk,
                    customer_id $fk NOT NULL,
                    token_hash VARCHAR(64) NOT NULL,
                    created_at DATETIME NOT NULL
                )$tail",
                "CREATE TABLE IF NOT EXISTS brands (
                    id $pk,
                    owner_type VARCHAR(10) NOT NULL,
                    owner_id $fk NOT NULL,
                    agent_id $fk NULL,
                    name VARCHAR(150) NOT NULL,
                    website VARCHAR(255) NULL,
                    industry VARCHAR(120) NULL,
                    location VARCHAR(120) NULL,
                    audience TEXT NULL,
                    services TEXT NULL,
                    voice TEXT NULL,
                    avoid TEXT NULL,
                    platforms VARCHAR(255) NULL,
                    posts_per_week INT NOT NULL DEFAULT 5,
                    webhook_url VARCHAR(500) NULL,
                    created_at DATETIME NOT NULL,
                    updated_at DATETIME NOT NULL
                )$tail",
                "CREATE INDEX idx_brands_owner ON brands (owner_type, owner_id)",
                "CREATE TABLE IF NOT EXISTS posts (
                    id $pk,
                    brand_id $fk NOT NULL,
                    platform VARCHAR(30) NOT NULL,
                    topic VARCHAR(255) NULL,
                    content TEXT NOT NULL,
                    hashtags VARCHAR(500) NULL,
                    image_idea TEXT NULL,
                    status VARCHAR(20) NOT NULL DEFAULT 'draft',
                    scheduled_for DATETIME NULL,
                    published_at DATETIME NULL,
                    publish_error VARCHAR(255) NULL,
                    created_at DATETIME NOT NULL,
                    updated_at DATETIME NOT NULL
                )$tail",
                "CREATE INDEX idx_posts_brand ON posts (brand_id, status)",
                "CREATE TABLE IF NOT EXISTS usage_counters (
                    id $pk,
                    owner_key VARCHAR(60) NOT NULL,
                    metric VARCHAR(40) NOT NULL,
                    period VARCHAR(7) NOT NULL,
                    amount INT NOT NULL DEFAULT 0
                )$tail",
                "CREATE UNIQUE INDEX idx_usage ON usage_counters (owner_key, metric, period)",
                "CREATE TABLE IF NOT EXISTS prospects (
                    id $pk,
                    company_number VARCHAR(20) NOT NULL UNIQUE,
                    company_name VARCHAR(190) NOT NULL,
                    company_type VARCHAR(60) NULL,
                    incorporated_on DATE NULL,
                    sic_codes VARCHAR(120) NULL,
                    address VARCHAR(255) NULL,
                    postcode VARCHAR(12) NULL,
                    officers TEXT NULL,
                    fit_score INT NULL,
                    fit_reason VARCHAR(255) NULL,
                    outreach TEXT NULL,
                    status VARCHAR(20) NOT NULL DEFAULT 'new',
                    search_label VARCHAR(120) NULL,
                    created_at DATETIME NOT NULL,
                    updated_at DATETIME NOT NULL
                )$tail",
                [self::class, 'seedAgents'],
            ],
            3 => [
                // Brand renamed to "British AI Agents".
                "UPDATE settings SET `value` = 'British AI Agents' WHERE `key` = 'company_name' AND `value` = 'British AI Agent'",
                "UPDATE settings SET `value` = 'Connected' WHERE `key` = 'stripe_account_name' AND `value` = 'British AI Agent'",
            ],
            4 => [
                // Autopilot: agents that work on a schedule.
                "ALTER TABLE brands ADD COLUMN autopilot TINYINT NOT NULL DEFAULT 0",
                "ALTER TABLE brands ADD COLUMN autopilot_day TINYINT NOT NULL DEFAULT 1",
                "ALTER TABLE brands ADD COLUMN auto_schedule TINYINT NOT NULL DEFAULT 0",
                "ALTER TABLE brands ADD COLUMN themes TEXT NULL",
                "ALTER TABLE brands ADD COLUMN last_autopilot_at DATETIME NULL",
                "ALTER TABLE brands ADD COLUMN autopilot_error VARCHAR(255) NULL",
            ],
            5 => [
                // Inbox engine: Ella, the Email Manager.
                "CREATE TABLE IF NOT EXISTS mailboxes (
                    id $pk,
                    owner_type VARCHAR(10) NOT NULL,
                    owner_id $fk NOT NULL,
                    agent_id $fk NOT NULL,
                    label VARCHAR(120) NOT NULL,
                    email VARCHAR(190) NOT NULL,
                    from_name VARCHAR(120) NULL,
                    imap_host VARCHAR(190) NOT NULL,
                    imap_port INT NOT NULL DEFAULT 993,
                    imap_enc VARCHAR(4) NOT NULL DEFAULT 'ssl',
                    smtp_host VARCHAR(190) NOT NULL,
                    smtp_port INT NOT NULL DEFAULT 465,
                    smtp_enc VARCHAR(4) NOT NULL DEFAULT 'ssl',
                    username VARCHAR(190) NOT NULL,
                    password TEXT NOT NULL,
                    about TEXT NULL,
                    tone TEXT NULL,
                    rules TEXT NULL,
                    signature TEXT NULL,
                    auto_send TINYINT NOT NULL DEFAULT 0,
                    save_drafts TINYINT NOT NULL DEFAULT 0,
                    digest TINYINT NOT NULL DEFAULT 1,
                    active TINYINT NOT NULL DEFAULT 1,
                    drafts_folder VARCHAR(190) NULL,
                    uidvalidity BIGINT NOT NULL DEFAULT 0,
                    last_uid BIGINT NOT NULL DEFAULT 0,
                    last_sync_at DATETIME NULL,
                    last_digest_at DATE NULL,
                    sync_error VARCHAR(255) NULL,
                    created_at DATETIME NOT NULL,
                    updated_at DATETIME NOT NULL
                )$tail",
                "CREATE TABLE IF NOT EXISTS emails (
                    id $pk,
                    mailbox_id $fk NOT NULL,
                    uid BIGINT NOT NULL,
                    message_id VARCHAR(255) NULL,
                    refs TEXT NULL,
                    from_name VARCHAR(190) NULL,
                    from_email VARCHAR(190) NULL,
                    reply_to VARCHAR(190) NULL,
                    subject VARCHAR(500) NULL,
                    body TEXT NULL,
                    received_at DATETIME NULL,
                    automated TINYINT NOT NULL DEFAULT 0,
                    category VARCHAR(30) NULL,
                    priority VARCHAR(10) NULL,
                    needs_reply TINYINT NOT NULL DEFAULT 0,
                    summary VARCHAR(500) NULL,
                    draft TEXT NULL,
                    status VARCHAR(20) NOT NULL DEFAULT 'new',
                    replied_at DATETIME NULL,
                    error VARCHAR(255) NULL,
                    created_at DATETIME NOT NULL
                )$tail",
                "CREATE UNIQUE INDEX idx_emails_uid ON emails (mailbox_id, uid)",
                "CREATE INDEX idx_emails_status ON emails (mailbox_id, status)",
                "CREATE TABLE IF NOT EXISTS chasers (
                    id $pk,
                    mailbox_id $fk NOT NULL,
                    name VARCHAR(150) NOT NULL,
                    email VARCHAR(190) NOT NULL,
                    request TEXT NOT NULL,
                    cadence_days INT NOT NULL DEFAULT 4,
                    max_reminders INT NOT NULL DEFAULT 4,
                    sent_count INT NOT NULL DEFAULT 0,
                    last_sent_at DATETIME NULL,
                    next_at DATETIME NULL,
                    status VARCHAR(20) NOT NULL DEFAULT 'active',
                    last_message TEXT NULL,
                    error VARCHAR(255) NULL,
                    created_at DATETIME NOT NULL,
                    updated_at DATETIME NOT NULL
                )$tail",
                "CREATE INDEX idx_chasers_due ON chasers (status, next_at)",
                [self::class, 'seedElla'],
            ],
            6 => [
                // Free access and invitations: invite links last longer than reset links.
                "ALTER TABLE password_resets ADD COLUMN expires_at DATETIME NULL",
            ],
            7 => [
                // Direct social posting, branded images, agent chat, email labels and custom agents.
                "ALTER TABLE brands ADD COLUMN brand_color VARCHAR(7) NULL",
                "ALTER TABLE brands ADD COLUMN images TINYINT NOT NULL DEFAULT 1",
                "ALTER TABLE posts ADD COLUMN headline VARCHAR(160) NULL",
                "ALTER TABLE posts ADD COLUMN image_path VARCHAR(255) NULL",
                "ALTER TABLE posts ADD COLUMN external_url VARCHAR(500) NULL",
                "CREATE TABLE IF NOT EXISTS social_accounts (
                    id $pk,
                    brand_id $fk NOT NULL,
                    platform VARCHAR(20) NOT NULL,
                    account_id VARCHAR(190) NOT NULL,
                    name VARCHAR(190) NULL,
                    token TEXT NOT NULL,
                    refresh_token TEXT NULL,
                    expires_at DATETIME NULL,
                    meta TEXT NULL,
                    error VARCHAR(255) NULL,
                    created_at DATETIME NOT NULL,
                    updated_at DATETIME NOT NULL
                )$tail",
                "CREATE INDEX idx_social_brand ON social_accounts (brand_id, platform)",
                "ALTER TABLE mailboxes ADD COLUMN labels TEXT NULL",
                "ALTER TABLE mailboxes ADD COLUMN label_mode VARCHAR(10) NOT NULL DEFAULT 'auto'",
                "ALTER TABLE emails ADD COLUMN labels VARCHAR(500) NULL",
                "CREATE TABLE IF NOT EXISTS agent_notes (
                    id $pk,
                    owner_type VARCHAR(10) NOT NULL,
                    owner_id $fk NOT NULL,
                    agent_id $fk NOT NULL,
                    target_type VARCHAR(20) NOT NULL,
                    target_id $fk NOT NULL,
                    role VARCHAR(10) NOT NULL,
                    message TEXT NOT NULL,
                    changes TEXT NULL,
                    before_state TEXT NULL,
                    undone TINYINT NOT NULL DEFAULT 0,
                    created_at DATETIME NOT NULL
                )$tail",
                "CREATE INDEX idx_notes_target ON agent_notes (target_type, target_id)",
                "ALTER TABLE agents ADD COLUMN knowledge TEXT NULL",
                "CREATE TABLE IF NOT EXISTS chats (
                    id $pk,
                    owner_type VARCHAR(10) NOT NULL,
                    owner_id $fk NOT NULL,
                    agent_id $fk NOT NULL,
                    title VARCHAR(190) NOT NULL,
                    created_at DATETIME NOT NULL,
                    updated_at DATETIME NOT NULL
                )$tail",
                "CREATE TABLE IF NOT EXISTS chat_messages (
                    id $pk,
                    chat_id $fk NOT NULL,
                    role VARCHAR(10) NOT NULL,
                    content TEXT NOT NULL,
                    created_at DATETIME NOT NULL
                )$tail",
                "CREATE INDEX idx_chatmsg ON chat_messages (chat_id)",
                "CREATE TABLE IF NOT EXISTS agent_tasks (
                    id $pk,
                    owner_type VARCHAR(10) NOT NULL,
                    owner_id $fk NOT NULL,
                    agent_id $fk NOT NULL,
                    title VARCHAR(190) NOT NULL,
                    prompt TEXT NOT NULL,
                    cadence VARCHAR(10) NOT NULL DEFAULT 'weekly',
                    day TINYINT NOT NULL DEFAULT 1,
                    hour TINYINT NOT NULL DEFAULT 8,
                    email_to VARCHAR(190) NULL,
                    next_at DATETIME NOT NULL,
                    last_at DATETIME NULL,
                    last_result TEXT NULL,
                    error VARCHAR(255) NULL,
                    active TINYINT NOT NULL DEFAULT 1,
                    created_at DATETIME NOT NULL,
                    updated_at DATETIME NOT NULL
                )$tail",
            ],
            8 => [
                // Rich agent pages: feature cards, quick facts and questions, editable in admin.
                "ALTER TABLE agents ADD COLUMN details TEXT NULL",
            ],
            9 => [
                // CRM for the marketing agent: researched contacts, quote emails and every interaction.
                "CREATE TABLE IF NOT EXISTS crm_contacts (
                    id $pk,
                    company_name VARCHAR(190) NOT NULL,
                    company_number VARCHAR(20) NULL,
                    company_type VARCHAR(60) NULL,
                    contact_name VARCHAR(150) NULL,
                    contact_role VARCHAR(100) NULL,
                    email VARCHAR(190) NULL,
                    phone VARCHAR(40) NULL,
                    website VARCHAR(255) NULL,
                    linkedin VARCHAR(255) NULL,
                    industry VARCHAR(190) NULL,
                    location VARCHAR(190) NULL,
                    address VARCHAR(255) NULL,
                    source VARCHAR(40) NOT NULL DEFAULT 'manual',
                    stage VARCHAR(20) NOT NULL DEFAULT 'new',
                    score TINYINT NULL,
                    score_reason VARCHAR(255) NULL,
                    need TEXT NULL,
                    research TEXT NULL,
                    channel VARCHAR(10) NULL,
                    draft_subject VARCHAR(255) NULL,
                    draft_body TEXT NULL,
                    opted_out TINYINT NOT NULL DEFAULT 0,
                    next_action VARCHAR(190) NULL,
                    next_action_at DATETIME NULL,
                    last_contacted_at DATETIME NULL,
                    last_reply_at DATETIME NULL,
                    prospect_id $fk NULL,
                    lead_id $fk NULL,
                    error VARCHAR(255) NULL,
                    created_at DATETIME NOT NULL,
                    updated_at DATETIME NOT NULL
                )$tail",
                "CREATE INDEX idx_crm_stage ON crm_contacts (stage)",
                "CREATE INDEX idx_crm_email ON crm_contacts (email)",
                "CREATE TABLE IF NOT EXISTS crm_activities (
                    id $pk,
                    contact_id $fk NOT NULL,
                    type VARCHAR(20) NOT NULL,
                    subject VARCHAR(255) NULL,
                    body TEXT NULL,
                    created_by VARCHAR(120) NULL,
                    created_at DATETIME NOT NULL
                )$tail",
                "CREATE INDEX idx_crm_act ON crm_activities (contact_id)",
            ],
            10 => [
                // Professional post pictures: logo, photos, contact details and a second brand colour.
                "ALTER TABLE brands ADD COLUMN logo_path VARCHAR(255) NULL",
                "ALTER TABLE brands ADD COLUMN photos TEXT NULL",
                "ALTER TABLE brands ADD COLUMN phone VARCHAR(40) NULL",
                "ALTER TABLE brands ADD COLUMN email VARCHAR(190) NULL",
                "ALTER TABLE brands ADD COLUMN tagline VARCHAR(120) NULL",
                "ALTER TABLE brands ADD COLUMN accent_color VARCHAR(7) NULL",
                "ALTER TABLE brands ADD COLUMN image_style VARCHAR(10) NOT NULL DEFAULT 'mixed'",
                "ALTER TABLE brands ADD COLUMN contact_in_text TINYINT NOT NULL DEFAULT 1",
                "ALTER TABLE posts ADD COLUMN subline VARCHAR(200) NULL",
                "ALTER TABLE posts ADD COLUMN points VARCHAR(500) NULL",
            ],
            11 => [
                // Oliver for customers: daily researched leads by email, sent on to BritishCRM when connected.
                "CREATE TABLE IF NOT EXISTS lead_finders (
                    id $pk,
                    owner_type VARCHAR(20) NOT NULL,
                    owner_id $fk NOT NULL DEFAULT 0,
                    agent_id $fk NOT NULL,
                    areas VARCHAR(255) NULL,
                    industries VARCHAR(255) NULL,
                    sic_codes VARCHAR(255) NULL,
                    offer TEXT NULL,
                    ideal TEXT NULL,
                    daily INT NOT NULL DEFAULT 10,
                    min_score INT NOT NULL DEFAULT 5,
                    email_to VARCHAR(190) NULL,
                    active TINYINT NOT NULL DEFAULT 1,
                    crm_url VARCHAR(255) NULL,
                    crm_key TEXT NULL,
                    crm_company VARCHAR(190) NULL,
                    crm_status VARCHAR(10) NULL,
                    crm_error VARCHAR(255) NULL,
                    crm_checked_at DATETIME NULL,
                    last_fetch DATE NULL,
                    research_date DATE NULL,
                    research_count INT NOT NULL DEFAULT 0,
                    digest_date DATE NULL,
                    last_error VARCHAR(255) NULL,
                    created_at DATETIME NOT NULL,
                    updated_at DATETIME NOT NULL
                )$tail",
                "CREATE UNIQUE INDEX uq_finder_owner ON lead_finders (owner_type, owner_id, agent_id)",
                "CREATE TABLE IF NOT EXISTS found_leads (
                    id $pk,
                    finder_id $fk NOT NULL,
                    company_number VARCHAR(20) NOT NULL,
                    company_name VARCHAR(190) NOT NULL,
                    company_type VARCHAR(60) NULL,
                    incorporated_on DATE NULL,
                    sic_codes VARCHAR(120) NULL,
                    address VARCHAR(255) NULL,
                    postcode VARCHAR(12) NULL,
                    contact_name VARCHAR(150) NULL,
                    contact_role VARCHAR(100) NULL,
                    website VARCHAR(255) NULL,
                    email VARCHAR(190) NULL,
                    phone VARCHAR(40) NULL,
                    linkedin VARCHAR(255) NULL,
                    industry VARCHAR(190) NULL,
                    summary TEXT NULL,
                    need TEXT NULL,
                    score TINYINT NULL,
                    reason VARCHAR(255) NULL,
                    status VARCHAR(12) NOT NULL DEFAULT 'new',
                    researched_at DATETIME NULL,
                    crm_lead_id VARCHAR(40) NULL,
                    crm_link VARCHAR(255) NULL,
                    pushed_at DATETIME NULL,
                    push_error VARCHAR(255) NULL,
                    error VARCHAR(255) NULL,
                    created_at DATETIME NOT NULL,
                    updated_at DATETIME NOT NULL
                )$tail",
                "CREATE UNIQUE INDEX uq_found_company ON found_leads (finder_id, company_number)",
                "CREATE INDEX idx_found_status ON found_leads (finder_id, status)",
                [self::class, 'upgradeOliver'],
            ],
            12 => [
                // Oliver finds leads you can reach: local businesses from the web, companies with overdue filings,
                // and new companies; leads without contact details are re-checked later.
                "ALTER TABLE lead_finders ADD COLUMN sources VARCHAR(40) NULL",
                "ALTER TABLE lead_finders ADD COLUMN keywords VARCHAR(255) NULL",
                "ALTER TABLE lead_finders ADD COLUMN reachable_only TINYINT NOT NULL DEFAULT 1",
                "ALTER TABLE lead_finders ADD COLUMN attempt_count INT NOT NULL DEFAULT 0",
                "ALTER TABLE lead_finders ADD COLUMN discover_date DATE NULL",
                "ALTER TABLE lead_finders ADD COLUMN discover_count INT NOT NULL DEFAULT 0",
                "ALTER TABLE lead_finders ADD COLUMN discover_cursor INT NOT NULL DEFAULT 0",
                "ALTER TABLE lead_finders ADD COLUMN established_fetch DATE NULL",
                "ALTER TABLE found_leads ADD COLUMN source VARCHAR(12) NOT NULL DEFAULT 'new'",
                "ALTER TABLE found_leads ADD COLUMN trigger_note VARCHAR(255) NULL",
                "ALTER TABLE found_leads ADD COLUMN agent_address TINYINT NOT NULL DEFAULT 0",
                "ALTER TABLE found_leads ADD COLUMN recheck_at DATETIME NULL",
                "ALTER TABLE found_leads ADD COLUMN recheck_count INT NOT NULL DEFAULT 0",
            ],
            13 => [
                // Social media pages found during research.
                "ALTER TABLE found_leads ADD COLUMN facebook VARCHAR(255) NULL",
                "ALTER TABLE found_leads ADD COLUMN instagram VARCHAR(255) NULL",
                "ALTER TABLE found_leads ADD COLUMN x_url VARCHAR(255) NULL",
            ],
            14 => [
                // AI usage per day, feature and model, so costs can be seen and capped.
                "CREATE TABLE IF NOT EXISTS ai_usage (
                    id $pk,
                    day DATE NOT NULL,
                    feature VARCHAR(30) NOT NULL,
                    model VARCHAR(60) NOT NULL,
                    calls INT NOT NULL DEFAULT 0,
                    input_tokens BIGINT NOT NULL DEFAULT 0,
                    output_tokens BIGINT NOT NULL DEFAULT 0,
                    searches INT NOT NULL DEFAULT 0
                )$tail",
                "CREATE UNIQUE INDEX uq_ai_usage ON ai_usage (day, feature, model)",
            ],
            15 => [
                // v2.5: sign in with Google or Microsoft for mailboxes; Isla (WhatsApp), Grace (phone) and Max (calls) go live;
                // Mark, Ray and Scout get their new names.
                "ALTER TABLE mailboxes ADD COLUMN auth_type VARCHAR(12) NOT NULL DEFAULT 'password'",
                "ALTER TABLE mailboxes ADD COLUMN oauth_refresh TEXT NULL",
                "ALTER TABLE mailboxes ADD COLUMN oauth_access TEXT NULL",
                "ALTER TABLE mailboxes ADD COLUMN oauth_expires DATETIME NULL",
                "CREATE TABLE IF NOT EXISTS comm_lines (
                    id $pk,
                    owner_type VARCHAR(10) NOT NULL,
                    owner_id $fk NOT NULL DEFAULT 0,
                    agent_id $fk NOT NULL,
                    channel VARCHAR(10) NOT NULL,
                    provider VARCHAR(10) NOT NULL DEFAULT 'twilio',
                    number VARCHAR(24) NULL,
                    meta_phone_id VARCHAR(40) NULL,
                    meta_token TEXT NULL,
                    business_name VARCHAR(150) NULL,
                    greeting VARCHAR(400) NULL,
                    about TEXT NULL,
                    faqs TEXT NULL,
                    rules TEXT NULL,
                    hours VARCHAR(255) NULL,
                    transfer_number VARCHAR(24) NULL,
                    booking_link VARCHAR(255) NULL,
                    notify_email VARCHAR(190) NULL,
                    voice VARCHAR(40) NULL,
                    active TINYINT NOT NULL DEFAULT 1,
                    record_calls TINYINT NOT NULL DEFAULT 0,
                    last_error VARCHAR(255) NULL,
                    created_at DATETIME NOT NULL,
                    updated_at DATETIME NOT NULL
                )$tail",
                "CREATE UNIQUE INDEX uq_comm_line ON comm_lines (owner_type, owner_id, agent_id)",
                "CREATE INDEX idx_comm_line_number ON comm_lines (number)",
                "CREATE TABLE IF NOT EXISTS conversations (
                    id $pk,
                    line_id $fk NOT NULL,
                    channel VARCHAR(10) NOT NULL,
                    direction VARCHAR(3) NOT NULL DEFAULT 'in',
                    contact VARCHAR(40) NOT NULL,
                    contact_name VARCHAR(150) NULL,
                    status VARCHAR(12) NOT NULL DEFAULT 'open',
                    call_sid VARCHAR(64) NULL,
                    duration INT NOT NULL DEFAULT 0,
                    outcome VARCHAR(20) NULL,
                    summary TEXT NULL,
                    recording_url VARCHAR(255) NULL,
                    campaign_contact_id $fk NULL,
                    turns INT NOT NULL DEFAULT 0,
                    last_in_at DATETIME NULL,
                    last_at DATETIME NOT NULL,
                    notified_at DATETIME NULL,
                    created_at DATETIME NOT NULL
                )$tail",
                "CREATE INDEX idx_conv_line ON conversations (line_id, last_at)",
                "CREATE INDEX idx_conv_sid ON conversations (call_sid)",
                "CREATE TABLE IF NOT EXISTS conv_messages (
                    id $pk,
                    conversation_id $fk NOT NULL,
                    role VARCHAR(6) NOT NULL,
                    body TEXT NULL,
                    media TEXT NULL,
                    sent_by VARCHAR(120) NULL,
                    error VARCHAR(255) NULL,
                    created_at DATETIME NOT NULL
                )$tail",
                "CREATE INDEX idx_convmsg ON conv_messages (conversation_id, id)",
                "CREATE TABLE IF NOT EXISTS call_campaigns (
                    id $pk,
                    line_id $fk NOT NULL,
                    name VARCHAR(150) NOT NULL,
                    goal TEXT NULL,
                    status VARCHAR(10) NOT NULL DEFAULT 'draft',
                    consent TINYINT NOT NULL DEFAULT 0,
                    hours_from VARCHAR(5) NOT NULL DEFAULT '09:30',
                    hours_to VARCHAR(5) NOT NULL DEFAULT '17:30',
                    weekdays_only TINYINT NOT NULL DEFAULT 1,
                    max_attempts INT NOT NULL DEFAULT 2,
                    created_at DATETIME NOT NULL,
                    updated_at DATETIME NOT NULL
                )$tail",
                "CREATE TABLE IF NOT EXISTS campaign_contacts (
                    id $pk,
                    campaign_id $fk NOT NULL,
                    name VARCHAR(150) NULL,
                    phone VARCHAR(24) NOT NULL,
                    notes VARCHAR(500) NULL,
                    status VARCHAR(12) NOT NULL DEFAULT 'pending',
                    attempts INT NOT NULL DEFAULT 0,
                    next_at DATETIME NULL,
                    outcome VARCHAR(20) NULL,
                    summary TEXT NULL,
                    conversation_id $fk NULL,
                    updated_at DATETIME NOT NULL
                )$tail",
                "CREATE INDEX idx_cc_campaign ON campaign_contacts (campaign_id, status)",
                "CREATE TABLE IF NOT EXISTS opt_outs (
                    id $pk,
                    owner_key VARCHAR(20) NOT NULL,
                    phone VARCHAR(24) NOT NULL,
                    created_at DATETIME NOT NULL
                )$tail",
                "CREATE UNIQUE INDEX uq_optout ON opt_outs (owner_key, phone)",
                [self::class, 'upgradeV25'],
            ],
            16 => [
                // v2.6: brand quick set-up and SEO keywords for Mark, admin password reset, Isla becomes Brian.
                "ALTER TABLE brands ADD COLUMN brand_type VARCHAR(10) NOT NULL DEFAULT 'business'",
                "ALTER TABLE brands ADD COLUMN sector VARCHAR(30) NULL",
                "ALTER TABLE brands ADD COLUMN seo_keywords TEXT NULL",
                "CREATE TABLE IF NOT EXISTS admin_resets (
                    id $pk,
                    user_id $fk NOT NULL,
                    token_hash VARCHAR(64) NOT NULL,
                    created_at DATETIME NOT NULL
                )$tail",
                [self::class, 'upgradeV26'],
            ],
            17 => [
                // v2.7: AI credits per customer and agent, pause by our team, stop by the customer.
                "CREATE TABLE IF NOT EXISTS agent_controls (
                    id $pk,
                    owner_type VARCHAR(10) NOT NULL,
                    owner_id $fk NOT NULL,
                    agent_id $fk NOT NULL,
                    monthly_credits INT NULL,
                    admin_paused TINYINT NOT NULL DEFAULT 0,
                    admin_note VARCHAR(255) NULL,
                    owner_paused TINYINT NOT NULL DEFAULT 0,
                    paused_by VARCHAR(150) NULL,
                    paused_at DATETIME NULL,
                    notified_period VARCHAR(7) NULL,
                    notified_level INT NOT NULL DEFAULT 0,
                    updated_at DATETIME NOT NULL
                )$tail",
                "CREATE UNIQUE INDEX uq_agent_controls ON agent_controls (owner_type, owner_id, agent_id)",
                "CREATE TABLE IF NOT EXISTS agent_spend (
                    id $pk,
                    period VARCHAR(7) NOT NULL,
                    owner_type VARCHAR(10) NOT NULL,
                    owner_id $fk NOT NULL,
                    agent_id $fk NOT NULL,
                    calls INT NOT NULL DEFAULT 0,
                    cost DECIMAL(14,6) NOT NULL DEFAULT 0,
                    updated_at DATETIME NOT NULL
                )$tail",
                "CREATE UNIQUE INDEX uq_agent_spend ON agent_spend (period, owner_type, owner_id, agent_id)",
            ],
            18 => [
                // v2.8: Ray chooses which emails to draft, learns the writing style, tracks how drafts are used.
                "ALTER TABLE mailboxes ADD COLUMN draft_categories VARCHAR(255) NOT NULL DEFAULT 'enquiry,client,billing,supplier,internal,other'",
                "ALTER TABLE mailboxes ADD COLUMN draft_priority VARCHAR(10) NOT NULL DEFAULT 'low'",
                "ALTER TABLE mailboxes ADD COLUMN skip_senders TEXT NULL",
                "ALTER TABLE mailboxes ADD COLUMN send_categories VARCHAR(255) NOT NULL DEFAULT 'enquiry'",
                "ALTER TABLE mailboxes ADD COLUMN reply_length VARCHAR(10) NOT NULL DEFAULT 'medium'",
                "ALTER TABLE mailboxes ADD COLUMN voice TEXT NULL",
                "ALTER TABLE mailboxes ADD COLUMN voice_at DATETIME NULL",
                "ALTER TABLE mailboxes ADD COLUMN use_voice TINYINT NOT NULL DEFAULT 1",
                "ALTER TABLE emails ADD COLUMN draft_ray TEXT NULL",
                "ALTER TABLE emails ADD COLUMN rewrites INT NOT NULL DEFAULT 0",
                "ALTER TABLE emails ADD COLUMN outcome VARCHAR(12) NULL",
                "ALTER TABLE emails ADD COLUMN confidence INT NULL",
                "ALTER TABLE emails ADD COLUMN draft_note VARCHAR(255) NULL",
                // Agents added by our team: an agreed monthly price when billed outside Stripe.
                "ALTER TABLE subscriptions ADD COLUMN custom_price INT NULL",
                "ALTER TABLE subscriptions ADD COLUMN admin_note VARCHAR(255) NULL",
            ],
            19 => [
                // v2.9: pictures, logos, photos and WhatsApp files kept in the database; ten premium poster templates.
                "CREATE TABLE IF NOT EXISTS media (
                    id $pk,
                    brand_id $fk NULL,
                    ref_id $fk NULL,
                    kind VARCHAR(20) NOT NULL,
                    name VARCHAR(120) NULL,
                    mime VARCHAR(100) NOT NULL,
                    size INT NOT NULL DEFAULT 0,
                    access_key VARCHAR(16) NOT NULL,
                    is_public TINYINT NOT NULL DEFAULT 1,
                    data LONGTEXT NOT NULL,
                    created_at DATETIME NOT NULL
                )$tail",
                "CREATE INDEX idx_media_ref ON media (kind, ref_id)",
                "ALTER TABLE posts ADD COLUMN template VARCHAR(12) NULL",
                "ALTER TABLE posts ADD COLUMN accent VARCHAR(120) NULL",
                "ALTER TABLE posts ADD COLUMN cta VARCHAR(40) NULL",
                "ALTER TABLE posts ADD COLUMN photo_path VARCHAR(255) NULL",
                "ALTER TABLE brands ADD COLUMN template VARCHAR(12) NOT NULL DEFAULT 'rotate'",
                [self::class, 'upgradeV29'],
            ],
        ];

        foreach ($migrations as $version => $statements) {
            if ($version <= $current) {
                continue;
            }
            foreach ($statements as $sql) {
                if (is_array($sql)) {
                    $sql($pdo, $isMysql);
                    continue;
                }
                try {
                    $pdo->exec($sql);
                } catch (\PDOException $e) {
                    // Index may already exist on a re-run; anything else is a real error.
                    $m = strtolower($e->getMessage());
                    if (!str_contains($m, 'exist') && !str_contains($m, 'duplicate')) {
                        throw $e;
                    }
                }
            }
            $current = $version;
            $sql = $isMysql
                ? "INSERT INTO settings (`key`, `value`) VALUES ('schema_version', ?) ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)"
                : "INSERT OR REPLACE INTO settings (`key`, `value`) VALUES ('schema_version', ?)";
            $pdo->prepare($sql)->execute([(string) $version]);
        }

        return $current;
    }



    /** Version 16: the WhatsApp agent Isla is now Brian (only if the admin has not renamed her). */
    /**
     * Version 19: copy pictures saved as files into the database, so a fresh upload of the website folder never
     * loses them. Posts not yet published get a new poster in the new style (drawn a few at a time).
     */
    public static function upgradeV29(PDO $pdo, bool $isMysql): void
    {
        @set_time_limit(300);
        foreach ($pdo->query('SELECT id, logo_path, photos FROM brands')->fetchAll(PDO::FETCH_ASSOC) as $b) {
            try {
                $logo = $b['logo_path'] ? \App\Services\Media::adopt($b['logo_path'], 'logo', (int) $b['id']) : null;
                $photos = [];
                foreach (json_decode((string) $b['photos'], true) ?: [] as $ph) {
                    if ($new = \App\Services\Media::adopt($ph, 'photo', (int) $b['id'])) {
                        $photos[] = $new;
                    }
                }
                $pdo->prepare('UPDATE brands SET logo_path = ?, photos = ? WHERE id = ?')->execute([$logo, $photos ? json_encode($photos) : null, $b['id']]);
            } catch (\Throwable $e) {
                \App\Core\Log::error('Moving brand ' . $b['id'] . ' pictures: ' . $e->getMessage());
            }
        }
        $posts = $pdo->query("SELECT id, brand_id, image_path, status FROM posts WHERE image_path IS NOT NULL AND image_path NOT LIKE 'media/db/%'")->fetchAll(PDO::FETCH_ASSOC);
        foreach ($posts as $p) {
            try {
                if (in_array($p['status'], ['draft', 'approved', 'scheduled'], true)) {
                    $new = 'redraw'; // drawn again in the new style
                } else {
                    $new = \App\Services\Media::adopt($p['image_path'], 'post', (int) $p['brand_id']);
                }
                $pdo->prepare('UPDATE posts SET image_path = ? WHERE id = ?')->execute([$new, $p['id']]);
            } catch (\Throwable $e) {
                \App\Core\Log::error('Moving post ' . $p['id'] . ' picture: ' . $e->getMessage());
            }
        }
        // Files customers sent on WhatsApp.
        foreach (glob(BASE_PATH . '/storage/comms/*/*') ?: [] as $f) {
            try {
                $conv = (int) basename(dirname($f));
                $name = basename($f);
                $has = $pdo->prepare("SELECT COUNT(*) FROM media WHERE kind = 'comms' AND ref_id = ? AND name = ?");
                $has->execute([$conv, $name]);
                if ($conv && !(int) $has->fetchColumn() && filesize($f) <= 12 * 1024 * 1024) {
                    \App\Services\Media::put((string) file_get_contents($f), @mime_content_type($f) ?: 'application/octet-stream', 'comms', 0, false, $conv, $name);
                }
            } catch (\Throwable $e) {
                \App\Core\Log::error('Moving a WhatsApp file: ' . $e->getMessage());
            }
        }
    }

    public static function upgradeV26(PDO $pdo, bool $isMysql): void
    {
        $st = $pdo->prepare("SELECT id FROM agents WHERE slug = 'isla' AND name = 'Isla'");
        $st->execute();
        $id = $st->fetchColumn();
        if (!$id) {
            return;
        }
        $taken = $pdo->prepare("SELECT COUNT(*) FROM agents WHERE slug = 'brian'");
        $taken->execute();
        $slug = (int) $taken->fetchColumn() ? 'isla' : 'brian';
        $c = (require BASE_PATH . '/src/Content/agents.php')['brian'];
        $pdo->prepare('UPDATE agents SET slug = ?, name = ?, role = ?, line = ?, summary = ?, handles = ?, approval = ?, connects = ?, day = ?, updated_at = ? WHERE id = ?')
            ->execute([$slug, $c['name'], $c['role'], $c['line'], $c['summary'], json_encode($c['handles']), $c['approval'], json_encode($c['connects']), json_encode($c['day']), date('Y-m-d H:i:s'), $id]);
        if ($slug === 'brian') {
            $pdo->prepare($isMysql ? 'INSERT INTO settings (`key`, `value`) VALUES (?, ?) ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)' : 'INSERT OR REPLACE INTO settings (`key`, `value`) VALUES (?, ?)')
                ->execute(['slug_moved_isla', 'brian']);
        }
    }

    /**
     * Version 15: new names (Ava → Mark, Ella → Ray, Oliver → Scout), and Isla, Grace and Max as working agents.
     * Only agents still using the original name are renamed, so changes made in Admin > Agents are kept.
     */
    public static function upgradeV25(PDO $pdo, bool $isMysql): void
    {
        $now = date('Y-m-d H:i:s');
        $pron = function (string $t): string {
            $t = (string) preg_replace('/\bher (settings|voice|own|team|rules)\b/', 'his $1', $t);
            $t = (string) preg_replace(['/\bShe\b/', '/\bshe\b/', '/\bherself\b/', '/\bHer\b/', '/\bher\b/'], ['He', 'he', 'himself', 'His', 'him'], $t);
            return $t;
        };
        $renames = [['ava', 'mark', 'Ava', 'Mark', null, true], ['ella', 'ray', 'Ella', 'Ray', null, true], ['oliver', 'scout', 'Oliver', 'Scout', 'Lead Manager', false]];
        foreach ($renames as [$old, $new, $oldName, $newName, $role, $he]) {
            $st = $pdo->prepare('SELECT * FROM agents WHERE slug = ?');
            $st->execute([$old]);
            $a = $st->fetch(PDO::FETCH_ASSOC);
            if (!$a || $a['name'] !== $oldName) {
                continue;
            }
            $taken = $pdo->prepare('SELECT COUNT(*) FROM agents WHERE slug = ?');
            $taken->execute([$new]);
            $slug = (int) $taken->fetchColumn() > 0 ? $old : $new;
            $set = ['slug' => $slug, 'name' => $newName, 'updated_at' => $now];
            if ($role) {
                $set['role'] = $role;
            }
            foreach (['line', 'summary', 'handles', 'approval', 'connects', 'day', 'instructions'] as $f) {
                $t = (string) preg_replace('/\b' . $oldName . '\b/', $newName, (string) $a[$f]);
                $set[$f] = $he ? $pron($t) : $t;
            }
            $cols = implode(', ', array_map(fn($k) => "$k = ?", array_keys($set)));
            $pdo->prepare("UPDATE agents SET $cols WHERE id = ?")->execute([...array_values($set), $a['id']]);
            if ($slug !== $old) {
                $ins = $pdo->prepare($isMysql ? 'INSERT INTO settings (`key`, `value`) VALUES (?, ?) ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)' : 'INSERT OR REPLACE INTO settings (`key`, `value`) VALUES (?, ?)');
                $ins->execute(['slug_moved_' . $old, $slug]);
            }
        }

        // Ray now signs in with Google and Microsoft.
        $st = $pdo->prepare("SELECT id, connects FROM agents WHERE kind = 'inbox'");
        $st->execute();
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $list = json_decode((string) $r['connects'], true) ?: [];
            if (in_array('Gmail (with an app password)', $list, true)) {
                $list = array_values(array_diff($list, ['Gmail (with an app password)']));
                array_unshift($list, 'Gmail and Google Workspace (sign in with Google)', 'Microsoft 365, Outlook and Hotmail (sign in with Microsoft)');
                $pdo->prepare('UPDATE agents SET connects = ? WHERE id = ?')->execute([json_encode($list), $r['id']]);
            }
        }

        // Only agents that work are shown: Arthur, Freya and Theo are hidden (kept, not deleted).
        $pdo->prepare("UPDATE agents SET status = 'draft', updated_at = ? WHERE slug IN ('arthur', 'freya', 'theo') AND kind = 'service'")->execute([$now]);
        // Luca, the AI Bookkeeper, has his own site: his page links there.
        $st = $pdo->prepare('SELECT COUNT(*) FROM agents WHERE slug = ?');
        $st->execute(['luca']);
        if ((int) $st->fetchColumn() === 0) {
            $l = (require BASE_PATH . '/src/Content/agents.php')['luca'];
            $pdo->prepare("INSERT INTO agents (slug, name, role, kind, hue, line, summary, handles, approval, connects, day, instructions, status, sort, created_at, updated_at)
                VALUES ('luca', ?, ?, 'external', ?, ?, ?, ?, ?, ?, ?, '', 'published', 1, ?, ?)")
                ->execute([$l['name'], $l['role'], $l['hue'], $l['line'], $l['summary'], json_encode($l['handles']), $l['approval'], json_encode($l['connects']), json_encode($l['day']), $now, $now]);
        } else {
            $pdo->prepare("UPDATE agents SET kind = 'external', status = 'published', sort = 1 WHERE slug = 'luca' AND kind IN ('service', 'external')")->execute();
        }

        // Isla, Grace and Max: working agents with their own workspace and plans.
        $content = require BASE_PATH . '/src/Content/agents.php';
        $hasIsla = $pdo->prepare("SELECT COUNT(*) FROM agents WHERE slug = 'isla'");
        $hasIsla->execute();
        $wa = (int) $hasIsla->fetchColumn() ? 'isla' : 'brian'; // new installs start with Brian
        $live = [$wa => 'whatsapp', 'grace' => 'receptionist', 'max' => 'call_centre'];
        $content['isla'] ??= $content['brian'] ?? [];
        $plans = [
            'isla' => [['Starter', 'One WhatsApp number for a small business.', 9900, 99000, 7, 0, ['1 WhatsApp number', 'Up to 500 replies a month', 'Document collection', 'Hand-over to your team', 'Email alerts'], ['lines' => 1, 'messages_per_month' => 500]],
                ['Business', 'For busy teams answering lots of customers.', 19900, 199000, 7, 1, ['1 WhatsApp number', 'Up to 2,500 replies a month', 'Everything in Starter', 'Priority support'], ['lines' => 1, 'messages_per_month' => 2500]]],
            'grace' => [['Starter', 'Phone cover for a small office.', 14900, 149000, 7, 0, ['A UK phone number', '300 call minutes a month', 'Booking link by text', 'Call summaries by email', 'Puts urgent calls through'], ['lines' => 1, 'minutes_per_month' => 300]],
                ['Business', 'For busy front desks.', 29900, 299000, 7, 1, ['A UK phone number', '1,000 call minutes a month', 'Everything in Starter', 'Call recordings (optional)'], ['lines' => 1, 'minutes_per_month' => 1000]]],
            'max' => [['Starter', 'Follow-ups and reminders for a small team.', 19900, 199000, 0, 0, ['A UK phone number', '500 call minutes a month', 'Upload call lists', 'Outcome and summary for every call', 'Do-not-call list'], ['lines' => 1, 'minutes_per_month' => 500]],
                ['Business', 'For teams calling every day.', 39900, 399000, 0, 1, ['A UK phone number', '2,000 call minutes a month', 'Everything in Starter', 'Overflow answering'], ['lines' => 1, 'minutes_per_month' => 2000]]],
        ];
        $plans['brian'] = $plans['isla'];
        foreach ($live as $key => $kind) {
            $c = $content[$key];
            $slug = $key;
            $st = $pdo->prepare('SELECT id, kind FROM agents WHERE slug = ?');
            $st->execute([$slug]);
            $row = $st->fetch(PDO::FETCH_ASSOC);
            if ($row && !in_array($row['kind'], ['service', $kind], true)) {
                // The address is taken by one of your own agents: use another one.
                $slug = $key === 'max' ? 'call-centre' : $key . '-agent';
                $st->execute([$slug]);
                $row = $st->fetch(PDO::FETCH_ASSOC);
            }
            if ($row && $row['kind'] === $kind) {
                continue; // already live
            }
            $fields = [$c['name'], $c['role'], $kind, $c['hue'], $c['line'], $c['summary'], json_encode($c['handles']), $c['approval'], json_encode($c['connects']), json_encode($c['day'])];
            if ($row && $row['kind'] === 'service') {
                $pdo->prepare('UPDATE agents SET name = ?, role = ?, kind = ?, hue = ?, line = ?, summary = ?, handles = ?, approval = ?, connects = ?, day = ?, updated_at = ? WHERE id = ?')
                    ->execute([...$fields, $now, $row['id']]);
                $id = (int) $row['id'];
            } elseif (!$row) {
                $pdo->prepare("INSERT INTO agents (slug, name, role, kind, hue, line, summary, handles, approval, connects, day, instructions, status, sort, created_at, updated_at)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, '', 'published', 35, ?, ?)")->execute([$slug, ...$fields, $now, $now]);
                $id = (int) $pdo->lastInsertId();
            } else {
                continue; // already changed by the admin
            }
            $has = $pdo->prepare('SELECT COUNT(*) FROM plans WHERE agent_id = ?');
            $has->execute([$id]);
            if ((int) $has->fetchColumn() === 0) {
                $pi = $pdo->prepare("INSERT INTO plans (agent_id, name, description, price_monthly, price_yearly, setup_fee, currency, features, limits, trial_days, featured, status, sort, created_at, updated_at)
                    VALUES (?, ?, ?, ?, ?, 0, 'gbp', ?, ?, ?, ?, 'active', ?, ?, ?)");
                foreach ($plans[$key] as $i => [$name, $desc, $m, $y, $trial, $feat, $features, $limits]) {
                    $pi->execute([$id, $name, $desc, $m, $y, json_encode($features), json_encode($limits), $trial, $feat, $i * 10, $now, $now]);
                }
            }
        }
    }

    /** Seed the agent catalogue and the Social Media Manager plans (first install only). */
    /** Version 11: Oliver's new description, and plans so he can be bought (only where none exist). */
    public static function upgradeOliver(PDO $pdo, bool $isMysql): void
    {
        $content = require BASE_PATH . '/src/Content/agents.php';
        $a = $content['scout'] ?? $content['oliver'];
        $row = $pdo->query("SELECT id, summary FROM agents WHERE slug IN ('oliver', 'scout') ORDER BY slug = 'oliver' DESC LIMIT 1")->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            return;
        }
        $now = date('Y-m-d H:i:s');
        if (str_starts_with((string) $row['summary'], 'Oliver monitors public sources')) {
            $pdo->prepare('UPDATE agents SET line = ?, summary = ?, handles = ?, approval = ?, connects = ?, day = ?, updated_at = ? WHERE id = ?')
                ->execute([$a['line'], $a['summary'], json_encode($a['handles']), $a['approval'], json_encode($a['connects']), json_encode($a['day']), $now, $row['id']]);
        }
        $pdo->prepare("UPDATE agents SET kind = 'lead_scout' WHERE id = ? AND kind = 'service'")->execute([$row['id']]);
        $st = $pdo->prepare('SELECT COUNT(*) FROM plans WHERE agent_id = ?');
        $st->execute([$row['id']]);
        if ((int) $st->fetchColumn() > 0) {
            return;
        }
        $plans = [
            ['Starter', 'For a small firm finding customers locally.', 7900, 79000, 0,
                ['Up to 100 researched leads a month', 'Your towns and industries', 'Daily email with the best leads', 'Sends leads to BritishCRM', 'Spreadsheet download'], ['leads_per_month' => 100]],
            ['Growth', 'For firms that want a steady stream of new leads.', 14900, 149000, 1,
                ['Up to 300 researched leads a month', 'Everything in Starter', 'Priority email support'], ['leads_per_month' => 300]],
            ['Pro', 'For sales teams and agencies.', 27900, 279000, 0,
                ['Up to 800 researched leads a month', 'Everything in Growth', 'Help choosing your areas and industries', 'Onboarding call'], ['leads_per_month' => 800]],
        ];
        $pi = $pdo->prepare('INSERT INTO plans (agent_id, name, description, price_monthly, price_yearly, setup_fee, currency, features, limits, trial_days, featured, status, sort, created_at, updated_at)
            VALUES (?, ?, ?, ?, ?, 0, ?, ?, ?, 7, ?, ?, ?, ?, ?)');
        $sort = 0;
        foreach ($plans as [$name, $desc, $m, $y, $featured, $features, $limits]) {
            $pi->execute([$row['id'], $name, $desc, $m, $y, 'gbp', json_encode($features), json_encode($limits), $featured, 'active', $sort += 10, $now, $now]);
        }
    }

    public static function seedAgents(PDO $pdo, bool $isMysql): void
    {
        if ((int) $pdo->query('SELECT COUNT(*) FROM agents')->fetchColumn() > 0) {
            return;
        }
        $now = date('Y-m-d H:i:s');
        $catalogue = require BASE_PATH . '/src/Content/agents.php';
        $kinds = ['mark' => 'social_media', 'scout' => 'lead_scout', 'ava' => 'social_media', 'oliver' => 'lead_scout', 'luca' => 'external'];
        $sort = 0;
        $ins = $pdo->prepare('INSERT INTO agents (slug, name, role, kind, hue, line, summary, handles, approval, connects, day, instructions, status, sort, created_at, updated_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
        $ids = [];
        foreach ($catalogue as $slug => $a) {
            $ins->execute([
                $slug, $a['name'], $a['role'], $kinds[$slug] ?? 'service', $a['hue'], $a['line'], $a['summary'],
                json_encode($a['handles']), $a['approval'], json_encode($a['connects']), json_encode($a['day']),
                in_array($slug, ['mark', 'ava'], true) ? self::AVA_INSTRUCTIONS : '',
                'published', $sort += 10, $now, $now,
            ]);
            $ids[$slug] = (int) $pdo->lastInsertId();
        }
        $plans = [
            ['Starter', 'For a sole trader or small firm with one brand.', 4900, 49000, 7, 0,
                ['1 brand', '40 AI-written posts a month', 'LinkedIn, Facebook, Instagram and X', 'Approval queue and calendar', 'Auto-publish through Zapier, Make or n8n'],
                ['brands' => 1, 'posts_per_month' => 40]],
            ['Growth', 'For growing firms posting every day.', 9900, 99000, 7, 1,
                ['3 brands', '150 AI-written posts a month', 'All Starter features', 'Weekly content plans', 'Priority email support'],
                ['brands' => 3, 'posts_per_month' => 150]],
            ['Agency', 'For agencies managing several clients.', 19900, 199000, 0, 0,
                ['10 brands', '600 AI-written posts a month', 'All Growth features', 'Client approval workflow', 'Onboarding call'],
                ['brands' => 10, 'posts_per_month' => 600]],
        ];
        $pi = $pdo->prepare('INSERT INTO plans (agent_id, name, description, price_monthly, price_yearly, setup_fee, currency, features, limits, trial_days, featured, status, sort, created_at, updated_at)
            VALUES (?, ?, ?, ?, ?, 0, \'gbp\', ?, ?, ?, ?, \'active\', ?, ?, ?)');
        foreach ($plans as $i => [$name, $desc, $m, $y, $trial, $feat, $features, $limits]) {
            $pi->execute([$ids['mark'] ?? $ids['ava'], $name, $desc, $m, $y, json_encode($features), json_encode($limits), $trial, $feat, $i * 10, $now, $now]);
        }
    }

    public const AVA_INSTRUCTIONS = "You are Mark, a social media manager for UK small businesses and professional firms.\n"
        . "Write in British English with UK spelling. Be specific, practical and warm. No hype, no emojis unless the brand voice asks for them, no exclamation marks in every line.\n"
        . "Every post must give the reader something useful: a tip, a deadline, a clear explanation or a question worth answering.\n"
        . "Never invent statistics, client names, reviews or results. If a fact such as a tax threshold or deadline matters, only use it if you are confident it is correct and current, and keep wording general otherwise.\n"
        . "Never give personalised legal, tax or financial advice; frame content as general information.\n"
        . "Adapt to each platform: LinkedIn 120 to 220 words with short paragraphs; Facebook friendly and 60 to 120 words; Instagram caption 40 to 90 words with a strong first line; X under 260 characters.\n"
        . "End most posts with a soft call to action that fits the brand.";

    /** Add Ella, the Email Manager, with three plans (once). */
    public static function seedElla(PDO $pdo, bool $isMysql): void
    {
        $st = $pdo->prepare('SELECT COUNT(*) FROM agents WHERE slug = ?');
        $st->execute(['ella']);
        if ((int) $st->fetchColumn() > 0) {
            return;
        }
        $now = date('Y-m-d H:i:s');
        $pdo->prepare('INSERT INTO agents (slug, name, role, kind, hue, line, summary, handles, approval, connects, day, instructions, status, sort, created_at, updated_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')->execute([
            'ella', 'Ella', 'Email Manager', 'inbox', 'red',
            'Sorts your inbox, drafts replies in your voice and chases people who have not got back to you.',
            'Connect your mailbox and Ella reads every new email. She sorts it, flags what is urgent, writes a reply in your voice for anything that needs one, and sends you a short summary each morning. Give her a list of people you are waiting on and she sends polite reminders until they reply.',
            json_encode([
                'Sorting new email into enquiries, clients, invoices, suppliers and newsletters',
                'Flagging urgent messages so nothing important waits',
                'Reply drafts in your voice, with your signature',
                'One-click send, or drafts saved straight into your own Drafts folder',
                'Polite reminders to people you are waiting on, until they reply',
                'A morning summary of what came in and what needs you',
            ]),
            'Ella only drafts replies until you choose otherwise. You can let her answer new enquiries automatically, and she never replies to newsletters or automated senders.',
            json_encode(['20i and most business email hosts', 'Gmail (with an app password)', 'Zoho, Fastmail and iCloud Mail', 'Any IMAP and SMTP mailbox']),
            json_encode([
                ['Every 10 minutes', 'Reads new email, sorts it and drafts replies where needed'],
                ['07:00', 'Sends you a summary of what came in and what is urgent'],
                ['Through the day', 'You review, edit and send replies in one click'],
                ['Every few days', 'Sends polite reminders to people you are waiting on'],
                ['When they reply', 'Stops chasing and tells you'],
            ]),
            self::ELLA_INSTRUCTIONS, 'published', 15, $now, $now,
        ]);
        $agentId = (int) $pdo->lastInsertId();
        $plans = [
            ['Solo', 'For one person handling their own inbox.', 7900, 79000, 7, 0,
                ['1 mailbox', 'Up to 500 emails a month', 'Reply drafts and one-click send', 'Chasers and reminders', 'Morning summary'], ['mailboxes' => 1, 'emails_per_month' => 500]],
            ['Team', 'For small firms with shared inboxes.', 14900, 149000, 7, 1,
                ['3 mailboxes', 'Up to 2,000 emails a month', 'Automatic replies to new enquiries (optional)', 'Drafts saved to your own mail app', 'Priority support'], ['mailboxes' => 3, 'emails_per_month' => 2000]],
            ['Business', 'For busy offices and multiple teams.', 24900, 249000, 0, 0,
                ['10 mailboxes', 'Up to 6,000 emails a month', 'Everything in Team', 'Onboarding call'], ['mailboxes' => 10, 'emails_per_month' => 6000]],
        ];
        $pi = $pdo->prepare('INSERT INTO plans (agent_id, name, description, price_monthly, price_yearly, setup_fee, currency, features, limits, trial_days, featured, status, sort, created_at, updated_at)
            VALUES (?, ?, ?, ?, ?, 0, \'gbp\', ?, ?, ?, ?, \'active\', ?, ?, ?)');
        foreach ($plans as $i => [$name, $desc, $m, $y, $trial, $feat, $features, $limits]) {
            $pi->execute([$agentId, $name, $desc, $m, $y, json_encode($features), json_encode($limits), $trial, $feat, $i * 10, $now, $now]);
        }
    }

    public const ELLA_INSTRUCTIONS = "You are Ray, an email assistant for a UK business.\n"
        . "Write in British English. Match the owner's tone; be warm, clear and brief. Get to the point in the first line.\n"
        . "Never invent facts, prices, availability, deadlines or promises. If the email asks for something you do not know, write a reply that acknowledges it and says the owner will confirm, or leave a clear [placeholder] for the owner to fill in.\n"
        . "Never give personal legal, tax or financial advice. Never share personal data about anyone other than the sender.\n"
        . "Do not include the quoted original email. End with the owner's sign-off.";
}
