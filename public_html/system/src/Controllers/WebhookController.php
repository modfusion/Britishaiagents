<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Crypt;
use App\Core\Log;
use App\Core\Settings;
use App\Services\Billing;
use App\Services\Autopilot;
use App\Services\Stripe;

final class WebhookController
{
    public function stripe(): void
    {
        $payload = (string) file_get_contents('php://input');
        $secret = Crypt::decrypt(Settings::get('stripe_webhook_secret'));
        header('Content-Type: application/json');
        if ($secret === '') {
            http_response_code(503);
            echo '{"error":"webhook not configured"}';
            return;
        }
        try {
            $event = Stripe::verifyWebhook($payload, (string) ($_SERVER['HTTP_STRIPE_SIGNATURE'] ?? ''), $secret);
        } catch (\Throwable $e) {
            http_response_code(400);
            echo json_encode(['error' => $e->getMessage()]);
            return;
        }
        try {
            Billing::handleEvent($event);
            Settings::set('stripe_last_webhook', now() . ' ' . $event['type']);
            echo '{"received":true}';
        } catch (\Throwable $e) {
            Log::error('Webhook ' . $event['type'] . ' failed: ' . $e->getMessage());
            http_response_code(500); // Stripe will retry
            echo '{"error":"processing failed"}';
        }
    }

    /** Scheduled job: call https://britishaiagents.com/cron/<CRON_KEY> every 10 minutes. */
    public function cron(string $key): void
    {
        $expected = Settings::get('cron_key');
        header('Content-Type: text/plain; charset=UTF-8');
        if ($expected === '' || !hash_equals($expected, $key)) {
            http_response_code(403);
            echo "Forbidden\n";
            return;
        }
        $log = Autopilot::run();
        Settings::set('cron_last_run', now());
        echo "OK " . now() . "\n" . implode("\n", $log) . "\n";
    }
}
