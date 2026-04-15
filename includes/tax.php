<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * @param float                $subtotal   Subtotal.
 * @param array<string, mixed> $tax_config Tax config.
 * @param array<string, mixed> $_values    Field values (unused, reserved for future use).
 * @return array<string, mixed>
 */
function gorilla_forms_calculate_tax(float $subtotal, array $tax_config, array $_values = []): array { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- Reserved for future tax-by-location feature.
    $tax_rate = (float) ($tax_config['rate'] ?? 0);
    if ($tax_rate <= 0) {
        return ['tax' => 0, 'total' => $subtotal, 'rate' => 0, 'label' => ''];
    }

    $tax_amount = round($subtotal * ($tax_rate / 100), 2);
    return [
        'tax'   => $tax_amount,
        'total' => round($subtotal + $tax_amount, 2),
        'rate'  => $tax_rate,
        'label' => $tax_config['label'] ?? __('Tax', 'yakura-gorilla-forms'),
    ];
}

/**
 * @return array<int|string, mixed>
 */
function gorilla_forms_get_tax_rates(): array {
    $settings = gorilla_forms_get_settings();
    return $settings['tax_rates'] ?? [];
}
