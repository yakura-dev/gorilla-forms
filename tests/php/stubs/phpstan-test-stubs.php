<?php

/**
 * PHPStan stub for test-only classes.
 * Provides type information without executing bootstrap-unit.php.
 */
class MockWPDB {
    /** @var string */
    public $prefix = 'wp_';
    /** @var string */
    public $posts = 'wp_posts';
    /** @var string */
    public $postmeta = 'wp_postmeta';
    /** @var string */
    public $options = 'wp_options';
    /** @var string */
    public $term_relationships = 'wp_term_relationships';
    /** @var string */
    public $term_taxonomy = 'wp_term_taxonomy';
    /** @var string */
    public $terms = 'wp_terms';
    /** @var int */
    public $insert_id = 0;

    /**
     * @param string $query
     * @param mixed ...$args
     * @return string
     */
    public function prepare($query, ...$args) {
    }

    /** @return string|null */
    public function get_var(string $query) {
    }

    /** @return object|null */
    public function get_row(string $query) {
    }

    /** @return array<int, object> */
    public function get_results(string $query) {
    }

    /** @return array<int, string> */
    public function get_col(string $query) {
    }

    /**
     * @param string $table
     * @param array<string, mixed> $data
     * @param array<int, string>|string|null $format
     * @return int|false
     */
    public function insert($table, $data, $format = null) {
    }

    /**
     * @param string $table
     * @param array<string, mixed> $data
     * @param array<string, mixed> $where
     * @param array<int, string>|string|null $format
     * @param array<int, string>|string|null $where_format
     * @return int|false
     */
    public function update($table, $data, $where, $format = null, $where_format = null) {
    }

    /**
     * @param string $table
     * @param array<string, mixed> $where
     * @param array<int, string>|string|null $format
     * @return int|false
     */
    public function delete($table, $where, $format = null) {
    }

    /**
     * @param string $table
     * @param array<string, mixed> $data
     * @param array<int, string>|string|null $format
     * @return int|false
     */
    public function replace($table, $data, $format = null) {
    }

    /** @return int|bool */
    public function query(string $query) {
    }

    /** @return string */
    public function esc_like(string $text) {
    }

    /** @return string */
    public function get_charset_collate() {
    }

    /** @return $this */
    public function _mock(string $key, mixed $value) {
    }

    /** @return void */
    public function _reset() {
    }
}
