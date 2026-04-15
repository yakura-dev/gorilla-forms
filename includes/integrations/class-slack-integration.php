<?php
if (!defined('ABSPATH')) {
    exit;
}

class GorillaForms_Slack_Integration extends GorillaForms_Integration {
    public $id          = 'slack';
    public $name        = 'Slack';
    public $icon        = 'MessageSquare';
    public $description = 'Send form submission notifications to Slack channels.';

    /** @return array<int, array<string, mixed>> */
    public function feed_fields(): array {
        return [
            ['name' => 'webhook_url', 'label' => 'Webhook URL', 'type' => 'text', 'required' => true, 'description' => 'Slack Incoming Webhook URL.'],
            ['name' => 'message_template', 'label' => 'Message Template', 'type' => 'textarea', 'required' => true, 'description' => 'Supports merge tags. E.g. "New submission from {Name}: {Email}"'],
        ];
    }

    /**
     * @param array<string, mixed> $entry Entry data.
     * @param array<string, mixed> $feed  Feed config.
     * @param array<string, mixed> $form  Form data.
     * @return array<string, mixed>|WP_Error
     */
    public function process(array $entry, array $feed, array $form) {
        $config           = $feed['config'] ?? [];
        $webhook_url      = $config['webhook_url'] ?? '';
        $message_template = $config['message_template'] ?? '';

        if (empty($webhook_url)) {
            return new WP_Error('missing_data', 'Webhook URL is required.');
        }

        if (!$this->is_allowed_webhook_url((string) $webhook_url)) {
            return new WP_Error('unsafe_url', 'Slack webhook URL must point to an official Slack webhook host.');
        }

        if (empty($message_template)) {
            return new WP_Error('missing_data', 'Message template is required.');
        }

        // Process merge tags in message template
        $message = function_exists('gorilla_forms_process_merge_tags')
            ? gorilla_forms_process_merge_tags($message_template, $entry, $form)
            : $message_template;

        $response = wp_remote_post($webhook_url, [
            'headers' => ['Content-Type' => 'application/json'],
            'body'    => (string) wp_json_encode(['text' => $message]),
            'timeout' => 15,
        ]);

        if (is_wp_error($response)) {
            return $response;
        }

        $status = wp_remote_retrieve_response_code($response);
        if ($status >= 400) {
            $body = wp_remote_retrieve_body($response);
            return new WP_Error('slack_error', "Slack API error ({$status}): {$body}");
        }

        return ['sent' => true, 'message_length' => strlen($message)];
    }

    private function is_allowed_webhook_url(string $webhook_url): bool {
        $parts = wp_parse_url($webhook_url);
        if (!is_array($parts)) {
            return false;
        }

        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $host   = strtolower((string) ($parts['host'] ?? ''));

        if ($scheme !== 'https') {
            return false;
        }

        if (!in_array($host, ['hooks.slack.com', 'hooks.slack-gov.com'], true)) {
            return false;
        }

        if (function_exists('gorilla_forms_is_safe_url') && !gorilla_forms_is_safe_url($webhook_url)) {
            return false;
        }

        return true;
    }
}
