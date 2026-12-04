<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\HttpException;

final class SiteController
{
    public function home(): void
    {
        view('pages/home', [
            'title' => 'AI agents for UK businesses',
            'description' => 'British AI Agents designs, builds and runs AI agents for UK businesses: answering calls, finding leads, posting content and chasing paperwork, with a person approving what matters.',
            'agents' => agents_live(),
            'industries' => content('industries'),
            'site' => content('site'),
            'bodyClass' => 'page-home',
        ]);
    }

    public function agents(): void
    {
        view('pages/agents', [
            'title' => 'Meet the agents',
            'description' => 'Seven AI agents for UK businesses: social media, lead generation, reception, WhatsApp, bookkeeping, support and market research.',
            'agents' => agents_live(),
        ]);
    }

    public function agent(string $slug): void
    {
        $agents = agents_live();
        if (!isset($agents[$slug])) {
            throw new HttpException(404);
        }
        $agent = $agents[$slug];
        $industries = array_filter(content('industries'), fn($i) => in_array($slug, $i['agents'], true));
        view('pages/agent', [
            'title' => $agent['name'] . ', ' . $agent['role'],
            'description' => $agent['line'],
            'slug' => $slug,
            'agent' => $agent,
            'agents' => $agents,
            'industries' => $industries,
            'plans' => isset($agent['id']) ? \App\Services\Catalog::plans((int) $agent['id']) : [],
        ]);
    }

    public function industries(): void
    {
        view('pages/industries', [
            'title' => 'Industries we work with',
            'description' => 'AI agents for UK accountants, solicitors, estate agents, clinics, recruitment agencies and online retailers.',
            'industries' => content('industries'),
        ]);
    }

    public function industry(string $slug): void
    {
        $industries = content('industries');
        if (!isset($industries[$slug])) {
            throw new HttpException(404);
        }
        view('pages/industry', [
            'title' => 'AI agents for ' . strtolower($industries[$slug]['name']),
            'description' => $industries[$slug]['intro'],
            'slug' => $slug,
            'industry' => $industries[$slug],
            'agents' => agents_live(),
        ]);
    }

    public function howItWorks(): void
    {
        view('pages/how-it-works', [
            'title' => 'How it works',
            'description' => 'From a free 20-minute workflow review to a live AI agent, with approval switched on from day one.',
            'site' => content('site'),
        ]);
    }

    public function pricing(): void
    {
        view('pages/pricing', [
            'title' => 'Pricing',
            'description' => 'Subscribe to an AI agent online, or have us build one for you.',
            'site' => content('site'),
            'sellable' => \App\Services\Catalog::sellable(),
            'cancelled' => \App\Core\Request::query('checkout') === 'cancelled',
        ]);
    }

    public function roi(): void
    {
        view('pages/roi', [
            'title' => 'ROI calculator',
            'description' => 'Estimate how much time and money an AI agent could save your business each month.',
        ]);
    }

    public function about(): void
    {
        view('pages/about', [
            'title' => 'About us',
            'description' => 'A London-based team building practical AI agents for UK businesses.',
            'site' => content('site'),
        ]);
    }

    public function privacy(): void
    {
        view('pages/legal-privacy', ['title' => 'Privacy notice', 'description' => 'How British AI Agents collects and uses personal data, including data our AI agents handle for customers.']);
    }

    public function terms(): void
    {
        view('pages/legal-terms', ['title' => 'Terms of service', 'description' => 'Terms for the British AI Agents website, AI agents and customer accounts.']);
    }

    public function cookies(): void
    {
        view('pages/legal-cookies', ['title' => 'Cookies', 'description' => 'The cookies this website uses.']);
    }

    public function sitemap(): void
    {
        header('Content-Type: application/xml; charset=UTF-8');
        $paths = ['/', '/agents', '/industries', '/how-it-works', '/pricing', '/roi-calculator', '/about', '/book', '/contact', '/privacy', '/terms', '/cookies'];
        foreach (array_keys(agents_live()) as $s) {
            $paths[] = '/agents/' . $s;
        }
        foreach (array_keys(content('industries')) as $s) {
            $paths[] = '/industries/' . $s;
        }
        echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
        foreach ($paths as $p) {
            echo '  <url><loc>' . e(url($p)) . "</loc></url>\n";
        }
        echo '</urlset>';
    }

    public function robots(): void
    {
        header('Content-Type: text/plain; charset=UTF-8');
        echo "User-agent: *\nDisallow: /admin\nDisallow: /install\nSitemap: " . url('/sitemap.xml') . "\n";
    }
}
