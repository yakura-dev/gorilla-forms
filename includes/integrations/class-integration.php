<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Abstract base class for Yakura Gorilla Forms integrations.
 *
 * Developers extend this class to create custom integrations:
 *
 *   class My_Integration extends GorillaForms_Integration {
 *       public $id = 'my_integration';
 *       public $name = 'My Integration';
 *       public function process($entry, $feed, $form) { ... }
 *   }
 *
 *   add_action('gorilla_forms/integrations/register', function($registry) {
 *       $registry->register(new My_Integration());
 *   });
 */
abstract class GorillaForms_Integration {
    /** @var string Unique integration identifier */
    public $id = '';

    /** @var string Human-readable name */
    public $name = '';

    /** @var string Lucide icon name */
    public $icon = 'Puzzle';

    /** @var string Description */
    public $description = '';

    /** @var string Integration type: 'standard' or 'payment' */
    public $type = 'standard';

    /**
     * Get the global settings fields for this integration.
     * These appear in the plugin Settings page.
     *
     * @return array Array of field definitions: [{name, label, type, description, default}]
     */
    /** @return array<int, array<string, mixed>> */
    public function settings_fields(): array {
        return [];
    }

    /**
     * Get the per-feed configuration fields.
     * These appear when creating/editing a feed for this integration.
     *
     * @return array Array of field definitions
     */
    /** @return array<int, array<string, mixed>> */
    public function feed_fields(): array {
        return [];
    }

    /**
     * Check if this integration is properly configured (has required settings).
     *
     * @return bool
     */
    public function is_configured(): bool {
        return true;
    }

    /**
     * Get the current settings values for this integration.
     *
     * @return array
     */
    /** @return array<string, mixed> */
    public function get_settings(): array {
        $all_settings = gorilla_forms_get_settings();
        return $all_settings['integrations'][$this->id] ?? [];
    }

    /**
     * Get a single setting value.
     *
     * @param string $key Setting key.
     * @param mixed $default_value Default value.
     * @return mixed
     */
    public function get_setting(string $key, $default_value = '') {
        $settings = $this->get_settings();
        return $settings[$key] ?? $default_value;
    }

    /**
     * Process the integration feed after form submission.
     *
     * @param array<string, mixed> $entry Entry data.
     * @param array<string, mixed> $feed  Feed config.
     * @param array<string, mixed> $form  Form data.
     * @return array<string, mixed>|WP_Error Result data or error.
     */
    abstract public function process(array $entry, array $feed, array $form);

    /**
     * Get the integration's REST API representation.
     *
     * @return array<string, mixed>
     */
    public function to_array(): array {
        return [
            'id'             => $this->id,
            'name'           => $this->name,
            'icon'           => $this->icon,
            'description'    => $this->description,
            'type'           => $this->type,
            'isConfigured'   => $this->is_configured(),
            'settingsFields' => $this->settings_fields(),
            'feedFields'     => $this->feed_fields(),
        ];
    }
}
