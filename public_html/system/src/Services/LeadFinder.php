<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Crypt;
use App\Core\DB;
use App\Core\Env;
use App\Core\Http;
use App\Core\Log;
use App\Core\Mailer;
use App\Core\Settings;
use App\Core\View;

/**
 * Scout, the lead generation agent. For each owner (a customer, or our own team) he gathers candidates from
 * up to three sources:
 *   local    businesses of the chosen types in the chosen towns, found on the web, confirmed on Companies House;
 *   overdue  established companies whose accounts or confirmation statement are overdue (a reason to switch now);
 *   new      companies registered in the last few days.
 * Each candidate is researched on the web (website, business email, phone, LinkedIn, need) and scored.
 * Only leads that can be reached (an email or phone) are delivered; the rest are checked again after 3 weeks.
 * Good leads go to BritishCRM when connected, and one email a day lists them.
 */
final class LeadFinder
{
    /** Friendly industry groups mapped to Companies House SIC codes. */
    public const INDUSTRIES = [
        'trades' => ['Construction and trades', '41100,41201,41202,42990,43210,43220,43290,43310,43320,43330,43341,43342,43390,43910,43999'],
        'food' => ['Restaurants, cafés and takeaways', '56101,56102,56103,56210,56290,56301,56302'],
        'retail' => ['Shops and online retail', '47110,47190,47710,47750,47910,47990'],
        'professional' => ['Consultants, marketing and professional services', '70221,70229,73110,73120,74100,74209,74909,82990'],
        'tech' => ['IT and software', '62011,62012,62020,62030,62090,63110,63120'],
        'property' => ['Property, lettings and estate agents', '68100,68201,68209,68310,68320'],
        'health' => ['Health, beauty and fitness', '86210,86220,86900,96020,96040,93130'],
        'transport' => ['Transport, couriers and delivery', '49410,49320,53202,52290'],
        'cleaning' => ['Cleaning and facilities', '81210,81221,81222,81299,81300'],
        'care' => ['Care and childcare', '87300,87900,88100,88910'],
        'education' => ['Training and tutoring', '85590,85600,85320'],
        'hospitality' => ['Hotels, pubs and events', '55100,55900,56302,82301,82302'],
    ];

    public const SOURCES = [
        'local' => ['Established local businesses', 'Businesses of your chosen types in your towns, found on the web. Most have a website and phone, many an email.'],
        'overdue' => ['Companies with overdue filings', 'Trading companies whose accounts or confirmation statement are overdue. Ideal for accountants and bookkeepers.'],
        'new' => ['Newly registered companies', 'Registered in the last few days. Very timely, but many have no website or email yet, so Scout checks again after 3 weeks.'],
    ];

    /** Postcodes of well-known company formation and virtual office addresses: letters there rarely reach the director. */
    private const AGENT_POSTCODES = ['WC2H 9JQ', 'N1 7GU', 'EC1V 2NX', 'WC1N 3AX', 'EC2A 4NE', 'W1W 5PF', 'W1W 7LT', 'HA4 7AE', 'HR5 3DJ'];

    private const RECHECK_DAYS = 21;

    /** Business types that UK rules (PECR) let us email without prior consent. */
    private const B2B_TYPES = ['ltd', 'llp', 'plc', 'private-limited-guarant-nsc', 'private-limited-guarant-nsc-limited-exemption', 'private-limited-shares-section-30-exemption'];

    public static function forOwner(string $ownerType, int $ownerId, int $agentId): array
    {
        $f = DB::first('SELECT * FROM lead_finders WHERE owner_type = ? AND owner_id = ? AND agent_id = ?', [$ownerType, $ownerId, $agentId]);
        if ($f) {
            return $f;
        }
        DB::insert('lead_finders', ['owner_type' => $ownerType, 'owner_id' => $ownerId, 'agent_id' => $agentId, 'active' => 0, 'created_at' => now(), 'updated_at' => now()]);
        return DB::first('SELECT * FROM lead_finders WHERE owner_type = ? AND owner_id = ? AND agent_id = ?', [$ownerType, $ownerId, $agentId]);
    }

    public static function ready(array $f): bool
    {
        return trim((string) $f['areas']) !== '' && trim((string) $f['offer']) !== '';
    }

    public static function sources(array $f): array
    {
        $list = array_values(array_intersect(explode(',', (string) ($f['sources'] ?? '')), array_keys(self::SOURCES)));
        return $list ?: ['local', 'new'];
    }

