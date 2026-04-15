<?php
/**
 * Plugin Name: Yakura Gorilla Forms
 * Description: The modern WordPress form builder — drag-and-drop, conditional logic, multi-step forms, and AI-powered field suggestions.
 * Version:     0.1.0
 * Author:      Yakura
 * License:     GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: yakura-gorilla-forms
 * Requires at least: 6.0
 * Requires PHP: 7.4
 */

if (!defined('ABSPATH')) {
    exit;
}

define('GORILLA_FORMS_VERSION', '0.1.0');
define('GORILLA_FORMS_DB_VERSION', '1.2.0');
define('GORILLA_FORMS_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('GORILLA_FORMS_PLUGIN_URL', plugin_dir_url(__FILE__));
define('GORILLA_FORMS_PLUGIN_FILE', __FILE__);

require_once GORILLA_FORMS_PLUGIN_DIR . 'includes/settings.php';
require_once GORILLA_FORMS_PLUGIN_DIR . 'includes/database.php';
require_once GORILLA_FORMS_PLUGIN_DIR . 'includes/fields.php';
require_once GORILLA_FORMS_PLUGIN_DIR . 'includes/schema.php';
require_once GORILLA_FORMS_PLUGIN_DIR . 'includes/forms.php';
require_once GORILLA_FORMS_PLUGIN_DIR . 'includes/validation.php';
require_once GORILLA_FORMS_PLUGIN_DIR . 'includes/entries.php';
require_once GORILLA_FORMS_PLUGIN_DIR . 'includes/submission.php';
require_once GORILLA_FORMS_PLUGIN_DIR . 'includes/merge-tags.php';
require_once GORILLA_FORMS_PLUGIN_DIR . 'includes/notifications.php';
require_once GORILLA_FORMS_PLUGIN_DIR . 'includes/spam.php';
require_once GORILLA_FORMS_PLUGIN_DIR . 'includes/templates.php';
require_once GORILLA_FORMS_PLUGIN_DIR . 'includes/export.php';
require_once GORILLA_FORMS_PLUGIN_DIR . 'includes/shortcode.php';
require_once GORILLA_FORMS_PLUGIN_DIR . 'includes/admin.php';
require_once GORILLA_FORMS_PLUGIN_DIR . 'includes/assets.php';
require_once GORILLA_FORMS_PLUGIN_DIR . 'includes/rest-api.php';
require_once GORILLA_FORMS_PLUGIN_DIR . 'includes/pdf.php';
require_once GORILLA_FORMS_PLUGIN_DIR . 'includes/workflows.php';
require_once GORILLA_FORMS_PLUGIN_DIR . 'includes/frontend-views.php';
require_once GORILLA_FORMS_PLUGIN_DIR . 'includes/frontend-editing.php';
require_once GORILLA_FORMS_PLUGIN_DIR . 'includes/translations.php';
require_once GORILLA_FORMS_PLUGIN_DIR . 'includes/migration.php';
require_once GORILLA_FORMS_PLUGIN_DIR . 'includes/calculation.php';
require_once GORILLA_FORMS_PLUGIN_DIR . 'includes/drafts.php';
require_once GORILLA_FORMS_PLUGIN_DIR . 'includes/coupons.php';
require_once GORILLA_FORMS_PLUGIN_DIR . 'includes/custom-fields-api.php';
require_once GORILLA_FORMS_PLUGIN_DIR . 'includes/wp-fields.php';
require_once GORILLA_FORMS_PLUGIN_DIR . 'includes/user-registration.php';
require_once GORILLA_FORMS_PLUGIN_DIR . 'includes/analytics.php';

// Integration SDK
require_once GORILLA_FORMS_PLUGIN_DIR . 'includes/conditional-logic-evaluator.php';
require_once GORILLA_FORMS_PLUGIN_DIR . 'includes/integrations/class-integration.php';
require_once GORILLA_FORMS_PLUGIN_DIR . 'includes/integrations/class-payment-integration.php';
require_once GORILLA_FORMS_PLUGIN_DIR . 'includes/integrations/class-integration-registry.php';
require_once GORILLA_FORMS_PLUGIN_DIR . 'includes/integrations/class-feed-processor.php';
require_once GORILLA_FORMS_PLUGIN_DIR . 'includes/integrations/class-webhook-integration.php';
require_once GORILLA_FORMS_PLUGIN_DIR . 'includes/integrations/class-mailchimp-integration.php';
require_once GORILLA_FORMS_PLUGIN_DIR . 'includes/integrations/class-hubspot-integration.php';
require_once GORILLA_FORMS_PLUGIN_DIR . 'includes/integrations/class-slack-integration.php';
require_once GORILLA_FORMS_PLUGIN_DIR . 'includes/integrations/class-twilio-integration.php';
require_once GORILLA_FORMS_PLUGIN_DIR . 'includes/integrations/class-google-sheets-integration.php';
require_once GORILLA_FORMS_PLUGIN_DIR . 'includes/integrations/class-stripe-integration.php';
require_once GORILLA_FORMS_PLUGIN_DIR . 'includes/integrations/class-paypal-integration.php';
require_once GORILLA_FORMS_PLUGIN_DIR . 'includes/inventory.php';
require_once GORILLA_FORMS_PLUGIN_DIR . 'includes/tax.php';
require_once GORILLA_FORMS_PLUGIN_DIR . 'includes/refunds.php';

// SMTP
require_once GORILLA_FORMS_PLUGIN_DIR . 'includes/smtp/class-smtp-provider.php';
require_once GORILLA_FORMS_PLUGIN_DIR . 'includes/smtp/class-smtp-sendgrid.php';
require_once GORILLA_FORMS_PLUGIN_DIR . 'includes/smtp/class-smtp-mailgun.php';
require_once GORILLA_FORMS_PLUGIN_DIR . 'includes/smtp/class-smtp-postmark.php';
require_once GORILLA_FORMS_PLUGIN_DIR . 'includes/smtp/class-smtp-ses.php';
require_once GORILLA_FORMS_PLUGIN_DIR . 'includes/smtp/class-smtp-custom.php';
require_once GORILLA_FORMS_PLUGIN_DIR . 'includes/smtp/class-smtp-manager.php';

if (defined('WP_CLI') && WP_CLI) {
    require_once GORILLA_FORMS_PLUGIN_DIR . 'includes/cli.php';
}

register_activation_hook(GORILLA_FORMS_PLUGIN_FILE, 'gorilla_forms_install_tables');

add_action('init', function () {
    $registry = GorillaForms_Integration_Registry::instance();

    // Fire action for registering integrations (SDK entry point)
    // phpcs:ignore WordPress.NamingConventions.ValidHookName.UseUnderscores -- Slash-separated hooks are intentional.
    do_action('gorilla_forms/integrations/register', $registry);

    // Register built-in integrations
    $registry->register(new GorillaForms_Webhook_Integration());
    $registry->register(new GorillaForms_Stripe_Integration());
    $registry->register(new GorillaForms_PayPal_Integration());
    $registry->register(new GorillaForms_Mailchimp_Integration());
    $registry->register(new GorillaForms_HubSpot_Integration());
    $registry->register(new GorillaForms_Slack_Integration());
    $registry->register(new GorillaForms_Twilio_Integration());
    $registry->register(new GorillaForms_Google_Sheets_Integration());
}, 20);
