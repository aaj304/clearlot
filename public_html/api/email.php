<?php
/**
 * The HTML booking confirmation the customer gets. Built with tables and inline styles because
 * that is what Gmail, Outlook and Apple Mail all agree on. It carries the site's signature, the
 * work order with an orange top edge, and ends with the local ads from email-ads.json.
 *
 * Colours match src/assets/style.css: paper, navy ink, and orange only as an edge or as orange ink.
 */
declare(strict_types=1);

/** The ads shown at the bottom of the confirmation, from email-ads.json (built from the project root). */
function clearlot_email_ads(): array
{
    $data = json_decode((string) @file_get_contents(__DIR__ . '/email-ads.json'), true);
    if (!is_array($data)) return ['heading' => '', 'ads' => []];
    $ads = array_values(array_filter($data['ads'] ?? [], fn ($a) => is_array($a) && ($a['name'] ?? '') !== '' && preg_match('#^https?://#i', (string) ($a['url'] ?? ''))));
    return ['heading' => (string) ($data['heading'] ?? ''), 'ads' => $ads];
}

/** Adds tracking tags so the advertised site can see visits that came from these emails. */
function clearlot_ad_link(string $url): string
{
    if (stripos($url, 'utm_') !== false) return $url;
    $tags = 'utm_source=clearlotyqr&utm_medium=email&utm_campaign=booking-confirmation';
    $hash = '';
    if (($i = strpos($url, '#')) !== false) {
        $hash = substr($url, $i);
        $url = substr($url, 0, $i);
    }
    if ((string) parse_url($url, PHP_URL_PATH) === '' && !str_contains($url, '?')) $url .= '/';
    return $url . (str_contains($url, '?') ? '&' : '?') . $tags . $hash;
}

/** The domain people see on an ad, e.g. turboboostyqr.ca. */
function clearlot_ad_domain(string $url): string
{
    $host = (string) parse_url($url, PHP_URL_HOST);
    return preg_replace('/^www\./i', '', $host) ?: $url;
}

/** The ads as plain text, for the plain-text version of the email. */
function clearlot_ads_text(array $ads): array
{
    if (!$ads['ads']) return [];
    $out = ['', str_repeat('-', 40), $ads['heading'] !== '' ? $ads['heading'] : 'More help around Regina', ''];
    foreach ($ads['ads'] as $a) {
        $out[] = $a['name'] . (($a['tag'] ?? '') !== '' ? ': ' . $a['tag'] : '');
        if (($a['text'] ?? '') !== '') $out[] = $a['text'];
        $out[] = clearlot_ad_link($a['url']);
        $out[] = '';
    }
    return $out;
}

/**
 * $d: siteName, siteUrl, phone, first, winter, ref, address, mapUrl, plan, bookedFor, booked,
 * cleared, lines ([label, amount or '']), subtotal, gst, total, unit, next (steps), ads.
 */