    /** Plain-word business types for the web search, from the setting or the ticked industries. */
    public static function keywords(array $f): array
    {
        $words = array_filter(array_map('trim', explode(',', (string) ($f['keywords'] ?? ''))));
        if (!$words) {
            foreach (array_filter(explode(',', (string) $f['industries'])) as $k) {
                if (isset(self::INDUSTRIES[$k])) {
                    $words[] = self::INDUSTRIES[$k][0];
                }
            }
        }
        return array_slice(array_values(array_unique($words)), 0, 12) ?: ['small businesses'];
    }

    public static function isAgentAddress(?string $postcode): bool
    {
        return in_array(strtoupper(trim((string) $postcode)), self::AGENT_POSTCODES, true);
    }

    private static function insertCandidate(array $f, array $c, string $source, array $extra = []): bool
    {
        $number = (string) ($c['company_number'] ?? '');
        $type = (string) ($c['company_type'] ?? '');
        if ($number === '' || ($type !== '' && !in_array($type, self::B2B_TYPES, true))) {
            return false;
        }
        if (DB::value('SELECT id FROM found_leads WHERE finder_id = ? AND company_number = ?', [$f['id'], $number])) {
            return false;
        }
        $addr = $c['registered_office_address'] ?? $c['address'] ?? [];
        $postcode = mb_substr((string) ($addr['postal_code'] ?? ''), 0, 12);
        DB::insert('found_leads', [
            'finder_id' => $f['id'],
            'company_number' => $number,
            'company_name' => mb_substr(self::niceCompany((string) ($c['company_name'] ?? $c['title'] ?? '')), 0, 190),
            'company_type' => mb_substr($type, 0, 60) ?: null,
            'incorporated_on' => $c['date_of_creation'] ?? null,
            'sic_codes' => mb_substr(implode(',', $c['sic_codes'] ?? []), 0, 120) ?: null,
            'address' => mb_substr(implode(', ', array_filter([$addr['address_line_1'] ?? '', $addr['address_line_2'] ?? '', $addr['locality'] ?? ''])), 0, 255) ?: null,
            'postcode' => $postcode ?: null,
            'agent_address' => self::isAgentAddress($postcode) ? 1 : 0,
            'source' => $source,
            'status' => $extra['status'] ?? 'new',
            'created_at' => now(),
            'updated_at' => now(),
        ] + array_diff_key($extra, ['status' => 1]));
        return true;
    }

    public static function sicList(array $f): array
    {
        $codes = [];
        foreach (array_filter(explode(',', (string) $f['industries'])) as $k) {
            if (isset(self::INDUSTRIES[$k])) {
                $codes = array_merge($codes, explode(',', self::INDUSTRIES[$k][1]));
            }
        }
        foreach (preg_split('/[\s,]+/', (string) $f['sic_codes']) as $c) {
            if (preg_match('/^\d{4,5}$/', $c)) {
                $codes[] = $c;
            }
        }
        return array_values(array_unique($codes));
    }

    public static function crmConnected(array $f): bool
    {
        return ($f['crm_url'] ?? '') !== '' && ($f['crm_key'] ?? '') !== '' && ($f['crm_status'] ?? '') !== 'error';
    }

    // ------------------------------------------------------------ 1. find

    /** New companies from Companies House. Returns [found, added]. */
    public static function fetch(array $f, ?string $from = null): array
    {
        $today = date('Y-m-d');
        $from ??= $f['last_fetch'] ? date('Y-m-d', max(strtotime($f['last_fetch'] . ' -1 day'), strtotime('-7 days'))) : date('Y-m-d', strtotime('-4 days'));
        $sic = self::sicList($f);
        $found = 0;
        $added = 0;
        foreach (self::areas($f) as $area) {
            foreach (CompaniesHouse::newCompanies($from, $today, $area, $sic, 200) as $c) {
                $found++;
                $added += self::insertCandidate($f, $c, 'new') ? 1 : 0;
            }
        }
        DB::update('lead_finders', ['last_fetch' => $today, 'updated_at' => now()], 'id = :id', ['id' => $f['id']]);
        return [$found, $added];
    }

    private static function areas(array $f): array
    {
        return array_slice(array_values(array_filter(array_map('trim', explode(',', (string) $f['areas'])))), 0, 6);
    }

    /** Established companies (1 to 6 years old) as candidates for the overdue-filings check, once a week. */
    public static function fetchEstablished(array $f): int
    {
        $added = 0;
        $sic = self::sicList($f);
        foreach (self::areas($f) as $area) {
            foreach (CompaniesHouse::newCompanies(date('Y-m-d', strtotime('-6 years')), date('Y-m-d', strtotime('-1 year')), $area, $sic, 300) as $c) {
                $added += self::insertCandidate($f, $c, 'overdue', ['status' => 'candidate']) ? 1 : 0;
            }
        }
        DB::update('lead_finders', ['established_fetch' => date('Y-m-d'), 'updated_at' => now()], 'id = :id', ['id' => $f['id']]);
        return $added;
    }

