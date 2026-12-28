<?php
// SMTP settings for PHPMailer.
// IMPORTANT: this file contains a password. Never copy it into the thesis appendix.
return [
    'enabled'     => true,                  // false = no e-mails are sent (e.g. offline demo)
    'host'        => 'smtp.gmail.com',
    'port'        => 587,
    'username'    => 'diani4ik@gmail.com',
    'password'    => 'zgkpvoccfuwblbht',    // Gmail app password - regenerate it in the Google account
    'from_email'  => 'diani4ik@gmail.com',
    'from_name'   => 'Restaurant',
    'admin_email' => 'diani4ik@gmail.com',  // receives "new reservation" notifications
    'timeout'     => 10,                    // seconds; without internet the page must not hang
];
