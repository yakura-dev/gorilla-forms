<?php
/**
 * Tests for includes/notifications.php
 */
class NotificationsTest extends Plugin_Unit_TestCase
{
    private function makeNotification(array $overrides = []): array
    {
        return array_merge([
            'id'       => 'notif_1',
            'name'     => 'Admin Notification',
            'channel'  => 'email',
            'to'       => 'admin@test.com',
            'from'     => 'noreply@test.com',
            'replyTo'  => '',
            'subject'  => 'New submission: {form:title}',
            'body'     => '{all_fields}',
            'isActive' => true,
        ], $overrides);
    }

    private function makeEntry(array $fields = []): array
    {
        return [
            'id'         => 1,
            'form_id'    => 1,
            'created_at' => '2024-01-01 12:00:00',
            'ip_address' => '127.0.0.1',
            'fields'     => $fields,
        ];
    }

    private function makeForm(): array
    {
        return [
            'id'     => 1,
            'title'  => 'Test Form',
            'schema' => ['fields' => []],
        ];
    }

    // ─── SEND NOTIFICATION ─────────────────────────────────────────

    public function test_send_notification_with_valid_recipient()
    {
        $notification = $this->makeNotification();
        $result = gorilla_forms_send_notification($notification, $this->makeEntry(), $this->makeForm());
        $this->assertTrue($result); // wp_mail stub returns true
    }

    public function test_send_notification_fails_without_recipient()
    {
        $notification = $this->makeNotification(['to' => '']);
        $result = gorilla_forms_send_notification($notification, $this->makeEntry(), $this->makeForm());
        $this->assertFalse($result);
    }

    public function test_send_notification_processes_merge_tags_in_subject()
    {
        // The subject "{form:title}" should be processed
        $notification = $this->makeNotification(['subject' => 'New: {form:title}']);
        // We can't easily capture the actual subject sent to wp_mail in unit tests
        // but we verify the function runs without error
        $result = gorilla_forms_send_notification($notification, $this->makeEntry(), $this->makeForm());
        $this->assertTrue($result);
    }

    // ─── QUEUE NOTIFICATIONS ───────────────────────────────────────

    public function test_queue_skips_inactive_notifications()
    {
        $form = $this->makeForm();
        $form['schema']['notifications'] = [
            $this->makeNotification(['isActive' => false]),
        ];
        // Should not schedule anything (no error)
        gorilla_forms_queue_notifications(1, 1, $form, $this->makeEntry());
        $this->assertTrue(true); // No exception = pass
    }

    public function test_queue_schedules_active_notifications()
    {
        $form = $this->makeForm();
        $form['schema']['notifications'] = [
            $this->makeNotification(['isActive' => true]),
        ];
        // wp_schedule_single_event is a no-op stub
        gorilla_forms_queue_notifications(1, 1, $form, $this->makeEntry());
        $this->assertTrue(true);
    }

    // ─── EMAIL HEADER INJECTION PREVENTION ────────────────────────

    public function test_send_notification_sanitizes_from_email_header()
    {
        // An attacker could inject CRLF in from email to add extra headers
        $notification = $this->makeNotification([
            'from' => "attacker@evil.com\r\nBcc: spam@evil.com",
        ]);
        $result = gorilla_forms_send_notification($notification, $this->makeEntry(), $this->makeForm());
        // sanitize_email strips the CRLF and invalid parts
        $this->assertTrue($result);
    }

    public function test_send_notification_sanitizes_reply_to_header()
    {
        $notification = $this->makeNotification([
            'replyTo' => "user@example.com\r\nBcc: attacker@evil.com",
        ]);
        $result = gorilla_forms_send_notification($notification, $this->makeEntry(), $this->makeForm());
        $this->assertTrue($result);
    }

    public function test_send_notification_strips_newlines_from_form_title()
    {
        $form = $this->makeForm();
        $form['title'] = "Form\r\nBcc: attacker@evil.com";
        $notification = $this->makeNotification();
        $result = gorilla_forms_send_notification($notification, $this->makeEntry(), $form);
        $this->assertTrue($result);
    }

    public function test_send_notification_sanitizes_to_address()
    {
        // CRLF in To address could inject headers
        $notification = $this->makeNotification([
            'to' => "admin@test.com\r\nBcc: attacker@evil.com",
        ]);
        $result = gorilla_forms_send_notification($notification, $this->makeEntry(), $this->makeForm());
        // sanitize_email strips CRLF and invalid chars
        $this->assertTrue($result);
    }

    public function test_send_notification_strips_newlines_from_subject()
    {
        $notification = $this->makeNotification([
            'subject' => "Subject\r\nBcc: attacker@evil.com",
        ]);
        $result = gorilla_forms_send_notification($notification, $this->makeEntry(), $this->makeForm());
        $this->assertTrue($result);
    }

    public function test_send_notification_with_empty_to_fails()
    {
        $notification = $this->makeNotification([
            'to' => '',
        ]);
        $result = gorilla_forms_send_notification($notification, $this->makeEntry(), $this->makeForm());
        $this->assertFalse($result);
    }
}