    /** Looks up candidates' records; the ones with overdue accounts or confirmation statements become leads. */
    public static function checkCandidates(array $f, int $max, float $deadline): int
    {
        $found = 0;
        foreach (DB::select("SELECT * FROM found_leads WHERE finder_id = ? AND status = 'candidate' ORDER BY id LIMIT " . $max, [$f['id']]) as $l) {
            if (microtime(true) > $deadline) {
                break;
            }
            $p = CompaniesHouse::profile((string) $l['company_number']);
            $notes = [];
            if (!empty($p['accounts']['overdue'])) {
                $due = $p['accounts']['next_due'] ?? ($p['accounts']['next_accounts']['due_on'] ?? '');
                $notes[] = 'Accounts overdue' . ($due ? ' (were due ' . uk_date((string) $due) . ')' : '');
            }
            if (!empty($p['confirmation_statement']['overdue'])) {
                $due = $p['confirmation_statement']['next_due'] ?? '';
                $notes[] = 'Confirmation statement overdue' . ($due ? ' (was due ' . uk_date((string) $due) . ')' : '');
            }
            if ($notes && ($p['company_status'] ?? 'active') === 'active') {
                DB::update('found_leads', ['status' => 'new', 'trigger_note' => mb_substr(implode('. ', $notes) . '.', 0, 255), 'updated_at' => now()], 'id = :id', ['id' => $l['id']]);
                $found++;
            } else {
                DB::update('found_leads', ['status' => 'not_due', 'updated_at' => now()], 'id = :id', ['id' => $l['id']]);
            }
        }
        return $found;
    }

    /**
     * Finds established local businesses on the web for one business type in one town, then keeps
     * the ones that are limited companies or LLPs on Companies House. Returns the number added.
     */
    public static function discover(array $f): int
    {
        $types = self::keywords($f);
        $areas = self::areas($f);
        if (!$areas) {
            return 0;
        }
        $combos = [];
        foreach ($areas as $a) {
            foreach ($types as $t) {
                $combos[] = [$t, $a];
            }
        }
        $cursor = (int) $f['discover_cursor'] % count($combos);
        [$type, $area] = $combos[$cursor];
        DB::update('lead_finders', ['discover_cursor' => $cursor + 1, 'discover_date' => date('Y-m-d'),
            'discover_count' => ($f['discover_date'] === date('Y-m-d') ? (int) $f['discover_count'] : 0) + 1, 'updated_at' => now()], 'id = :id', ['id' => $f['id']]);
        $prompt = "List real, currently trading businesses that are $type in or near $area, UK.\n"
            . "Search the web (business directories, Google results, their own websites). Prefer independent local firms with their own website. Skip national chains and franchises.\n"
            . 'Return JSON only: {"businesses": [{"name": trading or company name, "website": their own website url or "", "town": town}]} with up to 10 businesses. Never invent a business.';
        [$text] = AI::as('oliver', fn() => AI::research('You are Scout, a careful researcher of UK businesses. You only list businesses you found in search results.', $prompt, 2, 2000), true, $f);
        $r = AI::extractJson($text);
        $added = 0;
        foreach (array_slice((array) ($r['businesses'] ?? []), 0, 10) as $b) {
            $name = trim((string) ($b['name'] ?? ''));
            if ($name === '') {
                continue;
            }
            $match = self::matchCompany($name, (string) ($b['town'] ?? $area));
            if (!$match) {
                continue;
            }
            $website = self::cleanUrl((string) ($b['website'] ?? ''));
            if (self::insertCandidate($f, $match, 'local', ['website' => $website ?: null, 'trigger_note' => 'Found as ' . mb_substr($type, 0, 60) . ' in ' . mb_substr($area, 0, 40) . '.'])) {
                $added++;
            }
        }
        return $added;
    }

    /** Best active limited company or LLP on Companies House for a business name and town. */
    private static function matchCompany(string $name, string $town): ?array
    {
        $clean = static fn(string $s): string => trim((string) preg_replace('/\b(limited|ltd|llp|plc|the|uk)\b|[^a-z0-9 ]/', ' ', mb_strtolower($s)));
        $want = preg_replace('/\s+/', ' ', $clean($name));
        foreach (CompaniesHouse::search($name, 5) as $c) {
            if (($c['company_status'] ?? '') !== 'active' || !in_array((string) ($c['company_type'] ?? ''), self::B2B_TYPES, true)) {
                continue;
            }
            $got = preg_replace('/\s+/', ' ', $clean((string) ($c['title'] ?? '')));
            similar_text($want, $got, $pct);
            $place = mb_strtolower((string) ($c['address_snippet'] ?? '') . ' ' . (string) ($c['address']['locality'] ?? ''));
            $sameTown = $town === '' || str_contains($place, mb_strtolower(trim($town)));
            if ($want !== '' && ($got === $want || ($pct >= 80 && $sameTown) || (str_contains($got, $want) && $sameTown))) {
                $c['company_name'] = $c['title'] ?? $name;
                return $c;
            }
        }
        return null;
    }

