<?php
/**
 * MDOC CRM Push Bridge for THE CURVE
 * Project API Key strictly assigned: 132b5197-bff7-4aa5-89f4-3c0cab7f6a45
 */

ignore_user_abort(true);
date_default_timezone_set('Asia/Kolkata');

// Response headers
header('Content-Type: application/json; charset=UTF-8');

$allowedHosts = [
    'thecurvevirar.com',
    'www.thecurvevirar.com',
    'localhost',
    '127.0.0.1',
];

$originHeader  = isset($_SERVER['HTTP_ORIGIN']) ? trim($_SERVER['HTTP_ORIGIN']) : '';
$refererHeader = isset($_SERVER['HTTP_REFERER']) ? trim($_SERVER['HTTP_REFERER']) : '';

if ($originHeader !== '') {
    $originHost = strtolower((string)parse_url($originHeader, PHP_URL_HOST));
    if (in_array($originHost, $allowedHosts, true)) {
        header('Access-Control-Allow-Origin: ' . $originHeader);
        header('Vary: Origin');
    }
}
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

// Handle preflight OPTIONS request
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

// Only accept POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['status' => 'error', 'message' => 'Only POST method is allowed']);
    exit();
}

// 1. Origin / Referer & automated bot User-Agent guard
$requestHostValid = true;
if ($originHeader !== '') {
    $oHost = strtolower((string)parse_url($originHeader, PHP_URL_HOST));
    $requestHostValid = in_array($oHost, $allowedHosts, true);
} elseif ($refererHeader !== '') {
    $rHost = strtolower((string)parse_url($refererHeader, PHP_URL_HOST));
    $requestHostValid = in_array($rHost, $allowedHosts, true);
} else {
    $ua = strtolower(isset($_SERVER['HTTP_USER_AGENT']) ? trim($_SERVER['HTTP_USER_AGENT']) : '');
    if ($ua === '' || preg_match('/\b(curl|wget|python|go-http-client|java|libwww|httpclient|scrapy|bot|spider|crawler)\b/i', $ua)) {
        $requestHostValid = false;
    }
}

if (!$requestHostValid) {
    http_response_code(403);
    echo json_encode(['status' => 'error', 'message' => 'Forbidden origin']);
    exit();
}

// Read incoming data (support both JSON payload and Form POST)
$rawInput = file_get_contents('php://input');
$inputData = json_decode($rawInput, true);

if (!is_array($inputData)) {
    $inputData = $_POST;
}

// 2. Bot traps: Honeypot & ultra-fast submission (<700ms) -> silent drop
$honeypot = '';
if (isset($inputData['hp'])) {
    $honeypot = trim((string)$inputData['hp']);
} elseif (isset($inputData['alt_contact_ref'])) {
    $honeypot = trim((string)$inputData['alt_contact_ref']);
}

if ($honeypot !== '') {
    http_response_code(200);
    echo json_encode(['status' => 'ignored', 'message' => 'Accepted']);
    exit();
}

if (isset($inputData['elapsed_ms']) && is_numeric($inputData['elapsed_ms'])) {
    $elapsedMs = (int)$inputData['elapsed_ms'];
    if ($elapsedMs > 0 && $elapsedMs < 700) {
        http_response_code(200);
        echo json_encode(['status' => 'ignored', 'message' => 'Accepted']);
        exit();
    }
}

// 3. Strict Name validation (blocks numbers, URLs, gibberish, keyboard mash)
$rawName = isset($inputData['name']) ? (string)$inputData['name'] : (isset($inputData['Name']) ? (string)$inputData['Name'] : '');
$fullName = trim((string)preg_replace('/\s+/u', ' ', $rawName));
$nameLen = function_exists('mb_strlen') ? mb_strlen($fullName, 'UTF-8') : strlen($fullName);

if ($nameLen < 2 || $nameLen > 60 || !preg_match('/^[\p{L}][\p{L}\p{M} .\'\-]*$/u', $fullName)) {
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => 'Please enter a valid full name']);
    exit();
}
if (preg_match('/(https?:\/\/|www\.|\.(com|net|org|xyz|top|ru|info|biz)\b)/i', $fullName)) {
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => 'Invalid name']);
    exit();
}

