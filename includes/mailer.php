<?php
/**
 * Email notifications.
 *
 * XAMPP has no mail server by default, so every email is saved as an HTML file in
 * storage/mail_outbox/ (shown in Admin > Email Outbox). If SEND_REAL_EMAIL is true,
 * PHP's mail() function is also tried.
 */

function send_email(string $to, string $subject, string $bodyHtml): bool
{
    $html = '<!DOCTYPE html><html><head><meta charset="UTF-8"><title>' . e($subject) . '</title></head>'
        . '<body style="font-family:Arial,sans-serif;color:#222;max-width:600px;margin:auto">'
        . '<div style="background:#2f7d32;color:#fff;padding:16px 20px;font-size:20px;font-weight:bold">' . e(APP_NAME) . '</div>'
        . '<div style="padding:20px;border:1px solid #ddd;border-top:none">' . $bodyHtml . '</div>'
        . '<p style="font-size:12px;color:#777;text-align:center">' . e(APP_NAME) . ' · ' . e(SHOP_PHONE) . '</p>'
        . '</body></html>';

    // 1) Always save a copy to the outbox folder
    $dir = ROOT_PATH . '/storage/mail_outbox';
    if (!is_dir($dir)) {
        mkdir($dir, 0775, true);
    }
    $file = $dir . '/' . date('Ymd_His') . '_' . bin2hex(random_bytes(3)) . '.html';
    $meta = "<!-- To: " . str_replace('--', '', $to) . " | Subject: " . str_replace('--', '', $subject) . " | Sent: " . now() . " -->\n";
    $saved = file_put_contents($file, $meta . $html) !== false;

    // 2) Optionally try to send it for real
    if (SEND_REAL_EMAIL) {
        $headers = "MIME-Version: 1.0\r\nContent-Type: text/html; charset=UTF-8\r\nFrom: " . APP_NAME . ' <' . ADMIN_EMAIL . ">\r\n";
        @mail($to, $subject, $html, $headers);
    }
    return $saved;
}

/** Build an HTML table of order lines for emails. */
function order_email_summary(array $order, array $items): string
{
    $rows = '';
    foreach ($items as $i) {
        $rows .= '<tr><td>' . e($i['product_name']) . '</td><td align="center">' . (int) $i['quantity'] . '</td><td align="right">' . mwk($i['line_total']) . '</td></tr>';
    }
    $html = '<table width="100%" cellpadding="6" cellspacing="0" border="1" style="border-collapse:collapse">'
        . '<tr style="background:#f1f1f1"><th align="left">Item</th><th>Qty</th><th align="right">Amount</th></tr>' . $rows
        . '<tr><td colspan="2" align="right">Subtotal</td><td align="right">' . mwk($order['subtotal']) . '</td></tr>';
    if ((float) $order['discount'] > 0) {
        $html .= '<tr><td colspan="2" align="right">Discount (' . e($order['coupon_code']) . ')</td><td align="right">-' . mwk($order['discount']) . '</td></tr>';
    }
    $html .= '<tr><td colspan="2" align="right">Delivery</td><td align="right">' . mwk($order['delivery_fee']) . '</td></tr>'
        . '<tr><td colspan="2" align="right"><b>Total</b></td><td align="right"><b>' . mwk($order['total']) . '</b></td></tr></table>';
    return $html;
}
