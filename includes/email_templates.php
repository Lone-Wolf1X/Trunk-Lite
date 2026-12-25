<?php
declare(strict_types=1);

function otp_email_html(string $otp, string $name = 'Customer'): string
{
    $safeName = htmlspecialchars($name, ENT_QUOTES, 'UTF-8');
    $safeOtp = htmlspecialchars($otp, ENT_QUOTES, 'UTF-8');
    return "
    <div style='font-family:Inter,Arial,sans-serif;max-width:520px;margin:0 auto;padding:24px;border:1px solid #d4e8da;border-radius:14px;background:#ffffff'>
      <h2 style='color:#2E8B57;margin:0 0 12px'>TRUNK Verification Code</h2>
      <p style='color:#1F2D26'>Hi {$safeName},</p>
      <p style='color:#1F2D26'>Use the verification code below to continue on TRUNK:</p>
      <div style='font-size:32px;font-weight:bold;letter-spacing:8px;text-align:center;padding:16px;background:#F6FBF7;border:1px solid #DDF1E4;color:#1F5B43;border-radius:10px;margin:16px 0'>{$safeOtp}</div>
      <p style='color:#52665B;font-size:13px'>This code is valid for 10 minutes and can only be used once. Do not share it with anyone.</p>
      <p style='color:#52665B;font-size:12px;margin:12px 0 0'>If you did not request this code, you can ignore this email.<br>TRUNK Store · nextgeninnovations.com.np</p>
    </div>";
}

function otp_email_text(string $otp, string $name = 'Customer'): string
{
    $cleanName = trim($name) !== '' ? trim($name) : 'Customer';
    return "Hi {$cleanName},\n\n"
        . "Your TRUNK verification code is: {$otp}\n\n"
        . "This code is valid for 10 minutes and works once.\n"
        . "Do not share it with anyone.\n\n"
        . "TRUNK Store (nextgeninnovations.com.np)\n";
}

function seller_submitted_email_html(string $ownerName, string $shopName): string
{
    $safeOwner = htmlspecialchars($ownerName, ENT_QUOTES, 'UTF-8');
    $safeShop = htmlspecialchars($shopName, ENT_QUOTES, 'UTF-8');
    return "
    <div style='font-family:Inter,Arial,sans-serif;max-width:560px;margin:0 auto;padding:24px;border:1px solid #d4e8da;border-radius:14px;background:#ffffff'>
      <h2 style='color:#2E8B57;margin:0 0 12px'>TRUNK Seller Portal</h2>
      <p style='color:#1F2D26'>Hi <strong>{$safeOwner}</strong>,</p>
      <p style='color:#1F2D26'>Thank you for completing onboarding for <strong>{$safeShop}</strong> on TRUNK.</p>
      <div style='padding:14px 16px;background:#F6FBF7;border:1px solid #DDF1E4;border-radius:10px;margin:16px 0'>
        <div style='font-size:12px;text-transform:uppercase;letter-spacing:.08em;color:#2E8B57;font-weight:bold'>Application Status</div>
        <div style='font-size:18px;font-weight:bold;color:#1F5B43;margin-top:4px'>Profile Submitted for Review</div>
      </div>
      <p style='color:#1F2D26;font-size:14px;line-height:1.5'>Our compliance team is currently reviewing your shop profile, KYC documents, and payout details. Once approved, you will be able to sign in to your Seller Dashboard and start listing products.</p>
      <p style='color:#52665B;font-size:13px;margin:16px 0 0'>— TRUNK Team (NextGen Innovations)</p>
    </div>";
}

