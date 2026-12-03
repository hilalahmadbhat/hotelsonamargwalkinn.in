<?php
/**
 * SMTP Mailer Implementation for Hotel Sonamarg Walk Inn
 * Pure PHP RFC-compliant SMTP client with TLS/SSL, AUTH LOGIN, and HTML email templates.
 */

declare(strict_types=1);

namespace Hotel;

class Mailer
{
    private array $config;
    private array $logs = [];

    public function __construct(array $config)
    {
        $this->config = $config;
    }

    /**
     * Send new booking / enquiry notification to hotel staff and confirmation to guest
     */
    public function sendEnquiryNotification(array $enquiry): array
    {
        $results = [
            'staff_email' => false,
            'guest_email' => false,
            'logs' => [],
        ];

        if (empty($this->config['enabled'])) {
            $this->log('SMTP is disabled in configuration.');
            $results['logs'] = $this->logs;
            return $results;
        }

        // 1. Send staff notification
        $staffSubject = sprintf(
            'New %s: %s (%s)',
            ucwords(str_replace('_', ' ', (string)($enquiry['form_type'] ?? 'Booking'))),
            (string)($enquiry['guest_name'] ?? 'Guest'),
            (string)($enquiry['phone'] ?? '')
        );

        $staffHtml = $this->renderStaffEmailHtml($enquiry);
        $staffPlain = $this->renderStaffEmailPlain($enquiry);

        $recipients = $this->config['notification_recipients'] ?? ['info@hotelsonamargwalkinn.in'];
        $staffSuccess = $this->send(
            $recipients,
            $staffSubject,
            $staffHtml,
            $staffPlain,
            !empty($enquiry['email']) ? (string)$enquiry['email'] : null
        );
        $results['staff_email'] = $staffSuccess;

        // 2. Send guest confirmation if guest email is provided
        if (!empty($enquiry['email']) && !empty($this->config['send_guest_confirmation'])) {
            $guestSubject = 'Booking Confirmation & Inquiry Received — Hotel Sonamarg Walk Inn';
            $guestHtml = $this->renderGuestEmailHtml($enquiry);
            $guestPlain = $this->renderGuestEmailPlain($enquiry);

            $guestSuccess = $this->send(
                [(string)$enquiry['email']],
                $guestSubject,
                $guestHtml,
                $guestPlain
            );
            $results['guest_email'] = $guestSuccess;
        }

        $results['logs'] = $this->logs;
        return $results;
    }

