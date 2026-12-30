<?php
declare(strict_types=1);

// Messages are only e-mailed, never stored on the server or written to logs.
// A failed send may return a technical reason. That reason must not include the form contents.

// A PHP warning printed into the response would break the JSON the page expects
ini_set('display_errors', '0');

$wantsJson = str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json');

// Prefer the config outside the site folder. The copy beside this script is only for local testing.
$configPath = dirname(__DIR__) . '/kontakt-config.php';
if (!is_file($configPath)) {
    $configPath = __DIR__ . '/kontakt-config.php';
}
if (!is_file($configPath)) {
    respond('error', $wantsJson, 500, 'Brak pliku kontakt-config.php.');
}

$config = require $configPath;
if (!is_array($config)) {
    respond('error', $wantsJson, 500, 'Plik kontakt-config.php nie zwraca ustawień formularza.');
}

function respond(string $status, bool $wantsJson, int $httpCode = 200, string $reason = ''): never
{
    $reason = publicReason($reason);

    if ($wantsJson) {
        http_response_code($httpCode);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        $payload = ['status' => $status];
        if ($reason !== '') {
            $payload['reason'] = $reason;
        }
        echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    } else {
        $location = '/?formularz=' . rawurlencode($status);
        if ($reason !== '') {
            $location .= '&powod=' . rawurlencode($reason);
        }
        header('Location: ' . $location . '#umow-sie', true, 303);
    }
    exit;
}

function publicReason(string $reason): string
{
    $reason = trim(preg_replace('/\s+/', ' ', $reason) ?? '');
    return mb_substr($reason, 0, 300);
}

function field(string $name, int $maxLength): string
{
    $value = trim((string)($_POST[$name] ?? ''));
    return mb_substr($value, 0, $maxLength);
}

function singleLine(string $value): string
{
    return trim(preg_replace('/[\r\n\t]+/', ' ', $value) ?? '');
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    respond('error', $wantsJson, 405, 'Formularz przyjmuje tylko wysłanie metodą POST.');
}

// Honeypot filled in: pretend success so bots get no signal
if (field('strona', 200) !== '') {
    respond('ok', $wantsJson);
}

$name = singleLine(field('imie', 100));
$surname = singleLine(field('nazwisko', 100));
$email = singleLine(field('email', 254));
$phone = singleLine(field('telefon', 30));
$message = field('wiadomosc', 5000);
$consent = ($_POST['zgoda'] ?? '') === '1';

if (
    $name === '' || $surname === '' || $message === '' || !$consent
    || filter_var($email, FILTER_VALIDATE_EMAIL) === false
    || ($phone !== '' && !preg_match('/^[0-9+()\s.-]{6,30}$/', $phone))
) {
    respond('invalid', $wantsJson, 422);
}

$body = "Imię i nazwisko: {$name} {$surname}\n"
    . "E-mail: {$email}\n"
    . 'Telefon: ' . ($phone !== '' ? $phone : '(nie podano)') . "\n"
    . 'Zgoda na przetwarzanie danych: tak (' . date('Y-m-d H:i') . ")\n\n"
    . "Wiadomość:\n{$message}\n";

$result = sendMail($config, $email, "{$name} {$surname}", $body);
respond($result['ok'] ? 'ok' : 'error', $wantsJson, $result['ok'] ? 200 : 500, $result['ok'] ? '' : $result['reason']);

function encodeHeader(string $text): string
{
    return '=?UTF-8?B?' . base64_encode($text) . '?=';
}

function sendMail(array $config, string $replyTo, string $replyName, string $body): array
{
    $fromHeader = encodeHeader($config['from_name']) . " <{$config['from']}>";
    $headers = [
        'From' => $fromHeader,
        'Reply-To' => encodeHeader($replyName) . " <{$replyTo}>",
        'MIME-Version' => '1.0',
        'Content-Type' => 'text/plain; charset=UTF-8',
        'Content-Transfer-Encoding' => 'base64',
    ];
    $encodedBody = chunk_split(base64_encode($body));
    $subject = encodeHeader($config['subject']);

    if (empty($config['smtp']['host'])) {
        error_clear_last();
        $sent = mail($config['to'], $subject, $encodedBody, $headers, '-f' . $config['from']);
        if ($sent) {
            return ['ok' => true, 'reason' => ''];
        }

        $last = error_get_last();
        $detail = is_array($last) ? (string)($last['message'] ?? '') : '';
        $reason = 'PHP mail() nie wysłało wiadomości.';
        if ($detail !== '') {
            $reason .= ' ' . $detail;
        }
        return ['ok' => false, 'reason' => $reason];
    }

    $headers['To'] = "<{$config['to']}>";
    $headers['Subject'] = $subject;
    $headers['Date'] = date('r');
    $headers['Message-ID'] = '<' . bin2hex(random_bytes(16)) . '@' . substr(strrchr($config['from'], '@'), 1) . '>';
    $raw = '';
    foreach ($headers as $key => $value) {
        $raw .= "{$key}: {$value}\r\n";
    }
    $raw .= "\r\n" . str_replace("\n", "\r\n", rtrim($encodedBody));

    return smtpSend($config['smtp'], $config['from'], $config['to'], $raw);
}

