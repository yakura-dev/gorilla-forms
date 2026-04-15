<?php
if (!defined('ABSPATH')) {
    exit;
}

class GorillaForms_SMTP_Custom extends GorillaForms_SMTP_Provider {
    public string $id   = 'custom';
    public string $name = 'Custom SMTP';

    /** @return array<int, array<string, mixed>> */
    public function get_settings_fields(): array {
        return [
            ['name' => 'host', 'label' => 'SMTP Host', 'type' => 'text'],
            ['name' => 'port', 'label' => 'Port', 'type' => 'number'],
            ['name' => 'username', 'label' => 'Username', 'type' => 'text'],
            ['name' => 'password', 'label' => 'Password', 'type' => 'password'],
            ['name' => 'encryption', 'label' => 'Encryption', 'type' => 'select', 'options' => ['tls', 'ssl', 'none']],
        ];
    }

    /**
     * @param \PHPMailer\PHPMailer\PHPMailer $phpmailer PHPMailer instance.
     */
    public function configure($phpmailer): void {
        $settings = gorilla_forms_get_settings();
        $phpmailer->isSMTP();
        $phpmailer->Host     = $settings['smtp_custom_host'] ?? '';
        $phpmailer->Port     = (int) ($settings['smtp_custom_port'] ?? 587);
        $phpmailer->SMTPAuth = true;
        $phpmailer->Username = $settings['smtp_custom_username'] ?? '';
        $phpmailer->Password = $settings['smtp_custom_password'] ?? '';

        $encryption = $settings['smtp_custom_encryption'] ?? 'tls';
        if ($encryption === 'none') {
            $phpmailer->SMTPSecure  = '';
            $phpmailer->SMTPAutoTLS = false;
        } else {
            $phpmailer->SMTPSecure = $encryption;
        }
    }
}
