<?php

namespace App\Services;

use App\Enums\SmtpEncryption;
use App\Exceptions\MailDeliveryFailed;
use App\Exceptions\UnsafeWebhookUrl;
use App\Models\MailSetting;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailer;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport;
use Symfony\Component\Mailer\Transport\Smtp\Stream\SocketStream;

/**
 * Sends a company's mail. Each company may use its own SMTP server; the shared
 * mail configuration is never changed at runtime.
 */
class TenantMailer
{
    public function __construct(private WebhookUrlGuard $addressGuard) {}

    /**
     * Whether company mail servers on localhost or a private network are
     * accepted, which is meant for development only.
     */
    public function allowsLocalServers(): bool
    {
        return config()->boolean('coldchain.mail.allow_private_hosts') && app()->environment('local');
    }

    /**
     * Send one mail: through the company's own server when it set one, otherwise
     * through the application's mailer. A failing company server is not replaced
     * by the application's one.
     *
     * @throws MailDeliveryFailed
     */
    public function send(string $recipient, Mailable $mail, MailSetting $setting): void
    {
        try {
            if (! $setting->usesOwnServer()) {
                Mail::to($recipient)->send($mail);

                return;
            }

            $mail->from((string) $setting->from_address, $setting->from_name);
            $this->mailer($setting)->to($recipient)->send($mail);
        } catch (UnsafeWebhookUrl) {
            throw new MailDeliveryFailed('The mail server address is not allowed.');
        } catch (TransportExceptionInterface $exception) {
            throw MailDeliveryFailed::because($exception);
        }
    }

    /**
     * A mailer for the company's server. The address is checked every time and
     * the connection goes to the address that was checked, so a name cannot be
     * pointed at a private one in between.
     *
     * @throws UnsafeWebhookUrl
     */
    public function mailer(MailSetting $setting): Mailer
    {
        $host = (string) $setting->smtp_host;
        $address = $host;

        if (! $this->allowsLocalServers()) {
            $addresses = $this->addressGuard->checkHost($host);
            // Many networks have no IPv6, so an IPv4 address comes first.
            $address = collect($addresses)->first(fn (string $ip) => ! str_contains($ip, ':'), $addresses[0]);
        }

        $encryption = $setting->smtp_encryption;
        $mailer = Mail::build([
            'transport' => 'smtp',
            'scheme' => $encryption === SmtpEncryption::Tls ? 'smtps' : 'smtp',
            'host' => str_contains($address, ':') ? '['.trim($address, '[]').']' : $address,
            'port' => $setting->smtp_port,
            'username' => $setting->smtp_username,
            'password' => $setting->smtp_password,
            'auto_tls' => $encryption !== SmtpEncryption::None,
            'require_tls' => $encryption === SmtpEncryption::StartTls,
            'timeout' => config()->integer('coldchain.mail.timeout_seconds'),
            'local_domain' => parse_url(config()->string('app.url'), PHP_URL_HOST) ?: 'localhost',
        ]);

        $transport = $mailer->getSymfonyTransport();
        $stream = $transport instanceof EsmtpTransport ? $transport->getStream() : null;

        if ($address !== $host && $stream instanceof SocketStream) {
            // The certificate must belong to the name, not to the address.
            $stream->setStreamOptions(array_replace_recursive($stream->getStreamOptions(), [
                'ssl' => ['peer_name' => $host],
            ]));
        }

        return $mailer;
    }
}
