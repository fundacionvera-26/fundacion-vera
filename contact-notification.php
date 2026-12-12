<?php
declare(strict_types=1);

use PHPMailer\PHPMailer\PHPMailer;

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
ini_set('display_errors', '0');
ini_set('log_errors', '1');
ini_set('error_log', dirname(__DIR__) . '/private/contact-mailer-error.log');

function respond(int $status, array $payload): never
{
    http_response_code($status);
    echo json_encode($payload);
    exit;
}

function getStringField(array $payload, string $key): string
{
    $value = $payload[$key] ?? '';
    return is_string($value) ? trim($value) : '';
}

$allowedOrigins = [
    'https://fundacionverac.org',
    'https://www.fundacionverac.org',
];
$origin = $_SERVER['HTTP_ORIGIN'] ?? null;

if ($origin !== null && !in_array($origin, $allowedOrigins, true)) {
    respond(403, ['error' => 'origin_not_allowed']);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    respond(405, ['error' => 'method_not_allowed']);
}

$contentLength = (int) ($_SERVER['CONTENT_LENGTH'] ?? 0);
if ($contentLength > 16384) {
    respond(413, ['error' => 'request_too_large']);
}

$rawBody = file_get_contents('php://input');
if ($rawBody === false || strlen($rawBody) > 16384) {
    respond(413, ['error' => 'request_too_large']);
}
$submission = json_decode($rawBody === false ? '' : $rawBody, true);

if (!is_array($submission)) {
    respond(400, ['error' => 'invalid_json']);
}

if (!empty($submission['website'])) {
    respond(200, ['ok' => true]);
}

$name = getStringField($submission, 'full_name');
$email = getStringField($submission, 'email');
$company = getStringField($submission, 'company_organization');
$jobTitle = getStringField($submission, 'job_title');
$phone = getStringField($submission, 'phone');
$inquiryType = getStringField($submission, 'inquiry_type');
$message = getStringField($submission, 'message');

$allowedInquiryTypes = [
    'General inquiry',
    'The Creator\'s Grant',
    'The Creator Fund',
    'Exhibition & Presentation Grants',
    'Creative Residencies',
    'Partnerships & Press',
    'Brochure request',
    'Other',
];

if (
    $name === '' || strlen($name) > 200 ||
    filter_var($email, FILTER_VALIDATE_EMAIL) === false || strlen($email) > 320 ||
    strlen($company) > 200 || strlen($jobTitle) > 200 || strlen($phone) > 50 ||
    !in_array($inquiryType, $allowedInquiryTypes, true) ||
    $message === '' || strlen($message) > 10000
) {
    respond(400, ['error' => 'invalid_submission']);
}

$autoloadPath = __DIR__ . '/vendor/autoload.php';
if (!is_file($autoloadPath)) {
    error_log('Contact mailer dependency is not installed.');
    respond(503, ['error' => 'mailer_unavailable']);
}

require $autoloadPath;

$documentRoot = rtrim($_SERVER['DOCUMENT_ROOT'] ?? __DIR__, DIRECTORY_SEPARATOR);
$configPath = dirname($documentRoot) . '/private/contact-mailer-config.php';
if (!is_file($configPath)) {
    error_log('Contact mailer configuration is missing outside the document root.');
    respond(503, ['error' => 'mailer_unavailable']);
}

$config = require $configPath;
$requiredConfig = [
    'smtp_host',
    'smtp_port',
    'smtp_secure',
    'smtp_username',
    'smtp_password',
    'from_email',
    'notification_email',
];
if (!is_array($config)) {
    error_log('Contact mailer configuration must return an array.');
    respond(503, ['error' => 'mailer_unavailable']);
}

foreach ($requiredConfig as $key) {
    if (!isset($config[$key]) || $config[$key] === '') {
        error_log('Contact mailer configuration is missing a required setting.');
        respond(503, ['error' => 'mailer_unavailable']);
    }
}

if (
    filter_var($config['from_email'], FILTER_VALIDATE_EMAIL) === false ||
    filter_var($config['notification_email'], FILTER_VALIDATE_EMAIL) === false ||
    !in_array($config['smtp_secure'], ['ssl', 'tls'], true)
) {
    error_log('Contact mailer configuration contains invalid settings.');
    respond(503, ['error' => 'mailer_unavailable']);
}

$clientIp = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
$rateLimitPath = sys_get_temp_dir() . '/fundacion-verac-contact-' . hash('sha256', $clientIp) . '.lock';
$rateLimitFile = fopen($rateLimitPath, 'c+');
if ($rateLimitFile === false || !flock($rateLimitFile, LOCK_EX)) {
    if (is_resource($rateLimitFile)) {
        fclose($rateLimitFile);
    }
    error_log('Contact mailer could not access its rate limit store.');
    respond(503, ['error' => 'mailer_unavailable']);
}

rewind($rateLimitFile);
$lastSentAt = (int) stream_get_contents($rateLimitFile);
if ($lastSentAt > time() - 30) {
    flock($rateLimitFile, LOCK_UN);
    fclose($rateLimitFile);
    respond(429, ['error' => 'rate_limited']);
}

rewind($rateLimitFile);
if (!ftruncate($rateLimitFile, 0) || fwrite($rateLimitFile, (string) time()) === false || !fflush($rateLimitFile)) {
    flock($rateLimitFile, LOCK_UN);
    fclose($rateLimitFile);
    error_log('Contact mailer could not update its rate limit store.');
    respond(503, ['error' => 'mailer_unavailable']);
}
flock($rateLimitFile, LOCK_UN);
fclose($rateLimitFile);

try {
    $mailer = new PHPMailer(true);
    $mailer->isSMTP();
    $mailer->Host = (string) $config['smtp_host'];
    $mailer->SMTPAuth = true;
    $mailer->Username = (string) $config['smtp_username'];
    $mailer->Password = (string) $config['smtp_password'];
    $mailer->Port = (int) $config['smtp_port'];
    $mailer->SMTPSecure = $config['smtp_secure'] === 'ssl'
        ? PHPMailer::ENCRYPTION_SMTPS
        : PHPMailer::ENCRYPTION_STARTTLS;
    $mailer->CharSet = PHPMailer::CHARSET_UTF8;
    $mailer->setFrom((string) $config['from_email'], 'Fundación Verac Website');
    $mailer->addAddress((string) $config['notification_email']);
    $mailer->addReplyTo($email, $name);
    $mailer->Subject = 'Website enquiry: ' . $inquiryType;
    $mailer->Body = implode("\n", [
        'New enquiry submitted through fundacionverac.org',
        '',
        'Name: ' . $name,
        'Email: ' . $email,
        'Company/Organization: ' . ($company !== '' ? $company : 'Not provided'),
        'Job title: ' . ($jobTitle !== '' ? $jobTitle : 'Not provided'),
        'Phone: ' . ($phone !== '' ? $phone : 'Not provided'),
        'Inquiry type: ' . $inquiryType,
        '',
        'Message:',
        $message,
    ]);
    $mailer->send();
} catch (Throwable $error) {
    error_log('Contact email notification failed: ' . $error->getMessage());
    respond(502, ['error' => 'notification_failed']);
}

respond(200, ['ok' => true]);
