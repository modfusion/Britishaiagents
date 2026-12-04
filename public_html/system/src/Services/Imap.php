<?php
declare(strict_types=1);

namespace App\Services;

/**
 * Minimal IMAP client over sockets (PHP 8.4 no longer ships the imap extension).
 * Supports SSL (993), STARTTLS (143) and the commands Ray needs.
 */
final class Imap
{
    /** @var resource|null */
    private $fp = null;
    private int $tag = 0;

    public function __construct(private string $host, private int $port, private string $enc = 'ssl')
    {
    }

    public function connect(): void
    {
        $remote = ($this->enc === 'ssl' ? 'ssl://' : 'tcp://') . $this->host . ':' . $this->port;
        $ctx = stream_context_create(['ssl' => ['verify_peer' => true, 'verify_peer_name' => true, 'SNI_enabled' => true]]);
        $fp = @stream_socket_client($remote, $errno, $errstr, 20, STREAM_CLIENT_CONNECT, $ctx);
        if (!$fp) {
            throw new \RuntimeException("Could not connect to the mail server {$this->host}:{$this->port} ($errstr). Check the server name, port and security setting.");
        }
        stream_set_timeout($fp, 30);
        $this->fp = $fp;
        $greeting = $this->readLine();
        if (!str_starts_with($greeting, '* OK') && !str_starts_with($greeting, '* PREAUTH')) {
            throw new \RuntimeException('The mail server did not respond as expected.');
        }
        if ($this->enc === 'tls') {
            $this->expectOk('STARTTLS');
            if (!stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT | STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT)) {
                throw new \RuntimeException('Could not start a secure connection (STARTTLS).');
            }
        }
    }

    public function login(string $user, string $pass): void
    {
        $r = $this->command('LOGIN ' . self::quote($user) . ' ' . self::quote($pass));
        if ($r['status'] !== 'OK') {
            $said = trim((string) preg_replace('/^(NO|BAD)\s*/i', '', $r['message']));
            $google = (bool) preg_match('/gmail|google/i', $this->host);
            $hint = $google
                ? 'Gmail needs an app password, not your normal password (2-Step Verification must be on), or use "Sign in with Google" instead.'
                : 'Check the username and password. If you use iCloud, create an app password and use that.';
            throw new \RuntimeException('The mail server rejected the sign-in for ' . $user . ($said !== '' ? ' (it said: ' . mb_substr($said, 0, 160) . ')' : '') . '. ' . $hint);
        }
    }

    /** Sign in with an OAuth access token (Google and Microsoft): SASL XOAUTH2. */
    public function loginOAuth(string $user, string $token): void
    {
        $tag = 'A' . (++$this->tag);
        $this->write("$tag AUTHENTICATE XOAUTH2 " . base64_encode("user=$user\x01auth=Bearer $token\x01\x01") . "\r\n");
        $detail = '';
        while (true) {
            $line = $this->readLine();
            if (str_starts_with($line, '+')) {
                $detail = (string) base64_decode(trim(substr($line, 1)));
                $this->write("\r\n"); // the server sent an error challenge; end the exchange
                continue;
            }
            if (str_starts_with($line, $tag . ' ')) {
                if (strtoupper(strtok(substr($line, strlen($tag) + 1), ' ')) === 'OK') {
                    return;
                }
                $j = json_decode($detail, true);
                throw new \RuntimeException('The mail server did not accept the ' . (str_contains($this->host, 'gmail') ? 'Google' : 'Microsoft') . ' sign-in' . (is_array($j) && !empty($j['status']) ? ' (' . $j['status'] . ')' : '') . '. Open the mailbox settings and press "Sign in again". For a work account, IMAP may need to be switched on by your IT admin.');
            }
        }
    }

    /** @return int UIDVALIDITY */
    public function select(string $folder = 'INBOX'): int
    {
        $r = $this->expectOk('SELECT ' . self::quote($folder));
        foreach ($r['items'] as $it) {
            if (preg_match('/UIDVALIDITY (\d+)/i', $it['text'], $m)) {
                return (int) $m[1];
            }
        }
        return 0;
    }

    /** UIDs greater than $lastUid, or received since $sinceDays days when starting fresh. */
    public function newUids(int $lastUid, int $sinceDays = 3): array
    {
        $cmd = $lastUid > 0 ? 'UID SEARCH UID ' . ($lastUid + 1) . ':*' : 'UID SEARCH SINCE ' . date('d-M-Y', strtotime("-$sinceDays days"));
        $r = $this->expectOk($cmd);
        $uids = [];
        foreach ($r['items'] as $it) {
            if (preg_match('/^\* SEARCH(.*)$/i', trim($it['text']), $m)) {
                foreach (preg_split('/\s+/', trim($m[1])) as $u) {
                    if ($u !== '' && (int) $u > $lastUid) {
                        $uids[] = (int) $u;
                    }
                }
            }
        }
        sort($uids);
        return $uids;
    }

    /** Raw message source (first 400 KB), plus the server's received date. */
    public function fetch(int $uid): ?array
    {
        $r = $this->expectOk('UID FETCH ' . $uid . ' (UID INTERNALDATE BODY.PEEK[]<0.400000>)');
        foreach ($r['items'] as $it) {
            if (stripos($it['text'], 'FETCH') !== false && $it['literals']) {
                $date = preg_match('/INTERNALDATE "([^"]+)"/i', $it['text'], $m) ? strtotime($m[1]) : time();
                return ['raw' => $it['literals'][0], 'date' => $date ?: time()];
            }
        }
        return null;
    }

    /** Find the Drafts folder (special-use flag first, then common names). */
    public function draftsFolder(): ?string
    {
        $r = $this->command('LIST "" "*"');
        $names = [];
        foreach ($r['items'] as $it) {
            if (!preg_match('/^\* LIST \(([^)]*)\) (?:"[^"]*"|NIL) (.+)$/i', trim($it['text']), $m)) {
                continue;
            }
            $name = trim($m[2]);
            if ($name === '' && $it['literals']) {
                $name = $it['literals'][0];
            }
            $name = trim($name, '"');
            if (stripos($m[1], '\\Drafts') !== false) {
                return $name;
            }
            $names[] = $name;
        }
        foreach (['Drafts', 'INBOX.Drafts', '[Gmail]/Drafts', 'Draft', 'INBOX/Drafts'] as $candidate) {
            foreach ($names as $n) {
                if (strcasecmp($n, $candidate) === 0) {
                    return $n;
                }
            }
        }
        return null;
    }

    /** The Sent folder (special-use flag first, then common names), or null. */
    public function sentFolder(): ?string
    {
        $r = $this->command('LIST "" "*"');
        $names = [];
        foreach ($r['items'] as $it) {
            if (!preg_match('/^\* LIST \(([^)]*)\) (?:"[^"]*"|NIL) (.+)$/i', trim($it['text']), $m)) {
                continue;
            }
            $name = trim(trim($m[2]) === '' && $it['literals'] ? $it['literals'][0] : trim($m[2]), '"');
            if (stripos($m[1], '\\Sent') !== false) {
                return $name;
            }
            $names[] = $name;
        }
        foreach (['Sent', 'Sent Items', 'Sent Messages', 'INBOX.Sent', '[Gmail]/Sent Mail', '[Google Mail]/Sent Mail', 'INBOX/Sent', 'Sent Mail'] as $candidate) {
            foreach ($names as $n) {
                if (strcasecmp($n, $candidate) === 0) {
                    return $n;
                }
            }
        }
        return null;
    }

    /** The newest $n message UIDs in the selected folder. */
    public function lastUids(int $n): array
    {
        $r = $this->expectOk('UID SEARCH SINCE ' . date('d-M-Y', strtotime('-120 days')));
        $uids = [];
        foreach ($r['items'] as $it) {
            if (preg_match('/^\* SEARCH(.*)$/i', trim($it['text']), $m)) {
                foreach (preg_split('/\s+/', trim($m[1])) as $u) {
                    if ($u !== '') {
                        $uids[] = (int) $u;
                    }
                }
            }
        }
        sort($uids);
        return array_slice($uids, -$n);
    }

    /** The hierarchy separator, such as "/" or "." (20i and many hosts use "."). */
    public function delimiter(): string
    {
        $r = $this->command('LIST "" ""');
        foreach ($r['items'] as $it) {
            if (preg_match('/^\* LIST \([^)]*\) "([^"]+)"/i', trim($it['text']), $m)) {
                return $m[1];
            }
        }
        return '/';
    }

    /** Gmail: add labels to a message in the selected folder. The message stays in the inbox. */
    public function gmailLabels(int $uid, array $labels): bool
    {
        if (!$labels) {
            return true;
        }
        return $this->command("UID STORE $uid +X-GM-LABELS (" . implode(' ', array_map(fn(string $l): string => self::quote($l), $labels)) . ')')['status'] === 'OK';
    }

    /** Other providers: put a copy in a folder, creating it the first time. The original stays in the inbox. */
    public function copyTo(int $uid, string $folder): bool
    {
        $this->command('CREATE ' . self::quote($folder)); // fails harmlessly if it already exists
        return $this->command("UID COPY $uid " . self::quote($folder))['status'] === 'OK';
    }

    /** Save a message into a folder (used to put reply drafts in the user's Drafts). */
    public function append(string $folder, string $raw, string $flags = '(\\Draft \\Seen)'): void
    {
        $raw = self::crlf($raw);
        $tag = 'A' . (++$this->tag);
        $this->write("$tag APPEND " . self::quote($folder) . " $flags {" . strlen($raw) . "}\r\n");
        $line = $this->readLine();
        if (!str_starts_with($line, '+')) {
            throw new \RuntimeException('The mail server would not accept the draft: ' . trim($line));
        }
        $this->write($raw . "\r\n");
        while (true) {
            $line = $this->readLine();
            if (str_starts_with($line, $tag . ' ')) {
                if (!preg_match('/^' . $tag . ' OK/i', $line)) {
                    throw new \RuntimeException('Saving the draft failed: ' . trim($line));
                }
                return;
            }
        }
    }

    /** Remove earlier drafts that reply to the given Message-ID, so the user never sees a stale draft. */
    public function removeDraftsFor(string $folder, string $inReplyTo): int
    {
        if ($inReplyTo === '' || strpbrk($inReplyTo, "\"\r\n") !== false) {
            return 0;
        }
        if ($this->command('SELECT ' . self::quote($folder))['status'] !== 'OK') {
            return 0;
        }
        $r = $this->command('UID SEARCH HEADER In-Reply-To "' . $inReplyTo . '"');
        $uids = [];
        foreach ($r['items'] as $it) {
            if (preg_match('/^\* SEARCH\s*(.*)$/i', $it['text'], $m)) {
                $uids = array_merge($uids, array_filter(array_map('intval', preg_split('/\s+/', trim($m[1])))));
            }
        }
        if (!$uids) {
            return 0;
        }
        $set = implode(',', $uids);
        $this->command("UID STORE $set +FLAGS.SILENT (\\Deleted)");
        if ($this->command("UID EXPUNGE $set")['status'] !== 'OK') {
            $this->command('EXPUNGE');
        }
        return count($uids);
    }

    public function logout(): void
    {
        if ($this->fp) {
            try {
                $this->command('LOGOUT');
            } catch (\Throwable) {
            }
            fclose($this->fp);
            $this->fp = null;
        }
    }

    // ------------------------------------------------------------ protocol

    private function expectOk(string $cmd): array
    {
        $r = $this->command($cmd);
        if ($r['status'] !== 'OK') {
            throw new \RuntimeException('Mail server error: ' . $r['message']);
        }
        return $r;
    }

    /** Send a command; collect untagged responses (with literals) until the tagged reply. */
    public function command(string $cmd): array
    {
        $tag = 'A' . (++$this->tag);
        $this->write("$tag $cmd\r\n");
        $items = [];
        while (true) {
            $line = $this->readLine();
            if (str_starts_with($line, $tag . ' ')) {
                $rest = substr($line, strlen($tag) + 1);
                $status = strtoupper(strtok($rest, ' '));
                return ['status' => $status, 'message' => trim($rest), 'items' => $items];
            }
            $item = ['text' => '', 'literals' => []];
            // A response can contain literals {n}: read exactly n bytes, then continue the line.
            while (preg_match('/\{(\d+)\}\r\n$/', $line, $m)) {
                $item['text'] .= substr($line, 0, -strlen($m[0]));
                $item['literals'][] = $this->readBytes((int) $m[1]);
                $line = $this->readLine();
            }
            $item['text'] .= rtrim($line, "\r\n");
            $items[] = $item;
        }
    }

    private function write(string $data): void
    {
        if (!$this->fp || fwrite($this->fp, $data) === false) {
            throw new \RuntimeException('Lost the connection to the mail server.');
        }
    }

    private function readLine(): string
    {
        $line = fgets($this->fp);
        if ($line === false) {
            throw new \RuntimeException('The mail server stopped responding.');
        }
        return $line;
    }

    private function readBytes(int $n): string
    {
        $buf = '';
        while (strlen($buf) < $n) {
            $chunk = fread($this->fp, min(65536, $n - strlen($buf)));
            if ($chunk === false || $chunk === '') {
                throw new \RuntimeException('The mail server stopped responding while sending a message.');
            }
            $buf .= $chunk;
        }
        return $buf;
    }

    private static function quote(string $s): string
    {
        return '"' . str_replace(['\\', '"'], ['\\\\', '\\"'], $s) . '"';
    }

    public static function crlf(string $s): string
    {
        return preg_replace("/\r?\n/", "\r\n", $s);
    }
}