    /**
     * Core SMTP sender
     */
    public function send(array $recipients, string $subject, string $htmlBody, string $plainBody, ?string $replyTo = null): bool
    {
        $host = (string)($this->config['host'] ?? 'localhost');
        $port = (int)($this->config['port'] ?? 587);
        $encryption = strtolower((string)($this->config['encryption'] ?? 'tls'));
        $username = (string)($this->config['username'] ?? '');
        $password = (string)($this->config['password'] ?? '');
        $fromEmail = (string)($this->config['from_email'] ?? 'info@hotelsonamargwalkinn.in');
        $fromName = (string)($this->config['from_name'] ?? 'Hotel Sonamarg Walk Inn');

        // If credentials are not yet populated, use PHP mail() fallback
        if (empty($password) || empty($username)) {
            $this->log('SMTP password or username not set. Attempting PHP mail() fallback.');
            if (!empty($this->config['fallback_to_mail'])) {
                return $this->sendViaPhpMail($recipients, $subject, $htmlBody, $replyTo);
            }
            return false;
        }

        $socket = null;
        try {
            $prefix = ($encryption === 'ssl' || $port === 465) ? 'ssl://' : '';
            $connectHost = $prefix . $host;
            $timeout = 12;

            $this->log("Connecting to SMTP server: {$connectHost}:{$port}");
            $socket = @stream_socket_client(
                "{$connectHost}:{$port}",
                $errno,
                $errstr,
                $timeout,
                STREAM_CLIENT_CONNECT
            );

            if (!$socket) {
                throw new \RuntimeException("Socket connection failed: {$errstr} ({$errno})");
            }

            stream_set_timeout($socket, $timeout);
            $response = $this->readResponse($socket);
            if (!str_starts_with($response, '220')) {
                throw new \RuntimeException("Bad greeting from server: {$response}");
            }

            // EHLO
            $clientHost = !empty($_SERVER['SERVER_NAME']) ? $_SERVER['SERVER_NAME'] : 'localhost';
            $this->sendCommand($socket, "EHLO {$clientHost}");
            $ehloResponse = $this->readResponse($socket);

            // STARTTLS if port 587 or tls
            if ($encryption === 'tls' || ($port === 587 && str_contains($ehloResponse, 'STARTTLS'))) {
                $this->sendCommand($socket, "STARTTLS");
                $tlsResp = $this->readResponse($socket);
                if (!str_starts_with($tlsResp, '220')) {
                    throw new \RuntimeException("STARTTLS failed: {$tlsResp}");
                }

                $cryptoMethod = STREAM_CRYPTO_METHOD_TLS_CLIENT | STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT | STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT;
                if (!@stream_socket_enable_crypto($socket, true, $cryptoMethod)) {
                    throw new \RuntimeException("TLS encryption negotiation failed.");
                }

                // Re-send EHLO over TLS
                $this->sendCommand($socket, "EHLO {$clientHost}");
                $this->readResponse($socket);
            }

            // AUTH LOGIN
            $this->sendCommand($socket, "AUTH LOGIN");
            $authResp = $this->readResponse($socket);
            if (!str_starts_with($authResp, '334')) {
                throw new \RuntimeException("AUTH LOGIN not accepted: {$authResp}");
            }

            $this->sendCommand($socket, base64_encode($username));
            $userResp = $this->readResponse($socket);
            if (!str_starts_with($userResp, '334')) {
                throw new \RuntimeException("Username rejected: {$userResp}");
            }

            $this->sendCommand($socket, base64_encode($password));
            $passResp = $this->readResponse($socket);
            if (!str_starts_with($passResp, '235')) {
                throw new \RuntimeException("Authentication failed: {$passResp}");
            }

            // MAIL FROM
            $envelopeFrom = str_contains($username, '@') ? $username : $fromEmail;
            $this->sendCommand($socket, "MAIL FROM:<{$envelopeFrom}>");
            $mailFromResp = $this->readResponse($socket);
            if (!str_starts_with($mailFromResp, '250')) {
                throw new \RuntimeException("MAIL FROM rejected: {$mailFromResp}");
            }

            // RCPT TO
            $validRecipients = 0;
            foreach ($recipients as $recipient) {
                $recipient = trim($recipient);
                if (!filter_var($recipient, FILTER_VALIDATE_EMAIL)) {
                    continue;
                }
                $this->sendCommand($socket, "RCPT TO:<{$recipient}>");
                $rcptResp = $this->readResponse($socket);
                if (str_starts_with($rcptResp, '250') || str_starts_with($rcptResp, '251')) {
                    $validRecipients++;
                } else {
                    $this->log("Recipient rejected {$recipient}: {$rcptResp}");
                }
            }

            if ($validRecipients === 0) {
                throw new \RuntimeException("All recipients rejected by server.");
            }

            // DATA
            $this->sendCommand($socket, "DATA");
            $dataResp = $this->readResponse($socket);
            if (!str_starts_with($dataResp, '354')) {
                throw new \RuntimeException("DATA command rejected: {$dataResp}");
            }

            // Compose MIME Message
            $boundary = '=_SonamargWalkInn_' . md5(uniqid((string)microtime(), true));
            $toHeader = implode(', ', $recipients);
            $dateHeader = date('r');
            $messageId = sprintf('<%s.%s@%s>', uniqid(), time(), $host);

            $headers = [
                "Date: {$dateHeader}",
                "From: =?UTF-8?B?" . base64_encode($fromName) . "?= <{$fromEmail}>",
                "To: {$toHeader}",
                "Subject: =?UTF-8?B?" . base64_encode($subject) . "?=",
                "Message-ID: {$messageId}",
                "MIME-Version: 1.0",
                "Content-Type: multipart/alternative; boundary=\"{$boundary}\"",
                "X-Mailer: HotelSonamargWalkInn-PHP-SMTP/2.0",
            ];

            if ($replyTo && filter_var($replyTo, FILTER_VALIDATE_EMAIL)) {
                $headers[] = "Reply-To: <{$replyTo}>";
            }

            $body = implode("\r\n", $headers) . "\r\n\r\n";
            $body .= "--{$boundary}\r\n";
            $body .= "Content-Type: text/plain; charset=UTF-8\r\n";
            $body .= "Content-Transfer-Encoding: 8bit\r\n\r\n";
            $body .= $plainBody . "\r\n\r\n";
            $body .= "--{$boundary}\r\n";
            $body .= "Content-Type: text/html; charset=UTF-8\r\n";
            $body .= "Content-Transfer-Encoding: 8bit\r\n\r\n";
            $body .= $htmlBody . "\r\n\r\n";
            $body .= "--{$boundary}--\r\n";
            $body .= ".";

            $this->sendCommand($socket, $body);
            $sendResp = $this->readResponse($socket);
            if (!str_starts_with($sendResp, '250')) {
                throw new \RuntimeException("Message sending failed: {$sendResp}");
            }

            // QUIT
            $this->sendCommand($socket, "QUIT");
            fclose($socket);

            $this->log("Email successfully sent via SMTP to: " . implode(', ', $recipients));
            return true;
        } catch (\Throwable $e) {
            $this->log("SMTP Error: " . $e->getMessage());
            if (is_resource($socket)) {
                @fclose($socket);
            }

            if (!empty($this->config['fallback_to_mail'])) {
                $this->log("Attempting fallback to PHP mail() function...");
                return $this->sendViaPhpMail($recipients, $subject, $htmlBody, $replyTo);
            }

            return false;
        }
    }

