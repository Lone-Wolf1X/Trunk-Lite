# TRUNK Email Deliverability & Anti-Spam Guide (`nextgeninnovations.com.np`)

Why OTPs were landing in spam:
- Sending automated OTPs from a free `@gmail.com` address (`trunkonlinestore0@gmail.com`) via `smtp.gmail.com` fails domain alignment for `nextgeninnovations.com.np`.
- Previously `includes/mail_helper.php` sent HTML-only mail without a plain-text `AltBody`. That is now fixed (`AltBody` + `Reply-To` + clean copy added).

---

## 1. Switch SMTP to a Transactional Provider (Use Custom Domain From)

Pick one free-tier / transactional provider and verify `nextgeninnovations.com.np`:
- **Brevo (Recommended — 300 free emails/day):**
  - Host: `smtp-relay.brevo.com`, Port: `587`, Secure: `tls`
  - From: `no-reply@nextgeninnovations.com.np`
- **Zoho ZeptoMail:**
  - Host: `smtp.zeptomail.com`, Port: `587`, Secure: `tls`
- **Amazon SES (`ap-south-1` / Mumbai):**
  - Host: `email-smtp.ap-south-1.amazonaws.com`, Port: `587`, Secure: `tls`

Update `/var/www/trunk-lite/config/mail.local.php` on your server:
```php
<?php
return [
    'host'       => 'smtp-relay.brevo.com',
    'port'       => 587,
    'secure'     => 'tls',
    'username'   => 'YOUR_BREVO_SMTP_LOGIN',
    'password'   => 'YOUR_BREVO_SMTP_KEY',
    'from_email' => 'no-reply@nextgeninnovations.com.np',
    'from_name'  => 'TRUNK Store',
    'reply_to'   => 'support@nextgeninnovations.com.np',
];
```

---

## 2. Exact DNS Records for `nextgeninnovations.com.np` (Cloudflare / Domain Registrar)

Add these **TXT** records in your DNS zone for `nextgeninnovations.com.np`:

### A. SPF Record
> **IMPORTANT:** Never create two `v=spf1` TXT records on the root `@`. Merge into a single TXT record:
- **Type:** `TXT`
- **Host / Name:** `@` (root domain)
- **Value (Example with Brevo):**
  ```text
  v=spf1 include:spf.brevo.com ~all
  ```
  *(If using Amazon SES instead: `v=spf1 include:amazonses.com ~all`. If using ZeptoMail: `v=spf1 include:zeptomail.net ~all`. If you also use Google Workspace/cPanel mail, include them in the same record before `~all`.)*

### B. DKIM Record
Your chosen provider (Brevo → *Senders, Domains & Dedicated IPs → Domains → Authenticate*, or SES/ZeptoMail) gives you 1–3 DKIM keys:
- **Type:** `TXT` (or `CNAME` for SES)
- **Host / Name (Brevo example):** `mail._domainkey` (or `brevo1._domainkey` / `brevo2._domainkey` as shown in your dashboard)
- **Value:** Paste the exact `k=rsa; p=MIGfMA0G...` key from your Brevo/SES/ZeptoMail dashboard.

### C. DMARC Record
- **Type:** `TXT`
- **Host / Name:** `_dmarc`
- **Value (Start with monitoring `p=none`, then move to `p=quarantine` after 48h once tested):**
  ```text
  v=DMARC1; p=quarantine; rua=mailto:dmarc@nextgeninnovations.com.np; adkim=r; aspf=r; pct=100
  ```

---

## 3. Verify DNS Propagation

Run from your Mac terminal after adding DNS records:
```bash
dig +short TXT nextgeninnovations.com.np
dig +short TXT _dmarc.nextgeninnovations.com.np
```
Then send a test OTP and check **Show Original** in Gmail: **SPF: PASS**, **DKIM: PASS**, **DMARC: PASS**.