    // ------------------------------------------------------------ 2. research

    public static function research(array $f, array $l): array
    {
        $directors = [];
        try {
            foreach (CompaniesHouse::officers((string) $l['company_number']) as $o) {
                if (empty($o['resigned_on']) && str_contains(strtolower((string) ($o['officer_role'] ?? '')), 'director')) {
                    $directors[] = self::niceName((string) ($o['name'] ?? ''));
                }
            }
        } catch (\Throwable) {
            // directors are a nice extra
        }
        $facts = "Company: {$l['company_name']} (company number {$l['company_number']}, " . ($l['company_type'] ?: 'company') . ")\n"
            . 'Registered: ' . ($l['incorporated_on'] ?: 'recently') . "\nIndustry (SIC codes): " . ($l['sic_codes'] ?: 'not given') . "\n"
            . 'Registered office: ' . trim($l['address'] . ' ' . $l['postcode']) . "\n"
            . ($directors ? 'Directors: ' . implode(', ', $directors) . "\n" : '')
            . ($l['website'] ? "Website (found earlier): {$l['website']}\n" : '')
            . ($l['trigger_note'] ? "Note: {$l['trigger_note']}\n" : '');
        $prompt = "Research this UK company as a possible customer.\n\n$facts\nWhat our client sells: {$f['offer']}\n"
            . (trim((string) $f['ideal']) !== '' ? "Their ideal customer: {$f['ideal']}\n" : '')
            . "\nSearch the web for the company's own website, its LinkedIn company page, its Facebook, Instagram and X (Twitter) pages, and any news. Only use results that clearly match this company (same name and town). "
            . "Find a general business email address (such as info@ or hello@) and phone number published on the company's own website, Google Business listing or a trusted directory. Never guess or construct an email address.\n\n"
            . 'Return JSON only: {"website": url or "", "email": business email or "", "phone": "" or number, "linkedin": company page url or "", "industry": plain words, '
            . '"summary": 2 sentences on what they do and anything notable, "need": what they most likely need from our client now and why, in one sentence, '
            . '"score": 1 to 10 how likely they are to buy from our client, "reason": one sentence}';
        try {
            $system = 'You are Scout, a careful B2B researcher for UK businesses. You never invent facts, names, emails or websites. If you cannot find something, leave it empty.';
            $site = null;
            if ($l['website']) {
                try {
                    $site = SiteReader::read((string) $l['website']);
                } catch (\Throwable) {
                    $site = null;
                }
            }
            if ($site && $site['text'] !== '' && ($site['emails'] || $site['phones'])) {
                // The website already gives a way to reach them: summarise it, no web search needed (much cheaper).
                $text = AI::as('oliver', fn() => AI::complete($system, $prompt . "\n\nDo not search. Use only this text from the company's own website ({$l['website']}):\n" . $site['text'], 1200), true, $f);
            } else {
                [$text] = AI::as('oliver', fn() => AI::research($system, $prompt, 2, 2000), true, $f);
            }
            $r = AI::extractJson($text);
            if (!$r) {
                throw new \RuntimeException('The research answer could not be read.');
            }
            $email = strtolower(trim((string) ($r['email'] ?? '')));
            $upd = [
                'website' => self::cleanUrl((string) ($r['website'] ?? '')) ?: null,
                'email' => filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : null,
                'phone' => mb_substr(trim((string) ($r['phone'] ?? '')), 0, 40) ?: null,
                'linkedin' => self::cleanUrl((string) ($r['linkedin'] ?? '')) ?: null,
                'facebook' => self::cleanUrl((string) ($r['facebook'] ?? '')) ?: null,
                'instagram' => self::cleanUrl((string) ($r['instagram'] ?? '')) ?: null,
                'x_url' => self::cleanUrl((string) ($r['x'] ?? '')) ?: null,
                'industry' => mb_substr(trim((string) ($r['industry'] ?? '')), 0, 190) ?: null,
                'summary' => mb_substr(trim((string) ($r['summary'] ?? '')), 0, 2000) ?: null,
                'need' => mb_substr(trim((string) ($r['need'] ?? '')), 0, 1000) ?: null,
                'score' => max(1, min(10, (int) ($r['score'] ?? 5))),
                'reason' => mb_substr(trim((string) ($r['reason'] ?? '')), 0, 255) ?: null,
                'contact_name' => $directors[0] ?? null,
                'contact_role' => $directors ? 'Director' : null,
                'researched_at' => now(), 'error' => null, 'updated_at' => now(),
            ];
            // Read the company's own website: contact pages show emails that search results rarely do,
            // and the site links straight to its real social media profiles.
            $siteUrl = $upd['website'] ?? ($l['website'] ?: null);
            if ($siteUrl) {
                try {
                    $read = ($site && $l['website'] && rtrim((string) $l['website'], '/') === rtrim((string) $siteUrl, '/')) ? $site : SiteReader::read((string) $siteUrl);
                    $upd['email'] ??= $read['emails'][0] ?? null;
                    $upd['phone'] ??= isset($read['phones'][0]) ? mb_substr($read['phones'][0], 0, 40) : null;
                    foreach (['linkedin' => 'linkedin', 'facebook' => 'facebook', 'instagram' => 'instagram', 'x' => 'x_url'] as $k => $col) {
                        if (!empty($read['socials'][$k])) {
                            $upd[$col] = mb_substr($read['socials'][$k], 0, 255); // the site's own link beats a search guess
                        }
                    }
                    $upd['website'] ??= $siteUrl;
                } catch (\Throwable) {
                    // the website could not be read; keep what the search found
                }
            }
            $reachable = $upd['email'] !== null || $upd['phone'] !== null;
            if ($reachable || !(int) ($f['reachable_only'] ?? 1)) {
                $upd['status'] = 'researched';
                $upd['recheck_at'] = null;
            } elseif ((int) $l['recheck_count'] >= 2) {
                $upd['status'] = 'dropped'; // checked three times over six weeks: no way to reach them
            } else {
                $upd['status'] = 'unreachable';
                $upd['recheck_at'] = date('Y-m-d H:i:s', strtotime('+' . self::RECHECK_DAYS . ' days'));
            }
            if (in_array($l['status'], ['unreachable'], true)) {
                $upd['recheck_count'] = (int) $l['recheck_count'] + 1;
            }
        } catch (AgentBlocked $e) {
            throw $e; // paused or out of credits: leave the lead as it is for later
        } catch (\Throwable $e) {
            $upd = ['status' => $l['status'] === 'unreachable' ? 'unreachable' : 'failed', 'error' => mb_substr($e->getMessage(), 0, 255), 'updated_at' => now(),
                'recheck_at' => $l['status'] === 'unreachable' ? date('Y-m-d H:i:s', strtotime('+1 day')) : null];
            Log::error('Lead research ' . $l['id'] . ': ' . $e->getMessage());
        }
        DB::update('found_leads', $upd, 'id = :id', ['id' => $l['id']]);
        return DB::first('SELECT * FROM found_leads WHERE id = ?', [$l['id']]);
    }

