<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Registry for Yakura Gorilla Forms integrations.
 * Singleton pattern -- access via GorillaForms_Integration_Registry::instance().
 */
class GorillaForms_Integration_Registry {
    /** @var GorillaForms_Integration_Registry|null */
    private static $instance = null;

    /** @var GorillaForms_Integration[] */
    private $integrations = [];

    private function __construct() {}

    public static function instance(): self {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
     * Register an integration.
     *
     * @param GorillaForms_Integration $integration
     */
    public function register(GorillaForms_Integration $integration): void {
        $this->integrations[$integration->id] = $integration;
    }

    /**
     * Get an integration by ID.
     *
     * @param string $id
     * @return GorillaForms_Integration|null
     */
    public function get(string $id) {
        return $this->integrations[$id] ?? null;
    }

    /**
     * Get all registered integrations.
     *
     * @return GorillaForms_Integration[]
     */
    public function get_all(): array {
        return $this->integrations;
    }

    /**
     * Get integrations by type.
     *
     * @param string $type 'standard' or 'payment'
     * @return GorillaForms_Integration[]
     */
    public function get_by_type(string $type): array {
        return array_filter($this->integrations, function ($i) use ($type) {
            return $i->type === $type;
        });
    }

    /**
     * Get all integrations as arrays (for REST API response).
     *
     * @return array<int, array<string, mixed>>
     */
    public function to_array(): array {
        return array_map(function ($i) { return $i->to_array();
        }, array_values($this->integrations));
    }
}