    /**
     * Fallback to native PHP mail()
     */
    private function sendViaPhpMail(array $recipients, string $subject, string $htmlBody, ?string $replyTo = null): bool
    {
        $to = implode(', ', $recipients);
        $fromEmail = (string)($this->config['from_email'] ?? 'info@hotelsonamargwalkinn.in');
        $fromName = (string)($this->config['from_name'] ?? 'Hotel Sonamarg Walk Inn');

        $headers = [
            "MIME-Version: 1.0",
            "Content-Type: text/html; charset=UTF-8",
            "From: =?UTF-8?B?" . base64_encode($fromName) . "?= <{$fromEmail}>",
            "X-Mailer: PHP/" . phpversion(),
        ];

        if ($replyTo && filter_var($replyTo, FILTER_VALIDATE_EMAIL)) {
            $headers[] = "Reply-To: <{$replyTo}>";
        }

        $sent = @mail($to, $subject, $htmlBody, implode("\r\n", $headers));
        $this->log($sent ? "PHP mail() sent successfully to {$to}" : "PHP mail() failed for {$to}");
        return $sent;
    }

    private function sendCommand($socket, string $command): void
    {
        fwrite($socket, $command . "\r\n");
    }

    private function readResponse($socket): string
    {
        $response = '';
        while (($line = fgets($socket, 515)) !== false) {
            $response .= $line;
            if (isset($line[3]) && $line[3] === ' ') {
                break;
            }
        }
        return trim($response);
    }

    private function log(string $msg): void
    {
        $this->logs[] = date('Y-m-d H:i:s') . ' - ' . $msg;
    }

