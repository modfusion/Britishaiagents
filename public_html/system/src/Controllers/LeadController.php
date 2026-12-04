<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\DB;
use App\Core\Log;
use App\Core\Mailer;
use App\Core\RateLimiter;
use App\Core\Request;
use App\Core\Session;
use App\Core\Validator;
use App\Core\View;

final class LeadController
{
    public const TIMES = ['morning' => 'Morning (9am to 12pm)', 'afternoon' => 'Afternoon (12pm to 3pm)', 'late' => 'Late afternoon (3pm to 6pm)'];
    public const TEAM_SIZES = ['1', '2-5', '6-20', '21-50', '51-200', '200+'];

    public function bookForm(): void
    {
        view('pages/book', [
            'title' => 'Book a free workflow review',
            'description' => 'A free 20-minute call to find the work an AI agent could take off your team.',
            'agents' => agents_live(),
            'industries' => content('industries'),
            'preselect' => Request::query('agent'),
            'preIndustry' => Request::query('industry'),
        ]);
    }

    public function bookSubmit(): void
    {
        Session::verifyCsrf();
        $data = $this->clean(['name', 'email', 'phone', 'company', 'website', 'industry', 'team_size', 'message', 'preferred_date', 'preferred_time']);
        $agents = array_values(array_intersect((array) ($_POST['agents'] ?? []), array_keys(agents_live())));

        $v = (new Validator($data))
            ->required('name', 'Enter your name.')
            ->required('email', 'Enter your email address.')
            ->email('email', 'Enter an email address in the format name@company.co.uk.')
            ->required('company', 'Enter your company name.')
            ->required('message', 'Tell us briefly what you would like an agent to help with.')
            ->max('message', 3000, 'Keep your message under 3,000 characters.')
            ->in('team_size', self::TEAM_SIZES, 'Choose a team size from the list.')
            ->in('preferred_time', array_keys(self::TIMES), 'Choose a time of day from the list.')
            ->date('preferred_date', 'Choose a date from the calendar.')
            ->check(!empty($_POST['privacy']), 'privacy', 'Confirm you have read the privacy notice.');

        if ($data['preferred_date'] !== '' && !$v->fails()) {
            $ts = strtotime($data['preferred_date']);
            $v->check($ts > strtotime('today') && (int) date('N', $ts) < 6, 'preferred_date', 'Choose a weekday from tomorrow onwards.');
        }

        $this->guard($v, $data + ['agents' => $agents], '/book#form');

        $id = $this->store('booking', $data, $agents);
        $this->notify($id, 'New workflow review request');
        $this->confirm($data['email'], $data['name'], 'booking');

        Session::flash('thanks', 'booking');
        redirect('/thank-you');
    }

    public function contactForm(): void
    {
        view('pages/contact', [
            'title' => 'Contact us',
            'description' => 'Get in touch with British AI Agents.',
        ]);
    }

    public function contactSubmit(): void
    {
        Session::verifyCsrf();
        $data = $this->clean(['name', 'email', 'phone', 'company', 'message']);
        $v = (new Validator($data))
            ->required('name', 'Enter your name.')
            ->required('email', 'Enter your email address.')
            ->email('email', 'Enter an email address in the format name@company.co.uk.')
            ->required('message', 'Enter your message.')
            ->max('message', 3000, 'Keep your message under 3,000 characters.')
            ->check(!empty($_POST['privacy']), 'privacy', 'Confirm you have read the privacy notice.');
        $this->guard($v, $data, '/contact#form');

        $id = $this->store('contact', $data, []);
        $this->notify($id, 'New contact message');
        $this->confirm($data['email'], $data['name'], 'contact');
        Session::flash('thanks', 'contact');
        redirect('/thank-you');
    }

    public function roiSubmit(): void
    {
        Session::verifyCsrf();
        $data = $this->clean(['name', 'email', 'company']);
        $roi = [];
        foreach (['task', 'hours', 'rate', 'share', 'monthly_value', 'agent_cost', 'net'] as $k) {
            $roi[$k] = substr((string) ($_POST[$k] ?? ''), 0, 80);
        }
        $v = (new Validator($data))
            ->required('name', 'Enter your name.')
            ->required('email', 'Enter your email address.')
            ->email('email', 'Enter an email address in the format name@company.co.uk.')
            ->check(!empty($_POST['privacy']), 'privacy', 'Confirm you have read the privacy notice.');
        $this->guard($v, $data + $roi, '/roi-calculator#send');

        $id = $this->store('roi', $data + ['message' => 'Requested an ROI estimate for: ' . $roi['task']], [], json_encode($roi));
        $this->notify($id, 'ROI estimate requested');
        Mailer::send($data['email'], 'Your AI agent savings estimate', View::render('emails/roi', ['name' => $data['name'], 'roi' => $roi]));
        Session::flash('thanks', 'roi');
        redirect('/thank-you');
    }