    // ------------------------------------------------------------ 3. BritishCRM

    private static function crmCall(string $url, string $key, string $method, string $path, ?array $body = null): array
    {
        $res = Http::request($method, rtrim($url, '/') . $path, [
            'Authorization: Bearer ' . $key, 'Accept: application/json', 'Content-Type: application/json', 'X-Client: British AI Agents',
        ], $body !== null ? json_encode($body) : null, 30);
        return $res;
    }

    /** Checks a BritishCRM address and key; returns the company name. */
    public static function testCrm(string $url, string $key): string
    {
        if (!preg_match('#^https?://#i', $url)) {
            $url = 'https://' . $url;
        }
        $res = self::crmCall($url, $key, 'GET', '/api/v1/ping');
        if ($res['status'] === 0) {
            throw new \RuntimeException('BritishCRM could not be reached at that address.');
        }
        if ($res['status'] === 401) {
            throw new \RuntimeException('BritishCRM did not accept that key. Create a new one in BritishCRM under Integrations.');
        }
        if ($res['status'] >= 400 || empty($res['json']['ok'])) {
            throw new \RuntimeException((string) ($res['json']['error'] ?? 'That does not look like a BritishCRM address (HTTP ' . $res['status'] . ').'));
        }
        return (string) ($res['json']['company'] ?? 'BritishCRM');
    }

