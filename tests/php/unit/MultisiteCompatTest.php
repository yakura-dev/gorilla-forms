<?php
/**
 * Tests for multi-site compatibility — verifies plugin functions
 * correctly use $wpdb->prefix for table names across different sites.
 */
class MultisiteCompatTest extends Plugin_Unit_TestCase
{
    private string $original_prefix;

    protected function set_up()
    {
        parent::set_up();
        global $wpdb;
        $this->original_prefix = $wpdb->prefix;
    }

    protected function tear_down()
    {
        global $wpdb;
        $wpdb->prefix = $this->original_prefix;
        parent::tear_down();
    }

    public function test_table_name_default_prefix()
    {
        $this->assertEquals('wp_gf_forms', gorilla_forms_table('forms'));
        $this->assertEquals('wp_gf_entries_5', gorilla_forms_entry_table(5));
    }

    public function test_table_name_subsite_prefix()
    {
        global $wpdb;
        $wpdb->prefix = 'wp_2_';
        $this->assertEquals('wp_2_gf_forms', gorilla_forms_table('forms'));
        $this->assertEquals('wp_2_gf_entries_10', gorilla_forms_entry_table(10));
    }

    public function test_table_name_another_subsite()
    {
        global $wpdb;
        $wpdb->prefix = 'wp_99_';
        $this->assertEquals('wp_99_gf_forms', gorilla_forms_table('forms'));
        $this->assertEquals('wp_99_gf_drafts', gorilla_forms_table('drafts'));
    }

    public function test_entry_table_absints_negative_id()
    {
        $this->assertEquals('wp_gf_entries_5', gorilla_forms_entry_table(-5));
    }

    public function test_layout_field_same_regardless_of_prefix()
    {
        global $wpdb;
        $types = ['section', 'page_break', 'group', 'columns', 'html', 'spacer', 'text', 'email'];

        $wpdb->prefix = 'wp_';
        $results_default = array_map('gorilla_forms_is_layout_field', $types);

        $wpdb->prefix = 'wp_42_';
        $results_subsite = array_map('gorilla_forms_is_layout_field', $types);

        $this->assertEquals($results_default, $results_subsite);
    }

    public function test_sql_type_same_regardless_of_prefix()
    {
        global $wpdb;
        $types = ['text', 'email', 'number', 'toggle', 'date'];

        $wpdb->prefix = 'wp_';
        $r1 = array_map('gorilla_forms_get_sql_type', $types);

        $wpdb->prefix = 'wp_7_';
        $r2 = array_map('gorilla_forms_get_sql_type', $types);

        $this->assertEquals($r1, $r2);
    }
}