    public function thanks(): void
    {
        $kind = Session::getFlash('thanks');
        if (!$kind) {
            redirect('/');
        }
        view('pages/thanks', ['title' => 'Thank you', 'kind' => $kind, 'noindex' => true]);
    }

    // ---------------------------------------------------------------

    private function clean(array $fields): array
    {
        $out = [];
        foreach ($fields as $f) {
            $out[$f] = trim(strip_tags((string) ($_POST[$f] ?? '')));
        }
        if (isset($out['email'])) {
            $out['email'] = strtolower($out['email']);
        }
        return $out;
    }

    private function guard(Validator $v, array $old, string $back): void
    {
        if (!form_looks_human()) {
            // Quietly accept bot submissions without storing them.
            Log::info('Blocked a likely spam submission from ' . Request::ip());
            Session::flash('thanks', 'booking');
            redirect('/thank-you');
        }
        if ($v->fails()) {
            Session::flash('errors', $v->errors());
            Session::flash('old', $old);
            redirect($back);
        }
        if (!RateLimiter::hit('lead:' . Request::ip(), 6, 3600)) {
            Session::flash('errors', ['form' => 'We have received several messages from your connection in the last hour. Please email us instead, or try again later.']);
            Session::flash('old', $old);
            redirect($back);
        }
    }

    private function store(string $type, array $data, array $agents, ?string $roi = null): int
    {
        $utm = Session::get('utm', []);
        $leadId = DB::insert('leads', [
            'type' => $type,
            'status' => 'new',
            'name' => mb_substr($data['name'] ?? '', 0, 150),
            'email' => mb_substr($data['email'] ?? '', 0, 190),
            'phone' => mb_substr($data['phone'] ?? '', 0, 50) ?: null,
            'company' => mb_substr($data['company'] ?? '', 0, 190) ?: null,
            'website' => mb_substr($data['website'] ?? '', 0, 255) ?: null,
            'industry' => mb_substr($data['industry'] ?? '', 0, 80) ?: null,
            'team_size' => ($data['team_size'] ?? '') ?: null,
            'agents_interest' => $agents ? implode(',', $agents) : null,
            'message' => $data['message'] ?? null,
            'preferred_date' => ($data['preferred_date'] ?? '') ?: null,
            'preferred_time' => ($data['preferred_time'] ?? '') ?: null,
            'roi_data' => $roi,
            'source_page' => mb_substr((string) Session::get('landing', ''), 0, 255) ?: null,
            'utm_source' => $utm['utm_source'] ?? null,
            'utm_medium' => $utm['utm_medium'] ?? null,
            'utm_campaign' => $utm['utm_campaign'] ?? null,
            'consent_marketing' => !empty($_POST['marketing']) ? 1 : 0,
            'ip' => Request::ip(),
            'user_agent' => Request::userAgent(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        try {
            \App\Services\LeadFinder::sendEnquiry(['id' => $leadId] + $data);
        } catch (\Throwable $e) {
            \App\Core\Log::error('CRM from website enquiry: ' . $e->getMessage());
        }
        return $leadId;
    }

    private function notify(int $id, string $subject): void
    {
        $to = setting('notify_email') ?: setting('contact_email');
        if (!$to) {
            return;
        }
        $lead = DB::first('SELECT * FROM leads WHERE id = ?', [$id]);
        Mailer::send($to, $subject . ': ' . ($lead['company'] ?: $lead['name']), View::render('emails/notify', ['lead' => $lead, 'agents' => agents_live()]), $lead['email']);
    }

    private function confirm(string $email, string $name, string $kind): void
    {
        Mailer::send($email, $kind === 'booking' ? 'We have your workflow review request' : 'Thanks for getting in touch', View::render('emails/confirm', ['name' => $name, 'kind' => $kind]));
    }

    public static function captureTracking(): void
    {
        $utm = [];
        foreach (['utm_source', 'utm_medium', 'utm_campaign'] as $k) {
            if (($v = Request::query($k)) !== '') {
                $utm[$k] = mb_substr($v, 0, 100);
            }
        }
        if ($utm) {
            Session::put('utm', $utm);
        }
        if (!Session::get('landing')) {
            $ref = (string) parse_url($_SERVER['HTTP_REFERER'] ?? '', PHP_URL_HOST);
            $self = explode(':', $_SERVER['HTTP_HOST'] ?? '')[0];
            Session::put('landing', Request::path() . ($ref !== '' && $ref !== $self ? ' (from ' . $ref . ')' : ''));
        }
    }
}
