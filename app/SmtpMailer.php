<?php

declare(strict_types=1);

final class SmtpMailer
{
    public function __construct(private readonly array $config)
    {
    }

    public function configured(): bool
    {
        return $this->config['host'] !== '' && $this->config['from_email'] !== '';
    }

    /**
     * @param array<int, array{name: string, content: string, mime?: string}> $attachments
     */
    public function send(string $to, string $subject, string $html, array $attachments): void
    {
        if (!$this->configured()) {
            throw new RuntimeException('SMTP is not configured in .env.');
        }

        $host = (string) $this->config['host'];
        $port = (int) ($this->config['port'] ?? 587);
        $encryption = strtolower((string) ($this->config['encryption'] ?? 'tls'));
        $transportHost = $encryption === 'ssl' ? 'ssl://' . $host : $host;

        $socket = stream_socket_client($transportHost . ':' . $port, $errno, $errstr, 15, STREAM_CLIENT_CONNECT);
        if (!$socket) {
            throw new RuntimeException('SMTP connection failed: ' . $errstr);
        }

        stream_set_timeout($socket, 15);
        $this->expect($socket, [220]);
        $this->command($socket, 'EHLO localhost', [250]);

        if ($encryption === 'tls') {
            $this->command($socket, 'STARTTLS', [220]);
            if (!stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
                throw new RuntimeException('Unable to start TLS encryption.');
            }
            $this->command($socket, 'EHLO localhost', [250]);
        }

        $username = (string) ($this->config['username'] ?? '');
        $password = (string) ($this->config['password'] ?? '');

        if ($username !== '') {
            $this->command($socket, 'AUTH LOGIN', [334]);
            $this->command($socket, base64_encode($username), [334]);
            $this->command($socket, base64_encode($password), [235]);
        }

        $fromEmail = (string) $this->config['from_email'];
        $fromName = (string) ($this->config['from_name'] ?? 'PMDIUC STGEN');
        $this->command($socket, 'MAIL FROM:<' . $fromEmail . '>', [250]);
        $this->command($socket, 'RCPT TO:<' . $to . '>', [250, 251]);
        $this->command($socket, 'DATA', [354]);

        $boundary = 'stgen-' . bin2hex(random_bytes(8));
        $headers = [
            'From: ' . $this->address($fromName, $fromEmail),
            'To: ' . $to,
            'Subject: ' . $subject,
            'MIME-Version: 1.0',
            'Content-Type: multipart/mixed; boundary="' . $boundary . '"',
        ];

        $body = [];
        $body[] = '--' . $boundary;
        $body[] = 'Content-Type: text/html; charset=UTF-8';
        $body[] = 'Content-Transfer-Encoding: 8bit';
        $body[] = '';
        $body[] = $html;

        foreach ($attachments as $attachment) {
            $name = (string) ($attachment['name'] ?? 'attachment');
            $content = (string) ($attachment['content'] ?? '');
            $mime = (string) ($attachment['mime'] ?? 'application/octet-stream');
            $body[] = '--' . $boundary;
            $body[] = 'Content-Type: ' . $mime . '; name="' . $name . '"';
            $body[] = 'Content-Transfer-Encoding: base64';
            $body[] = 'Content-Disposition: attachment; filename="' . $name . '"';
            $body[] = '';
            $body[] = chunk_split(base64_encode($content));
        }

        $body[] = '--' . $boundary . '--';
        $body[] = '';

        $payload = implode("\r\n", $headers) . "\r\n\r\n" . implode("\r\n", $body) . "\r\n.";
        fwrite($socket, $payload . "\r\n");
        $this->expect($socket, [250]);
        $this->command($socket, 'QUIT', [221]);
        fclose($socket);
    }

    private function command($socket, string $command, array $expected): void
    {
        fwrite($socket, $command . "\r\n");
        $this->expect($socket, $expected);
    }

    private function expect($socket, array $expected): void
    {
        $response = '';

        while (($line = fgets($socket, 512)) !== false) {
            $response .= $line;
            if (preg_match('/^\d{3}\s/', $line) === 1) {
                break;
            }
        }

        $code = (int) substr($response, 0, 3);
        if (!in_array($code, $expected, true)) {
            throw new RuntimeException('SMTP error: ' . trim($response));
        }
    }

    private function address(string $name, string $email): string
    {
        return sprintf('"%s" <%s>', addslashes($name), $email);
    }
}