$lettersOnly = (string)preg_replace('/[^\p{L}\p{M}]/u', '', $fullName);
$lettersLen  = function_exists('mb_strlen') ? mb_strlen($lettersOnly, 'UTF-8') : strlen($lettersOnly);
if ($lettersLen < 2 || preg_match('/(.)\1{3,}/iu', $lettersOnly)) {
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => 'Please enter a valid full name']);
    exit();
}
if (preg_match('/^[A-Za-z]+$/', $lettersOnly) && strlen($lettersOnly) >= 4 && !preg_match('/[aeiouy]/i', $lettersOnly)) {
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => 'Please enter a valid full name']);
    exit();
}

$blockedNames = [
    'test','testing','asdf','asdfg','asdfgh','asdfghjkl','qwerty','qwertyuiop','qwe',
    'abc','abcd','abcdef','xyz','fake','demo','dummy','none','null','name','sample',
    'user','admin','xxx','nil','na','no','yes','ok','hi','hello'
];
if (in_array(strtolower($lettersOnly), $blockedNames, true)) {
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => 'Please enter your real name']);
    exit();
}

// Strip optional leading salutation before splitting into FirstName / LastName for MDOC
$cleanFullName = (string)preg_replace('/^(mr|mrs|ms|miss|dr|shri|smt)\.?\s+/iu', '', $fullName);
if ($cleanFullName === '') {
    $cleanFullName = $fullName;
}
$nameParts = preg_split('/\s+/u', $cleanFullName, 2);
$firstName = isset($nameParts[0]) ? (string)preg_replace('/[^a-zA-Z]/', '', $nameParts[0]) : '';
$lastName  = isset($nameParts[1]) ? (string)preg_replace('/[^a-zA-Z]/', '', $nameParts[1]) : '';

if ($firstName === '') {
    $firstName = 'Guest';
}
if ($lastName === '') {
    $lastName = 'Lead';
}
$firstName = substr($firstName, 0, 50);
$lastName  = substr($lastName, 0, 50);

// 4. Strict Indian 10-digit Mobile validation (starts with 6-9, blocks dummy/sequential/repeated numbers)
$rawPhone = isset($inputData['phone']) ? (string)$inputData['phone'] : (isset($inputData['Phone']) ? (string)$inputData['Phone'] : '');
$digits = (string)preg_replace('/\D/', '', $rawPhone);
if (strlen($digits) === 14 && substr($digits, 0, 4) === '0091') {
    $digits = substr($digits, 4);
} elseif (strlen($digits) === 13 && substr($digits, 0, 3) === '091') {
    $digits = substr($digits, 3);
} elseif (strlen($digits) === 12 && substr($digits, 0, 2) === '91') {
    $digits = substr($digits, 2);
} elseif (strlen($digits) === 11 && substr($digits, 0, 1) === '0') {
    $digits = substr($digits, 1);
}
$mobileNo = $digits;

$blockedPhones = ['9123456789','9123456780','9999900000','9999911111','9876500000','9000011111'];
$phoneInvalid = (
    !preg_match('/^[6-9]\d{9}$/', $mobileNo) ||
    preg_match('/^(\d)\1{9}$/', $mobileNo) ||
    preg_match('/(\d)\1{7,}/', $mobileNo) ||
    preg_match('/^(\d{2})\1{4}$/', $mobileNo) ||
    strpos('01234567890123456789', $mobileNo) !== false ||
    strpos('98765432109876543210', $mobileNo) !== false ||
    in_array($mobileNo, $blockedPhones, true)
);

if ($phoneInvalid) {
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => 'Valid 10-digit Indian mobile number required']);
    exit();
}

// 5. Email validation (optional for visitor; MDOC requires a valid email format)
$rawEmail = isset($inputData['email']) ? trim((string)$inputData['email']) : (isset($inputData['Email']) ? trim((string)$inputData['Email']) : '');
$blockedEmails = [
    'test@test.com','abc@abc.com','asdf@asdf.com','a@a.com','123@123.com',
    'fake@fake.com','example@example.com','no@email.com','none@none.com','demo@demo.com'
];
if ($rawEmail !== '') {
    if (strlen($rawEmail) > 100 || !filter_var($rawEmail, FILTER_VALIDATE_EMAIL) || in_array(strtolower($rawEmail), $blockedEmails, true)) {
        http_response_code(400);
        echo json_encode(['status' => 'error', 'message' => 'Please enter a valid email address']);
        exit();
    }
    $email = $rawEmail;
} else {
    $email = 'enquiry@thecurvevirar.com';
}

