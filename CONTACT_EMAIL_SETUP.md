# Contact form email notifications

The contact form continues saving each enquiry to Supabase, then sends an email notification to the configured inbox through Hostinger SMTP. SMTP credentials must stay on the Hostinger server and must never be added to this repository or the browser code.

## Hostinger setup

1. Deploy the repository to the website's `public_html` directory.
2. Set the website's PHP version to 8.1 or later and ensure the OpenSSL extension is enabled.
3. In Hostinger hPanel, open the website's SSH access and run `composer install --no-dev --optimize-autoloader` from the repository/deployment directory. This installs PHPMailer into the ignored `vendor/` directory. Repeat after deployments that change `composer.lock`.
4. Create a `private` directory beside `public_html`, not inside it. In that directory create `contact-mailer-config.php` with the following structure, filling in the SMTP values shown in the mailbox's Hostinger connection settings:

   ```php
   <?php
   return [
       'smtp_host' => 'smtp.hostinger.com',
       'smtp_port' => 465,
       'smtp_secure' => 'ssl',
       'smtp_username' => 'contact@fundacionverac.org',
       'smtp_password' => 'SET_THIS_PRIVATELY_IN_HOSTINGER',
       'from_email' => 'contact@fundacionverac.org',
       'notification_email' => 'contact@fundacionverac.org',
   ];
   ```

   Use `ssl` with port `465`, or `tls` with port `587`, according to the settings Hostinger shows for this mailbox. Replace the placeholder password privately in Hostinger; do not send it in chat or commit it.
5. Submit a test enquiry on the live site. The message should be saved in Supabase and an email should arrive at `contact@fundacionverac.org`. The sender can reply directly to the enquirer's email address.

The PHP endpoint rate-limits notification emails by client IP and accepts requests only from the site's two HTTPS origins when an Origin header is present. If an enquiry is saved but the mail notification fails, the form still confirms the saved enquiry and displays a separate warning.
