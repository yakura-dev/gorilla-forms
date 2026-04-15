<?php
/**
 * Tests for Slack integration webhook URL validation.
 */

require_once dirname(__DIR__, 2) . '/../includes/integrations/class-integration.php';
require_once dirname(__DIR__, 2) . '/../includes/integrations/class-slack-integration.php';

class SlackIntegrationTest extends Plugin_Unit_TestCase
{
    public function test_process_rejects_non_slack_webhook_host()
    {
        $integration = new GorillaForms_Slack_Integration();

        $result = $integration->process(
            ['fields' => []],
            ['config' => [
                'webhook_url'      => 'https://example.com/webhook',
                'message_template' => 'Hello',
            ]],
            []
        );

        $this->assertInstanceOf(WP_Error::class, $result);
        $this->assertEquals('unsafe_url', $result->get_error_code());
    }

    public function test_process_accepts_official_slack_webhook_host()
    {
        $integration = new GorillaForms_Slack_Integration();

        $result = $integration->process(
            ['fields' => []],
            ['config' => [
                'webhook_url'      => 'https://hooks.slack.com/services/T000/B000/abc123',
                'message_template' => 'Hello',
            ]],
            []
        );

        $this->assertIsArray($result);
        $this->assertTrue($result['sent']);
    }
}
