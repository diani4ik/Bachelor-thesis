<?php

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

require __DIR__ . '/../PHPMailer/src/Exception.php';
require __DIR__ . '/../PHPMailer/src/PHPMailer.php';
require __DIR__ . '/../PHPMailer/src/SMTP.php';

/**
 * Creates a PHPMailer object configured from config/mail.php.
 * Returns null when sending is disabled in the configuration.
 */
function createMailer(): ?PHPMailer
{
    $cfg = require __DIR__ . '/../config/mail.php';
    if (empty($cfg['enabled'])) {
        return null;
    }

    $mail = new PHPMailer(true);
    $mail->isSMTP();
    $mail->Host       = $cfg['host'];
    $mail->SMTPAuth   = true;
    $mail->Username   = $cfg['username'];
    $mail->Password   = $cfg['password'];
    $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
    $mail->Port       = $cfg['port'];
    $mail->Timeout    = $cfg['timeout'];
    $mail->CharSet    = 'UTF-8';
    $mail->setFrom($cfg['from_email'], $cfg['from_name']);
    $mail->isHTML(true);
    return $mail;
}

/** HTML-escape a value before it is placed into an e-mail body */
function e(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}

/** Builds the <ul> list of pre-ordered dishes (or a short note) */
function itemsHtml(array $orderedItems): string
{
    if (empty($orderedItems)) {
        return '<p>No pre-orders</p>';
    }
    return '<ul><li>' . implode('</li><li>', array_map('e', $orderedItems)) . '</li></ul>';
}

/**
 * Sends the reservation confirmation to the customer.
 * Returns true on success, false otherwise (never stops the page).
 */
function sendConfirmationEmail($email, $name, $date, $time, $guests, $orderedItems = [], $tables = '')
{
    try {
        $mail = createMailer();
        if ($mail === null) {
            return false;
        }
        $mail->addAddress($email, $name);
        $mail->Subject = 'Reservation Confirmation';

        $body  = '<h2>Reservation Confirmed</h2>';
        $body .= '<p>Dear <strong>' . e($name) . '</strong>,</p>';
        $body .= '<p>Your reservation has been successfully created with the following details:</p>';
        $body .= '<ul>';
        $body .= '<li><strong>Date:</strong> ' . e($date) . '</li>';
        $body .= '<li><strong>Time:</strong> ' . e($time) . '</li>';
        $body .= '<li><strong>Guests:</strong> ' . e((string)$guests) . '</li>';
        if ($tables !== '') {
            $body .= '<li><strong>Table(s):</strong> ' . e($tables) . '</li>';
        }
        $body .= '</ul>';
        if (!empty($orderedItems)) {
            $body .= '<h3>Pre-ordered dishes:</h3>' . itemsHtml($orderedItems);
        }
        $body .= '<p>We look forward to welcoming you!</p><p>Best regards,<br>Restaurant Team</p>';

        $mail->Body = $body;
        return $mail->send();
    } catch (Exception $ex) {
        error_log('Confirmation mail error: ' . $ex->getMessage());
        return false;
    }
}

/**
 * Sends the "new reservation" notification to the restaurant.
 */
function sendAdminNotification($adminEmail, $name, $email, $phone, $date, $time, $guests, $orderedItems, $tables = '')
{
    try {
        $mail = createMailer();
        if ($mail === null) {
            return false;
        }
        $mail->addAddress($adminEmail);
        $mail->Subject = 'New Reservation Received';

        $mail->Body = '<h2>New Reservation</h2>'
            . '<p><strong>Name:</strong> ' . e($name) . '</p>'
            . '<p><strong>Email:</strong> ' . e($email) . '</p>'
            . '<p><strong>Phone:</strong> ' . e($phone) . '</p>'
            . '<p><strong>Date:</strong> ' . e($date) . '</p>'
            . '<p><strong>Time:</strong> ' . e($time) . '</p>'
            . '<p><strong>Guests:</strong> ' . e((string)$guests) . '</p>'
            . '<p><strong>Table(s):</strong> ' . e($tables) . '</p>'
            . '<h3>Ordered Items:</h3>' . itemsHtml($orderedItems);

        return $mail->send();
    } catch (Exception $ex) {
        error_log('Admin mail error: ' . $ex->getMessage());
        return false;
    }
}
