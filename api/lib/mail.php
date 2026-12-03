<?php
declare(strict_types=1);

/**
 * Invio email con la funzione mail() di PHP (supportata dall'hosting Aruba;
 * il mittente deve essere una casella del dominio, es. noreply@arrivoapp.it).
 * Con mail_mode = 'log' le email vengono scritte in api/mail.log (test).
 */
function send_mail(string $to, string $subject, string $html): bool
{
    $from = (string) config('mail_from', 'noreply@arrivoapp.it');
    $fromName = (string) config('mail_from_name', 'Arrivo');

    if (config('mail_mode', 'mail') === 'log') {
        $line = json_encode(['to' => $to, 'subject' => $subject, 'html' => $html], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        return file_put_contents(API_ROOT . '/mail.log', $line . "\n", FILE_APPEND | LOCK_EX) !== false;
    }

    $encodedSubject = '=?UTF-8?B?' . base64_encode($subject) . '?=';
    $encodedName = '=?UTF-8?B?' . base64_encode($fromName) . '?=';
    $headers = [
        'MIME-Version: 1.0',
        'Content-Type: text/html; charset=UTF-8',
        'Content-Transfer-Encoding: base64',
        'From: ' . $encodedName . ' <' . $from . '>',
        'Reply-To: ' . $from,
        'X-Mailer: Arrivo',
    ];
    $body = chunk_split(base64_encode($html));
    $ok = @mail($to, $encodedSubject, $body, implode("\r\n", $headers), '-f' . $from);
    if (!$ok) {
        error_log('[arrivo-api] invio email fallito verso ' . $to);
    }
    return $ok;
}

// ─── Template ───────────────────────────────────────────────────────────────

function mail_layout(string $title, string $inner, bool $centerLogo = false, string $tagline = ''): string
{
    $logoStyle = $centerLogo ? 'display:block;margin:0 auto;' : 'display:block;';
    $headStyle = $centerLogo ? 'padding:32px 40px 24px;text-align:center;' : 'padding:28px 40px 20px;';
    $taglineHtml = $tagline !== ''
        ? '<p style="margin:10px 0 0;font-size:10px;font-weight:700;letter-spacing:2px;text-transform:uppercase;color:rgba(255,255,255,0.35);">' . $tagline . '</p>'
        : '';
    $logo = app_url() . '/arrivo_logo.svg';
    return '<!DOCTYPE html>
<html lang="it">
<head><meta charset="utf-8" /><meta name="viewport" content="width=device-width,initial-scale=1.0" /><title>' . h($title) . '</title></head>
<body style="margin:0;padding:0;background:#000000;font-family:-apple-system,BlinkMacSystemFont,\'Segoe UI\',Roboto,Helvetica,Arial,sans-serif;">
  <table width="100%" cellpadding="0" cellspacing="0" style="background:#000000;">
    <tr><td align="center" style="padding:40px 16px;">
      <table width="100%" cellpadding="0" cellspacing="0" style="max-width:480px;background:#111111;border-radius:24px;overflow:hidden;">
        <tr><td style="background:#000000;' . $headStyle . 'border-bottom:1px solid #1a1a1a;">
          <img src="' . h($logo) . '" alt="Arrivo" width="' . ($centerLogo ? '110' : '90') . '" style="' . $logoStyle . '" />' . $taglineHtml . '
        </td></tr>
        ' . $inner . '
      </table>
    </td></tr>
  </table>
</body>
</html>';
}

function mail_button(string $url, string $label): string
{
    return '<table width="100%" cellpadding="0" cellspacing="0"><tr><td align="center" style="padding:0 0 32px;">
            <a href="' . h($url) . '" style="display:inline-block;background:#ff6b00;color:#ffffff;text-decoration:none;font-size:15px;font-weight:900;padding:16px 44px;border-radius:14px;">' . $label . ' &rarr;</a>
          </td></tr></table>';
}

function mail_fallback_link(string $url): string
{
    return '<table width="100%" cellpadding="0" cellspacing="0" style="background:rgba(255,255,255,0.04);border-radius:12px;border:1px solid rgba(255,255,255,0.08);">
            <tr><td style="padding:16px 20px;">
              <p style="margin:0 0 6px;font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:1px;color:rgba(255,255,255,0.30);">Il pulsante non funziona?</p>
              <p style="margin:0;font-size:12px;color:rgba(255,255,255,0.45);word-break:break-all;line-height:1.65;">Copia e incolla nel browser:<br />
                <a href="' . h($url) . '" style="color:#ff6b00;text-decoration:none;font-weight:700;">' . h($url) . '</a></p>
            </td></tr>
          </table>';
}

function mail_footer(string $extra = ''): string
{
    return '<tr><td style="padding:24px 40px;border-top:1px solid rgba(255,255,255,0.06);">' . $extra . '
          <p style="margin:8px 0 0;font-size:11px;color:rgba(255,255,255,0.18);">Arrivo &middot; arrivoapp.it</p>
        </td></tr>';
}

function mail_kicker(string $text, string $color = '#ff6b00'): string
{
    return '<p style="margin:0 0 10px;font-size:11px;font-weight:700;letter-spacing:1.5px;text-transform:uppercase;color:' . $color . ';">' . $text . '</p>';
}

function mail_title(string $text): string
{
    return '<h1 style="margin:0 0 16px;font-size:24px;font-weight:900;color:#ffffff;line-height:1.3;">' . $text . '</h1>';
}

function mail_par(string $html): string
{
    return '<p style="margin:0 0 32px;font-size:15px;font-weight:600;line-height:1.75;color:rgba(255,255,255,0.60);">' . $html . '</p>';
}

function contact_email(): string
{
    return 'davidetiano@arrivoapp.it';
}

function send_verification_email(string $email, string $token, string $firstName = ''): bool
{
    $url = app_url() . '/api/auth/verify?token=' . rawurlencode($token);
    $greeting = $firstName !== '' ? 'Ciao ' . h($firstName) . '!' : 'Benvenuto su Arrivo!';
    $inner = '<tr><td style="padding:40px 40px 32px;">'
        . mail_kicker('Verifica account')
        . mail_title($greeting)
        . mail_par('Grazie per esserti registrato. Clicca il pulsante qui sotto per verificare il tuo indirizzo email e attivare l&rsquo;account.')
        . mail_button($url, 'Verifica email')
        . mail_fallback_link($url)
        . '</td></tr>'
        . mail_footer('<p style="margin:0;font-size:12px;color:rgba(255,255,255,0.30);line-height:1.65;">Il link scade tra <strong style="color:rgba(255,255,255,0.50);">24 ore</strong>. Se non hai richiesto la registrazione, ignora questa email.</p>');
    return send_mail($email, 'Verifica il tuo account Arrivo', mail_layout('Verifica il tuo account Arrivo', $inner, true, 'PRENOTA &middot; ORDINA &middot; ARRIVA'));
}

function send_password_reset_email(string $email, string $token, string $firstName = ''): bool
{
    $url = app_url() . '/reimposta-password?token=' . rawurlencode($token);
    $greeting = $firstName !== '' ? 'Ciao ' . h($firstName) . ',' : 'Ciao,';
    $inner = '<tr><td style="padding:40px 40px 32px;">'
        . mail_kicker('Reset password')
        . mail_title($greeting)
        . mail_par('Hai richiesto il reset della tua password. Clicca il pulsante qui sotto per impostarne una nuova.')
        . mail_button($url, 'Reimposta password')
        . mail_fallback_link($url)
        . '</td></tr>'
        . mail_footer('<p style="margin:0;font-size:12px;color:rgba(255,255,255,0.30);line-height:1.65;">Il link scade tra <strong style="color:rgba(255,255,255,0.50);">24 ore</strong>. Se non hai richiesto il reset, ignora questa email.</p>');
    return send_mail($email, 'Reimposta la tua password — Arrivo', mail_layout('Reimposta password', $inner, true));
}

function send_account_created_email(string $email, string $token, string $firstName): bool
{
    $url = app_url() . '/reimposta-password?token=' . rawurlencode($token);
    $inner = '<tr><td style="padding:40px 40px 32px;">'
        . mail_kicker('Benvenuto su Arrivo')
        . mail_title('Ciao ' . h($firstName) . '!')
        . mail_par('Il tuo account Arrivo è stato creato dall&rsquo;amministratore. Clicca qui sotto per impostare la tua password e attivare l&rsquo;account.')
        . mail_button($url, 'Imposta password')
        . '<p style="margin:0;font-size:12px;color:rgba(255,255,255,0.30);">Il link scade tra 24 ore.</p>'
        . '</td></tr>'
        . mail_footer();
    return send_mail($email, 'Il tuo account Arrivo è stato creato', mail_layout('Account creato', $inner, true));
}

/** @param array{nome:string,tipo:string,citta:string,email:string,telefono:string} $d */
function send_admin_new_request_email(array $d): bool
{
    $to = (string) config('admin_email', '');
    if ($to === '') {
        return false;
    }
    $rows = [
        ['Locale', $d['nome']],
        ['Tipo', $d['tipo'] !== '' ? $d['tipo'] : '—'],
        ['Città', $d['citta']],
        ['Email referente', $d['email']],
        ['Telefono', $d['telefono'] !== '' ? $d['telefono'] : '—'],
    ];
    $table = '';
    foreach ($rows as $i => $r) {
        $bg = $i % 2 === 0 ? 'rgba(255,255,255,0.03)' : 'transparent';
        $table .= '<tr style="background:' . $bg . ';">
          <td style="padding:12px 16px;font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:1px;color:rgba(255,255,255,0.35);width:40%;">' . h($r[0]) . '</td>
          <td style="padding:12px 16px;font-size:13px;font-weight:700;color:#ffffff;">' . h($r[1]) . '</td></tr>';
    }
    $inner = '<tr><td style="padding:36px 40px 28px;">'
        . mail_kicker('Nuova richiesta locale')
        . '<h1 style="margin:0 0 24px;font-size:22px;font-weight:900;color:#ffffff;line-height:1.3;">' . h($d['nome']) . '</h1>'
        . '<table width="100%" cellpadding="0" cellspacing="0" style="border-radius:12px;overflow:hidden;border:1px solid rgba(255,255,255,0.08);">' . $table . '</table>'
        . '<div style="margin-top:28px;text-align:center;"><a href="' . h(app_url() . '/admin/richieste') . '" style="display:inline-block;background:#ff6b00;color:#ffffff;text-decoration:none;font-size:14px;font-weight:900;padding:14px 36px;border-radius:12px;">Vai all&rsquo;admin &rarr;</a></div>'
        . '</td></tr>'
        . mail_footer();
    return send_mail($to, '[Arrivo] Nuova richiesta locale: ' . $d['nome'], mail_layout('Nuova richiesta locale', $inner));
}

function send_request_approved_email(string $email, string $nomeLocale): bool
{
    $inner = '<tr><td style="padding:36px 40px 32px;">'
        . mail_kicker('Richiesta approvata')
        . mail_title('Il tuo locale &egrave; stato approvato!')
        . mail_par('<strong style="color:#ffffff;">' . h($nomeLocale) . '</strong> &egrave; ora attivo su Arrivo. Accedi (o registrati) con questa email per gestire il tuo locale.')
        . mail_button(app_url() . '/login', 'Vai al tuo locale')
        . '<p style="margin:0;font-size:12px;color:rgba(255,255,255,0.30);line-height:1.65;">Usa questa stessa email per accedere. Per assistenza: <a href="mailto:' . contact_email() . '" style="color:#ff6b00;text-decoration:none;">' . contact_email() . '</a></p>'
        . '</td></tr>'
        . mail_footer();
    return send_mail($email, '[Arrivo] Richiesta approvata: ' . $nomeLocale, mail_layout('Richiesta approvata', $inner));
}

function send_request_rejected_email(string $email, string $nomeLocale, string $nota = ''): bool
{
    $notaHtml = $nota !== '' ? '<br/><br/>Nota del team: <em>' . h($nota) . '</em>' : '';
    $inner = '<tr><td style="padding:36px 40px 32px;">'
        . mail_kicker('Aggiornamento richiesta', 'rgba(255,255,255,0.40)')
        . mail_title('La tua richiesta non &egrave; stata accettata')
        . mail_par('La richiesta per <strong style="color:#ffffff;">' . h($nomeLocale) . '</strong> non &egrave; stata approvata in questa fase.' . $notaHtml)
        . '<p style="margin:0;font-size:13px;font-weight:600;color:rgba(255,255,255,0.45);">Per ulteriori informazioni o per presentare una nuova richiesta, contattaci a <a href="mailto:' . contact_email() . '" style="color:#ff6b00;text-decoration:none;">' . contact_email() . '</a></p>'
        . '</td></tr>'
        . mail_footer();
    return send_mail($email, '[Arrivo] Aggiornamento sulla tua richiesta: ' . $nomeLocale, mail_layout('Aggiornamento richiesta', $inner));
}
