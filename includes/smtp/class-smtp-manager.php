<?php
if (!defined('ABSPATH')) {
    exit;
}

class GorillaForms_SMTP_Manager {
    /** @var self|null */
    private static $instance = null;
    /** @var array<string, GorillaForms_SMTP_Provider> */
    private $providers = [];

    private function __construct() {
        $this->register_providers();
    }

    public static function instance(): self {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function register_providers(): void {
        $this->providers['sendgrid'] = new GorillaForms_SMTP_SendGrid();
        $this->providers['mailgun']  = new GorillaForms_SMTP_Mailgun();
        $this->providers['postmark'] = new GorillaForms_SMTP_Postmark();
        $this->providers['ses']      = new GorillaForms_SMTP_SES();
        $this->providers['custom']   = new GorillaForms_SMTP_Custom();
    }

    /** @return array<string, GorillaForms_SMTP_Provider> */
    public function get_providers(): array {
        return $this->providers;
    }

    public function get_active_provider(): ?GorillaForms_SMTP_Provider {
        $settings    = gorilla_forms_get_settings();
        $provider_id = $settings['smtp_provider'] ?? 'none';
        return $this->providers[$provider_id] ?? null;
    }

    public function init(): void {
        $provider = $this->get_active_provider();
        if ($provider) {
            add_action('phpmailer_init', [$provider, 'configure']);
        }
    }

    public function send_test_email(string $to): bool|WP_Error {
        $subject = __('Yakura Gorilla Forms — Test Email', 'yakura-gorilla-forms');
        $body    = __('This is a test email from Yakura Gorilla Forms. If you received this, your SMTP configuration is working correctly.', 'yakura-gorilla-forms');
        $result  = wp_mail($to, $subject, $body, ['Content-Type: text/html; charset=UTF-8']);
        if (!$result) {
            return new WP_Error('send_failed', __('Failed to send test email.', 'yakura-gorilla-forms'));
        }
        return true;
    }
}

// Initialize SMTP on plugins_loaded
add_action('plugins_loaded', function () {
    GorillaForms_SMTP_Manager::instance()->init();
});
