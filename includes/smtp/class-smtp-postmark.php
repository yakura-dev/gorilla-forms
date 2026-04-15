<?php
if (!defined('ABSPATH')) {
    exit;
}

class GorillaForms_SMTP_Postmark extends GorillaForms_SMTP_Provider {
    public string $id   = 'postmark';
    public string $name = 'Postmark';

    /** @return array<int, array<string, mixed>> */
    public function get_settings_fields(): array {
        return [
            ['name' => 'token', 'label' => 'Server API Token', 'type' => 'password'],
        ];
    }

    /**
     * @param \PHPMailer\PHPMailer\PHPMailer $phpmailer PHPMailer instance.
     */
    public function configure($phpmailer): void {
        $settings = gorilla_forms_get_settings();
        $token    = $settings['smtp_postmark_token'] ?? '';
        $phpmailer->isSMTP();
        $phpmailer->Host       = 'smtp.postmarkapp.com';
        $phpmailer->Port       = 587;
        $phpmailer->SMTPAuth   = true;
        $phpmailer->Username   = $token;
        $phpmailer->Password   = $token;
        $phpmailer->SMTPSecure = 'tls';
    }
}
