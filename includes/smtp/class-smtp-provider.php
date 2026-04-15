<?php
if (!defined('ABSPATH')) {
    exit;
}

abstract class GorillaForms_SMTP_Provider {
    public string $id   = '';
    public string $name = '';

    /**
     * @param \PHPMailer\PHPMailer\PHPMailer $phpmailer PHPMailer instance.
     */
    abstract public function configure($phpmailer): void;

    /** @return array<int, array<string, mixed>> */
    public function get_settings_fields(): array { return []; }

    public function test_connection(): bool {
        return true;
    }
}