    public static function push(array $f, array $l): bool
    {
        $key = Crypt::decrypt((string) $f['crm_key']);
        [$first, $last] = array_pad(explode(' ', (string) $l['contact_name'], 2), 2, '');
        $res = self::crmCall((string) $f['crm_url'], $key, 'POST', '/api/v1/leads', [
            'external_ref' => 'baa-' . $f['id'] . '-' . $l['id'],
            'company' => $l['company_name'],
            'company_number' => $l['company_number'],
            'contact' => ['first_name' => $first, 'last_name' => $last, 'email' => (string) $l['email'], 'phone' => (string) $l['phone'], 'job_title' => (string) $l['contact_role']],
            'website' => (string) $l['website'],
            'linkedin' => (string) $l['linkedin'],
            'facebook' => (string) ($l['facebook'] ?? ''),
            'instagram' => (string) ($l['instagram'] ?? ''),
            'x' => (string) ($l['x_url'] ?? ''),
            'industry' => (string) $l['industry'],
            'address' => (string) $l['address'],
            'city' => (string) $l['postcode'],
            'research' => (string) $l['summary'],
            'need' => (string) $l['need'],
            'score' => $l['score'] !== null ? (int) $l['score'] : null,
            'score_reason' => (string) $l['reason'],
            'source' => 'British AI Agents',
            'message' => trim(($l['trigger_note'] ? $l['trigger_note'] . ' ' : '') . 'Registered at Companies House on ' . ($l['incorporated_on'] ? uk_date((string) $l['incorporated_on']) : 'an unknown date') . '. Found and researched by Scout.'
                . ((int) $l['agent_address'] ? ' The registered office is a formation agent or virtual office address, so post may not reach them.' : '')),
        ]);
        if (in_array($res['status'], [200, 201], true) && !empty($res['json']['ok'])) {
            DB::update('found_leads', ['crm_lead_id' => (string) $res['json']['id'], 'crm_link' => mb_substr((string) ($res['json']['url'] ?? ''), 0, 255) ?: null,
                'pushed_at' => now(), 'push_error' => null, 'updated_at' => now()], 'id = :id', ['id' => $l['id']]);
            return true;
        }
        $msg = (string) ($res['json']['error'] ?? ($res['status'] === 0 ? 'BritishCRM could not be reached.' : 'BritishCRM returned HTTP ' . $res['status'] . '.'));
        DB::update('found_leads', ['push_error' => mb_substr($msg, 0, 255), 'updated_at' => now()], 'id = :id', ['id' => $l['id']]);
        if (in_array($res['status'], [401, 402, 403], true)) {
            DB::update('lead_finders', ['crm_status' => 'error', 'crm_error' => mb_substr($msg, 0, 255), 'updated_at' => now()], 'id = :id', ['id' => $f['id']]);
        }
        if ($res['status'] === 429 || in_array($res['status'], [401, 402, 403], true)) {
            throw new CrmStop($msg);
        }
        return false;
    }

    /** Our own website enquiries also go to our BritishCRM, when our Scout is connected to it. */
    public static function sendEnquiry(array $lead): void
    {
        $f = DB::first("SELECT * FROM lead_finders WHERE owner_type = 'internal' AND crm_url IS NOT NULL AND crm_url <> '' AND crm_key IS NOT NULL AND (crm_status IS NULL OR crm_status <> 'error') ORDER BY id LIMIT 1");
        if (!$f || empty($lead['email'])) {
            return;
        }
        [$first, $last] = array_pad(explode(' ', trim((string) ($lead['name'] ?? '')), 2), 2, '');
        self::crmCall((string) $f['crm_url'], Crypt::decrypt((string) $f['crm_key']), 'POST', '/api/v1/leads', [
            'external_ref' => 'web-' . $lead['id'],
            'company' => (string) ($lead['company'] ?? ''),
            'contact' => ['first_name' => $first, 'last_name' => $last, 'email' => (string) $lead['email'], 'phone' => (string) ($lead['phone'] ?? '')],
            'source' => 'Website enquiry',
            'message' => (string) ($lead['message'] ?? ''),
        ]);
    }

    // ------------------------------------------------------------ 4. daily email

    private static function recipient(array $f): array
    {
        if ($f['owner_type'] === 'internal') {
            return [$f['email_to'] ?: (Settings::get('notify_email') ?: Settings::get('contact_email')), 'team', url('/admin/marketing/' . $f['agent_slug'])];
        }
        $c = DB::first('SELECT name, email FROM customers WHERE id = ?', [$f['owner_id']]);
        return [$f['email_to'] ?: ($c['email'] ?? ''), $c ? explode(' ', (string) $c['name'])[0] : 'there', url('/app/agents/' . $f['agent_slug'])];
    }

