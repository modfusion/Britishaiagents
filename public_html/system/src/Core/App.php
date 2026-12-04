<?php
declare(strict_types=1);

namespace App\Core;

use App\Controllers\SiteController;
use App\Controllers\LeadController;
use App\Controllers\AdminController;
use App\Controllers\InstallController;
use App\Controllers\AccountController;
use App\Controllers\AppController;
use App\Controllers\SocialController;
use App\Controllers\InboxController;
use App\Controllers\AssistantController;
use App\Controllers\WorkspaceController;
use App\Controllers\WebhookController;
use App\Controllers\AdminAgentController;
use App\Controllers\AdminBillingController;
use App\Controllers\AdminMarketingController;
use App\Controllers\FinderController;
use App\Controllers\CommsController;
use App\Controllers\VoiceController;
use App\Controllers\AdminNumbersController;
use App\Controllers\AdminIntegrationsController;
use App\Controllers\AdminCreditsController;

final class App
{
    private Router $router;

    public function __construct()
    {
        $this->router = new Router();
        $this->routes($this->router);
    }

    private function routes(Router $r): void
    {
        // Public site
        $r->get('/', [SiteController::class, 'home']);
        $r->get('/agents', [SiteController::class, 'agents']);
        $r->get('/agents/{slug}', [SiteController::class, 'agent']);
        $r->get('/industries', [SiteController::class, 'industries']);
        $r->get('/industries/{slug}', [SiteController::class, 'industry']);
        $r->get('/how-it-works', [SiteController::class, 'howItWorks']);
        $r->get('/pricing', [SiteController::class, 'pricing']);
        $r->get('/roi-calculator', [SiteController::class, 'roi']);
        $r->get('/about', [SiteController::class, 'about']);
        $r->get('/privacy', [SiteController::class, 'privacy']);
        $r->get('/terms', [SiteController::class, 'terms']);
        $r->get('/cookies', [SiteController::class, 'cookies']);
        $r->get('/sitemap.xml', [SiteController::class, 'sitemap']);
        $r->get('/robots.txt', [SiteController::class, 'robots']);

        // Lead capture
        $r->get('/book', [LeadController::class, 'bookForm']);
        $r->post('/book', [LeadController::class, 'bookSubmit']);
        $r->get('/contact', [LeadController::class, 'contactForm']);
        $r->post('/contact', [LeadController::class, 'contactSubmit']);
        $r->post('/roi-calculator', [LeadController::class, 'roiSubmit']);
        $r->get('/thank-you', [LeadController::class, 'thanks']);

        // Admin
        $r->get('/admin/login', [AdminController::class, 'loginForm']);
        $r->post('/admin/login', [AdminController::class, 'login']);
        $r->get('/admin/forgot-password', [AdminController::class, 'forgotForm']);
        $r->post('/admin/forgot-password', [AdminController::class, 'forgot']);
        $r->get('/admin/reset-password/{token}', [AdminController::class, 'resetForm']);
        $r->post('/admin/reset-password/{token}', [AdminController::class, 'reset']);
        $r->post('/admin/logout', [AdminController::class, 'logout']);
        $r->get('/admin', [AdminController::class, 'dashboard']);
        $r->get('/admin/leads', [AdminController::class, 'leads']);
        $r->get('/admin/leads/export', [AdminController::class, 'export']);
        $r->get('/admin/leads/{id}', [AdminController::class, 'lead']);
        $r->post('/admin/leads/{id}/status', [AdminController::class, 'updateStatus']);
        $r->post('/admin/leads/{id}/notes', [AdminController::class, 'addNote']);
        $r->post('/admin/leads/{id}/delete', [AdminController::class, 'deleteLead']);
        $r->get('/admin/settings', [AdminController::class, 'settings']);
        $r->post('/admin/settings', [AdminController::class, 'saveSettings']);
        $r->post('/admin/settings/password', [AdminController::class, 'changePassword']);
        $r->post('/admin/settings/test-email', [AdminController::class, 'testEmail']);
        $r->get('/admin/users', [AdminController::class, 'users']);
        $r->post('/admin/users', [AdminController::class, 'createUser']);
        $r->post('/admin/users/{id}/delete', [AdminController::class, 'deleteUser']);

        // Customer accounts
        $r->get('/signup', [AccountController::class, 'signupForm']);
        $r->post('/signup', [AccountController::class, 'signup']);
        $r->get('/login', [AccountController::class, 'loginForm']);
        $r->post('/login', [AccountController::class, 'login']);
        $r->post('/logout', [AccountController::class, 'logout']);
        $r->get('/forgot-password', [AccountController::class, 'forgotForm']);
        $r->post('/forgot-password', [AccountController::class, 'forgot']);
        $r->get('/reset-password/{token}', [AccountController::class, 'resetForm']);
        $r->post('/reset-password/{token}', [AccountController::class, 'reset']);

        // Customer app and billing
        $r->get('/checkout/{id}', [AppController::class, 'checkout']);
        $r->get('/app', [AppController::class, 'dashboard']);
        $r->get('/app/billing', [AppController::class, 'billing']);
        $r->post('/app/billing/portal', [AppController::class, 'portal']);
        $r->get('/app/account', [AppController::class, 'account']);
        $r->post('/app/account', [AppController::class, 'saveAccount']);

        // Social Media Manager workspace (customers at /app/agents, our team at /admin/marketing)
        $r->get('/oauth/mail/{provider}/callback', [InboxController::class, 'oauthCallback']);
        $r->get('/oauth/{provider}/callback', [SocialController::class, 'callback']);
        foreach (['/app/agents', '/admin/marketing'] as $p) {
            $r->get("$p/{slug}", [WorkspaceController::class, 'index']);
            // Custom agents built in the admin panel
            $r->post("$p/{slug}/chats", [AssistantController::class, 'send']);
            $r->get("$p/{slug}/chats/{cid}", [AssistantController::class, 'view']);
            $r->post("$p/{slug}/chats/{cid}", [AssistantController::class, 'send']);
            $r->post("$p/{slug}/chats/{cid}/delete", [AssistantController::class, 'deleteChat']);
            $r->post("$p/{slug}/tasks", [AssistantController::class, 'createTask']);
            $r->post("$p/{slug}/tasks/{tid}", [AssistantController::class, 'taskAction']);
            // Inbox engine (Ray)
            $r->get("$p/{slug}/mailboxes/new", [InboxController::class, 'newForm']);
            $r->post("$p/{slug}/mailboxes/signin/{provider}", [InboxController::class, 'oauthStart']);
            $r->get("$p/{slug}/mailboxes/signin/finish", [InboxController::class, 'oauthFinish']);
            $r->post("$p/{slug}/mailboxes", [InboxController::class, 'create']);
            $r->get("$p/{slug}/mailboxes/{id}", [InboxController::class, 'inbox']);
            $r->get("$p/{slug}/mailboxes/{id}/settings", [InboxController::class, 'settings']);
            $r->post("$p/{slug}/mailboxes/{id}/settings", [InboxController::class, 'save']);
            $r->post("$p/{slug}/mailboxes/{id}/delete", [InboxController::class, 'delete']);
            $r->post("$p/{slug}/mailboxes/{id}/sync", [InboxController::class, 'syncNow']);
            $r->post("$p/{slug}/mailboxes/{id}/voice", [InboxController::class, 'learnVoice']);
            $r->post("$p/{slug}/mailboxes/{id}/chat", [InboxController::class, 'chat']);
            $r->post("$p/{slug}/mailboxes/{id}/chat/{nid}/undo", [InboxController::class, 'chatUndo']);
            $r->get("$p/{slug}/mailboxes/{id}/chasers", [InboxController::class, 'chasers']);
            $r->post("$p/{slug}/mailboxes/{id}/chasers", [InboxController::class, 'createChaser']);
            $r->post("$p/{slug}/chasers/{cid}", [InboxController::class, 'chaserAction']);
            $r->get("$p/{slug}/emails/{eid}", [InboxController::class, 'view']);
            $r->post("$p/{slug}/emails/{eid}", [InboxController::class, 'act']);
            $r->post("$p/{slug}/emails/{eid}/redraft", [InboxController::class, 'redraft']);
            // Lead generation engine (Scout)
            $r->post("$p/{slug}/finder", [FinderController::class, 'save']);
            $r->post("$p/{slug}/finder/run", [FinderController::class, 'runNow']);
            $r->post("$p/{slug}/finder/chat", [FinderController::class, 'chat']);
            $r->post("$p/{slug}/finder/chat/{nid}/undo", [FinderController::class, 'chatUndo']);
            $r->post("$p/{slug}/finder/crm", [FinderController::class, 'connectCrm']);
            $r->post("$p/{slug}/finder/crm/delete", [FinderController::class, 'disconnectCrm']);
            $r->post("$p/{slug}/finder/crm/import", [FinderController::class, 'importOld']);
            $r->get("$p/{slug}/finder/export", [FinderController::class, 'export']);
            $r->post("$p/{slug}/finder/leads/{lid}/push", [FinderController::class, 'pushOne']);
            $r->post("$p/{slug}/finder/leads/{lid}/delete", [FinderController::class, 'deleteLead']);
            // Brian (WhatsApp), Grace (AI receptionist) and Max (call centre)
            $r->get("$p/{slug}/conversations/{cid}", [CommsController::class, 'conversation']);
            $r->post("$p/{slug}/conversations/{cid}", [CommsController::class, 'conversationAction']);
            $r->get("$p/{slug}/files/{cid}/{name}", [CommsController::class, 'file']);
            $r->get("$p/{slug}/setup", [CommsController::class, 'setup']);
            $r->post("$p/{slug}/setup", [CommsController::class, 'saveSetup']);
            $r->post("$p/{slug}/try", [CommsController::class, 'tryIt']);
            $r->get("$p/{slug}/campaigns", [CommsController::class, 'campaigns']);
            $r->post("$p/{slug}/campaigns", [CommsController::class, 'createCampaign']);
            $r->get("$p/{slug}/campaigns/{id}", [CommsController::class, 'campaignView']);
            $r->post("$p/{slug}/campaigns/{id}", [CommsController::class, 'campaignAction']);
            $r->get("$p/{slug}/campaigns/{id}/export", [CommsController::class, 'campaignExport']);
            $r->post("$p/{slug}/do-not-call", [CommsController::class, 'optOuts']);
            // Social engine (Mark)
            $r->post("$p/{slug}/brands", [SocialController::class, 'createBrand']);
            $r->get("$p/{slug}/brands/{id}", [SocialController::class, 'brandBoard']);
            $r->get("$p/{slug}/brands/{id}/settings", [SocialController::class, 'brandSettings']);
            $r->post("$p/{slug}/brands/{id}/settings", [SocialController::class, 'saveBrand']);
            $r->post("$p/{slug}/brands/{id}/delete", [SocialController::class, 'deleteBrand']);
            $r->post("$p/{slug}/brands/{id}/chat", [SocialController::class, 'chat']);
            $r->post("$p/{slug}/brands/{id}/chat/{nid}/undo", [SocialController::class, 'chatUndo']);
            $r->post("$p/{slug}/brands/{id}/generate", [SocialController::class, 'generate']);
            $r->post("$p/{slug}/brands/{id}/bulk", [SocialController::class, 'bulkPosts']);
            $r->post("$p/{slug}/brands/{id}/test-webhook", [SocialController::class, 'testWebhook']);
            $r->get("$p/{slug}/brands/{id}/connect/choose", [SocialController::class, 'chooseForm']);
            $r->post("$p/{slug}/brands/{id}/connect/choose", [SocialController::class, 'choose']);
            $r->post("$p/{slug}/brands/{id}/connect/{platform}", [SocialController::class, 'connect']);
            $r->post("$p/{slug}/brands/{id}/accounts/{aid}/delete", [SocialController::class, 'disconnect']);
            $r->post("$p/{slug}/brands/{id}/tiktok-privacy", [SocialController::class, 'tiktokPrivacy']);
            $r->post("$p/{slug}/posts/{pid}/image", [SocialController::class, 'postImage']);
            $r->get("$p/{slug}/brands/{id}/export", [SocialController::class, 'export']);
            $r->post("$p/{slug}/posts/{pid}", [SocialController::class, 'updatePost']);
            $r->post("$p/{slug}/posts/{pid}/rewrite", [SocialController::class, 'rewritePost']);
            $r->post("$p/{slug}/posts/{pid}/delete", [SocialController::class, 'deletePost']);
        }

        // Admin: agents, plans, payments, customers, integrations, marketing
        $r->get('/admin/agents', [AdminAgentController::class, 'index']);
        $r->get('/admin/agents/new', [AdminAgentController::class, 'create']);
        $r->post('/admin/agents/new', [AdminAgentController::class, 'save']);
        $r->get('/admin/agents/{id}', [AdminAgentController::class, 'edit']);
        $r->post('/admin/agents/{id}', [AdminAgentController::class, 'save']);
        $r->post('/admin/agents/{id}/delete', [AdminAgentController::class, 'delete']);
        $r->get('/admin/agents/{id}/plans/new', [AdminAgentController::class, 'planForm']);
        $r->post('/admin/agents/{id}/plans/new', [AdminAgentController::class, 'savePlan']);
        $r->get('/admin/agents/{id}/plans/{pid}', [AdminAgentController::class, 'planForm']);
        $r->post('/admin/agents/{id}/plans/{pid}', [AdminAgentController::class, 'savePlan']);
        $r->post('/admin/agents/{id}/plans/{pid}/sync', [AdminAgentController::class, 'syncPlan']);
        $r->get('/admin/payments', [AdminBillingController::class, 'payments']);
        $r->post('/admin/payments', [AdminBillingController::class, 'saveStripe']);
        $r->post('/admin/payments/webhook', [AdminBillingController::class, 'connectWebhook']);
        $r->post('/admin/payments/sync', [AdminBillingController::class, 'syncAll']);
        $r->post('/admin/payments/disconnect', [AdminBillingController::class, 'disconnect']);
        $r->get('/admin/customers', [AdminBillingController::class, 'customers']);
        $r->get('/admin/customers/{id}', [AdminBillingController::class, 'customer']);
        $r->post('/admin/customers', [AdminBillingController::class, 'createCustomer']);
        $r->post('/admin/customers/{id}/free', [AdminBillingController::class, 'grantFree']);
        $r->post('/admin/customers/{id}/free/{sid}/end', [AdminBillingController::class, 'endFree']);
        $r->post('/admin/customers/{id}/invite', [AdminBillingController::class, 'sendInvite']);
        $r->post('/admin/customers/{id}/manage', [AdminBillingController::class, 'manage']);
        $r->post('/app/stop-managing', [AppController::class, 'stopManaging']);
        $r->get('/app/help/connect', [AppController::class, 'connectHelp']);
        $r->post('/app/help/connect', [AppController::class, 'requestSetup']);
        $r->get('/admin/integrations', [AdminIntegrationsController::class, 'index']);
        $r->post('/admin/integrations/cron-key', [AdminBillingController::class, 'newCronKey']);
        $r->post('/admin/integrations/run-autopilot', [AdminBillingController::class, 'runAutopilot']);
        $r->post('/admin/integrations/{section}', [AdminIntegrationsController::class, 'save']);
        $r->post('/admin/integrations/{section}/test', [AdminIntegrationsController::class, 'test']);
        // AI credits and agent switches (our team)
        $r->get('/admin/credits', [AdminCreditsController::class, 'index']);
        $r->post('/admin/customers/{id}/agents/{aid}', [AdminCreditsController::class, 'update']);
        // The customer's own switch
        $r->post('/app/agents/{slug}/power', [AppController::class, 'agentPower']);
        $r->get('/admin/growth', [AdminMarketingController::class, 'index']);

        // Phone numbers for Grace, Max and Brian
        $r->get('/admin/numbers', [AdminNumbersController::class, 'index']);
        $r->post('/admin/numbers', [AdminNumbersController::class, 'save']);

        // Machine endpoints
        $r->post('/voice/inbound', [VoiceController::class, 'inbound']);
        $r->post('/voice/outbound', [VoiceController::class, 'outbound']);
        $r->post('/voice/turn', [VoiceController::class, 'turn']);
        $r->post('/voice/status', [VoiceController::class, 'status']);
        $r->post('/voice/recording', [VoiceController::class, 'recording']);
        $r->post('/whatsapp/twilio', [VoiceController::class, 'whatsappTwilio']);
        $r->get('/whatsapp/meta', [VoiceController::class, 'metaVerify']);
        $r->post('/whatsapp/meta', [VoiceController::class, 'metaWebhook']);
        $r->post('/webhooks/stripe', [WebhookController::class, 'stripe']);
        $r->get('/cron/{key}', [WebhookController::class, 'cron']);

        // First-run installer
        $r->get('/install', [InstallController::class, 'form']);
        $r->post('/install', [InstallController::class, 'run']);
    }