    /**
     * HTML Template for Hotel Staff Notification
     */
    private function renderStaffEmailHtml(array $d): string
    {
        $guestName = htmlspecialchars((string)($d['guest_name'] ?? 'N/A'), ENT_QUOTES, 'UTF-8');
        $phone = htmlspecialchars((string)($d['phone'] ?? 'N/A'), ENT_QUOTES, 'UTF-8');
        $email = htmlspecialchars((string)($d['email'] ?? 'Not provided'), ENT_QUOTES, 'UTF-8');
        $room = htmlspecialchars((string)($d['room_type'] ?? 'General Inquiry'), ENT_QUOTES, 'UTF-8');
        $checkin = htmlspecialchars((string)($d['checkin_date'] ?? 'N/A'), ENT_QUOTES, 'UTF-8');
        $checkout = htmlspecialchars((string)($d['checkout_date'] ?? 'N/A'), ENT_QUOTES, 'UTF-8');
        $guests = htmlspecialchars((string)($d['guests_count'] ?? ($d['adults_count'] ?? 1) . ' Adults'), ENT_QUOTES, 'UTF-8');
        $requests = nl2br(htmlspecialchars((string)($d['special_requests'] ?? 'None'), ENT_QUOTES, 'UTF-8'));
        $formType = htmlspecialchars((string)($d['form_type'] ?? 'Website Booking'), ENT_QUOTES, 'UTF-8');
        $time = date('d M Y, h:i A');
        $cleanPhone = preg_replace('/[^0-9]/', '', (string)$phone);

        return <<<HTML
<!DOCTYPE html>
<html>
<head>
  <meta charset="utf-8">
  <style>
    body { font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Arial, sans-serif; background-color: #F4F7F5; margin: 0; padding: 24px; color: #1B3524; }
    .card { max-width: 620px; margin: 0 auto; background: #FFFFFF; border-radius: 8px; border: 1px solid #DEEAE1; overflow: hidden; box-shadow: 0 4px 14px rgba(7, 53, 26, 0.06); }
    .header { background-color: #07351A; color: #FFFFFF; padding: 24px 28px; text-align: center; }
    .header h1 { margin: 0 0 6px; font-size: 20px; font-weight: 700; letter-spacing: 0.03em; color: #FFFFFF; }
    .header p { margin: 0; font-size: 13px; color: #D8BE8A; text-transform: uppercase; letter-spacing: 0.06em; }
    .content { padding: 28px; }
    .tag { display: inline-block; background-color: #EBF5EF; color: #0B4D26; font-size: 12px; font-weight: 700; padding: 4px 10px; border-radius: 4px; text-transform: uppercase; margin-bottom: 16px; }
    table { width: 100%; border-collapse: collapse; margin-bottom: 22px; }
    th { text-align: left; padding: 10px 12px; background-color: #F9FCFA; color: #334F3F; font-size: 13px; width: 36%; border-bottom: 1px solid #EBF5EF; }
    td { padding: 10px 12px; font-size: 14px; color: #0D2617; border-bottom: 1px solid #EBF5EF; }
    .btn { display: inline-block; background-color: #25D366; color: #FFFFFF; padding: 12px 24px; font-weight: 700; font-size: 14px; text-decoration: none; border-radius: 6px; margin-right: 8px; }
    .btn-call { display: inline-block; background-color: #0B4D26; color: #FFFFFF; padding: 12px 24px; font-weight: 700; font-size: 14px; text-decoration: none; border-radius: 6px; }
    .footer { padding: 18px 28px; background-color: #F9FCFA; border-top: 1px solid #DEEAE1; font-size: 12px; color: #5A7566; text-align: center; }
  </style>
</head>
<body>
  <div class="card">
    <div class="header">
      <h1>Hotel Sonamarg Walk Inn</h1>
      <p>New Guest Enquiry &bull; Front Desk Alert</p>
    </div>
    <div class="content">
      <span class="tag">Source: {$formType}</span>
      <h2 style="font-size: 18px; margin: 0 0 16px; color: #07351A;">Guest Reservation Details:</h2>
      <table>
        <tr><th>Guest Name</th><td><strong>{$guestName}</strong></td></tr>
        <tr><th>Mobile / WhatsApp</th><td><strong><a href="tel:{$cleanPhone}" style="color: #0B4D26;">{$phone}</a></strong></td></tr>
        <tr><th>Email Address</th><td>{$email}</td></tr>
        <tr><th>Selected Room / Tour</th><td><strong>{$room}</strong></td></tr>
        <tr><th>Check-in Date</th><td>{$checkin}</td></tr>
        <tr><th>Check-out Date</th><td>{$checkout}</td></tr>
        <tr><th>Guests</th><td>{$guests}</td></tr>
        <tr><th>Special Notes</th><td>{$requests}</td></tr>
        <tr><th>Received At</th><td>{$time}</td></tr>
      </table>

      <div style="text-align: center; margin-top: 24px;">
        <a href="https://wa.me/{$cleanPhone}" class="btn" target="_blank">&phone; Chat on WhatsApp</a>
        <a href="tel:{$cleanPhone}" class="btn-call">&phone; Call Guest</a>
      </div>
    </div>
    <div class="footer">
      Hotel Sonamarg Walk Inn &bull; Estate Sonamarg, Sonamarg Market, Kashmir 191203<br>
      Front Desk: +91 7051479493 / +91 8494006425 &bull; info@hotelsonamargwalkinn.in
    </div>
  </div>
</body>
</html>
HTML;
    }

    private function renderStaffEmailPlain(array $d): string
    {
        return "NEW GUEST ENQUIRY - HOTEL SONAMARG WALK INN\n"
            . "=============================================\n"
            . "Source: " . ($d['form_type'] ?? 'Website') . "\n"
            . "Guest Name: " . ($d['guest_name'] ?? 'N/A') . "\n"
            . "Phone: " . ($d['phone'] ?? 'N/A') . "\n"
            . "Email: " . ($d['email'] ?? 'N/A') . "\n"
            . "Room / Type: " . ($d['room_type'] ?? 'N/A') . "\n"
            . "Check-in: " . ($d['checkin_date'] ?? 'N/A') . "\n"
            . "Check-out: " . ($d['checkout_date'] ?? 'N/A') . "\n"
            . "Guests: " . ($d['guests_count'] ?? '2') . "\n"
            . "Notes: " . ($d['special_requests'] ?? 'None') . "\n"
            . "Time: " . date('Y-m-d H:i:s') . "\n";
    }

    /**
     * Confirmation email sent to the guest
     */
    private function renderGuestEmailHtml(array $d): string
    {
        $guestName = htmlspecialchars((string)($d['guest_name'] ?? 'Valued Guest'), ENT_QUOTES, 'UTF-8');
        $room = htmlspecialchars((string)($d['room_type'] ?? 'River View Suite'), ENT_QUOTES, 'UTF-8');
        $checkin = htmlspecialchars((string)($d['checkin_date'] ?? 'Upcoming'), ENT_QUOTES, 'UTF-8');
        $checkout = htmlspecialchars((string)($d['checkout_date'] ?? 'Upcoming'), ENT_QUOTES, 'UTF-8');

        return <<<HTML
<!DOCTYPE html>
<html>
<head>
  <meta charset="utf-8">
  <style>
    body { font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Arial, sans-serif; background-color: #F4F7F5; margin: 0; padding: 24px; color: #1B3524; }
    .card { max-width: 600px; margin: 0 auto; background: #FFFFFF; border-radius: 8px; border: 1px solid #DEEAE1; overflow: hidden; }
    .header { background-color: #07351A; color: #FFFFFF; padding: 28px; text-align: center; }
    .header h1 { margin: 0 0 6px; font-size: 22px; color: #FFFFFF; }
    .header p { margin: 0; font-size: 13px; color: #D8BE8A; text-transform: uppercase; }
    .content { padding: 28px; }
    .highlight-box { background-color: #EBF5EF; border-left: 4px solid #0B4D26; padding: 14px 18px; border-radius: 4px; margin: 18px 0; }
    .footer { padding: 20px; background-color: #F9FCFA; border-top: 1px solid #DEEAE1; font-size: 12px; color: #5A7566; text-align: center; }
  </style>
</head>
<body>
  <div class="card">
    <div class="header">
      <h1>Hotel Sonamarg Walk Inn</h1>
      <p>Meadow of Gold &bull; Sonamarg, Kashmir</p>
    </div>
    <div class="content">
      <h2 style="font-size: 18px; color: #07351A; margin-top: 0;">Salam & Greetings, {$guestName}!</h2>
      <p>Thank you for choosing <strong>Hotel Sonamarg Walk Inn</strong> for your stay in Sonamarg, Kashmir. We have received your reservation inquiry.</p>
      
      <div class="highlight-box">
        <strong>Inquiry Summary:</strong><br>
        &bull; <strong>Room / Experience:</strong> {$room}<br>
        &bull; <strong>Dates:</strong> {$checkin} to {$checkout}<br>
        &bull; <strong>Status:</strong> Processing &bull; Guaranteed Direct 10% Saving Applied
      </div>

      <p>Our front desk manager is reviewing room availability and will reach out to you directly on WhatsApp or mobile within minutes to confirm your reservation and arrange any airport transfer or local excursion requests.</p>

      <p style="margin-top: 24px;">Need instant assistance? Contact our 24/7 concierge directly:</p>
      <p>
        <strong>Phone / WhatsApp:</strong> <a href="https://wa.me/917051479493" style="color: #0B4D26;">+91 7051479493</a> / <a href="tel:+918494006425" style="color: #0B4D26;">+91 8494006425</a><br>
        <strong>Email:</strong> info@hotelsonamargwalkinn.in
      </p>
    </div>
    <div class="footer">
      Estate Sonamarg, Sonamarg Market, Kashmir 191203, India<br>
      &copy; 2026 Hotel Sonamarg Walk Inn. All rights reserved.
    </div>
  </div>
</body>
</html>
HTML;
    }

    private function renderGuestEmailPlain(array $d): string
    {
        return "Salam & Greetings " . ($d['guest_name'] ?? 'Valued Guest') . ",\n\n"
            . "Thank you for reaching out to Hotel Sonamarg Walk Inn, Kashmir.\n"
            . "We have received your reservation request for " . ($d['room_type'] ?? 'Room') . ".\n\n"
            . "Our front desk team will contact you shortly on WhatsApp / Phone to confirm your booking.\n\n"
            . "Front Desk: +91 7051479493 / +91 8494006425\n"
            . "Email: info@hotelsonamargwalkinn.in\n";
    }
}