    public static function digest(array $f): bool
    {
        $rows = DB::select("SELECT * FROM found_leads WHERE finder_id = ? AND status = 'researched' AND researched_at >= ? AND score >= ? ORDER BY score DESC, id DESC LIMIT 25",
            [$f['id'], date('Y-m-d') . ' 00:00:00', (int) $f['min_score']]);
        DB::update('lead_finders', ['digest_date' => date('Y-m-d'), 'updated_at' => now()], 'id = :id', ['id' => $f['id']]);
        [$to, $name, $link] = self::recipient($f);
        if (!$rows || !$to) {
            return false;
        }
        $crm = self::crmConnected($f);
        $subject = 'Scout found ' . count($rows) . ' new ' . (count($rows) === 1 ? 'lead' : 'leads') . ' for you today';
        Mailer::send($to, $subject, View::render('emails/leads-digest', [
            'rows' => $rows, 'name' => $name, 'link' => $link, 'crm' => $crm, 'crmUrl' => (string) $f['crm_url'],
            'crmSignup' => Settings::get('britishcrm_url', 'https://britishcrm.com'),
        ]));
        return true;
    }

    // ------------------------------------------------------------ the regular run

    public static function run(float $deadline, bool $force = false): array
    {
        if (!CompaniesHouse::configured() || !AI::configured()) {
            return [];
        }
        $log = [];
        $today = date('Y-m-d');
        $finders = DB::select("SELECT f.*, a.slug AS agent_slug, a.name AS agent_name FROM lead_finders f JOIN agents a ON a.id = f.agent_id WHERE f.active = 1 ORDER BY f.research_date IS NOT NULL, f.research_date, f.id");
        foreach ($finders as $f) {
            if (microtime(true) > $deadline || !self::ready($f)) {
                continue;
            }
            $ownerKey = $f['owner_type'] === 'internal' ? 'internal' : 'c' . $f['owner_id'];
            $monthly = PHP_INT_MAX;
            if ($f['owner_type'] === 'customer') {
                $limits = Entitlements::forAgent((int) $f['owner_id'], (int) $f['agent_id']);
                if (!$limits) {
                    continue; // no active subscription
                }
                if (($why = AgentControl::blocked('customer', (int) $f['owner_id'], (int) $f['agent_id'])) !== null) {
                    DB::update('lead_finders', ['last_error' => mb_substr('Paused: ' . $why, 0, 255), 'updated_at' => now()], 'id = :id', ['id' => $f['id']]);
                    continue;
                }
                $monthly = (int) ($limits['leads_per_month'] ?? 100);
            }
            try {
                $log = array_merge($log, self::step($f, $deadline, $force, $monthly, $ownerKey, true));
            } catch (CrmStop $e) {
                $log[] = "Scout {$f['id']}: BritishCRM paused: " . $e->getMessage();
            } catch (\Throwable $e) {
                DB::update('lead_finders', ['last_error' => mb_substr($e->getMessage(), 0, 255), 'updated_at' => now()], 'id = :id', ['id' => $f['id']]);
                Log::error("Scout {$f['id']}: " . $e->getMessage());
                $log[] = "Scout {$f['id']} failed: " . $e->getMessage();
            }
        }
        return $log;
    }

