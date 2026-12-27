<?php

namespace App\Services\Auth;

use App\Models\User;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/** E-mails transactionnels via Brevo : code 2FA, lien de vérification, lien de mot de passe oublié. Rien d'autre. */
class BrevoMailer
{
    public function sendCode(User $user, string $code): void
    {
        $m = (int) config('galsen.two_factor.ttl_minutes', 10);

        $this->send(
            $user->email,
            $user->name,
            "Votre code GALSEN 25 : {$code}",
            $this->wrap(
                $user,
                '<p style="margin:0 0 12px 0;color:#d6e4de;font-size:15px;line-height:1.6;">Votre code de connexion GALSEN 25 :</p>'
                . '<div style="margin:18px 0;padding:16px;background:#091d17;border:1px solid #c8a24a;border-radius:10px;text-align:center;">'
                . '<span style="font-family:monospace,sans-serif;font-size:28px;font-weight:700;letter-spacing:7px;color:#f2c14e;">' . e($code) . '</span>'
                . '</div>'
                . "<p style=\"margin:0;color:#9eb5ab;font-size:13px;line-height:1.6;\">Il est valable {$m} minutes. Si vous n'êtes pas à l'origine de cette demande, ignorez ce message et changez de mot de passe.</p>"
            ),
            "Votre code GALSEN 25 : {$code} (valable {$m} minutes).",
            'galsen-2fa'
        );
    }

    public function sendVerificationLink(User $user, string $url): void
    {
        $this->send(
            $user->email,
            $user->name,
            'Vérifiez votre adresse e-mail — GALSEN 25',
            $this->wrap(
                $user,
                '<p style="margin:0 0 14px 0;color:#d6e4de;font-size:15px;line-height:1.6;">Bienvenue sur GALSEN 25. Confirmez que cette adresse e-mail est bien la vôtre :</p>'
                . $this->button($url, 'Vérifier mon adresse e-mail')
                . '<p style="margin:14px 0 0 0;color:#9eb5ab;font-size:13px;line-height:1.6;">Ce lien est valable 48 heures. Si vous n\'avez pas créé de compte, ignorez ce message.</p>'
            ),
            "Confirmez votre adresse e-mail GALSEN 25 : {$url} (lien valable 48 heures).",
            'galsen-verify'
        );
    }

    public function sendResetLink(User $user, string $url): void
    {
        $this->send(
            $user->email,
            $user->name,
            'Réinitialisez votre mot de passe — GALSEN 25',
            $this->wrap(
                $user,
                '<p style="margin:0 0 14px 0;color:#d6e4de;font-size:15px;line-height:1.6;">Vous avez demandé à changer votre mot de passe :</p>'
                . $this->button($url, 'Choisir un nouveau mot de passe')
                . '<p style="margin:14px 0 0 0;color:#9eb5ab;font-size:13px;line-height:1.6;">Ce lien est valable 1 heure et ne sert qu\'une fois. Si vous n\'êtes pas à l\'origine de cette demande, ignorez ce message : votre mot de passe reste inchangé.</p>'
            ),
            "Réinitialisez votre mot de passe GALSEN 25 : {$url} (lien valable 1 heure, usage unique).",
            'galsen-reset'
        );
    }

    public function sendGoogleNotice(User $user): void
    {
        $loginUrl = e(url('/connexion'));

        $this->send(
            $user->email,
            $user->name,
            'Votre compte GALSEN 25 utilise Google',
            $this->wrap(
                $user,
                '<p style="margin:0 0 14px 0;color:#d6e4de;font-size:15px;line-height:1.6;">Vous avez demandé un nouveau mot de passe, mais ce compte se connecte avec Google : il n\'a pas de mot de passe dédié.</p>'
                . '<p style="margin:0 0 16px 0;color:#d6e4de;font-size:15px;line-height:1.6;">Utilisez simplement le bouton <strong>Continuer avec Google</strong> sur la page de connexion.</p>'
                . $this->button($loginUrl, 'Aller à la page de connexion')
            ),
            'Ce compte GALSEN 25 se connecte avec Google : utilisez le bouton « Continuer avec Google ».',
            'galsen-google'
        );
    }

    public function send(string $email, string $name, string $subject, string $html, string $text, string $tag): void
    {
        $key = config('galsen.brevo.api_key');
        $from = config('galsen.brevo.sender_email');

        if (blank($key) || blank($from)) {
            if (app()->environment('local')) {
                Log::info("[MAIL local] à {$email} — {$subject}\n{$text}");

                return;
            }

            throw ValidationException::withMessages(['email' => ['L’envoi d’e-mails est indisponible pour le moment.']]);
        }

        $res = Http::withHeaders(['api-key' => $key, 'accept' => 'application/json'])
            ->timeout(10)
            ->post('https://api.brevo.com/v3/smtp/email', [
                'sender' => ['name' => config('galsen.brevo.sender_name'), 'email' => $from],
                'to' => [['email' => $email, 'name' => $name]],
                'subject' => $subject,
                'htmlContent' => $html,
                'textContent' => $text,
                'tags' => [$tag],
            ]);

        if (! $res->successful()) {
            Log::warning('Brevo : échec ' . $res->status() . ' ' . $res->body());

            throw ValidationException::withMessages(['email' => ['L’envoi de l’e-mail a échoué. Réessayez dans un instant.']]);
        }
    }

    private function wrap(User $user, string $body): string
    {
        $safeName = e($user->name);
        $brand = e((string) (config('galsen.brevo.sender_name') ?: 'GALSEN 25'));

        return <<<HTML
<!DOCTYPE html>
<html lang="fr">
<body style="margin:0;padding:24px 12px;background-color:#071812;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Helvetica,Arial,sans-serif;color:#e6f0ec;">
  <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="max-width:560px;margin:0 auto;background-color:#0e2a20;border:1px solid #234d3e;border-radius:14px;overflow:hidden;">
    <tr>
      <td style="padding:20px 24px;background-color:#0a2018;border-bottom:1px solid #c8a24a;">
        <div style="font-size:12px;letter-spacing:2px;text-transform:uppercase;color:#c8a24a;font-weight:700;">{$brand}</div>
      </td>
    </tr>
    <tr>
      <td style="padding:24px;">
        <p style="margin:0 0 14px 0;color:#ffffff;font-size:15px;font-weight:600;">Bonjour {$safeName},</p>
        {$body}
      </td>
    </tr>
    <tr>
      <td style="padding:16px 24px;background-color:#0a2018;border-top:1px solid #1b3d30;color:#7e998e;font-size:12px;line-height:1.5;">
        Message automatique envoyé par {$brand}. Ne répondez pas directement à cet e-mail.
      </td>
    </tr>
  </table>
</body>
</html>
HTML;
    }

    private function button(string $url, string $label): string
    {
        $u = e($url);
        $l = e($label);

        return '<table role="presentation" cellspacing="0" cellpadding="0" border="0" style="margin:18px 0;">'
            . '<tr><td style="border-radius:8px;background-color:#f2c14e;">'
            . "<a href=\"{$u}\" style=\"display:inline-block;padding:12px 22px;font-size:14px;font-weight:700;color:#1b1404;text-decoration:none;border-radius:8px;\">{$l}</a>"
            . '</td></tr></table>'
            . '<p style="margin:10px 0 0 0;color:#8aa499;font-size:12px;line-height:1.5;word-break:break-all;">Ou copiez ce lien dans votre navigateur :<br><span style="color:#b8cfc5;">' . $u . '</span></p>';
    }
}