function seller_approved_email_html(string $ownerName, string $shopName, string $loginUrl = '', array $approvedCategories = []): string
{
    $safeOwner = htmlspecialchars($ownerName, ENT_QUOTES, 'UTF-8');
    $safeShop = htmlspecialchars($shopName, ENT_QUOTES, 'UTF-8');
    $safeUrl = htmlspecialchars($loginUrl !== '' ? $loginUrl : 'https://nextgeninnovations.com.np/trunk/seller/login.php', ENT_QUOTES, 'UTF-8');
    $catHtml = '';
    if ($approvedCategories) {
        $catHtml = "<div style='margin:14px 0;padding:12px 14px;background:#ffffff;border:1px solid #d4e8da;border-radius:10px'>"
            . "<div style='font-size:12px;font-weight:bold;color:#1F5B43;margin-bottom:6px'>APPROVED SELLING CATEGORIES</div><ul style='margin:0;padding-left:18px;color:#1F2D26;font-size:13px'>";
        foreach ($approvedCategories as $c) {
            $cName = htmlspecialchars((string) ($c['name'] ?? $c), ENT_QUOTES, 'UTF-8');
            $cType = htmlspecialchars(strtoupper((string) ($c['allowed_type'] ?? 'both')), ENT_QUOTES, 'UTF-8');
            $cMax = (int) ($c['max_products'] ?? 30);
            $catHtml .= "<li><strong>{$cName}</strong> ({$cType}, max {$cMax} products)</li>";
        }
        $catHtml .= "</ul></div>";
    }
    return "
    <div style='font-family:Inter,Arial,sans-serif;max-width:580px;margin:0 auto;padding:24px;border:1px solid #d4e8da;border-radius:14px;background:#ffffff'>
      <h2 style='color:#2E8B57;margin:0 0 8px'>Congratulations! Welcome to TRUNK</h2>
      <p style='color:#1F2D26'>Hi <strong>{$safeOwner}</strong>,</p>
      <p style='color:#1F2D26'>Your onboarding for <strong>{$safeShop}</strong> is complete — both your documents and selling categories have been verified and approved!</p>
      <div style='padding:14px 16px;background:#F6FBF7;border:1px solid #DDF1E4;border-radius:10px;margin:16px 0'>
        <div style='font-size:12px;text-transform:uppercase;letter-spacing:.08em;color:#2E8B57;font-weight:bold'>KYC &amp; Onboarding Status</div>
        <div style='font-size:18px;font-weight:bold;color:#1F5B43;margin-top:4px'>100% Verified &amp; Approved</div>
      </div>
      {$catHtml}
      <p style='color:#1F2D26;font-size:14px;line-height:1.5'>You can now access your Seller Admin Portal on the web to upload products (each product is verified by Admin against your assigned categories before going live), manage inventory, and track orders:</p>
      <div style='text-align:center;margin:20px 0'>
        <a href='{$safeUrl}' style='display:inline-block;background:#2E8B57;color:#ffffff;text-decoration:none;font-weight:bold;padding:12px 26px;border-radius:999px;font-size:14px'>Access Seller Admin Portal &rarr;</a>
      </div>
      <p style='color:#52665B;font-size:12px;word-break:break-all;margin:0 0 12px'>Direct Login Link: <a href='{$safeUrl}' style='color:#2E8B57'>{$safeUrl}</a></p>
      <p style='color:#52665B;font-size:12px;margin:0'>Security Notice: Sign in only with your registered email &amp; password. Never share your OTP or credentials.</p>
      <p style='color:#52665B;font-size:13px;margin:14px 0 0'>— TRUNK Team (NextGen Innovations)</p>
    </div>";
}

function seller_returned_email_html(string $ownerName, string $shopName, string $reason, string $updateUrl = ''): string
{
    $safeOwner = htmlspecialchars($ownerName, ENT_QUOTES, 'UTF-8');
    $safeShop = htmlspecialchars($shopName, ENT_QUOTES, 'UTF-8');
    $safeReason = nl2br(htmlspecialchars($reason, ENT_QUOTES, 'UTF-8'));
    $safeUrl = htmlspecialchars($updateUrl !== '' ? $updateUrl : 'https://nextgeninnovations.com.np/trunk/seller/login.php', ENT_QUOTES, 'UTF-8');
    return "
    <div style='font-family:Inter,Arial,sans-serif;max-width:580px;margin:0 auto;padding:24px;border:1px solid #f5c2c7;border-radius:14px;background:#ffffff'>
      <h2 style='color:#b45309;margin:0 0 8px'>TRUNK Seller Application — Action Required</h2>
      <p style='color:#1F2D26'>Hi <strong>{$safeOwner}</strong>,</p>
      <p style='color:#1F2D26'>Your documents for <strong>{$safeShop}</strong> are verified (<strong>50% KYC Complete</strong>), however your application has been returned during category review:</p>
      <div style='padding:14px 16px;background:#fffbeb;border:1px solid #fde68a;border-radius:10px;margin:16px 0;color:#92400e;font-size:14px'>
        <strong>Admin Note:</strong><br>{$safeReason}
      </div>
      <p style='color:#1F2D26;font-size:14px'>Please sign in to update your requested categories so they match your PAN &amp; business registration:</p>
      <div style='text-align:center;margin:18px 0'>
        <a href='{$safeUrl}' style='display:inline-block;background:#1F2D26;color:#ffffff;text-decoration:none;font-weight:bold;padding:11px 24px;border-radius:999px;font-size:14px'>Sign In &amp; Update Categories &rarr;</a>
      </div>
      <p style='color:#52665B;font-size:13px;margin:0'>— TRUNK Team (NextGen Innovations)</p>
    </div>";
}