function clearlot_confirmation_html(array $d): string
{
    $e = fn ($s): string => htmlspecialchars((string) $s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $time = fn ($s): string => preg_replace('/ (am|pm)\b/', '&nbsp;$1', $e($s));

    // Tokens, as in style.css.
    $paper = '#f6f4ef';
    $card = '#ffffff';
    $ink = '#0d192b';
    $ink2 = '#2a3650';
    $muted = '#434d63';
    $orange = '#ef6a22';
    $orangeInk = '#8f3606';
    $line = '#cacdd0';
    $lineStrong = '#9297a0';
    $serif = "Newsreader, Georgia, 'Times New Roman', serif";
    $sans = "'Public Sans', 'Helvetica Neue', Helvetica, Arial, sans-serif";

    $base = rtrim((string) $d['siteUrl'], '/');
    $siteHost = clearlot_ad_domain($base) ?: $d['siteName'];
    $winter = (bool) $d['winter'];
    $first = $e($d['first']);
    $phone = (string) $d['phone'];
    $tel = 'tel:' . preg_replace('/[^\d+]/', '', $phone);

    $preheader = $winter
        ? "Request {$d['ref']}. We'll call you to set up a free estimate."
        : "Booking {$d['ref']}. Cleared by {$d['cleared']}.";
    $eyebrow = $winter ? 'Estimate request received' : 'Booking confirmed';
    $title = $winter
        ? "Thanks, {$first}. We&rsquo;ll come by for a free estimate."
        : "Thanks, {$first}. Your snow removal is booked.";
    $lede = $winter
        ? 'Here is what you asked us to look at. Nothing has been charged.'
        : 'Here is your work order. Keep this email: it has your booking number.';

    $font = fn (string $family, int $size, int $weight = 400, string $color = '', float $lh = 1.5): string =>
        "font-family:{$family};font-size:{$size}px;line-height:{$lh};font-weight:{$weight};color:" . ($color ?: $ink) . ';';

    // ---------- The work order ----------
    $rows = '';
    foreach ($d['lines'] as [$label, $amount]) {
        $right = $amount !== ''
            ? '<td align="right" class="em-ink" style="' . $font($sans, 17, 600) . 'padding:7px 0;white-space:nowrap;">' . $e($amount) . '</td>'
            : '<td align="right" class="em-accent" style="' . $font($sans, 17, 600, $orangeInk) . 'padding:7px 0;">&#10003;</td>';
        $rows .= '<tr><td class="em-ink2" style="' . $font($sans, 17, 400, $ink2) . 'padding:7px 16px 7px 0;">' . $e($label) . '</td>' . $right . '</tr>';
    }
    $totalRow = $winter
        ? '<tr><td colspan="2" class="em-rule" style="border-top:2px solid ' . $ink . ';padding:14px 0 16px;">'
            . '<div class="em-ink2" style="' . $font($sans, 16, 400, $ink2) . '">Price</div>'
            . '<div class="em-accent" style="' . $font($serif, 24, 500, $orangeInk, 1.25) . 'padding-top:2px;">Free estimate at your door</div>'
            . '<div class="em-muted" style="' . $font($sans, 16, 400, $muted) . 'padding-top:4px;">We visit your home and give you a price for the whole winter.</div>'
            . '</td></tr>'
        : '<tr><td class="em-rule" style="border-top:2px solid ' . $ink . ';padding:14px 16px 16px 0;vertical-align:bottom;">'
            . '<div class="em-ink2" style="' . $font($sans, 16, 400, $ink2, 1.35) . '">Total ' . $e($d['unit']) . ', with GST</div>'
            . '<div class="em-muted" style="' . $font($sans, 15, 400, $muted, 1.35) . 'padding-top:2px;">' . $e($d['subtotal']) . ' + GST ' . $e($d['gst']) . '</div>'
            . '</td><td align="right" class="em-rule em-ink em-total" style="border-top:2px solid ' . $ink . ';padding:14px 0 16px;vertical-align:bottom;' . $font($serif, 36, 500, $ink, 1) . 'white-space:nowrap;">' . $e($d['total']) . '</td></tr>';

    $workOrder = '
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" class="em-card em-edge" style="border-collapse:separate;background:' . $card . ';border:1px solid ' . $lineStrong . ';border-top:6px solid ' . $orange . ';border-radius:0 0 12px 12px;">
  <tr><td class="em-pad-wo" style="padding:18px 22px 6px;">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">
      <tr>
        <td class="em-ink em-line" style="' . $font($serif, 24, 500, $ink, 1.2) . 'padding-bottom:12px;border-bottom:1px solid ' . $line . ';">Work order</td>
        <td align="right" class="em-muted em-line" style="' . $font($sans, 16, 400, $muted, 1.2) . 'padding-bottom:12px;border-bottom:1px solid ' . $line . ';white-space:nowrap;">No. ' . $e($d['ref']) . '</td>
      </tr>
      <tr><td colspan="2" style="padding:8px 0 4px;">
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">' . $rows . '</table>
      </td></tr>
    </table>
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">' . $totalRow . '</table>
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">
      <tr>
        <td width="50%" valign="top" class="em-line" style="border-top:1px dashed ' . $lineStrong . ';padding:12px 12px 16px 0;">
          <div class="em-muted" style="' . $font($sans, 15, 400, $muted, 1.4) . '">' . ($winter ? 'Asked' : 'Booked') . '</div>
          <div class="em-ink" style="' . $font($sans, 17, 600, $ink, 1.4) . '">' . $time($d['booked']) . '</div>
        </td>
        <td width="50%" valign="top" class="em-line" style="border-top:1px dashed ' . $lineStrong . ';padding:12px 0 16px;">
          <div class="em-muted" style="' . $font($sans, 15, 400, $muted, 1.4) . '">' . ($winter ? 'Once you say yes' : 'Cleared by') . '</div>
          <div class="em-accent" style="' . $font($sans, 17, 700, $orangeInk, 1.4) . '">' . $time($d['cleared']) . '</div>
        </td>
      </tr>
    </table>
  </td></tr>
</table>';

    // ---------- Details ----------
    $detail = function (string $label, string $valueHtml) use ($font, $sans, $muted, $ink, $line): string {
        return '<tr>'
            . '<td valign="top" width="34%" class="em-muted em-line" style="' . $font($sans, 16, 400, $muted, 1.45) . 'padding:12px 12px 12px 0;border-top:1px solid ' . $line . ';">' . $label . '</td>'
            . '<td valign="top" class="em-ink em-line" style="' . $font($sans, 17, 600, $ink, 1.45) . 'padding:12px 0;border-top:1px solid ' . $line . ';">' . $valueHtml . '</td>'
            . '</tr>';
    };
    $details = $detail('Address', $e($d['address']) . '<br><a href="' . $e($d['mapUrl']) . '" class="em-link" style="' . $font($sans, 16, 400, $ink2, 1.6) . 'text-decoration:underline;">Check it on the map</a>')
        . $detail('Plan', $e($d['plan']))
        . ($d['bookedFor'] !== '' ? $detail('Booked for', $e($d['bookedFor'])) : '')
        . $detail('We&rsquo;ll call', $e($d['customerPhone']));

    // ---------- What happens next ----------
    $steps = '';
    foreach ($d['next'] as $i => $step) {
        $steps .= '<tr>'
            . '<td valign="top" width="48" class="em-accent" style="' . $font($serif, 28, 500, $orangeInk, 1) . 'padding:14px 0 14px;">' . sprintf('%02d', $i + 1) . '</td>'
            . '<td valign="top" class="em-ink" style="' . $font($sans, 17, 400, $ink, 1.5) . 'padding:14px 0;">' . $e($step) . '</td>'
            . '</tr>';
    }

    // ---------- Change something ----------
    $help = $phone !== ''
        ? '<table role="presentation" cellpadding="0" cellspacing="0" border="0" style="margin-top:16px;"><tr>'
            . '<td bgcolor="' . $ink . '" class="em-btn" style="border-radius:8px;mso-padding-alt:16px 26px;">'
            . '<a href="' . $e($tel) . '" class="em-btn-text" style="display:inline-block;padding:16px 26px;' . $font($sans, 18, 600, $paper, 1.2) . 'text-decoration:none;border-radius:8px;">Call ' . $e($phone) . '</a>'
            . '</td></tr></table>'
            . '<p class="em-muted" style="margin:12px 0 0;' . $font($sans, 16, 400, $muted) . '">Or just reply to this email.</p>'
        : '<p class="em-ink2" style="margin:8px 0 0;' . $font($sans, 17, 400, $ink2) . '">Reply to this email and we&rsquo;ll sort it out.</p>';

    // ---------- Local ads ----------
    $adsHtml = '';
    $ads = $d['ads'];
    if ($ads['ads']) {
        $adsHtml .= '<tr><td class="em-pad-x" style="padding:36px 4px 0;">'
            . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0"><tr>'
            . '<td class="em-ink em-rule" style="border-top:2px solid ' . $ink . ';padding-top:14px;' . $font($serif, 24, 500, $ink, 1.2) . '">' . $e($ads['heading'] !== '' ? $ads['heading'] : 'More help around Regina') . '</td>'
            . '</tr><tr><td class="em-muted" style="padding-top:4px;' . $font($sans, 15, 400, $muted, 1.45) . '">Other local services, for the rest of the winter.</td></tr></table>'
            . '</td></tr>';
        foreach ($ads['ads'] as $a) {
            $href = $e(clearlot_ad_link((string) $a['url']));
            $adsHtml .= '<tr><td style="padding:14px 0 0;">'
                . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" class="em-card" style="border-collapse:separate;background:' . $card . ';border:1px solid ' . $lineStrong . ';border-radius:12px;">'
                . '<tr><td class="em-pad" style="padding:22px 24px 24px;">'
                . '<div class="em-muted" style="' . $font($sans, 15, 600, $muted, 1.4) . '">' . $e($a['name']) . (($a['tag'] ?? '') !== '' ? ' &middot; ' . $e($a['tag']) : '') . '</div>'
                . (($a['headline'] ?? '') !== '' ? '<div class="em-ink" style="' . $font($serif, 24, 500, $ink, 1.2) . 'padding-top:6px;">' . $e($a['headline']) . '</div>' : '')
                . (($a['text'] ?? '') !== '' ? '<p class="em-ink2" style="margin:8px 0 0;' . $font($sans, 17, 400, $ink2) . '">' . $e($a['text']) . '</p>' : '')
                . '<table role="presentation" cellpadding="0" cellspacing="0" border="0" style="margin-top:16px;"><tr>'
                . '<td class="em-btn-outline" style="border:2px solid ' . $ink . ';border-radius:8px;mso-padding-alt:12px 20px;">'
                . '<a href="' . $href . '" class="em-ink" style="display:inline-block;padding:12px 20px;' . $font($sans, 17, 600, $ink, 1.2) . 'text-decoration:none;border-radius:8px;">' . $e(($a['button'] ?? '') !== '' ? $a['button'] : 'Visit ' . clearlot_ad_domain($a['url'])) . ' &rarr;</a>'
                . '</td></tr></table>'
                . '<div style="padding-top:10px;"><a href="' . $href . '" class="em-link" style="' . $font($sans, 15, 400, $muted, 1.4) . 'text-decoration:underline;">' . $e(clearlot_ad_domain($a['url'])) . '</a></div>'
                . '</td></tr></table>'
                . '</td></tr>';
        }
    }

    // ---------- The logo, drawn with table cells so it shows even when images are blocked ----------
    $cell = fn (int $w, int $h, string $c): string => '<td width="' . $w . '" height="' . $h . '" bgcolor="' . $c . '" style="width:' . $w . 'px;height:' . $h . 'px;font-size:0;line-height:0;background:' . $c . ';">&nbsp;</td>';
    $mark = '<table role="presentation" cellpadding="0" cellspacing="0" border="0" width="32" style="width:32px;border-collapse:separate;border-radius:6px;overflow:hidden;background:' . $ink . ';">'
        . '<tr>' . $cell(32, 5, $ink) . '</tr>'
        . '<tr><td style="padding:0;font-size:0;line-height:0;"><table role="presentation" cellpadding="0" cellspacing="0" border="0"><tr>' . $cell(11, 17, $ink) . $cell(10, 17, $orange) . $cell(11, 17, $ink) . '</tr></table></td></tr>'
        . '<tr><td style="padding:0;font-size:0;line-height:0;"><table role="presentation" cellpadding="0" cellspacing="0" border="0"><tr>' . $cell(4, 5, $ink) . $cell(24, 5, $paper) . $cell(4, 5, $ink) . '</tr></table></td></tr>'
        . '<tr>' . $cell(32, 5, $ink) . '</tr>'
        . '</table>';
    [$nameMain, $nameTail] = preg_match('/^(.*\S)\s+(YQR)$/', (string) $d['siteName'], $m) ? [$m[1], $m[2]] : [(string) $d['siteName'], ''];

    $fonts = $base !== '' ? '
<!--[if !mso]><!-->
<style>
  @font-face { font-family: "Public Sans"; src: url("' . $e($base) . '/assets/fonts/public-sans.woff2") format("woff2"); font-weight: 100 900; }
  @font-face { font-family: "Newsreader"; src: url("' . $e($base) . '/assets/fonts/newsreader.woff2") format("woff2"); font-weight: 200 800; }
</style>
<!--<![endif]-->' : '';

    return '<!doctype html>
<html lang="en-CA" xmlns="http://www.w3.org/1999/xhtml" xmlns:v="urn:schemas-microsoft-com:vml" xmlns:o="urn:schemas-microsoft-com:office:office">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta http-equiv="X-UA-Compatible" content="IE=edge">
<meta name="x-apple-disable-message-reformatting">
<meta name="format-detection" content="telephone=no, date=no, address=no, email=no">
<meta name="color-scheme" content="light dark">
<meta name="supported-color-schemes" content="light dark">
<title>' . $e($eyebrow . ' ' . $d['ref']) . '</title>
<!--[if mso]><noscript><xml><o:OfficeDocumentSettings><o:PixelsPerInch>96</o:PixelsPerInch></o:OfficeDocumentSettings></xml></noscript>
<style>td, div, p, a, h1 { font-family: Arial, Helvetica, sans-serif !important; } .em-serif { font-family: Georgia, serif !important; }</style><![endif]-->' . $fonts . '
<style>
  body { margin: 0 !important; padding: 0 !important; width: 100% !important; -webkit-text-size-adjust: 100%; -ms-text-size-adjust: 100%; }
  table, td { mso-table-lspace: 0pt; mso-table-rspace: 0pt; border-collapse: collapse; }
  a[x-apple-data-detectors] { color: inherit !important; text-decoration: none !important; }
  @media (max-width: 620px) {
    .em-outer { padding: 16px 10px 28px !important; }
    .em-pad { padding: 22px 18px 24px !important; }
    .em-pad-wo { padding: 16px 16px 4px !important; }
    .em-h1 { font-size: 30px !important; }
    .em-total { font-size: 30px !important; }
    .em-hide-sm { display: none !important; }
  }
  @media (prefers-color-scheme: dark) {
    .em-bg { background: #0a1320 !important; }
    .em-card { background: #14213a !important; border-color: #4a5670 !important; }
    .em-edge { border-top-color: ' . $orange . ' !important; }
    .em-ink, .em-ink a { color: #f6f4ef !important; }
    .em-ink2 { color: #dfe4ec !important; }
    .em-muted, .em-link { color: #b9c2d0 !important; }
    .em-accent { color: #ffa36b !important; }
    .em-line { border-color: #3a4660 !important; }
    .em-rule { border-color: #f6f4ef !important; }
    .em-btn { background: #f6f4ef !important; }
    .em-btn-text { color: #0d192b !important; }
    .em-btn-outline { border-color: #f6f4ef !important; }
  }
  [data-ogsc] .em-ink { color: #f6f4ef !important; }
  [data-ogsc] .em-ink2 { color: #dfe4ec !important; }
  [data-ogsc] .em-muted, [data-ogsc] .em-link { color: #b9c2d0 !important; }
  [data-ogsc] .em-accent { color: #ffa36b !important; }
  [data-ogsb] .em-bg { background: #0a1320 !important; }
  [data-ogsb] .em-card { background: #14213a !important; }
</style>
</head>
<body class="em-bg" style="margin:0;padding:0;background:' . $paper . ';">
<div style="display:none;max-height:0;overflow:hidden;mso-hide:all;font-size:1px;line-height:1px;color:' . $paper . ';opacity:0;">' . $e($preheader) . str_repeat('&#8199;&#847;&zwnj;&nbsp;', 40) . '</div>
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" bgcolor="' . $paper . '" class="em-bg" style="background:' . $paper . ';">
<tr><td align="center" class="em-outer" style="padding:28px 16px 40px;">
<!--[if mso]><table role="presentation" width="600" cellpadding="0" cellspacing="0" border="0" align="center"><tr><td><![endif]-->
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="max-width:600px;margin:0 auto;">

  <tr><td style="padding:0 4px 18px;">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0"><tr>
      <td valign="middle" width="44" style="width:44px;">' . $mark . '</td>
      <td valign="middle" class="em-ink em-serif" style="' . $font($serif, 24, 500, $ink, 1) . '"><a href="' . $e($base !== '' ? $base . '/' : '#') . '" class="em-ink" style="color:' . $ink . ';text-decoration:none;">' . $e($nameMain) . ($nameTail !== '' ? ' <span class="em-accent" style="color:' . $orangeInk . ';">' . $e($nameTail) . '</span>' : '') . '</a></td>
      <td valign="middle" align="right" class="em-muted em-hide-sm" style="' . $font($sans, 15, 400, $muted, 1.2) . '">Snow removal in Regina</td>
    </tr></table>
  </td></tr>

  <tr><td>
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" class="em-card" style="border-collapse:separate;background:' . $card . ';border:1px solid ' . $lineStrong . ';border-radius:12px;">
      <tr><td class="em-pad" style="padding:34px 32px 32px;">
        <div class="em-accent" style="' . $font($sans, 16, 700, $orangeInk, 1.3) . '">' . $e($eyebrow) . '</div>
        <h1 class="em-ink em-h1 em-serif" style="margin:10px 0 0;' . $font($serif, 36, 500, $ink, 1.1) . 'letter-spacing:-0.01em;">' . $title . '</h1>
        <p class="em-ink2" style="margin:14px 0 26px;' . $font($sans, 18, 400, $ink2) . '">' . $lede . '</p>
        ' . $workOrder . '

        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin-top:26px;">' . $details . '</table>

        <h2 class="em-ink em-serif" style="margin:34px 0 4px;' . $font($serif, 26, 500, $ink, 1.2) . '">What happens next</h2>
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">' . $steps . '</table>

        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin-top:22px;"><tr>
          <td class="em-line" style="border-top:1px solid ' . $line . ';padding-top:22px;">
            <div class="em-ink" style="' . $font($sans, 18, 700, $ink, 1.4) . '">Need to change something?</div>
            ' . $help . '
          </td>
        </tr></table>
      </td></tr>
    </table>
  </td></tr>
' . $adsHtml . '
  <tr><td align="center" style="padding:32px 12px 0;">
    <p class="em-muted" style="margin:0;' . $font($sans, 14, 400, $muted, 1.6) . '">' . $e($d['siteName']) . ', snow removal in Regina' . ($base !== '' ? ' &middot; <a href="' . $e($base) . '/" class="em-link" style="color:' . $muted . ';text-decoration:underline;">' . $e($siteHost) . '</a>' : '') . '</p>
    <p class="em-muted" style="margin:6px 0 0;' . $font($sans, 14, 400, $muted, 1.6) . '">You got this email because you ' . ($winter ? 'asked for an estimate' : 'booked snow removal') . ' with us. Booking number <span style="white-space:nowrap;">' . $e($d['ref']) . '</span>.</p>
  </td></tr>

</table>
<!--[if mso]></td></tr></table><![endif]-->
</td></tr>
</table>
</body>
</html>
';
}
