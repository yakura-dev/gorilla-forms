<?php
if (!defined('ABSPATH')) {
    exit;
}

class GorillaForms_SMTP_Mailgun extends GorillaForms_SMTP_Provider {
    public string $id   = 'mailgun';
    public string $name = 'Mailgun';

    /** @return array<int, array<string, mixed>> */
    public function get_settings_fields(): array {
        return [
            ['name' => 'username', 'label' => 'SMTP Username', 'type' => 'text'],
            ['name' => 'password', 'label' => 'SMTP Password', 'type' => 'password'],
        ];
    }

    /**
     * @param \PHPMailer\PHPMailer\PHPMailer $phpmailer PHPMailer instance.
     */
    public function configure($phpmailer): void {
        $settings = gorilla_forms_get_settings();
        $phpmailer->isSMTP();
        $phpmailer->Host       = 'smtp.mailgun.org';
        $phpmailer->Port       = 587;
        $phpmailer->SMTPAuth   = true;
        $phpmailer->Username   = $settings['smtp_mailgun_username'] ?? '';
        $phpmailer->Password   = $settings['smtp_mailgun_password'] ?? '';
        $phpmailer->SMTPSecure = 'tls';
    }
}
