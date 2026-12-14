{{--
    Shared FedEx transaction e-mail wrapper.
    - 600px table layout, white card on a soft grey canvas
    - FedEx purple (#4d148c) header with a text wordmark (no image fetch)
    - orange (#ff6200) accents / link + CTA button styling
    - FedExSans/system font stack, clean support footer, mobile media query
    - marker comment "fedex-email-wrapper" lets MailerService::branded() avoid
      double-wrapping an already-branded body (it is checked, not rendered).
    No external fonts, stylesheets or images are loaded here; the only <img>
    in an outgoing message is the existing open pixel appended at delivery time.
--}}
<!DOCTYPE html>
<html lang="{{ ($lang ?? 'en') === 'es' ? 'es' : 'en' }}" xmlns="http://www.w3.org/1999/xhtml">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta http-equiv="X-UA-Compatible" content="IE=edge">
<meta name="x-apple-disable-message-reformatting">
<meta name="color-scheme" content="light only">
<title>{{ $title ?? 'FedEx' }}</title>
<style type="text/css">
    /* Client resets */
    body, table, td, a { -webkit-text-size-adjust: 100%; -ms-text-size-adjust: 100%; }
    table, td { mso-table-lspace: 0pt; mso-table-rspace: 0pt; }
    img { -ms-interpolation-mode: bicubic; border: 0; height: auto; line-height: 100%; outline: none; text-decoration: none; }
    body { margin: 0 !important; padding: 0 !important; width: 100% !important; background-color: #f1eff4; }
    a { color: #ff6200; }
    .fdx-body p { margin: 0 0 14px; }
    .fdx-body a { color: #ff6200; text-decoration: underline; }
    .fdx-body a.fdx-btn, a.fdx-btn { display: inline-block; background-color: #ff6200; color: #ffffff !important; text-decoration: none !important; font-weight: 700; padding: 12px 22px; border-radius: 4px; }
    /* Mobile: collapse to a full-width card and tighten padding */
    @media only screen and (max-width: 620px) {
        .fdx-wrap { padding: 12px 8px !important; }
        .fdx-card { width: 100% !important; max-width: 100% !important; border-radius: 6px !important; }
        .fdx-header { padding: 18px 20px !important; }
        .fdx-body { padding: 22px 20px 8px 20px !important; font-size: 16px !important; }
        .fdx-footer { padding: 18px 20px 22px 20px !important; }
        .fdx-tagline { display: none !important; }
    }
</style>
</head>
<body style="margin:0;padding:0;background-color:#f1eff4;">
<!-- fedex-email-wrapper -->
<div style="display:none;font-size:1px;line-height:1px;max-height:0;max-width:0;opacity:0;overflow:hidden;mso-hide:all;color:#f1eff4;">FedEx shipping, tracking and support</div>
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="width:100%;margin:0;padding:0;background-color:#f1eff4;">
    <tr>
        <td align="center" class="fdx-wrap" style="padding:26px 12px;">
            <table role="presentation" class="fdx-card" width="600" cellpadding="0" cellspacing="0" border="0" style="width:600px;max-width:600px;margin:0 auto;background-color:#ffffff;border:1px solid #e5e0ec;border-radius:8px;overflow:hidden;font-family:'FedEx Sans','FedExSans','Helvetica Neue',Helvetica,Arial,sans-serif;color:#2b2b2b;">
                <tr>
                    <td class="fdx-header" style="background-color:#4d148c;padding:24px 30px;">
                        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="width:100%;">
                            <tr>
                                <td align="left" valign="middle">
                                    <a href="{{ $homeUrl ?? url('/') }}" style="text-decoration:none;color:#ffffff;font-family:'FedEx Sans','FedExSans','Helvetica Neue',Helvetica,Arial,sans-serif;font-size:30px;line-height:32px;font-weight:800;letter-spacing:-0.6px;">FedEx<span style="color:#ff6200;">.</span></a>
                                </td>
                                <td align="right" valign="middle" class="fdx-tagline" style="color:#e7dcf5;font-size:11px;line-height:16px;letter-spacing:1.5px;text-transform:uppercase;font-weight:600;">Shipping &amp; tracking</td>
                            </tr>
                        </table>
                    </td>
                </tr>
                <tr>
                    <td style="height:4px;line-height:4px;font-size:0;background-color:#ff6200;">&nbsp;</td>
                </tr>
                <tr>
                    <td class="fdx-body" style="padding:30px 30px 10px 30px;font-family:'FedEx Sans','FedExSans','Helvetica Neue',Helvetica,Arial,sans-serif;font-size:16px;line-height:1.6;color:#2b2b2b;">
                        {!! $content ?? '' !!}
                    </td>
                </tr>
                <tr>
                    <td class="fdx-footer" style="padding:22px 30px 28px 30px;border-top:1px solid #ece7f3;font-family:'FedEx Sans','FedExSans','Helvetica Neue',Helvetica,Arial,sans-serif;font-size:12px;line-height:1.6;color:#6b6b6b;">
                        <p style="margin:0 0 8px;font-size:13px;font-weight:700;color:#4d148c;">FedEx — shipping, tracking and support</p>
                        <p style="margin:0 0 8px;">Questions about your shipment? Visit <a href="{{ $supportUrl ?? url('/portal/support') }}" style="color:#ff6200;text-decoration:underline;">FedEx support</a>, <a href="{{ $trackUrl ?? url('/portal/track') }}" style="color:#ff6200;text-decoration:underline;">track a package</a>, or <a href="{{ $shipUrl ?? url('/portal/ship') }}" style="color:#ff6200;text-decoration:underline;">ship a package</a>.</p>
                        <p style="margin:0;color:#8b8b8b;">This is a transactional service message about your FedEx shipment. Please do not reply to this e-mail.</p>
                    </td>
                </tr>
            </table>
            <p style="margin:14px 0 0;font-family:'FedEx Sans','FedExSans','Helvetica Neue',Helvetica,Arial,sans-serif;font-size:11px;line-height:16px;color:#8b8b8b;">© {{ date('Y') }} FedEx. All rights reserved.</p>
        </td>
    </tr>
</table>
</body>
</html>
