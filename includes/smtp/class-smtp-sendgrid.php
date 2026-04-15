<?php
if (!defined('ABSPATH')) {
    exit;
}

class GorillaForms_SMTP_SendGrid extends GorillaForms_SMTP_Provider {
    public string $id   = 'sendgrid';
    public string $name = 'SendGrid';

    /** @return array<int, array<string, mixed>> */
    public function get_settings_fields(): array {
        return [
            ['name' => 'api_key', 'label' => 'API Key', 'type' => 'password'],
        ];
    }

    /**
     * @param \PHPMailer\PHPMailer\PHPMailer $phpmailer PHPMailer instance.
     */
    public function configure($phpmailer): void {
        $settings = gorilla_forms_get_settings();
        $key      = $settings['smtp_sendgrid_api_key'] ?? '';
        $phpmailer->isSMTP();
        $phpmailer->Host       = 'smtp.sendgrid.net';
        $phpmailer->Port       = 587;
        $phpmailer->SMTPAuth   = true;
        $phpmailer->Username   = 'apikey';
        $phpmailer->Password   = $key;
        $phpmailer->SMTPSecure = 'tls';
    }
}