    public function run(): void
    {
        $this->canonicalRedirect();
        $this->securityHeaders();

        // Pictures kept in the database (post posters, logos, photos): served without a session.
        if (preg_match('#^/media/db/([0-9]+-[a-f0-9]{16}(?:\.(?:jpg|png|webp))?)$#', Request::path(), $im) && InstallController::isInstalled()) {
            Migrator::upgradeIfNeeded();
            \App\Services\Media::serve($im[1]);
            return;
        }

        Session::start();

        $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
        $path = Request::path();

        // A picture missing after public_html was replaced: restore it from the safe copy.
        if ($method === 'GET' && str_starts_with($path, '/media/') && Keep::serveMedia($path)) {
            return;
        }

        // Send everyone to the installer until the database is ready.
        if (!InstallController::isInstalled() && !str_starts_with($path, '/install') && !str_starts_with($path, '/assets')) {
            redirect('/install');
        }

        if ($method === 'GET' && !preg_match('#^/(admin|install|assets)#', $path)) {
            LeadController::captureTracking();
        }

        if (InstallController::isInstalled()) {
            Migrator::upgradeIfNeeded();
        }

        // Agents that were renamed (for example /agents/ava is now /agents/mark) keep their old links working.
        if (InstallController::isInstalled() && preg_match('#^/(agents|app/agents|admin/marketing)/([a-z0-9-]+)(/.*)?$#', $path, $m)) {
            $moved = Settings::get('slug_moved_' . $m[2]);
            if ($moved !== '' && $moved !== $m[2]) {
                $qs = (string) parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_QUERY);
                header('Location: /' . $m[1] . '/' . $moved . ($m[3] ?? '') . ($qs !== '' ? '?' . $qs : ''), true, $method === 'GET' ? 301 : 307);
                exit;
            }
        }

