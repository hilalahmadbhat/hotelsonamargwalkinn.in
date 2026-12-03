<?php
/**
 * Form Submission & Inquiry API Endpoint
 * Handles Google reCAPTCHA invisible verification, SQLite persistence, and SMTP email sending.
 */

declare(strict_types=1);

if (!headers_sent()) {
    header('Content-Type: application/json; charset=utf-8');
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
}

// Load configurations
if (!defined('HOTEL_BACKEND')) {
    define('HOTEL_BACKEND', true);
}
$config = require __DIR__ . '/config.php';
require_once __DIR__ . '/Database.php';
require_once __DIR__ . '/Mailer.php';

use Hotel\Database;
use Hotel\Mailer;

// Only allow POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode([
        'success' => false,
        'message' => 'Method Not Allowed. Only POST requests are accepted.'
    ]);
    exit;
}

// Read payload (support both JSON and Form-Data)
$rawInput = file_get_contents('php://input');
$data = [];
if (!empty($rawInput)) {
    $json = json_decode($rawInput, true);
    if (is_array($json)) {
        $data = $json;
    }
}
if (empty($data)) {
    $data = $_POST;
}

// 1. Sanitize & Normalize Inputs
$guestName = trim((string)($data['guest_name'] ?? $data['name'] ?? ''));
$guestPhone = trim((string)($data['guest_phone'] ?? $data['phone'] ?? ''));
$guestEmail = trim((string)($data['guest_email'] ?? $data['email'] ?? ''));
$roomType = trim((string)($data['room_type'] ?? $data['subject'] ?? 'General Inquiry'));
$checkinDate = trim((string)($data['checkin_date'] ?? $data['date'] ?? ''));
$checkoutDate = trim((string)($data['checkout_date'] ?? ''));
$adultsCount = (int)($data['adults_count'] ?? 1);
$childrenCount = (int)($data['children_count'] ?? 0);
$guestsCount = trim((string)($data['guests_count'] ?? $data['guests'] ?? ($adultsCount > 0 ? "{$adultsCount} Adults, {$childrenCount} Children" : '2 Guests')));
$specialRequests = trim((string)($data['special_requests'] ?? $data['message'] ?? ''));
if (!empty($data['meal_time'])) {
    $specialRequests = "Meal: " . trim((string)$data['meal_time']) . ($specialRequests ? " | " . $specialRequests : "");
}
$formType = trim((string)($data['form_type'] ?? 'direct_inquiry'));
$sourcePage = trim((string)($data['source_page'] ?? $_SERVER['HTTP_REFERER'] ?? 'website'));
$recaptchaToken = trim((string)($data['recaptcha_token'] ?? $data['g-recaptcha-response'] ?? ''));

// Validation
if (empty($guestName)) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => 'Please provide your full name.'
    ]);
    exit;
}

if (empty($guestPhone) || strlen(preg_replace('/[^0-9]/', '', $guestPhone)) < 7) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => 'Please provide a valid contact number or WhatsApp phone.'
    ]);
    exit;
}

// Determine Client IP
$clientIp = $_SERVER['HTTP_X_FORWARDED_FOR'] ?? $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
if (str_contains($clientIp, ',')) {
    $clientIp = trim(explode(',', $clientIp)[0]);
}
$userAgent = $_SERVER['HTTP_USER_AGENT'] ?? 'Unknown';

// 2. Google reCAPTCHA Verification (Invisible v2 / v3)
$recaptchaScore = null;
$recaptchaCfg = $config['recaptcha'] ?? [];
$isLocalhost = in_array($clientIp, ['127.0.0.1', '::1', 'localhost']) || str_contains($_SERVER['HTTP_HOST'] ?? '', 'localhost');