// 6. Optional Configuration ("Interested in") & Optional Message validation
$allowedConfigs = ['2 BHK', '3 BHK Classic', '3 BHK Premium'];
$rawConfig = isset($inputData['config']) ? trim((string)$inputData['config']) : '';
$config = in_array($rawConfig, $allowedConfigs, true) ? $rawConfig : '';

$rawPreference = isset($inputData['preference']) ? trim((string)$inputData['preference']) : '';
$effectiveChoice = $config !== '' ? $config : (in_array($rawPreference, $allowedConfigs, true) ? $rawPreference : '');

// Map to MDOC system-defined Preferences value ("2 BHK" or "3 BHK")
$mdocPreference = '';
if ($effectiveChoice === '2 BHK') {
    $mdocPreference = '2 BHK';
} elseif ($effectiveChoice === '3 BHK Classic' || $effectiveChoice === '3 BHK Premium' || $rawPreference === '3 BHK') {
    $mdocPreference = '3 BHK';
}

$rawMessage = isset($inputData['message']) ? trim((string)$inputData['message']) : '';
$message = '';
if ($rawMessage !== '') {
    $cleanMsg = trim((string)preg_replace('/\s+/u', ' ', strip_tags($rawMessage)));
    $msgLen = function_exists('mb_strlen') ? mb_strlen($cleanMsg, 'UTF-8') : strlen($cleanMsg);
    if ($msgLen > 300) {
        http_response_code(400);
        echo json_encode(['status' => 'error', 'message' => 'Message must be 300 characters or fewer']);
        exit();
    }
    if (
        preg_match('/(https?:\/\/|www\.|[a-z0-9-]{2,}\.(com|net|org|in|ru|xyz|top|info|biz|co)\b)/i', $cleanMsg) ||
        preg_match('/\b(casino|betting|bet365|viagra|crypto|forex|bitcoin|porn|escort|lottery|jackpot)\b/i', $cleanMsg)
    ) {
        http_response_code(400);
        echo json_encode(['status' => 'error', 'message' => 'Links and promotional content are not allowed']);
        exit();
    }
    $message = $cleanMsg;
}

