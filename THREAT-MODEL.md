# Threat model: PROMENTAL website
<!-- threat-model-format: 1 -->

Draft written by an agent from the code. It is not an owner statement until an owner has read and corrected it.

## System
The public website of a psychiatric and psychological practice: static HTML pages, one stylesheet, one client
script, and one PHP script that e-mails the contact form to the practice. It is served by Apache with PHP 8.1 or
later on a hosting account that honours `.htaccess` (assumed), on the public internet over HTTPS (assumed).
The site has no accounts, no sessions, no database, and no admin interface. The operator deploys by copying
the files. `src/`, `node_modules/`, `package.json`, `package-lock.json`, and `tailwind.config.js` are build
tooling and are not meant to be served. `mono2.html` is tracked and is deployed with the rest (assumed).

## Principals
- P1 Visitor: anyone on the internet, including bots. Controls: every field of the contact form, the request
  method and headers, the query string of a page URL, and a link that another visitor opens. Trusted for: nothing.
- P2 Mail server: the SMTP server or local mail transport that the configuration names. Controls: its replies
  during a send. Trusted for: delivering the message (assumed).
- P3 Operator: the person who deploys the site. Controls: every file, `kontakt-config.php`, and the server
  settings. Trusted for: everything.

## Assets
- A1 Form contents: names, contact details, and messages of people who seek psychiatric or psychological help.
- A2 Form settings: the recipient address, the sender address, and the SMTP host, user, and password.
- A3 The practice's mailbox and sender reputation: what an attacker gains by sending mail through the form.
- A4 The pages that visitors see: the content and the scripts that run on the site's origin.
- A5 Files that are not meant to be public: build tooling, repository data, and editor files.

## Wanted
- W1 A visitor makes the form send mail to an address other than the configured recipient, or adds mail
  headers or SMTP commands. Where: S1. Why: the form becomes a relay for spam or phishing (assumed).
- W2 A visitor reads the form settings or the SMTP credentials, through a response or a direct request.
  Where: S1, S3. Why: takeover of the practice's mailbox (assumed).
- W3 Form contents reach anyone other than the configured recipient, or are stored or logged on the server.
  Where: S1. Why: health-related personal data (assumed).
- W4 A crafted link or response runs script, or shows attacker-chosen content as the site's own, in another
  visitor's browser. Where: S1, S2. Why: phishing of patients (assumed).
- W5 A visitor floods the practice's mailbox or exhausts the mail account through the form at low cost.
  Where: S1. Why: the form is the contact channel of the practice (assumed).
- W6 A visitor fetches a file that is not meant to be public. Where: S3. Why: disclosure of A2 and A5 (assumed).

## Not wanted
No entry yet. The owners add the classes that they have closed as not actionable.

## Validation
- V1 A finding names the request that P1 sends, the fields that carry the input, and the path in the code from
  that input to the operation (assumed).
- V2 A finding that depends on a server setting outside the repository names that setting (assumed).
- V3 The repository has no tests. A local check uses a local PHP server, a dummy `kontakt-config.php`, and no
  real mailbox or mail server (assumed).

## Surfaces
### S1 Contact form handler
- paths: `kontakt.php`
- reached by: P1, P2
- input: the POST fields `imie`, `nazwisko`, `email`, `telefon`, `wiadomosc`, `zgoda`, and `strona`; the
  request method; the `Accept` header; the server name of the request; the replies of the mail server.
- invariants:
  - I1 Only a POST request reaches the send. Enforced: `kontakt.php` check of `REQUEST_METHOD`.
  - I2 Each field is cut to a fixed length before use. Enforced: `kontakt.php` `field`.
  - I3 A visitor value that goes into a mail header holds no line break, and the e-mail address is valid.
    Enforced: `kontakt.php` `singleLine`, `filter_var` with `FILTER_VALIDATE_EMAIL`.
  - I4 Visitor text enters the message only as a base64 body or an encoded header word.
    Enforced: `kontakt.php` `encodeHeader`, `sendMail`.
  - I5 The recipient, the sender, the subject, and the SMTP settings come only from the configuration file.
    Enforced: `kontakt.php` `sendMail`, `smtpSend`.
  - I6 A message is only e-mailed: it is never stored on the server or written to a log. Enforced: `kontakt.php`
    (no write of form data outside `sendMail`).
  - I7 The reason that a failed send returns holds no form contents, is one line, and is at most 300
    characters. Enforced: `kontakt.php` `publicReason`, `respond`.
- sinks: `mail()`, the SMTP socket, the `Location` header, the JSON response.

### S2 Pages and client script
- paths: `index.html`, `polityka-prywatnosci.html`, `mono2.html`, `assets/js/main.js`
- reached by: P1
- input: the query parameters `formularz` and `powod` of a page URL, the JSON reply of the form handler, and
  the `theme` value in local storage.
- invariants:
  - I8 Text from the URL or from the form reply enters the page as text, never as markup.
    Enforced: `assets/js/main.js` `setStatus` (`textContent`).
  - I9 The form status parameters are removed from the address bar after they are shown.
    Enforced: `assets/js/main.js` `initContactForm` (`history.replaceState`).
- sinks: the DOM of the page, third-party scripts that a page loads.

### S3 Web server configuration
- paths: `.htaccess`
- reached by: P1
- input: the path of a request.
- invariants:
  - I10 `kontakt-config.php` is never served. Enforced: `.htaccess` `RewriteRule` and `<Files>` block.
  - I11 `src/`, `node_modules/`, `.git/`, `.idea/`, `package.json`, `package-lock.json`, and
    `tailwind.config.js` are not served. Enforced: `.htaccess` `RewriteRule` lines.
  - I12 A directory without an index file gives no listing. Enforced: `.htaccess` `Options -Indexes`.
  - I13 Responses carry `X-Content-Type-Options`, `Referrer-Policy`, `X-Frame-Options`, and
    `Permissions-Policy`. Enforced: `.htaccess` `mod_headers` block.
- sinks: the files of the site folder.

## Global invariants
- G1 The form settings are read from a file outside the site folder when one exists; the copy beside the
  script is for local testing only. Enforced: `kontakt.php` `$configPath`.