        try {
            $this->router->dispatch($method, $path);
        } catch (HttpException $e) {
            http_response_code($e->status);
            if ($e->status === 404) {
                echo View::render('pages/404', ['title' => 'Page not found'], 'layouts/site');
            } else {
                echo View::render('pages/error', ['title' => 'Something went wrong', 'status' => $e->status, 'message' => $e->getMessage()], 'layouts/site');
            }
        } catch (\Throwable $e) {
            Log::error($e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());
            http_response_code(500);
            if (Config::get('app.debug')) {
                echo '<pre>' . e((string) $e) . '</pre>';
                return;
            }
            echo View::render('pages/error', ['title' => 'Something went wrong', 'status' => 500, 'message' => 'The page could not be loaded. Please try again in a minute.'], 'layouts/site');
        }
    }

    private function canonicalRedirect(): void
    {
        $host = strtolower(explode(':', $_SERVER['HTTP_HOST'] ?? '')[0]);
        $canonical = strtolower((string) Config::get('app.canonical_host'));
        $https = Request::isHttps();
        $uri = $_SERVER['REQUEST_URI'] ?? '/';

        if ($canonical !== '' && $host !== '' && $host !== $canonical && !in_array($host, ['localhost', '127.0.0.1'], true)) {
            header('Location: https://' . $canonical . $uri, true, 301);
            exit;
        }
        if (Config::get('app.force_https') && !$https && !in_array($host, ['localhost', '127.0.0.1'], true)) {
            header('Location: https://' . ($host ?: $canonical) . $uri, true, 301);
            exit;
        }
    }

    private function securityHeaders(): void
    {
        header('X-Content-Type-Options: nosniff');
        header('X-Frame-Options: SAMEORIGIN');
        header('Referrer-Policy: strict-origin-when-cross-origin');
        header('Permissions-Policy: camera=(), microphone=(), geolocation=(), interest-cohort=()');
        header("Content-Security-Policy: default-src 'self'; img-src 'self' data:; style-src 'self' 'unsafe-inline'; script-src 'self'; font-src 'self'; form-action 'self' https://checkout.stripe.com https://billing.stripe.com https://www.facebook.com https://www.linkedin.com https://x.com https://twitter.com https://accounts.google.com https://login.microsoftonline.com https://www.tiktok.com; frame-ancestors 'self'; base-uri 'self'");
        if (Request::isHttps()) {
            header('Strict-Transport-Security: max-age=31536000');
        }
    }
}