function smtpSend(array $smtp, string $from, string $to, string $data): array
{
    $secure = $smtp['encryption'] ?? '';
    $remote = ($secure === 'ssl' ? 'ssl://' : 'tcp://') . $smtp['host'] . ':' . (int)$smtp['port'];
    $socket = @stream_socket_client($remote, $errno, $errstr, 15);
    if ($socket === false) {
        $detail = trim($errstr !== '' ? $errstr : ('kod ' . $errno));
        return ['ok' => false, 'reason' => 'Nie można połączyć się z serwerem SMTP. ' . $detail];
    }
    stream_set_timeout($socket, 15);

    $lastResponse = '';
    $read = static function () use ($socket, &$lastResponse): string {
        $response = '';
        while (($line = fgets($socket, 515)) !== false) {
            $response .= $line;
            if (strlen($line) < 4 || $line[3] === ' ') {
                break;
            }
        }
        $lastResponse = $response;
        return $response;
    };
    $expect = static function (string $command, array $codes) use ($socket, $read): bool {
        fwrite($socket, $command . "\r\n");
        return in_array((int)substr($read(), 0, 3), $codes, true);
    };
    $fail = static function (string $step) use (&$socket, &$lastResponse): array {
        $detail = trim(preg_replace('/\s+/', ' ', $lastResponse) ?? '');
        $reason = $step;
        if ($detail !== '') {
            $reason .= ' Odpowiedź serwera: ' . $detail;
        }
        if (is_resource($socket)) {
            fclose($socket);
        }
        return ['ok' => false, 'reason' => $reason];
    };

    $hostname = $_SERVER['SERVER_NAME'] ?? 'localhost';
    if ((int)substr($read(), 0, 3) !== 220) {
        return $fail('Serwer SMTP nie przyjął połączenia.');
    }
    if (!$expect("EHLO {$hostname}", [250])) {
        return $fail('Serwer SMTP odrzucił powitanie EHLO.');
    }

    if ($secure === 'tls') {
        if (!$expect('STARTTLS', [220])) {
            return $fail('Serwer SMTP odrzucił STARTTLS.');
        }
        if (!stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
            return $fail('Nie udało się włączyć szyfrowania TLS.');
        }
        if (!$expect("EHLO {$hostname}", [250])) {
            return $fail('Serwer SMTP odrzucił powitanie EHLO po TLS.');
        }
    }

    if (!$expect('AUTH LOGIN', [334])) {
        return $fail('Serwer SMTP nie przyjął logowania.');
    }
    if (!$expect(base64_encode((string)($smtp['username'] ?? '')), [334])) {
        return $fail('Serwer SMTP odrzucił login skrzynki.');
    }
    if (!$expect(base64_encode((string)($smtp['password'] ?? '')), [235])) {
        return $fail('Serwer SMTP odrzucił hasło skrzynki.');
    }
    if (!$expect("MAIL FROM:<{$from}>", [250])) {
        return $fail('Serwer SMTP odrzucił adres nadawcy.');
    }
    if (!$expect("RCPT TO:<{$to}>", [250, 251])) {
        return $fail('Serwer SMTP odrzucił adres odbiorcy.');
    }
    if (!$expect('DATA', [354])) {
        return $fail('Serwer SMTP nie przyjął treści wiadomości.');
    }
    // Dot-stuffing: lines starting with "." must be escaped in SMTP DATA
    if (!$expect(preg_replace('/^\./m', '..', $data) . "\r\n.", [250])) {
        return $fail('Serwer SMTP nie potwierdził wysłania wiadomości.');
    }

    fwrite($socket, "QUIT\r\n");
    fclose($socket);
    return ['ok' => true, 'reason' => ''];
}
