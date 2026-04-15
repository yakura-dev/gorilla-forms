<?php
if (!defined('ABSPATH')) {
    exit;
}

class GorillaForms_Webhook_Integration extends GorillaForms_Integration {
    public $id          = 'webhook';
    public $name        = 'Webhook';
    public $icon        = 'Webhook';
    public $description = 'Send form data to any URL via HTTP request.';

    /** @return array<int, array<string, mixed>> */
    public function feed_fields(): array {
        return [
            ['name' => 'url', 'label' => 'Request URL', 'type' => 'text', 'required' => true],
            ['name' => 'method', 'label' => 'HTTP Method', 'type' => 'select', 'options' => ['POST', 'GET', 'PUT', 'PATCH', 'DELETE'], 'default' => 'POST'],
            ['name' => 'format', 'label' => 'Body Format', 'type' => 'select', 'options' => ['json', 'form'], 'default' => 'json'],
            ['name' => 'headers', 'label' => 'Custom Headers', 'type' => 'keyvalue', 'default' => []],
            ['name' => 'body_template', 'label' => 'Custom Body Template', 'type' => 'textarea', 'description' => 'Leave empty to send all field values. Supports merge tags.'],
            ['name' => 'max_retries', 'label' => 'Max Retries', 'type' => 'number', 'default' => 3, 'min' => 0, 'max' => 10],
        ];
    }

    /**
     * @param array<string, mixed> $entry Entry data.
     * @param array<string, mixed> $feed  Feed config.
     * @param array<string, mixed> $form  Form data.
     * @return array<string, mixed>|WP_Error
     */
    public function process(array $entry, array $feed, array $form) {
        $config = $feed['config'] ?? [];
        $url    = $config['url'] ?? '';
        if (empty($url)) {
            return new WP_Error('missing_url', 'Webhook URL is required.');
        }

        // Validate URL to prevent SSRF attacks
        if (!gorilla_forms_is_safe_url($url)) {
            return new WP_Error('unsafe_url', 'Webhook URL points to a restricted address.');
        }

        $method = strtoupper((string) ($config['method'] ?? 'POST'));
        $format = $config['format'] ?? 'json';
        /** @var array<string, string> $headers */
        $headers       = is_array($config['headers'] ?? null) ? $config['headers'] : [];
        $body_template = $config['body_template'] ?? '';

        // Build body
        $body = '';
        if (!empty($body_template)) {
            $body = gorilla_forms_process_merge_tags((string) $body_template, $entry, $form);
        } else {
            $body = (string) wp_json_encode($entry['fields'] ?? $entry);
        }

        // Set content-type header
        if ($format === 'json' && !isset($headers['Content-Type'])) {
            $headers['Content-Type'] = 'application/json';
        } elseif ($format === 'form' && !isset($headers['Content-Type'])) {
            $headers['Content-Type'] = 'application/x-www-form-urlencoded';
        }

        // Send request
        $response = wp_remote_request($url, [
            'method'  => $method,
            'headers' => $headers,
            'body'    => $body,
            'timeout' => 30,
        ]);

        if (is_wp_error($response)) {
            // Schedule retry if configured
            $max_retries = (int) ($config['max_retries'] ?? 3);
            $attempt     = (int) ($config['_attempt'] ?? 0);
            if ($attempt < $max_retries) {
                $backoff                    = [1, 5, 30, 60, 300];
                $delay                      = $backoff[min($attempt, count($backoff) - 1)];
                $feed['config']['_attempt'] = $attempt + 1;
                wp_schedule_single_event(time() + $delay, 'gorilla_forms_webhook_retry', [
                    $feed, $entry, $form,
                ]);
            }
            return $response;
        }

        $status_code   = wp_remote_retrieve_response_code($response);
        $response_body = wp_remote_retrieve_body($response);

        if ($status_code >= 400 && $status_code < 500) {
            // Client error -- don't retry
            return new WP_Error('webhook_client_error', "HTTP {$status_code}: {$response_body}");
        }

        if ($status_code >= 500) {
            // Server error -- retry
            $max_retries = (int) ($config['max_retries'] ?? 3);
            $attempt     = (int) ($config['_attempt'] ?? 0);
            if ($attempt < $max_retries) {
                $backoff                    = [1, 5, 30, 60, 300];
                $delay                      = $backoff[min($attempt, count($backoff) - 1)];
                $feed['config']['_attempt'] = $attempt + 1;
                wp_schedule_single_event(time() + $delay, 'gorilla_forms_webhook_retry', [
                    $feed, $entry, $form,
                ]);
            }
            return new WP_Error('webhook_server_error', "HTTP {$status_code}: {$response_body}");
        }

        return [
            'status_code'   => $status_code,
            'response_body' => $response_body,
        ];
    }
}

/**
 * Check if a URL is safe for outbound requests (not pointing to internal/private IPs).
 */
// phpcs:ignore Universal.Files.SeparateFunctionsFromOO.Mixed
function gorilla_forms_is_safe_url(string $url): bool {
    $parsed = wp_parse_url($url);
    if (!$parsed || empty($parsed['host'])) {
        return false;
    }

    // Only allow http/https
    $scheme = strtolower($parsed['scheme'] ?? '');
    if (!in_array($scheme, ['http', 'https'], true)) {
        return false;
    }

    $host = strtolower($parsed['host']);

    // Block localhost variants
    if (in_array($host, ['localhost', '127.0.0.1', '0.0.0.0', '[::1]'], true)) {
        return false;
    }

    // Resolve hostname and check for private/reserved IPs
    $ip = gethostbyname($host);
    if ($ip === $host) {
        return false; // DNS resolution failed — block to prevent SSRF via unresolvable hosts
    }

    // Block private and reserved IP ranges
    if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
        return false;
    }

    return true;
}

// Webhook retry cron handler
add_action('gorilla_forms_webhook_retry', function ($feed, $entry, $form) {
    $integration = GorillaForms_Integration_Registry::instance()->get('webhook');
    if ($integration) {
        $integration->process($entry, $feed, $form);
    }
}, 10, 3);
