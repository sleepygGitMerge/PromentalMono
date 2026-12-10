<?php
declare(strict_types=1);

// Messages are only e-mailed, never stored on the server or written to logs.

// A PHP warning printed into the response would break the JSON the page expects
ini_set('display_errors', '0');

$config = require __DIR__ . '/kontakt-config.php';

$wantsJson = str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json');

function respond(string $status, bool $wantsJson, int $httpCode = 200): never
{
    if ($wantsJson) {
        http_response_code($httpCode);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        echo json_encode(['status' => $status]);
    } else {
        header('Location: /?formularz=' . rawurlencode($status) . '#umow-sie', true, 303);
    }
    exit;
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
    respond('error', $wantsJson, 405);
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

$sent = sendMail($config, $email, "{$name} {$surname}", $body);
respond($sent ? 'ok' : 'error', $wantsJson, $sent ? 200 : 500);

function encodeHeader(string $text): string
{
    return '=?UTF-8?B?' . base64_encode($text) . '?=';
}

function sendMail(array $config, string $replyTo, string $replyName, string $body): bool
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
        return mail($config['to'], $subject, $encodedBody, $headers, '-f' . $config['from']);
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

function smtpSend(array $smtp, string $from, string $to, string $data): bool
{
    $secure = $smtp['encryption'] ?? '';
    $remote = ($secure === 'ssl' ? 'ssl://' : 'tcp://') . $smtp['host'] . ':' . (int)$smtp['port'];
    $socket = @stream_socket_client($remote, $errno, $errstr, 15);
    if ($socket === false) {
        return false;
    }
    stream_set_timeout($socket, 15);

    $read = static function () use ($socket): string {
        $response = '';
        while (($line = fgets($socket, 515)) !== false) {
            $response .= $line;
            if (strlen($line) < 4 || $line[3] === ' ') {
                break;
            }
        }
        return $response;
    };
    $cmd = static function (string $command, array $expect) use ($socket, $read): bool {
        fwrite($socket, $command . "\r\n");
        return in_array((int)substr($read(), 0, 3), $expect, true);
    };

    $hostname = $_SERVER['SERVER_NAME'] ?? 'localhost';
    $ok = (int)substr($read(), 0, 3) === 220
        && $cmd("EHLO {$hostname}", [250]);

    if ($ok && $secure === 'tls') {
        $ok = $cmd('STARTTLS', [220])
            && stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)
            && $cmd("EHLO {$hostname}", [250]);
    }

    $ok = $ok
        && $cmd('AUTH LOGIN', [334])
        && $cmd(base64_encode($smtp['username']), [334])
        && $cmd(base64_encode($smtp['password']), [235])
        && $cmd("MAIL FROM:<{$from}>", [250])
        && $cmd("RCPT TO:<{$to}>", [250, 251])
        && $cmd('DATA', [354])
        // Dot-stuffing: lines starting with "." must be escaped in SMTP DATA
        && $cmd(preg_replace('/^\./m', '..', $data) . "\r\n.", [250]);

    $cmd('QUIT', [221]);
    fclose($socket);
    return $ok;
}
