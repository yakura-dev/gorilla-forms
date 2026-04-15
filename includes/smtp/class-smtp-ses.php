<?php
if (!defined('ABSPATH')) {
    exit;
}

class GorillaForms_SMTP_SES extends GorillaForms_SMTP_Provider {
    public string $id   = 'ses';
    public string $name = 'Amazon SES';

    /** @return array<int, array<string, mixed>> */
    public function get_settings_fields(): array {
        return [
            ['name' => 'host', 'label' => 'SMTP Host', 'type' => 'text'],
            ['name' => 'username', 'label' => 'Username', 'type' => 'text'],
            ['name' => 'password', 'label' => 'Password', 'type' => 'password'],
        ];
    }

    /**
     * @param \PHPMailer\PHPMailer\PHPMailer $phpmailer PHPMailer instance.
     */
    public function configure($phpmailer): void {
        $settings = gorilla_forms_get_settings();
        $phpmailer->isSMTP();
        $phpmailer->Host       = $settings['smtp_ses_host'] ?? 'email-smtp.us-east-1.amazonaws.com';
        $phpmailer->Port       = 587;
        $phpmailer->SMTPAuth   = true;
        $phpmailer->Username   = $settings['smtp_ses_username'] ?? '';
        $phpmailer->Password   = $settings['smtp_ses_password'] ?? '';
        $phpmailer->SMTPSecure = 'tls';
    }
}