// 7. Lightweight IP rate-limit (max 8/hour) & 60s duplicate-submit guard (stored in OS temp dir, fails open safely)
$clientIp = isset($_SERVER['REMOTE_ADDR']) ? (string)$_SERVER['REMOTE_ADDR'] : 'unknown';
$dedupeKey = hash('sha256', $mobileNo . '|' . $effectiveChoice . '|' . strtolower($message));
$guardFile = rtrim(sys_get_temp_dir(), DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'curve_mdoc_guard_v1.json';
$now = time();

$fp = @fopen($guardFile, 'c+');
if ($fp !== false) {
    if (@flock($fp, LOCK_EX)) {
        $rawState = stream_get_contents($fp);
        $state = is_string($rawState) && $rawState !== '' ? json_decode($rawState, true) : null;
        if (!is_array($state)) {
            $state = ['ips' => [], 'dedupe' => []];
        }

        // Prune expired entries
        foreach (($state['ips'] ?? []) as $ipKey => $timestamps) {
            $validTs = array_values(array_filter((array)$timestamps, function ($ts) use ($now) {
                return is_int($ts) && ($now - $ts) < 3600;
            }));
            if (empty($validTs)) {
                unset($state['ips'][$ipKey]);
            } else {
                $state['ips'][$ipKey] = $validTs;
            }
        }
        foreach (($state['dedupe'] ?? []) as $dKey => $ts) {
            if (!is_int($ts) || ($now - $ts) >= 60) {
                unset($state['dedupe'][$dKey]);
            }
        }

        // Check duplicate within 60 seconds
        if (isset($state['dedupe'][$dedupeKey])) {
            @flock($fp, LOCK_UN);
            @fclose($fp);
            http_response_code(200);
            echo json_encode(['status' => 'duplicate_skipped', 'message' => 'Duplicate submission ignored']);
            exit();
        }

        // Check IP rate limit (max 8 leads per hour per IP)
        $ipHits = isset($state['ips'][$clientIp]) ? $state['ips'][$clientIp] : [];
        if (count($ipHits) >= 8) {
            @flock($fp, LOCK_UN);
            @fclose($fp);
            http_response_code(429);
            echo json_encode(['status' => 'error', 'message' => 'Too many submissions. Please try again later.']);
            exit();
        }

        // Record this valid submission
        $ipHits[] = $now;
        $state['ips'][$clientIp] = $ipHits;
        $state['dedupe'][$dedupeKey] = $now;

        ftruncate($fp, 0);
        rewind($fp);
        fwrite($fp, json_encode($state));
        fflush($fp);
        @flock($fp, LOCK_UN);
    }
    @fclose($fp);
}

// 8. Build Source & Remark details for MDOC
$sourceDescription = isset($inputData['source']) ? trim((string)$inputData['source']) : 'The Curve Virar Website';
if ($sourceDescription === '') {
    $sourceDescription = 'The Curve Virar Website';
}

$remarkParts = [];
if ($effectiveChoice !== '') {
    $remarkParts[] = 'Interested In: ' . $effectiveChoice;
}
if ($message !== '') {
    $remarkParts[] = 'Message: ' . $message;
}
// If visitor wrote name in non-Latin script (e.g. Hindi/Marathi), preserve original name in Remark
if ($firstName === 'Guest' && $fullName !== '') {
    $remarkParts[] = 'Name: ' . $fullName;
}
$remarkParts[] = 'Website Lead from thecurvevirar.com - ' . $sourceDescription;
$remarkText = implode(' | ', $remarkParts);
if (function_exists('mb_substr')) {
    $remarkText = mb_substr($remarkText, 0, 500, 'UTF-8');
} else {
    $remarkText = substr($remarkText, 0, 500);
}

// UTM campaign parameters
$utmSource   = isset($inputData['utm_source']) ? trim((string)$inputData['utm_source']) : '';
$utmMedium   = isset($inputData['utm_medium']) ? trim((string)$inputData['utm_medium']) : '';
$utmCampaign = isset($inputData['utm_campaign']) ? trim((string)$inputData['utm_campaign']) : '';
$utmContent  = isset($inputData['utm_content']) ? trim((string)$inputData['utm_content']) : '';
$utmTerm     = isset($inputData['utm_term']) ? trim((string)$inputData['utm_term']) : '';

// MDOC Endpoint and strictly assigned API Key for THE CURVE
$mdocEndpoint = 'https://abhinav.maksoftbox.com//MDocBoxAPI/MdocAddEnquiryORTeleCalling/';
$theCurveApiKey = '132b5197-bff7-4aa5-89f4-3c0cab7f6a45';

// Build payload per MDOC API Document specifications
$mdocPayload = [
    'DataFrom'            => 'T', // "T" = TeleCalling
    'ApiKey'              => $theCurveApiKey,
    'EnquiryDate'         => date('Y-m-d'),
    'Salutation'          => '',
    'FirstName'           => $firstName,
    'MiddleName'          => '',
    'LastName'            => $lastName,
    'Email'               => $email,
    'MobileNo'            => $mobileNo,
    'WhatsAppNo'          => $mobileNo,
    'AlternativeMobileNo' => '',
    'Source'              => 'Digitals',
    'SourceDetail'        => 'WebSite',
    'SourceDescription'   => substr($sourceDescription, 0, 255),
    'Remark'              => $remarkText,
    'Preferences'         => $mdocPreference,
    'City'                => 'Virar',
    'State'               => 'Maharashtra',
    'Country'             => 'India',
    'UtmCampaignSource'   => $utmSource,
    'UtmCampaignMedium'   => $utmMedium,
    'UtmCampaignName'     => $utmCampaign,
    'UtmCampaignContent'  => $utmContent,
    'UtmCampaignTerm'     => $utmTerm,
];

// Dispatch to MDOC via cURL
$ch = curl_init($mdocEndpoint);
curl_setopt_array($ch, [
    CURLOPT_POST           => true,
    CURLOPT_POSTFIELDS     => http_build_query($mdocPayload),
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_TIMEOUT        => 12,
    CURLOPT_SSL_VERIFYPEER => true,
    CURLOPT_HTTPHEADER     => [
        'Content-Type: application/x-www-form-urlencoded',
    ],
]);

$response = curl_exec($ch);
$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
$curlError = curl_error($ch);
curl_close($ch);

if ($response === false) {
    http_response_code(502);
    echo json_encode([
        'status'  => 'error',
        'message' => 'MDoc connection error: ' . $curlError
    ]);
    exit();
}

http_response_code($httpCode >= 200 && $httpCode < 300 ? 200 : $httpCode);
echo $response;
