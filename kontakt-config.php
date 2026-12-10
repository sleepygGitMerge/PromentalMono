<?php
// Contact form settings. Keep this file out of public repositories if SMTP credentials are filled in.
return [
    // Where form messages are delivered
    'to' => 'promental@onet.pl',

    // Sender address. Must be an address in the site's own domain (promental-psych.pl),
    // otherwise most mail servers reject or spam-filter the message (SPF/DMARC).
    'from' => 'formularz@promental-psych.pl',
    'from_name' => 'Formularz PROMENTAL',

    'subject' => 'Wiadomość z formularza na stronie promental-psych.pl',

    // Leave 'host' empty to use PHP mail(). Fill in to send through an SMTP mailbox instead
    // (typical hosting values: port 465 + 'ssl', or port 587 + 'tls').
    'smtp' => [
        'host' => '',
        'port' => 465,
        'encryption' => 'ssl',
        'username' => '',
        'password' => '',
    ],
];