if (!empty($recaptchaCfg['enabled'])) {
    $secretKey = (string)($recaptchaCfg['secret_key'] ?? '');
    
    // Check if test key or localhost bypass
    $isTestKey = str_starts_with($secretKey, '6Ld_Test') || empty($secretKey);

    if ($isTestKey && !empty($recaptchaCfg['bypass_on_localhost']) && $isLocalhost) {
        // Local development bypass
        $recaptchaScore = 0.95;
    } else {
        if (empty($recaptchaToken)) {
            http_response_code(400);
            echo json_encode([
                'success' => false,
                'message' => 'Security check (Google reCAPTCHA) missing. Please refresh and try again.'
            ]);
            exit;
        }

        // Verify with Google API
        $verifyUrl = 'https://www.google.com/recaptcha/api/siteverify';
        $postData = http_build_query([
            'secret'   => $secretKey,
            'response' => $recaptchaToken,
            'remoteip' => $clientIp,
        ]);

        $verifyResponse = null;
        if (function_exists('curl_init')) {
            $ch = curl_init($verifyUrl);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, $postData);
            curl_setopt($ch, CURLOPT_TIMEOUT, 6);
            curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
            $verifyResponse = curl_exec($ch);
            curl_close($ch);
        } else {
            $context = stream_context_create([
                'http' => [
                    'method'  => 'POST',
                    'header'  => 'Content-type: application/x-www-form-urlencoded',
                    'content' => $postData,
                    'timeout' => 6,
                ]
            ]);
            $verifyResponse = @file_get_contents($verifyUrl, false, $context);
        }

        if ($verifyResponse) {
            $res = json_decode($verifyResponse, true);
            if (empty($res['success'])) {
                // If test keys on production or invalid token
                error_log('Google reCAPTCHA failed: ' . json_encode($res));
                http_response_code(403);
                echo json_encode([
                    'success' => false,
                    'message' => 'Google reCAPTCHA bot verification failed. Please try again or message our desk on WhatsApp.'
                ]);
                exit;
            }

            // If v3 score is returned
            if (isset($res['score'])) {
                $recaptchaScore = (float)$res['score'];
                $minScore = (float)($recaptchaCfg['min_score'] ?? 0.4);
                if ($recaptchaScore < $minScore) {
                    http_response_code(403);
                    echo json_encode([
                        'success' => false,
                        'message' => 'Suspicious activity detected. Please contact front desk directly on WhatsApp.'
                    ]);
                    exit;
                }
            } else {
                $recaptchaScore = 1.0; // v2 invisible success
            }
        }
    }
}

// 3. Save Enquiry into SQLite Database
$enquiryId = null;
try {
    $dbPath = $config['database']['file'] ?? (__DIR__ . '/../data/enquiries.sqlite');
    $db = new Database($dbPath);

    $enquiryData = [
        'form_type'        => $formType,
        'guest_name'       => $guestName,
        'phone'            => $guestPhone,
        'email'            => $guestEmail,
        'room_type'        => $roomType,
        'checkin_date'     => $checkinDate,
        'checkout_date'    => $checkoutDate,
        'adults_count'     => $adultsCount,
        'children_count'   => $childrenCount,
        'guests_count'     => $guestsCount,
        'special_requests' => $specialRequests,
        'source_page'      => $sourcePage,
        'ip_address'       => $clientIp,
        'user_agent'       => $userAgent,
        'recaptcha_score'  => $recaptchaScore,
    ];

    $enquiryId = $db->saveEnquiry($enquiryData);
} catch (\Throwable $e) {
    error_log('SQLite Save Error: ' . $e->getMessage());
    // Continue so user doesn't lose their booking
}

// 4. Send Notification Email via SMTP
$emailStatus = ['staff_email' => false, 'guest_email' => false];
try {
    $mailer = new Mailer($config['smtp'] ?? []);
    $enquiryData['id'] = $enquiryId;
    $emailStatus = $mailer->sendEnquiryNotification($enquiryData);

    if (!empty($emailStatus['staff_email']) && $enquiryId && isset($db)) {
        $db->markEmailSent($enquiryId, true);
    }
} catch (\Throwable $e) {
    error_log('SMTP Dispatch Error: ' . $e->getMessage());
}

// 5. Generate WhatsApp Direct URL
$whatsappPhone = $config['hotel']['whatsapp'] ?? '917051479493';
$waText = "*New Booking Inquiry - Sonamarg Walk Inn*\n\n"
    . "*Guest Name:* {$guestName}\n"
    . "*Phone:* {$guestPhone}\n"
    . "*Room / Inquiry:* {$roomType}\n";

if (!empty($checkinDate)) {
    $waText .= "*Check-in:* {$checkinDate}\n";
}
if (!empty($checkoutDate)) {
    $waText .= "*Check-out:* {$checkoutDate}\n";
}
if (!empty($guestsCount)) {
    $waText .= "*Guests:* {$guestsCount}\n";
}
if (!empty($specialRequests)) {
    $waText .= "*Notes:* {$specialRequests}\n";
}
$waText .= "\nKindly confirm availability & best direct rates. Thank you!";
$whatsappUrl = "https://wa.me/{$whatsappPhone}?text=" . rawurlencode($waText);

// Return JSON response
echo json_encode([
    'success'       => true,
    'message'       => 'Thank you! Your inquiry has been received and saved. Our front desk will contact you shortly.',
    'enquiry_id'    => $enquiryId,
    'email_sent'    => $emailStatus['staff_email'],
    'whatsapp_url'  => $whatsappUrl,
    'guest_name'    => $guestName,
]);