    /**
     * One pass for one owner: gather candidates from the chosen sources, research a couple,
     * send good ones to BritishCRM, and send the daily email when the day's work is done.
     */
    public static function step(array $f, float $deadline, bool $force, int $monthly, string $ownerKey, bool $allowDigest): array
    {
        $log = [];
        $today = date('Y-m-d');
        $sources = self::sources($f);
        $hour = (int) date('G');
        $morning = $hour >= 6 || $force;
        if ($f['research_date'] !== $today) {
            $f['research_count'] = 0;
            $f['attempt_count'] = 0;
        }
        $done = (int) $f['research_count'];
        $attempts = (int) $f['attempt_count'];
        $daily = max(1, (int) $f['daily']);
        $maxAttempts = $daily * 2; // keeps research costs in check when many have no contact details
        if (AI::overBudget()) {
            $log[] = "Scout {$f['id']}: today's AI budget is used up, research continues tomorrow";
            $maxAttempts = 0;
        }
        $left = $maxAttempts > 0 ? min($daily - $done, $monthly - Entitlements::usage($ownerKey, 'leads')) : 0;

        // 1. Gather candidates.
        if (in_array('new', $sources, true) && $f['last_fetch'] !== $today && $morning) {
            [$found, $added] = self::fetch($f);
            $log[] = "Scout {$f['id']}: $found new companies, $added to look at";
        }
        if (in_array('overdue', $sources, true) && $morning && (!$f['established_fetch'] || strtotime($f['established_fetch']) < strtotime('-7 days'))) {
            $n = self::fetchEstablished($f);
            $log[] = "Scout {$f['id']}: $n established companies to check for overdue filings";
        }
        $pool = (int) DB::value("SELECT COUNT(*) FROM found_leads WHERE finder_id = ? AND status = 'new'", [$f['id']]);
        if ($left > 0 && in_array('overdue', $sources, true) && $pool < $left * 2 && microtime(true) < $deadline - 30) {
            $n = self::checkCandidates($f, 25, $deadline - 30);
            $pool += $n;
            if ($n) {
                $log[] = "Scout {$f['id']}: $n companies with overdue filings";
            }
        }
        $discoveredToday = $f['discover_date'] === $today ? (int) $f['discover_count'] : 0;
        if ($left > 0 && in_array('local', $sources, true) && $morning && $pool < $left * 2 && $discoveredToday < max(3, (int) ceil($daily / 3)) && microtime(true) < $deadline - 50) {
            $n = self::discover($f);
            $pool += $n;
            $log[] = "Scout {$f['id']}: $n local businesses found";
        }

        // 2. Research two per run: local businesses first (most likely to have contact details), then overdue, then new,
        //    plus leads without contact details whose three-week re-check is due.
        if ($left > 0 && $attempts < $maxAttempts && microtime(true) < $deadline - 25) {
            $rows = DB::select("SELECT * FROM found_leads WHERE finder_id = ? AND (status = 'new' OR (status = 'unreachable' AND recheck_at <= ?))
                ORDER BY CASE source WHEN 'local' THEN 0 WHEN 'overdue' THEN 1 ELSE 2 END, CASE WHEN status = 'new' THEN 0 ELSE 1 END, incorporated_on DESC, id DESC LIMIT "
                . min($left, 2, $maxAttempts - $attempts), [$f['id'], now()]);
            foreach ($rows as $l) {
                if (microtime(true) > $deadline - 25) {
                    break;
                }
                $r = self::research($f, $l);
                $attempts++;
                if ($r['status'] === 'researched') {
                    $done++;
                    Entitlements::addUsage($ownerKey, 'leads', 1);
                    $log[] = "Scout {$f['id']}: researched {$r['company_name']} ({$r['score']}/10)";
                } else {
                    $log[] = "Scout {$f['id']}: {$r['company_name']}: " . ($r['status'] === 'unreachable' ? 'no contact details yet, will check again' : $r['status']);
                }
            }
        }
        DB::update('lead_finders', ['research_date' => $today, 'research_count' => $done, 'attempt_count' => $attempts, 'last_error' => null, 'updated_at' => now()], 'id = :id', ['id' => $f['id']]);

        // 3. Send good leads on to BritishCRM.
        if (self::crmConnected($f)) {
            foreach (DB::select("SELECT * FROM found_leads WHERE finder_id = ? AND status = 'researched' AND pushed_at IS NULL AND score >= ? AND (push_error IS NULL OR updated_at < ?) ORDER BY id LIMIT 10",
                [$f['id'], (int) $f['min_score'], date('Y-m-d H:i:s', time() - 3600)]) as $l) {
                if (microtime(true) > $deadline) {
                    break;
                }
                if (self::push($f, $l)) {
                    $log[] = "Scout {$f['id']}: sent {$l['company_name']} to BritishCRM";
                }
            }
        }

        // 4. One email a day: when the daily number is reached, research is used up, or by 11am.
        if ($allowDigest && $f['digest_date'] !== $today && $done > 0 && $hour >= 7 && ($done >= $daily || $attempts >= $maxAttempts || $hour >= 11 || $left <= 0)) {
            if (self::digest($f)) {
                $log[] = "Scout {$f['id']}: daily email sent";
            }
        }
        return $log;
    }

    // ------------------------------------------------------------ helpers

    public static function niceName(string $ch): string
    {
        // Companies House gives "SURNAME, Forenames Middle".
        if (str_contains($ch, ',')) {
            [$last, $first] = array_map('trim', explode(',', $ch, 2));
            $first = explode(' ', $first)[0];
            return ucfirst(mb_strtolower($first)) . ' ' . mb_convert_case(mb_strtolower($last), MB_CASE_TITLE);
        }
        return mb_convert_case(mb_strtolower($ch), MB_CASE_TITLE);
    }

    public static function niceCompany(string $n): string
    {
        $t = mb_convert_case(mb_strtolower($n), MB_CASE_TITLE);
        return (string) preg_replace(['/\bLtd\b/i', '/\bLimited\b/', '/\bLlp\b/', '/\bPlc\b/', '/\bUk\b/'], ['Ltd', 'Limited', 'LLP', 'PLC', 'UK'], $t);
    }

    private static function cleanUrl(string $u): string
    {
        $u = trim($u);
        if ($u === '') {
            return '';
        }
        if (!preg_match('#^https?://#i', $u)) {
            $u = 'https://' . $u;
        }
        return filter_var($u, FILTER_VALIDATE_URL) && preg_match('#^https?://#i', $u) ? mb_substr($u, 0, 255) : '';
    }
}

