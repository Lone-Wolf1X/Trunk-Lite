<?php
declare(strict_types=1);

function otp_email_html(string $otp, string $name = 'Customer'): string
{
    $safeName = htmlspecialchars($name, ENT_QUOTES, 'UTF-8');
    $safeOtp = htmlspecialchars($otp, ENT_QUOTES, 'UTF-8');
    return "
    <div style='font-family:Inter,Arial,sans-serif;max-width:520px;margin:0 auto;padding:24px;border:1px solid #d4e8da;border-radius:14px;background:#ffffff'>
      <h2 style='color:#2E8B57;margin:0 0 12px'>TRUNK Store</h2>
      <p style='color:#1F2D26'>Hi <strong>{$safeName}</strong>,</p>
      <p style='color:#1F2D26'>Your email verification code to activate your TRUNK account is:</p>
      <div style='font-size:34px;font-weight:bold;letter-spacing:8px;text-align:center;padding:16px;background:#F6FBF7;border:1px solid #DDF1E4;color:#1F5B43;border-radius:10px;margin:16px 0'>{$safeOtp}</div>
      <p style='color:#52665B;font-size:13px'>This code expires in 10 minutes. Do not share it with anyone.</p>
      <p style='color:#52665B;font-size:13px;margin:0'>If you did not request this, you can safely ignore this email.</p>
    </div>";
}
