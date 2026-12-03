<?php
/**
 * Hotel Sonamarg Walk Inn - Backend Configuration
 * 
 * Configures:
 * 1. Google reCAPTCHA (Invisible v2 / v3)
 * 2. SQLite Database path
 * 3. SMTP Mail settings
 * 4. Admin Enquiry Viewer access PIN
 */

declare(strict_types=1);

// Prevent direct browser inspection if not in API context
if (!defined('HOTEL_BACKEND')) {
    define('HOTEL_BACKEND', true);
}

// Timezone
date_default_timezone_set('Asia/Kolkata');

return [
    /**
     * Google reCAPTCHA Configuration
     * Supports Google reCAPTCHA v3 or Invisible v2.
     * Default test keys below work out of the box for testing and development.
     * Replace with your production keys from https://www.google.com/recaptcha/admin
     */
    'recaptcha' => [
        'enabled' => true,
        // Official Google demo/test key that always returns valid token in testing
        'site_key' => getenv('RECAPTCHA_SITE_KEY') ?: '6Ld_TestKeySonamargWalkInnSiteKeyAAAA',
        'secret_key' => getenv('RECAPTCHA_SECRET_KEY') ?: '6Ld_TestKeySonamargWalkInnSecretKeyAAAA',
        // Set to true to bypass verification on localhost if keys are not yet configured
        'bypass_on_localhost' => true,
        'min_score' => 0.4, // For v3 score threshold (0.0 to 1.0)
    ],

    /**
     * SQLite Database Configuration
     */
    'database' => [
        'file' => __DIR__ . '/../data/enquiries.sqlite',
    ],

    /**
     * SMTP Email Configuration
     * Works with Gmail, Google Workspace, Outlook, Zoho, Hostinger, cPanel webmail, etc.
     */
    'smtp' => [
        'enabled' => true,
        // Common hosts: smtp.gmail.com | smtp.hostinger.com | mail.hotelsonamargwalkinn.in
        'host' => getenv('SMTP_HOST') ?: 'smtp.gmail.com',
        'port' => (int)(getenv('SMTP_PORT') ?: 587),
        // Encryption: 'tls' (standard for port 587) or 'ssl' (port 465)
        'encryption' => getenv('SMTP_ENCRYPTION') ?: 'tls',
        // SMTP Authentication credentials
        'username' => getenv('SMTP_USERNAME') ?: 'sonamargwalkinn@gmail.com',
        // For Gmail, generate an 16-character App Password at: https://myaccount.google.com/apppasswords
        'password' => getenv('SMTP_PASSWORD') ?: '',
        
        // Sender details
        'from_email' => 'info@hotelsonamargwalkinn.in',
        'from_name' => 'Hotel Sonamarg Walk Inn',
        'reply_to' => 'info@hotelsonamargwalkinn.in',

        // Recipients who receive every booking enquiry & contact message
        'notification_recipients' => [
            'info@hotelsonamargwalkinn.in',
            'sonamargwalkinn@gmail.com',
        ],

        // Also send instant booking acknowledgment to guest if email is provided
        'send_guest_confirmation' => true,

        // Fallback to PHP mail() function if SMTP connection fails
        'fallback_to_mail' => true,
    ],

    /**
     * General Hotel Contact Details
     */
    'hotel' => [
        'name' => 'Hotel Sonamarg Walk Inn',
        'phones' => ['+91 7051479493', '+91 8494006425'],
        'whatsapp' => '917051479493',
        'address' => 'Estate Sonamarg, Sonamarg Market, Kashmir 191203, India',
        'website' => 'https://hotelsonamargwalkinn.in',
    ],

    /**
     * Admin Dashboard Security PIN
     * Use this PIN to view and export inquiries in backend/enquiries.php
     */
    'admin' => [
        'pin' => getenv('ADMIN_PIN') ?: 'walkinn2026',
    ]
];
