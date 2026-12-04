<?php
declare(strict_types=1);

use App\Core\Config;
use App\Core\Session;
use App\Core\Settings;
use App\Core\View;

function e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function now(): string
{
    return date('Y-m-d H:i:s');
}

function url(string $path = '/'): string
{
    return Config::get('app.url') . '/' . ltrim($path, '/');
}

function asset(string $path): string
{
    $file = (defined('PUBLIC_PATH') ? PUBLIC_PATH : BASE_PATH . '/public') . '/assets/' . ltrim($path, '/');
    $v = is_file($file) ? substr((string) filemtime($file), -6) : '1';
    return '/assets/' . ltrim($path, '/') . '?v=' . $v;
}

function redirect(string $to, int $status = 302): never
{
    header('Location: ' . $to, true, $status);
    exit;
}

function back(string $fallback = '/'): never
{
    $ref = $_SERVER['HTTP_REFERER'] ?? '';
    $host = $_SERVER['HTTP_HOST'] ?? '';
    if ($ref !== '' && parse_url($ref, PHP_URL_HOST) === explode(':', $host)[0]) {
        redirect($ref);
    }
    redirect($fallback);
}

function csrf_field(): string
{
    return '<input type="hidden" name="_token" value="' . e(Session::csrfToken()) . '">';
}

function old(string $key, string $default = ''): string
{
    $old = Session::getFlash('old', []);
    return e($old[$key] ?? $default);
}

function old_array(string $key): array
{
    $old = Session::getFlash('old', []);
    $v = $old[$key] ?? [];
    return is_array($v) ? $v : [];
}

function error_for(string $key): string
{
    $errors = Session::getFlash('errors', []);
    return isset($errors[$key]) ? '<p class="field-error" id="err-' . e($key) . '">' . e($errors[$key]) . '</p>' : '';
}

function has_error(string $key): bool
{
    return isset(Session::getFlash('errors', [])[$key]);
}

function setting(string $key, string $default = ''): string
{
    return Settings::get($key, $default);
}

function view(string $template, array $data = [], string $layout = 'layouts/site'): void
{
    echo View::render($template, $data, $layout);
}

function partial(string $name, array $data = []): string
{
    return View::partial($name, $data);
}

/** Published agents from the database, falling back to the content file before install. */
function agents_live(): array
{
    static $cache = null;
    if ($cache === null) {
        try {
            $cache = App\Services\Catalog::agents();
        } catch (\Throwable) {
            $cache = content('agents');
        }
    }
    return $cache;
}

function pounds(int $pence, bool $showPence = false): string
{
    return '£' . number_format($pence / 100, $showPence || $pence % 100 ? 2 : 0);
}

function content(string $name): array
{
    static $cache = [];
    return $cache[$name] ??= require BASE_PATH . '/src/Content/' . $name . '.php';
}

function is_active(string $prefix): bool
{
    $path = App\Core\Request::path();
    return $prefix === '/' ? $path === '/' : str_starts_with($path, $prefix);
}

/** Signed timestamp used to reject bots that submit forms instantly. */
function form_timer(): string
{
    $t = (string) time();
    return '<input type="hidden" name="_t" value="' . $t . '.' . hash_hmac('sha256', $t, (string) Config::get('app.key', 'k')) . '">'
        . '<div class="hp" aria-hidden="true"><label>Leave this empty<input type="text" name="company_url" tabindex="-1" autocomplete="off"></label></div>';
}

function form_looks_human(int $minSeconds = 3): bool
{
    if (!empty($_POST['company_url'])) {
        return false;
    }
    $parts = explode('.', (string) ($_POST['_t'] ?? ''), 2);
    if (count($parts) !== 2 || !hash_equals(hash_hmac('sha256', $parts[0], (string) Config::get('app.key', 'k')), $parts[1])) {
        return false;
    }
    $age = time() - (int) $parts[0];
    return $age >= $minSeconds && $age < 86400;
}

/** Role in running text: lower case, but keep words like AI and WhatsApp intact. */
function role_text(string $role): string
{
    return implode(' ', array_map(fn($w) => preg_match('/[A-Z].*[A-Z]/', $w) ? $w : strtolower($w), explode(' ', $role)));
}

/** "Mark – Social Media Manager": an agent's name with its job title. */
function agent_title(string $name, string $role): string
{
    return trim($name) . ($role !== '' ? ' – ' . trim($role) : '');
}

function money(float $v): string
{
    return '£' . number_format($v, 0);
}

function uk_date(?string $dt, bool $time = false): string
{
    if (!$dt) {
        return '';
    }
    $ts = strtotime($dt);
    return $ts ? date($time ? 'j M Y, H:i' : 'j M Y', $ts) : '';
}

/** The installed version, from the VERSION file shipped with each update. */
function app_version(): string
{
    static $v = null;
    return $v ??= (trim((string) @file_get_contents(BASE_PATH . '/VERSION')) ?: 'unknown');
}

/** Feature cards, quick facts, a sample and questions for an agent's page. */
function agent_details(array $agent): array
{
    $d = json_decode((string) ($agent['details'] ?? ''), true);
    if (!is_array($d) || !array_filter($d)) {
        $all = content('agent-details');
        $byKind = ['call_centre' => 'max', 'whatsapp' => 'brian', 'receptionist' => 'grace', 'external' => 'luca', 'social_media' => 'mark', 'inbox' => 'ray', 'lead_scout' => 'scout'];
        $d = $all[$agent['slug'] ?? ''] ?? $all[$byKind[$agent['kind'] ?? ''] ?? ''] ?? [];
    }
    $d += ['features' => [], 'stats' => [], 'sample' => [], 'faqs' => []];
    if (!$d['features']) {
        foreach ((array) ($agent['handles'] ?? []) as $h) {
            $d['features'][] = [$h, ''];
        }
    }
    return $d;
}
