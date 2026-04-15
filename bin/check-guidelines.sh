#!/usr/bin/env bash
#
# WordPress.org Plugin Guidelines Checker
# Checks automatable requirements from the Detailed Plugin Guidelines handbook.
#
# Usage: bin/check-guidelines.sh

set -uo pipefail

# ── Auto-detect plugin metadata ──────────────────────────────────────────────

PLUGIN_DIR="$(cd "$(dirname "$0")/.." && pwd)"
cd "$PLUGIN_DIR"

# Find main plugin file (contains "Plugin Name:" header).
MAIN_FILE=""
for f in *.php; do
	if grep -q "Plugin Name:" "$f" 2>/dev/null; then
		MAIN_FILE="$f"
		break
	fi
done

if [ -z "$MAIN_FILE" ]; then
	echo "ERROR: No main plugin file found with 'Plugin Name:' header."
	exit 1
fi

SLUG="${MAIN_FILE%.php}"
SLUG_UNDER="$(echo "$SLUG" | tr '-' '_')"
PREFIX="${SLUG_UNDER}_"
CONST_PREFIX="$(echo "$SLUG_UNDER" | tr '[:lower:]' '[:upper:]')_"

ERRORS=0
WARNINGS=0

# ── Helpers ──────────────────────────────────────────────────────────────────

pass() { printf "  \033[32mPASS\033[0m  %s\n" "$1"; }
fail() { printf "  \033[31mFAIL\033[0m  %s\n" "$1"; ERRORS=$((ERRORS + 1)); }
warn() { printf "  \033[33mWARN\033[0m  %s\n" "$1"; WARNINGS=$((WARNINGS + 1)); }
info() { printf "  \033[36mINFO\033[0m  %s\n" "$1"; }
section() { echo ""; printf "\033[1m── %s ──\033[0m\n" "$1"; }
detail() { printf "        %s\n" "$1"; }

# ── 1. File Structure ────────────────────────────────────────────────────────

section "File Structure"

[ -f "readme.txt" ] && pass "readme.txt exists" || fail "readme.txt missing"
[ -f "$MAIN_FILE" ] && pass "Main plugin file ($MAIN_FILE) exists" || fail "Main plugin file missing"

# Main file name must match the plugin folder name (G14).
FOLDER_NAME=$(basename "$PLUGIN_DIR")
if [ "$SLUG" = "$FOLDER_NAME" ]; then
	pass "Main file name matches folder name ($SLUG)"
else
	fail "Main file '$SLUG.php' does not match folder name '$FOLDER_NAME' — must be '${FOLDER_NAME}.php'"
fi

if [ -f "LICENSE" ] || [ -f "license.txt" ]; then
	pass "License file exists"
else
	warn "No LICENSE or license.txt file"
fi

# ABSPATH guards.
section "ABSPATH Guards"

ABSPATH_MISSING=0
while IFS= read -r file; do
	if ! grep -q "defined.*ABSPATH" "$file" 2>/dev/null; then
		if grep -q "Silence is golden" "$file" 2>/dev/null; then
			continue
		fi
		fail "Missing ABSPATH guard: $file"
		ABSPATH_MISSING=$((ABSPATH_MISSING + 1))
	fi
done < <(find src/ templates/ -name '*.php' -not -path '*/vendor/*' 2>/dev/null)
[ "$ABSPATH_MISSING" -eq 0 ] && pass "All PHP files have ABSPATH guards"

# index.php guards.
section "Index Guards"

INDEX_MISSING=0
while IFS= read -r dir; do
	if [ ! -f "$dir/index.php" ]; then
		fail "Missing index.php: $dir"
		INDEX_MISSING=$((INDEX_MISSING + 1))
	fi
done < <(find src/ templates/ assets/ -type d -not -path '*/vendor/*' -not -path '*/node_modules/*' 2>/dev/null)
[ "$INDEX_MISSING" -eq 0 ] && pass "All directories have index.php"

# ── 2. Plugin Headers & Versioning ──────────────────────────────────────────

section "Plugin Headers"

for field in "Plugin Name" "Description" "Version" "Author" "License" "Text Domain" "Requires at least" "Requires PHP"; do
	if grep -q "$field:" "$MAIN_FILE"; then
		pass "Header field: $field"
	else
		if [ "$field" = "Requires at least" ] || [ "$field" = "Requires PHP" ]; then
			warn "Missing header field: $field"
		else
			fail "Missing header field: $field"
		fi
	fi
done

# Text Domain must match slug (hyphenated form).
TEXT_DOMAIN=$(sed -n 's/.*Text Domain:[[:space:]]*//p' "$MAIN_FILE" | tr -d '[:space:]' || true)
if [ "$TEXT_DOMAIN" = "$SLUG" ]; then
	pass "Text domain matches slug ($SLUG)"
else
	fail "Text domain '$TEXT_DOMAIN' does not match slug '$SLUG'"
fi

# Version consistency.
PLUGIN_VER=$(sed -n 's/.*Version:[[:space:]]*\([0-9.]*\).*/\1/p' "$MAIN_FILE" | head -1 || true)
README_VER=$(grep -i 'Stable tag:' readme.txt 2>/dev/null | sed 's/.*Stable tag:[[:space:]]*//' | tr -d '[:space:]' || true)
# Try both hyphenated and underscored constant prefix for version.
CONST_VER=$(grep -E "define.*'(${CONST_PREFIX}|$(echo "$SLUG" | tr '[:lower:]-' '[:upper:]_')_)VERSION'" "$MAIN_FILE" | sed "s/.*'\\([0-9.]*\\)'.*/\\1/" | head -1 || true)

if [ -n "$PLUGIN_VER" ] && [ "$PLUGIN_VER" = "$README_VER" ]; then
	pass "Version matches plugin header and readme.txt ($PLUGIN_VER)"
else
	fail "Version mismatch: plugin=$PLUGIN_VER readme=$README_VER"
fi

if [ -n "$PLUGIN_VER" ] && [ -n "$CONST_VER" ] && [ "$PLUGIN_VER" = "$CONST_VER" ]; then
	pass "Version constant matches plugin header ($CONST_VER)"
elif [ -n "$CONST_VER" ]; then
	fail "Constant version mismatch: header=$PLUGIN_VER constant=$CONST_VER"
fi

# ── 3. readme.txt Validation ────────────────────────────────────────────────

section "readme.txt"

if [ -f "readme.txt" ]; then
	for field in "Contributors" "Tags" "Requires at least" "Tested up to" "Stable tag" "License"; do
		if grep -qi "^${field}:" readme.txt; then
			pass "readme.txt field: $field"
		else
			fail "Missing readme.txt field: $field"
		fi
	done

	# Requires PHP in readme.
	if grep -qi '^Requires PHP:' readme.txt; then
		pass "readme.txt field: Requires PHP"
	else
		warn "Missing readme.txt field: Requires PHP"
	fi

	# Max 5 tags.
	TAG_LINE=$(grep -i '^Tags:' readme.txt | head -1 | sed 's/^[Tt]ags:[[:space:]]*//' || true)
	if [ -n "$TAG_LINE" ]; then
		TAG_COUNT=$(echo "$TAG_LINE" | tr ',' '\n' | sed 's/^[[:space:]]*//' | grep -c . || true)
		if [ "$TAG_COUNT" -le 5 ]; then
			pass "Tag count OK ($TAG_COUNT/5)"
		else
			fail "Too many tags: $TAG_COUNT (max 5)"
		fi
	fi

	# Affiliate / spam links in readme (G12).
	AFFILIATE=$(grep -Eni '\?ref=|\?aff=|affiliate_id=|utm_source=|utm_medium=|utm_campaign=' readme.txt 2>/dev/null | wc -l | tr -d ' ' || true)
	[ "$AFFILIATE" -eq 0 ] && pass "No affiliate/tracking links in readme" || fail "Affiliate/tracking links found in readme ($AFFILIATE)"

	# == Description == section exists.
	if grep -q '== Description ==' readme.txt; then
		pass "readme.txt has Description section"
	else
		warn "Missing '== Description ==' section in readme.txt"
	fi
fi

# ── 4. Licensing ─────────────────────────────────────────────────────────────

section "Licensing"

if grep -qi "License:.*GPL" "$MAIN_FILE"; then
	pass "GPL-compatible license in plugin header"
else
	fail "No GPL license found in plugin header"
fi

if grep -q "License URI:" "$MAIN_FILE"; then
	pass "License URI in plugin header"
else
	warn "No License URI in plugin header"
fi

# License declared in plugin header must match readme.txt (G14).
if [ -f "readme.txt" ]; then
	HEADER_LICENSE=$(sed -n 's/.*License:[[:space:]]*//p' "$MAIN_FILE" | head -1 | tr -d '[:space:]' | tr '[:upper:]' '[:lower:]' || true)
	README_LICENSE=$(grep -i '^License:' readme.txt | head -1 | sed 's/^[Ll]icense:[[:space:]]*//' | tr -d '[:space:]' | tr '[:upper:]' '[:lower:]' || true)
	if [ -n "$HEADER_LICENSE" ] && [ -n "$README_LICENSE" ]; then
		if [ "$HEADER_LICENSE" = "$README_LICENSE" ]; then
			pass "License matches in plugin header and readme.txt"
		else
			fail "License mismatch: header='$HEADER_LICENSE' readme='$README_LICENSE' — must be identical"
		fi
	fi
fi

# ── 5. Security ──────────────────────────────────────────────────────────────

section "Security: Dangerous Functions"

EVAL_COUNT=$(grep -rn '\beval\s*(' --include='*.php' src/ 2>/dev/null | wc -l | tr -d ' ' || true)
[ "$EVAL_COUNT" -eq 0 ] && pass "No eval() usage" || fail "Found eval() usage ($EVAL_COUNT occurrences)"

CF_COUNT=$(grep -rn 'create_function\s*(' --include='*.php' src/ 2>/dev/null | wc -l | tr -d ' ' || true)
[ "$CF_COUNT" -eq 0 ] && pass "No create_function() usage" || fail "Found create_function() ($CF_COUNT)"

SHELL_COUNT=$(grep -rEn '\b(exec|shell_exec|system|passthru|popen|proc_open)\s*\(' --include='*.php' src/ 2>/dev/null | wc -l | tr -d ' ' || true)
[ "$SHELL_COUNT" -eq 0 ] && pass "No shell execution functions" || fail "Found shell execution functions ($SHELL_COUNT)"

OBFUSC_COUNT=$(grep -rEn '\b(gzinflate|gzuncompress|gzdecode|str_rot13|hex2bin|base64_decode|base64_encode)\s*\(' --include='*.php' src/ 2>/dev/null | grep -v 'phpcs:ignore' | wc -l | tr -d ' ' || true)
[ "$OBFUSC_COUNT" -eq 0 ] && pass "No obfuscation functions" || fail "Found obfuscation functions ($OBFUSC_COUNT)"

# move_uploaded_file — must use wp_handle_upload() (S10).
MOVE_UPLOAD=$(grep -rn 'move_uploaded_file\s*(' --include='*.php' src/ 2>/dev/null | wc -l | tr -d ' ' || true)
[ "$MOVE_UPLOAD" -eq 0 ] && pass "No move_uploaded_file() usage" || fail "move_uploaded_file() found ($MOVE_UPLOAD) — use wp_handle_upload()"

# assert() — dangerous with user data (S1).
ASSERT_COUNT=$(grep -rEn '\bassert\s*\(' --include='*.php' src/ 2>/dev/null | grep -v 'phpcs:ignore' | wc -l | tr -d ' ' || true)
[ "$ASSERT_COUNT" -eq 0 ] && pass "No assert() usage" || fail "Found assert() usage ($ASSERT_COUNT) — dangerous with user data"

# extract() — overrides local variables, security anti-pattern (S2).
EXTRACT_COUNT=$(grep -rEn '\bextract\s*\(' --include='*.php' src/ 2>/dev/null | grep -v 'phpcs:ignore' | wc -l | tr -d ' ' || true)
[ "$EXTRACT_COUNT" -eq 0 ] && pass "No extract() usage" || fail "Found extract() usage ($EXTRACT_COUNT) — overrides local variables, security risk"

# Dynamic include/require with variables — code injection risk (S3).
DYN_INCLUDE=$(grep -rEn '\b(include|include_once|require|require_once)\s*\(' --include='*.php' src/ 2>/dev/null | grep -E '\$' | grep -v 'phpcs:ignore' | wc -l | tr -d ' ' || true)
DYN_INCLUDE2=$(grep -rEn '\b(include|include_once|require|require_once)\s+\$' --include='*.php' src/ 2>/dev/null | grep -v 'phpcs:ignore' | wc -l | tr -d ' ' || true)
DYN_INCLUDE_TOTAL=$((DYN_INCLUDE + DYN_INCLUDE2))
[ "$DYN_INCLUDE_TOTAL" -eq 0 ] && pass "No dynamic include/require with variables" || warn "Dynamic include/require with variable path ($DYN_INCLUDE_TOTAL) — verify path is not user-controlled"

# curl functions — must use WP HTTP API (C4).
CURL_COUNT=$(grep -rEn '\b(curl_init|curl_exec|curl_setopt|fsockopen)\s*\(' --include='*.php' src/ 2>/dev/null | wc -l | tr -d ' ' || true)
[ "$CURL_COUNT" -eq 0 ] && pass "No direct curl/fsockopen usage" || fail "Direct curl/fsockopen found ($CURL_COUNT) — use WP HTTP API"

# HEREDOC/NOWDOC syntax — PHPCS can't detect missing escaping inside (S11).
HEREDOC_COUNT=$(grep -rEn '<<<' --include='*.php' src/ templates/ 2>/dev/null | wc -l | tr -d ' ' || true)
[ "$HEREDOC_COUNT" -eq 0 ] && pass "No HEREDOC/NOWDOC syntax" || warn "HEREDOC/NOWDOC found ($HEREDOC_COUNT) — PHPCS cannot verify escaping inside"

# in_array() without strict third parameter — loose comparison is flagged.
LOOSE_IN_ARRAY=$(grep -rEn '\bin_array\s*\(' --include='*.php' src/ 2>/dev/null | grep -v ',\s*true\s*)' | grep -v 'phpcs:ignore' | wc -l | tr -d ' ' || true)
[ "$LOOSE_IN_ARRAY" -eq 0 ] && pass "All in_array() calls use strict comparison" || warn "in_array() without strict mode ($LOOSE_IN_ARRAY) — add true as 3rd parameter"

section "Security: PHP Settings"

# Short PHP tags <? (not <?php or <?=) — not permitted (P8).
SHORT_TAGS=$(grep -rEn '^\s*<\?' --include='*.php' src/ templates/ 2>/dev/null | grep -v '<?php\|<?=' | grep -v 'phpcs:ignore' | wc -l | tr -d ' ' || true)
[ "$SHORT_TAGS" -eq 0 ] && pass "No short PHP open tags (<? without php)" || fail "Short PHP tags found ($SHORT_TAGS) — use <?php instead"

# date_default_timezone_set() — breaks WordPress UTC assumption (P9).
TIMEZONE_SET=$(grep -rEn 'date_default_timezone_set\s*\(' --include='*.php' src/ 2>/dev/null | grep -v 'phpcs:ignore' | wc -l | tr -d ' ' || true)
[ "$TIMEZONE_SET" -eq 0 ] && pass "No date_default_timezone_set() usage" || fail "date_default_timezone_set() found ($TIMEZONE_SET) — WordPress expects UTC, use wp_timezone() instead"

# ini_set() global settings — memory_limit, max_execution_time, etc (P10).
INI_SET_GLOBAL=0
INI_SET_DETAILS=""
while IFS= read -r line; do
	[ -z "$line" ] && continue
	echo "$line" | grep -q 'phpcs:ignore' && continue
	# Check if it's inside a specific function (not global/__construct/init).
	FILE_PATH=$(echo "$line" | cut -d: -f1)
	LINE_NUM=$(echo "$line" | cut -d: -f2)
	# Look backwards for function/method context.
	CONTEXT=$(sed -n "$((LINE_NUM > 20 ? LINE_NUM - 20 : 1)),${LINE_NUM}p" "$FILE_PATH" 2>/dev/null || true)
	# Flag if in __construct, init, boot, or top-level (no function context).
	if echo "$CONTEXT" | grep -qE 'function\s+(init|__construct|boot|hooks|register)\s*\('; then
		INI_SET_GLOBAL=$((INI_SET_GLOBAL + 1))
		INI_SET_DETAILS="${INI_SET_DETAILS}${line}
"
	fi
done < <(grep -rEn "ini_set\s*\(\s*['\"]" --include='*.php' src/ 2>/dev/null | grep -v 'display_errors' || true)
if [ "$INI_SET_GLOBAL" -eq 0 ]; then
	pass "No global ini_set() calls in init/construct context"
else
	warn "ini_set() in global context ($INI_SET_GLOBAL) — limit to specific functions only"
	echo "$INI_SET_DETAILS" | head -3 | while read -r line; do [ -n "$line" ] && detail "$line"; done
fi

# filter_var / filter_input without explicit FILTER parameter (P11).
FILTER_NO_PARAM=$(grep -rEn '\b(filter_var|filter_input)\s*\(' --include='*.php' src/ 2>/dev/null | grep -v 'FILTER_' | grep -v 'phpcs:ignore' | wc -l | tr -d ' ' || true)
[ "$FILTER_NO_PARAM" -eq 0 ] && pass "All filter_var/filter_input calls specify a FILTER" || warn "filter_var/filter_input without explicit FILTER ($FILTER_NO_PARAM) — FILTER_DEFAULT does not sanitize"

section "Security: SQL Injection"

SQL_INTERP=0
SQL_DETAILS=""
while IFS= read -r line; do
	[ -z "$line" ] && continue
	# Skip lines using prepare().
	echo "$line" | grep -q 'prepare' && continue
	# Strip safe $wpdb->table references, then check for remaining $ in the quoted string.
	cleaned=$(echo "$line" | sed 's/{\$wpdb->[a-z_]*}//g; s/\$wpdb->[a-z_]*//g')
	quoted=$(echo "$cleaned" | sed -n 's/.*"\([^"]*\)".*/\1/p')
	if echo "$quoted" | grep -q '\$'; then
		SQL_INTERP=$((SQL_INTERP + 1))
		SQL_DETAILS="${SQL_DETAILS}${line}
"
	fi
done < <(grep -rEn '\$wpdb->(query|get_results|get_var|get_row|get_col)\s*\(\s*"' --include='*.php' src/ 2>/dev/null || true)
if [ "$SQL_INTERP" -eq 0 ]; then
	pass "No string-interpolated SQL queries"
else
	fail "Possible SQL injection ($SQL_INTERP)"
	echo "$SQL_DETAILS" | head -5 | while IFS= read -r line; do [ -n "$line" ] && detail "$line"; done
fi

section "Security: Unsafe Redirects"

UNSAFE_REDIR=$(grep -rn 'wp_redirect\s*(' --include='*.php' src/ 2>/dev/null | grep -v 'wp_safe_redirect' | wc -l | tr -d ' ' || true)
[ "$UNSAFE_REDIR" -eq 0 ] && pass "No unsafe wp_redirect() calls" || warn "Found wp_redirect() — consider wp_safe_redirect() ($UNSAFE_REDIR)"

section "Security: REST API"

REST_ROUTES=$(grep -rn 'register_rest_route' --include='*.php' src/ 2>/dev/null | wc -l | tr -d ' ' || true)
REST_PERMS=$(grep -A15 'register_rest_route' --include='*.php' -r src/ 2>/dev/null | grep -c 'permission_callback' || true)
if [ "$REST_ROUTES" -eq 0 ]; then
	info "No REST routes registered"
elif [ "$REST_ROUTES" -le "$REST_PERMS" ]; then
	pass "All REST routes have permission_callback ($REST_ROUTES routes)"
else
	warn "Some REST routes may lack permission_callback ($REST_ROUTES routes, $REST_PERMS callbacks)"
fi

# __return_true as permission_callback — write endpoints must verify capabilities.
REST_RETURN_TRUE=$(grep -A15 'register_rest_route' --include='*.php' -r src/ 2>/dev/null | grep -c '__return_true' || true)
if [ "$REST_RETURN_TRUE" -eq 0 ]; then
	pass "No REST routes use __return_true for permission_callback"
else
	warn "REST route uses __return_true permission_callback ($REST_RETURN_TRUE) — verify read-only"
fi

# REST route args should have sanitize_callback.
REST_ARGS=$(grep -A20 'register_rest_route' --include='*.php' -r src/ 2>/dev/null | grep -c "'args'" || true)
REST_SANITIZE_CB=$(grep -A20 'register_rest_route' --include='*.php' -r src/ 2>/dev/null | grep -c 'sanitize_callback' || true)
if [ "$REST_ARGS" -gt 0 ] && [ "$REST_SANITIZE_CB" -eq 0 ]; then
	warn "REST route args without sanitize_callback ($REST_ARGS)"
elif [ "$REST_ARGS" -gt 0 ]; then
	pass "REST route args have sanitize_callback"
fi

# REST route args should have validate_callback (S13).
if [ "$REST_ARGS" -gt 0 ]; then
	REST_VALIDATE_CB=$(grep -A20 'register_rest_route' --include='*.php' -r src/ 2>/dev/null | grep -c 'validate_callback' || true)
	if [ "$REST_VALIDATE_CB" -eq 0 ]; then
		warn "REST route args without validate_callback ($REST_ARGS) — always validate data"
	else
		pass "REST route args have validate_callback"
	fi
fi

section "Security: Nonce Verification"

AJAX_HOOKS=$(grep -rn "wp_ajax_${PREFIX}" --include='*.php' src/ 2>/dev/null | wc -l | tr -d ' ' || true)
NONCE_CHECKS=$(grep -rn 'check_ajax_referer\|wp_verify_nonce' --include='*.php' src/ 2>/dev/null | wc -l | tr -d ' ' || true)
if [ "$AJAX_HOOKS" -gt 0 ]; then
	if [ "$NONCE_CHECKS" -ge "$AJAX_HOOKS" ]; then
		pass "AJAX handlers have nonce verification ($AJAX_HOOKS hooks, $NONCE_CHECKS checks)"
	else
		warn "Possible missing nonce checks ($AJAX_HOOKS hooks, $NONCE_CHECKS verifications)"
	fi
else
	info "No AJAX hooks found"
fi

section "Security: Nonce Sanitization"

# wp_verify_nonce() must receive sanitized input (S7).
# Pattern: wp_verify_nonce( $_POST['nonce'] ) is WRONG.
# Correct:  wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ) )
NONCE_UNSANITIZED=0
NONCE_UNSANITIZED_DETAILS=""
while IFS= read -r line; do
	[ -z "$line" ] && continue
	# Check if the nonce value is being sanitized.
	echo "$line" | grep -q 'sanitize_text_field\|sanitize_key\|wp_unslash' && continue
	echo "$line" | grep -q 'phpcs:ignore' && continue
	# Check if it's using a variable (already sanitized elsewhere).
	echo "$line" | grep -qE 'wp_verify_nonce\s*\(\s*\$[a-zA-Z_]' && continue
	NONCE_UNSANITIZED=$((NONCE_UNSANITIZED + 1))
	NONCE_UNSANITIZED_DETAILS="${NONCE_UNSANITIZED_DETAILS}${line}
"
done < <(grep -rEn 'wp_verify_nonce\s*\(' --include='*.php' src/ 2>/dev/null || true)
if [ "$NONCE_UNSANITIZED" -eq 0 ]; then
	pass "All wp_verify_nonce() calls use sanitized input"
else
	fail "wp_verify_nonce() with unsanitized input ($NONCE_UNSANITIZED)"
	echo "$NONCE_UNSANITIZED_DETAILS" | head -3 | while read -r line; do [ -n "$line" ] && detail "$line"; done
fi

section "Security: Unfiltered Uploads"

UNFILTERED=$(grep -rn 'ALLOW_UNFILTERED_UPLOADS' --include='*.php' src/ 2>/dev/null | wc -l | tr -d ' ' || true)
[ "$UNFILTERED" -eq 0 ] && pass "No ALLOW_UNFILTERED_UPLOADS" || fail "ALLOW_UNFILTERED_UPLOADS defined ($UNFILTERED)"

# ── 5b. Security: Input Sanitization ──────────────────────────────────────────
# Checks that superglobals ($_POST, $_GET, $_REQUEST, $_COOKIE) are sanitized.

section "Security: Input Sanitization"

# Raw superglobal access without sanitization wrapper.
# We look for direct $_POST/$_GET/$_REQUEST/$_COOKIE reads that are NOT wrapped
# in a sanitize_*, absint, intval, wp_verify_nonce, or check_ajax_referer call.
SANITIZE_FUNCS='sanitize_text_field\|sanitize_email\|sanitize_key\|sanitize_title\|sanitize_file_name\|sanitize_url\|sanitize_mime_type\|sanitize_hex_color\|sanitize_option\|sanitize_meta\|absint\|intval\|wp_kses\|wp_kses_post\|array_map'
SUPERGLOBAL_RAW=0
SUPERGLOBAL_DETAILS=""
while IFS= read -r line; do
	[ -z "$line" ] && continue
	# Skip lines that DO have a sanitization wrapper.
	echo "$line" | grep -q "$SANITIZE_FUNCS" && continue
	# Skip nonce checks.
	echo "$line" | grep -q 'wp_verify_nonce\|check_ajax_referer' && continue
	# Skip isset() / empty() checks where the value is not used (guard clauses).
	STRIPPED=$(echo "$line" | sed 's/^[^:]*:[0-9]*://' | sed 's/^[[:space:]]*//')
	echo "$STRIPPED" | grep -qE '^(if\s*\(\s*)?!?\s*(isset|empty)\s*\(' && continue
	# Skip phpcs:ignore annotations -- developer has acknowledged the issue.
	echo "$line" | grep -q 'phpcs:ignore' && continue
	# Also check previous line for phpcs:ignore (common comment pattern).
	FILE_PATH=$(echo "$line" | cut -d: -f1)
	LINE_NUM=$(echo "$line" | cut -d: -f2)
	if [ "$LINE_NUM" -gt 1 ] 2>/dev/null; then
		PREV_LINE=$(sed -n "$((LINE_NUM - 1))p" "$FILE_PATH" 2>/dev/null || true)
		echo "$PREV_LINE" | grep -q 'phpcs:ignore' && continue
	fi
	SUPERGLOBAL_RAW=$((SUPERGLOBAL_RAW + 1))
	SUPERGLOBAL_DETAILS="${SUPERGLOBAL_DETAILS}${line}
"
done < <(grep -rEn '\$_(POST|GET|REQUEST|COOKIE|FILES|SERVER)\[' --include='*.php' src/ templates/ 2>/dev/null || true)

# $_SESSION usage — WordPress doesn't use PHP sessions; plugins shouldn't either.
SESSION_COUNT=$(grep -rn '\$_SESSION' --include='*.php' src/ 2>/dev/null | wc -l | tr -d ' ' || true)
[ "$SESSION_COUNT" -eq 0 ] && pass "No \$_SESSION usage" || warn "\$_SESSION found ($SESSION_COUNT) — WordPress does not use PHP sessions"

# Processing entire superglobal arrays (S13).
FOREACH_SUPER=$(grep -rEn 'foreach\s*\(\s*\$_(POST|GET|REQUEST)' --include='*.php' src/ 2>/dev/null | wc -l | tr -d ' ' || true)
[ "$FOREACH_SUPER" -eq 0 ] && pass "No foreach over entire superglobal arrays" || fail "foreach over superglobal array ($FOREACH_SUPER) — access specific keys only"
if [ "$SUPERGLOBAL_RAW" -eq 0 ]; then
	pass "All superglobal access appears sanitized"
else
	warn "Possible unsanitized superglobal access ($SUPERGLOBAL_RAW)"
	echo "$SUPERGLOBAL_DETAILS" | head -5 | while read -r line; do [ -n "$line" ] && detail "$line"; done
fi

# ── 5c. Security: Output Escaping ────────────────────────────────────────────
# Checks for unescaped output.

section "Security: Output Escaping"

# Direct echo/print of variables without escaping.
# Look for echo $var / print $var that aren't wrapped in esc_html, esc_attr, etc.
ESCAPE_FUNCS='esc_html\|esc_attr\|esc_url\|esc_js\|esc_textarea\|wp_kses\|wp_kses_post\|wp_json_encode\|absint\|intval\|number_format'
UNESCAPED=0
UNESCAPED_DETAILS=""
while IFS= read -r line; do
	[ -z "$line" ] && continue
	# Skip lines that have an escape function.
	echo "$line" | grep -q "$ESCAPE_FUNCS" && continue
	# Skip translation functions that include escaping (esc_html__, esc_attr__, etc).
	echo "$line" | grep -q 'esc_html__\|esc_html_e\|esc_attr__\|esc_attr_e\|esc_html_x\|esc_attr_x' && continue
	# Skip phpcs:ignore lines.
	echo "$line" | grep -q 'phpcs:ignore' && continue
	# Skip echo of string literals only (no variables).
	echo "$line" | grep -qE "^\s*(echo|print)\s+'[^']*'\s*;" && continue
	UNESCAPED=$((UNESCAPED + 1))
	UNESCAPED_DETAILS="${UNESCAPED_DETAILS}${line}
"
done < <(grep -rEn '^\s*(echo|print)\s+\$' --include='*.php' src/ templates/ 2>/dev/null || true)
if [ "$UNESCAPED" -eq 0 ]; then
	pass "No unescaped echo/print of variables in src/ and templates/"
else
	warn "Possible unescaped output ($UNESCAPED)"
	echo "$UNESCAPED_DETAILS" | head -5 | while read -r line; do [ -n "$line" ] && detail "$line"; done
fi

# PHP shorthand <?= $var ?> without escaping — #1 reviewer catch in templates.
SHORTHAND_UNESC=0
SHORTHAND_DETAILS=""
while IFS= read -r line; do
	[ -z "$line" ] && continue
	# Skip if escaped.
	echo "$line" | grep -q "$ESCAPE_FUNCS" && continue
	echo "$line" | grep -q 'esc_html__\|esc_html_e\|esc_attr__\|esc_attr_e\|esc_html_x\|esc_attr_x' && continue
	echo "$line" | grep -q 'phpcs:ignore' && continue
	# Skip static values like <?= CONSTANT ?> or <?= 'string' ?>.
	echo "$line" | grep -qE '<\?=\s*(true|false|null|[0-9])' && continue
	SHORTHAND_UNESC=$((SHORTHAND_UNESC + 1))
	SHORTHAND_DETAILS="${SHORTHAND_DETAILS}${line}
"
done < <(grep -rEn '<\?=\s*\$' --include='*.php' src/ templates/ 2>/dev/null || true)
if [ "$SHORTHAND_UNESC" -eq 0 ]; then
	pass "No unescaped <?= \$var ?> shorthand output"
else
	fail "Unescaped <?= \$var ?> shorthand ($SHORTHAND_UNESC) — wrap in esc_html/esc_attr"
	echo "$SHORTHAND_DETAILS" | head -5 | while read -r line; do [ -n "$line" ] && detail "$line"; done
fi

# Unescaped translation functions — echo __() must be wrapped in esc_html() etc (S4).
UNESC_TRANS=0
UNESC_TRANS_DETAILS=""
# echo __(...) or echo _x(...) without esc_ wrapper.
while IFS= read -r line; do
	[ -z "$line" ] && continue
	echo "$line" | grep -q 'esc_html\|esc_attr\|esc_url\|wp_kses' && continue
	echo "$line" | grep -q 'phpcs:ignore' && continue
	UNESC_TRANS=$((UNESC_TRANS + 1))
	UNESC_TRANS_DETAILS="${UNESC_TRANS_DETAILS}${line}
"
done < <(grep -rEn 'echo\s+(__\(|_x\(|_n\()' --include='*.php' src/ templates/ 2>/dev/null || true)
# _e() / _ex() should be esc_html_e() / esc_attr_e().
UNSAFE_E=$(grep -rEn '\b_e\s*\(' --include='*.php' src/ templates/ 2>/dev/null | grep -v 'esc_html_e\|esc_attr_e\|phpcs:ignore' | wc -l | tr -d ' ' || true)
TOTAL_TRANS=$((UNESC_TRANS + UNSAFE_E))
if [ "$TOTAL_TRANS" -eq 0 ]; then
	pass "All translation output is properly escaped"
else
	warn "Unescaped translation output ($TOTAL_TRANS) — use esc_html__/esc_html_e variants"
	echo "$UNESC_TRANS_DETAILS" | head -3 | while read -r line; do [ -n "$line" ] && detail "$line"; done
fi

# json_encode() must be wp_json_encode() (S5).
JSON_ENCODE=$(grep -rEn '\bjson_encode\s*\(' --include='*.php' src/ 2>/dev/null | grep -v 'wp_json_encode' | grep -v 'phpcs:ignore' | wc -l | tr -d ' ' || true)
[ "$JSON_ENCODE" -eq 0 ] && pass "No json_encode() — using wp_json_encode()" || fail "json_encode() found ($JSON_ENCODE) — use wp_json_encode()"

# esc_url_raw() used for output — it's a sanitizing function, not an escaping function (S6).
ESC_URL_RAW_OUTPUT=$(grep -rEn '(echo|print)\s+.*esc_url_raw\s*\(' --include='*.php' src/ templates/ 2>/dev/null | grep -v 'phpcs:ignore' | wc -l | tr -d ' ' || true)
ESC_URL_RAW_SHORTHAND=$(grep -rEn '<\?=\s*esc_url_raw\s*\(' --include='*.php' src/ templates/ 2>/dev/null | grep -v 'phpcs:ignore' | wc -l | tr -d ' ' || true)
ESC_URL_RAW_TOTAL=$((ESC_URL_RAW_OUTPUT + ESC_URL_RAW_SHORTHAND))
[ "$ESC_URL_RAW_TOTAL" -eq 0 ] && pass "No esc_url_raw() used for output escaping" || fail "esc_url_raw() used for output ($ESC_URL_RAW_TOTAL) — use esc_url() for display, esc_url_raw() is for DB/redirects"

# Sanitize functions used as escape functions — they are NOT interchangeable (S7).
SANITIZE_AS_ESCAPE=0
SANITIZE_AS_ESCAPE_DETAILS=""
while IFS= read -r line; do
	[ -z "$line" ] && continue
	echo "$line" | grep -q 'phpcs:ignore' && continue
	# Skip lines that also have a proper escape function.
	echo "$line" | grep -q 'esc_html\|esc_attr\|esc_url\|esc_js\|esc_textarea\|wp_kses' && continue
	SANITIZE_AS_ESCAPE=$((SANITIZE_AS_ESCAPE + 1))
	SANITIZE_AS_ESCAPE_DETAILS="${SANITIZE_AS_ESCAPE_DETAILS}${line}
"
done < <(grep -rEn '(echo|print)\s+.*(sanitize_text_field|sanitize_email|sanitize_key|sanitize_title|sanitize_file_name|sanitize_url|sanitize_mime_type)\s*\(' --include='*.php' src/ templates/ 2>/dev/null || true)
# Also check <?= shorthand.
while IFS= read -r line; do
	[ -z "$line" ] && continue
	echo "$line" | grep -q 'phpcs:ignore' && continue
	echo "$line" | grep -q 'esc_html\|esc_attr\|esc_url\|esc_js\|esc_textarea\|wp_kses' && continue
	SANITIZE_AS_ESCAPE=$((SANITIZE_AS_ESCAPE + 1))
	SANITIZE_AS_ESCAPE_DETAILS="${SANITIZE_AS_ESCAPE_DETAILS}${line}
"
done < <(grep -rEn '<\?=\s*(sanitize_text_field|sanitize_email|sanitize_key|sanitize_title)\s*\(' --include='*.php' src/ templates/ 2>/dev/null || true)
if [ "$SANITIZE_AS_ESCAPE" -eq 0 ]; then
	pass "No sanitize functions used for output escaping"
else
	fail "Sanitize functions used for escaping ($SANITIZE_AS_ESCAPE) — sanitize on input, escape on output"
	echo "$SANITIZE_AS_ESCAPE_DETAILS" | head -5 | while read -r line; do [ -n "$line" ] && detail "$line"; done
fi

# wp_kses() with overly permissive allowed tags (S8).
KSES_DANGEROUS=$(grep -rEn "wp_kses\s*\(" --include='*.php' src/ templates/ 2>/dev/null | grep -v 'wp_kses_post' | grep -iE "'script'|'iframe'|'object'|'embed'|'form'" | grep -v 'phpcs:ignore' | wc -l | tr -d ' ' || true)
[ "$KSES_DANGEROUS" -eq 0 ] && pass "No wp_kses() with dangerous allowed tags" || fail "wp_kses() allows script/iframe/object/embed/form ($KSES_DANGEROUS) — defeats purpose of escaping"

# ── 5d. Security: File Operations ────────────────────────────────────────────
# Checks file writes don't target plugin directory.

section "Security: File Operations"

# file_put_contents, fwrite, fopen (write mode).
FILE_WRITES=$(grep -rEn '\b(file_put_contents|fwrite)\s*\(' --include='*.php' src/ 2>/dev/null || true)
FILE_WRITE_COUNT=$(echo "$FILE_WRITES" | grep -c . 2>/dev/null || true)
if [ "$FILE_WRITE_COUNT" -eq 0 ]; then
	pass "No file_put_contents/fwrite usage"
else
	# Check if writes reference wp_upload_dir or an acceptable path.
	FILE_WRITES_BAD=0
	FILE_WRITES_BAD_DETAILS=""
	while IFS= read -r line; do
		[ -z "$line" ] && continue
		echo "$line" | grep -q 'phpcs:ignore' && continue
		# Extract the file path, check it references uploads dir.
		FILE_REF=$(echo "$line" | sed 's/.*:\([0-9]*\):/\1:/')
		FILE_PATH=$(echo "$line" | cut -d: -f1)
		LINE_NUM=$(echo "$line" | cut -d: -f2)
		# Look at surrounding context (10 lines before) for wp_upload_dir.
		CONTEXT=$(sed -n "$((LINE_NUM > 10 ? LINE_NUM - 10 : 1)),${LINE_NUM}p" "$FILE_PATH" 2>/dev/null || true)
		if echo "$CONTEXT" | grep -q 'wp_upload_dir\|upload_dir\|uploads_base\|get_temp_dir'; then
			continue
		fi
		FILE_WRITES_BAD=$((FILE_WRITES_BAD + 1))
		FILE_WRITES_BAD_DETAILS="${FILE_WRITES_BAD_DETAILS}${line}
"
	done <<< "$FILE_WRITES"
	if [ "$FILE_WRITES_BAD" -eq 0 ]; then
		pass "File writes target uploads directory ($FILE_WRITE_COUNT operations)"
	else
		fail "File writes may target plugin or arbitrary directory ($FILE_WRITES_BAD)"
		echo "$FILE_WRITES_BAD_DETAILS" | head -5 | while read -r line; do [ -n "$line" ] && detail "$line"; done
	fi
fi

# file_get_contents for remote URLs (should use wp_remote_get).
REMOTE_FGC=$(grep -rEn "file_get_contents\s*\(.*https?://" --include='*.php' src/ 2>/dev/null | wc -l | tr -d ' ' || true)
[ "$REMOTE_FGC" -eq 0 ] && pass "No file_get_contents() for remote URLs" || fail "file_get_contents() used for remote URLs ($REMOTE_FGC) — use wp_remote_get()"

# WP_Filesystem usage check — file operations in non-CLI context should use it.
DIRECT_FILE_OPS=$(grep -rEn '\b(file_put_contents|fwrite|fopen|unlink|rmdir|mkdir|chmod|rename|copy)\s*\(' --include='*.php' src/ 2>/dev/null | grep -v 'phpcs:ignore' | grep -v 'CLI' || true)
DIRECT_COUNT=$(echo "$DIRECT_FILE_OPS" | grep -c . 2>/dev/null || true)
if [ "$DIRECT_COUNT" -eq 0 ]; then
	pass "No direct PHP file operations outside CLI context"
else
	warn "Direct file operations found ($DIRECT_COUNT) — consider WP_Filesystem API"
	echo "$DIRECT_FILE_OPS" | head -3 | while read -r line; do [ -n "$line" ] && detail "$line"; done
fi

# ── 5e. Security: Capability Checks ─────────────────────────────────────────
# Checks that admin handlers verify user capabilities.

section "Security: Capability Checks"

# Admin AJAX handlers should have current_user_can() in the same file.
CAP_ISSUES=0
CAP_DETAILS=""
while IFS= read -r file; do
	[ -z "$file" ] && continue
	# Check for AJAX hooks registrations in this file.
	HAS_AJAX=$(grep -c 'wp_ajax_' "$file" 2>/dev/null || true)
	if [ "$HAS_AJAX" -gt 0 ]; then
		HAS_CAP=$(grep -c 'current_user_can' "$file" 2>/dev/null || true)
		if [ "$HAS_CAP" -eq 0 ]; then
			CAP_ISSUES=$((CAP_ISSUES + 1))
			CAP_DETAILS="${CAP_DETAILS}$file: has wp_ajax_ hooks but no current_user_can() check
"
		fi
	fi
done < <(find src/ -name '*.php' 2>/dev/null)
if [ "$CAP_ISSUES" -eq 0 ]; then
	pass "All AJAX handler files include capability checks"
else
	fail "Missing capability checks ($CAP_ISSUES files)"
	echo "$CAP_DETAILS" | head -5 | while read -r line; do [ -n "$line" ] && detail "$line"; done
fi

# Settings pages should check capabilities.
SETTINGS_PAGES=0
SETTINGS_NO_CAP=0
while IFS= read -r file; do
	[ -z "$file" ] && continue
	SETTINGS_PAGES=$((SETTINGS_PAGES + 1))
	HAS_CAP=$(grep -c 'current_user_can' "$file" 2>/dev/null || true)
	if [ "$HAS_CAP" -eq 0 ]; then
		SETTINGS_NO_CAP=$((SETTINGS_NO_CAP + 1))
		detail "$file: no current_user_can() call"
	fi
done < <(grep -rln 'add_menu_page\|add_submenu_page\|add_options_page' --include='*.php' src/ 2>/dev/null || true)
if [ "$SETTINGS_PAGES" -gt 0 ]; then
	if [ "$SETTINGS_NO_CAP" -eq 0 ]; then
		pass "All settings page files include capability checks"
	else
		warn "Settings pages missing capability checks ($SETTINGS_NO_CAP)"
	fi
fi

# ── 5f. Security: Data Flow Patterns ────────────────────────────────────────
# Checks that wp_unslash() data is sanitized before further use.

section "Security: Data Flow"

# Check for wp_unslash() calls — each should have a nearby sanitization call.
UNSLASH_ISSUES=0
UNSLASH_DETAILS=""
while IFS= read -r line; do
	[ -z "$line" ] && continue
	FILE_PATH=$(echo "$line" | cut -d: -f1)
	LINE_NUM=$(echo "$line" | cut -d: -f2)
	echo "$line" | grep -q 'phpcs:ignore' && continue
	# Check previous line for phpcs:ignore.
	if [ "$LINE_NUM" -gt 1 ] 2>/dev/null; then
		PREV_LINE=$(sed -n "$((LINE_NUM - 1))p" "$FILE_PATH" 2>/dev/null || true)
		echo "$PREV_LINE" | grep -q 'phpcs:ignore' && continue
	fi
	# Also check the same line for inline sanitization.
	echo "$line" | grep -qE 'sanitize_|->sanitize|absint|intval|wp_kses' && continue
	# Look at following 10 lines for sanitization (may come a few lines later after parse_str etc).
	AFTER=$(sed -n "$((LINE_NUM + 1)),$((LINE_NUM + 10))p" "$FILE_PATH" 2>/dev/null || true)
	if echo "$AFTER" | grep -qE 'sanitize_|->sanitize|absint|intval|wp_kses|array_map'; then
		continue
	fi
	UNSLASH_ISSUES=$((UNSLASH_ISSUES + 1))
	UNSLASH_DETAILS="${UNSLASH_DETAILS}${line}
"
done < <(grep -rEn 'wp_unslash\s*\(' --include='*.php' src/ 2>/dev/null || true)
if [ "$UNSLASH_ISSUES" -eq 0 ]; then
	pass "All wp_unslash() calls followed by sanitization"
else
	warn "wp_unslash() without nearby sanitization ($UNSLASH_ISSUES)"
	echo "$UNSLASH_DETAILS" | head -5 | while read -r line; do [ -n "$line" ] && detail "$line"; done
fi

# Check that superglobal data doesn't reach apply_filters/do_action before sanitization.
FILTER_ISSUE=0
FILTER_DETAILS=""
while IFS= read -r line; do
	[ -z "$line" ] && continue
	FILE_PATH=$(echo "$line" | cut -d: -f1)
	LINE_NUM=$(echo "$line" | cut -d: -f2)
	echo "$line" | grep -q 'phpcs:ignore' && continue
	# Skip if sanitization is already inline on the same line (e.g., sanitize_key( wp_unslash(...) )).
	echo "$line" | grep -qE 'sanitize_|absint|intval|wp_kses' && continue
	# Check previous line for phpcs:ignore.
	if [ "$LINE_NUM" -gt 1 ] 2>/dev/null; then
		PREV_LINE=$(sed -n "$((LINE_NUM - 1))p" "$FILE_PATH" 2>/dev/null || true)
		echo "$PREV_LINE" | grep -q 'phpcs:ignore' && continue
	fi
	# Look at following 15 lines for apply_filters/do_action before sanitize.
	AFTER=$(sed -n "$((LINE_NUM + 1)),$((LINE_NUM + 15))p" "$FILE_PATH" 2>/dev/null || true)
	# Check if apply_filters comes before sanitize_.
	FILTER_LINE=$(echo "$AFTER" | grep -n 'apply_filters\|do_action' | head -1 | cut -d: -f1 || true)
	SANITIZE_LINE=$(echo "$AFTER" | grep -n 'sanitize_\|->sanitize' | head -1 | cut -d: -f1 || true)
	if [ -n "$FILTER_LINE" ] && [ -n "$SANITIZE_LINE" ]; then
		if [ "$FILTER_LINE" -lt "$SANITIZE_LINE" ]; then
			FILTER_ISSUE=$((FILTER_ISSUE + 1))
			FILTER_DETAILS="${FILTER_DETAILS}${line} → apply_filters before sanitize
"
		fi
	elif [ -n "$FILTER_LINE" ] && [ -z "$SANITIZE_LINE" ]; then
		FILTER_ISSUE=$((FILTER_ISSUE + 1))
		FILTER_DETAILS="${FILTER_DETAILS}${line} → apply_filters with no sanitization
"
	fi
done < <(grep -rEn 'wp_unslash\s*\(' --include='*.php' src/ 2>/dev/null || true)
if [ "$FILTER_ISSUE" -eq 0 ]; then
	pass "No unsanitized data reaching apply_filters/do_action"
else
	fail "Unsanitized data may reach filters ($FILTER_ISSUE)"
	echo "$FILTER_DETAILS" | head -5 | while read -r line; do [ -n "$line" ] && detail "$line"; done
fi

# ── 6. Internationalization ──────────────────────────────────────────────────

section "Internationalization"

# Translation calls with wrong text domain.
I18N_CALLS=$(grep -rEn '(__\(|_e\(|_x\(|_n\(|_nx\(|esc_html__\(|esc_html_e\(|esc_attr__\(|esc_attr_e\(|esc_html_x\(|esc_attr_x\()' --include='*.php' src/ templates/ 2>/dev/null || true)
WRONG_DOMAIN=$(echo "$I18N_CALLS" | grep -v "'${SLUG}'" | grep -v 'phpcs:ignore' | grep -v '^$' | wc -l | tr -d ' ' || true)
if [ "$WRONG_DOMAIN" -eq 0 ]; then
	pass "All translation calls use correct text domain ('$SLUG')"
else
	fail "Translation calls with wrong/missing text domain ($WRONG_DOMAIN)"
	echo "$I18N_CALLS" | grep -v "'${SLUG}'" | grep -v 'phpcs:ignore' | grep -v '^$' | head -5 | while read -r line; do detail "$line"; done
fi

# Variable text domain — must be a string literal, not a variable (C5).
# The text domain is the LAST argument before the closing paren.
# Pattern: __( 'text', $variable ) — domain is a variable. WRONG.
# Pattern: __( $var, 'literal' ) — domain is literal, arg is variable. OK.
VAR_DOMAIN=$(grep -rEn '(__\(|_e\(|_x\(|_n\(|_nx\(|esc_html__\(|esc_html_e\(|esc_attr__\(|esc_attr_e\()' --include='*.php' src/ templates/ 2>/dev/null | grep -E ',\s*\$[a-zA-Z_][a-zA-Z0-9_]*\s*\)' | grep -v 'phpcs:ignore' | grep -v "'${SLUG}'" | wc -l | tr -d ' ' || true)
[ "$VAR_DOMAIN" -eq 0 ] && pass "No variable text domains — all literals" || fail "Variable text domain used ($VAR_DOMAIN) — must be a string literal"

# Variable as translatable text — must be a string literal (C5b).
# Pattern: __( $variable, 'domain' ) — text is a variable. WRONG.
VAR_TEXT=$(grep -rEn '(__\(|_e\(|esc_html__\(|esc_html_e\(|esc_attr__\(|esc_attr_e\()\s*\$' --include='*.php' src/ templates/ 2>/dev/null | grep -v 'phpcs:ignore' | wc -l | tr -d ' ' || true)
[ "$VAR_TEXT" -eq 0 ] && pass "No variable text in translation functions — all literals" || fail "Variable used as translatable text ($VAR_TEXT) — text must be a string literal"

# Translator comments — printf/sprintf with translation placeholders should have /* translators: */ (C5c).
TRANS_PLACEHOLDER=0
TRANS_PLACEHOLDER_DETAILS=""
while IFS= read -r line; do
	[ -z "$line" ] && continue
	# Check if translatable string contains a placeholder (%s, %d, %1$s, etc).
	echo "$line" | grep -qE '%[0-9]*\$?[sdfb]' || continue
	echo "$line" | grep -q 'phpcs:ignore' && continue
	FILE_PATH=$(echo "$line" | cut -d: -f1)
	LINE_NUM=$(echo "$line" | cut -d: -f2)
	# Check previous 3 lines for /* translators: */ comment.
	START=$((LINE_NUM > 3 ? LINE_NUM - 3 : 1))
	PREV_LINES=$(sed -n "${START},$((LINE_NUM - 1))p" "$FILE_PATH" 2>/dev/null || true)
	if ! echo "$PREV_LINES" | grep -qi 'translators:'; then
		# Also check same line.
		if ! echo "$line" | grep -qi 'translators:'; then
			TRANS_PLACEHOLDER=$((TRANS_PLACEHOLDER + 1))
			TRANS_PLACEHOLDER_DETAILS="${TRANS_PLACEHOLDER_DETAILS}${line}
"
		fi
	fi
done < <(grep -rEn "(__\(|esc_html__\(|esc_attr__\(|_x\(|_n\()" --include='*.php' src/ templates/ 2>/dev/null || true)
if [ "$TRANS_PLACEHOLDER" -eq 0 ]; then
	pass "All translation placeholders have /* translators: */ comments"
else
	warn "Translation strings with placeholders missing /* translators: */ comment ($TRANS_PLACEHOLDER)"
	echo "$TRANS_PLACEHOLDER_DETAILS" | head -5 | while read -r line; do [ -n "$line" ] && detail "$line"; done
fi

# Domain Path header — required if languages/ directory exists.
if [ -d "languages" ]; then
	if grep -q "Domain Path:" "$MAIN_FILE"; then
		pass "Domain Path header present (languages/ dir exists)"
	else
		warn "Missing Domain Path header — languages/ directory exists"
	fi
fi

# JS: hardcoded English strings in confirm/alert.
JS_HARDCODED=$(grep -rEn "(confirm|alert)\(\s*'" --include='*.js' assets/ 2>/dev/null | wc -l | tr -d ' ' || true)
if [ "$JS_HARDCODED" -eq 0 ]; then
	pass "No hardcoded strings in JS confirm/alert calls"
else
	fail "Hardcoded English strings in JS ($JS_HARDCODED)"
	grep -rEn "(confirm|alert)\(\s*'" --include='*.js' assets/ 2>/dev/null | head -5 | while read -r line; do detail "$line"; done
fi

# JS: hardcoded strings in .text('...').
JS_TEXT=$(grep -rEn "\.text\(\s*'[A-Z][a-z]" --include='*.js' assets/ 2>/dev/null | wc -l | tr -d ' ' || true)
if [ "$JS_TEXT" -eq 0 ]; then
	pass "No hardcoded strings in JS .text() calls"
else
	fail "Hardcoded English strings in JS .text() ($JS_TEXT)"
	grep -rEn "\.text\(\s*'[A-Z][a-z]" --include='*.js' assets/ 2>/dev/null | head -5 | while read -r line; do detail "$line"; done
fi

# JS: hardcoded strings in .html('...'), .val('...'), innerHTML = '...' (C5d).
JS_HTML=$(grep -rEn "\.html\(\s*'[A-Z][a-z]" --include='*.js' assets/ 2>/dev/null | wc -l | tr -d ' ' || true)
JS_INNERHTML=$(grep -rEn "innerHTML\s*=\s*['\"][A-Z][a-z]" --include='*.js' assets/ 2>/dev/null | wc -l | tr -d ' ' || true)
JS_OTHER=$((JS_HTML + JS_INNERHTML))
[ "$JS_OTHER" -eq 0 ] && pass "No hardcoded strings in JS .html()/innerHTML" || warn "Hardcoded English strings in JS .html()/innerHTML ($JS_OTHER) — use wp_localize_script()/wp.i18n"

# ── 7. Privacy & External Communications ─────────────────────────────────────

section "Privacy"

EXT_HTTP=$(grep -rEn 'wp_remote_(get|post|request|head)\s*\(' --include='*.php' src/ 2>/dev/null | wc -l | tr -d ' ' || true)
EXT_CURL=$(grep -rn 'curl_init' --include='*.php' src/ 2>/dev/null | wc -l | tr -d ' ' || true)
TOTAL_EXT=$((EXT_HTTP + EXT_CURL))
if [ "$TOTAL_EXT" -eq 0 ]; then
	pass "No external HTTP requests"
else
	warn "Found external HTTP request functions ($TOTAL_EXT) — verify user consent"
	# Cross-check readme.txt for 3rd party service documentation (G7).
	if [ -f "readme.txt" ]; then
		HAS_SERVICE_DOC=$(grep -ciE 'third.party\|3rd.party\|external.service\|terms.of.use\|privacy.policy\|terms.of.service\|service.provider' readme.txt || true)
		if [ "$HAS_SERVICE_DOC" -gt 0 ]; then
			pass "readme.txt documents external service usage"
		else
			warn "External HTTP calls found but readme.txt lacks 3rd party service documentation — required by guideline 7"
			detail "Must include: service description, link to service, terms of use, and privacy policy"
		fi
	fi
fi

TRACKING=$(grep -riEn 'google-analytics|googletagmanager|gtag\b|mixpanel|segment\.io|hotjar|fbevents' --include='*.php' --include='*.js' src/ templates/ assets/ 2>/dev/null | wc -l | tr -d ' ' || true)
[ "$TRACKING" -eq 0 ] && pass "No analytics/tracking scripts" || fail "Analytics/tracking code found ($TRACKING)"

EXT_ASSETS=$(grep -rEn 'wp_enqueue_script|wp_enqueue_style|wp_register_script|wp_register_style' --include='*.php' src/ 2>/dev/null | grep -E 'https?://' | wc -l | tr -d ' ' || true)
[ "$EXT_ASSETS" -eq 0 ] && pass "No externally-hosted scripts or styles" || warn "External scripts/styles enqueued ($EXT_ASSETS)"

# CDN URLs — must not load JS/CSS from third-party CDNs (G8).
CDN_COUNT=$(grep -rEin 'cdnjs\.cloudflare\|cdn\.jsdelivr\|unpkg\.com\|rawgit\|raw\.githubusercontent' --include='*.php' --include='*.js' src/ templates/ assets/ 2>/dev/null | wc -l | tr -d ' ' || true)
[ "$CDN_COUNT" -eq 0 ] && pass "No CDN-hosted assets" || fail "CDN asset references found ($CDN_COUNT) — bundle locally"

# Iframes in admin pages (G8).
IFRAME_COUNT=$(grep -rEin '<iframe' --include='*.php' src/ templates/ 2>/dev/null | wc -l | tr -d ' ' || true)
[ "$IFRAME_COUNT" -eq 0 ] && pass "No iframe usage in PHP files" || warn "iframe found ($IFRAME_COUNT) — verify necessity"

# Direct <script> / <link> tags instead of wp_enqueue (C3).
DIRECT_SCRIPT=$(grep -rEn '<script[^>]*src=' --include='*.php' src/ templates/ 2>/dev/null | grep -v 'phpcs:ignore' | wc -l | tr -d ' ' || true)
DIRECT_STYLE=$(grep -rEn '<link[^>]*stylesheet' --include='*.php' src/ templates/ 2>/dev/null | grep -v 'phpcs:ignore' | wc -l | tr -d ' ' || true)
DIRECT_INLINE_SCRIPT=$(grep -rEn '<script>' --include='*.php' src/ templates/ 2>/dev/null | grep -v 'phpcs:ignore\|wp_add_inline_script' | wc -l | tr -d ' ' || true)
DIRECT_TOTAL=$((DIRECT_SCRIPT + DIRECT_STYLE + DIRECT_INLINE_SCRIPT))
[ "$DIRECT_TOTAL" -eq 0 ] && pass "No direct <script>/<link> tags — using wp_enqueue" || warn "Direct script/style tags ($DIRECT_TOTAL) — use wp_enqueue_script/style"

# ── 8. Prefixing ─────────────────────────────────────────────────────────────

section "Prefixing"

# Options: look for get_option/update_option that don't use our prefix or known WP core options.
CORE_OPTS='date_format\|time_format\|blogname\|siteurl\|home\|admin_email\|active_plugins\|stylesheet\|template\|permalink_structure'
OPT_CALLS=$(grep -rEn "(get_option|update_option|delete_option|add_option|get_site_option|update_site_option|delete_site_option)\(" --include='*.php' src/ 2>/dev/null | grep -v 'function add_option\b' | grep -v "${PREFIX}\|${SLUG}" | grep -v "$CORE_OPTS" | grep -v 'phpcs:ignore' | grep -v 'self::\|static::\|Options::\|\$option_key\|\$option_name\|\$key' | wc -l | tr -d ' ' || true)
[ "$OPT_CALLS" -eq 0 ] && pass "All custom options use prefix '${PREFIX}'" || warn "Options possibly without prefix ($OPT_CALLS)"

# Constants without prefix.
CONST_NOPREFIX=$(grep -rEn "define\s*\(" --include='*.php' src/ "$MAIN_FILE" 2>/dev/null | grep -v "${CONST_PREFIX}" | grep -v "ABSPATH\|WP_" | wc -l | tr -d ' ' || true)
[ "$CONST_NOPREFIX" -eq 0 ] && pass "All constants use prefix '${CONST_PREFIX}'" || warn "Constants without prefix ($CONST_NOPREFIX)"

# Global functions without prefix (C1).
# Look for function declarations outside of classes.
FUNC_NOPREFIX=0
while IFS= read -r line; do
	[ -z "$line" ] && continue
	FILE_PATH=$(echo "$line" | cut -d: -f1)
	# Skip if function is inside a class (check for 'class ' declaration before function).
	echo "$line" | grep -q 'phpcs:ignore' && continue
	# Extract function name.
	FUNC_NAME=$(echo "$line" | sed -n 's/.*function\s\+\([a-zA-Z_][a-zA-Z0-9_]*\).*/\1/p')
	[ -z "$FUNC_NAME" ] && continue
	# Check if prefixed (allow slug prefix with underscores or hyphens converted).
	echo "$FUNC_NAME" | grep -qi "^${SLUG_UNDER}" && continue
	# Skip common test/WP patterns.
	echo "$FUNC_NAME" | grep -qE '^(test_|setUp|tearDown|__construct|__destruct)' && continue
	FUNC_NOPREFIX=$((FUNC_NOPREFIX + 1))
done < <(grep -rEn '^\s*function\s+[a-zA-Z_]' --include='*.php' src/ "$MAIN_FILE" 2>/dev/null | grep -v '^\s*\(private\|protected\|public\|static\)' || true)
[ "$FUNC_NOPREFIX" -eq 0 ] && pass "All global functions are prefixed or in classes" || warn "Global functions without prefix ($FUNC_NOPREFIX)"

# Custom hook/filter names should be prefixed (C1).
HOOK_NOPREFIX=$(grep -rEn "(do_action|apply_filters)\s*\(\s*'" --include='*.php' src/ 2>/dev/null | grep -v "'${SLUG_UNDER}_\|'${PREFIX}" | grep -v 'phpcs:ignore' | grep -v "'wp_\|'admin_\|'init\|'plugins_loaded\|'template_redirect\|'the_content\|'pre_get_\|'save_post\|'delete_post\|'add_meta_boxes\|'rest_api_init\|'widgets_init\|'comment_\|'transition_comment_status\|'wp_insert_comment\|'edit_comment\|'wp_set_comment_status\|'xmlrpc_methods\|'xmlrpc_enabled\|'rest_pre_dispatch\|'wp_head\|'login_enqueue\|'admin_enqueue\|'wp_enqueue\|'show_admin_bar\|'wp_before_admin_bar_render\|'dashboard_glance_items\|'wp_dashboard_setup\|'admin_menu\|'network_admin_menu\|'admin_init\|'admin_notices\|'bulk_actions\|'manage_\|'restrict_manage_posts\|'post_row_actions\|'page_row_actions\|'wp_ajax_\|'wp_before\|'wp_after\|'all_admin_notices\|'removable_query_args\|'map_meta_cap\|'user_has_cap\|'allowed_redirect_hosts" | wc -l | tr -d ' ' || true)
[ "$HOOK_NOPREFIX" -eq 0 ] && pass "All custom hooks/filters are prefixed" || warn "Custom hooks without plugin prefix ($HOOK_NOPREFIX)"

# ── 9. Code Quality ─────────────────────────────────────────────────────────

section "Code Quality"

CUSTOM_UPDATER=$(grep -rn 'pre_set_site_transient_update_plugins\|site_transient_update_plugins\|plugins_api' --include='*.php' src/ 2>/dev/null | wc -l | tr -d ' ' || true)
[ "$CUSTOM_UPDATER" -eq 0 ] && pass "No custom plugin updater" || fail "Custom plugin updater found ($CUSTOM_UPDATER)"

# Known update checker libraries (P3).
UPDATE_LIBS=$(grep -rEin 'EDD_SL_Plugin_Updater\|plugin-update-checker\|YahnisElsts' --include='*.php' src/ 2>/dev/null | wc -l | tr -d ' ' || true)
[ "$UPDATE_LIBS" -eq 0 ] && pass "No third-party update checker libraries" || fail "Third-party update checker library ($UPDATE_LIBS)"

MYSQL_DIRECT=$(grep -rEn '\bmysql_|\bmysqli_' --include='*.php' src/ 2>/dev/null | wc -l | tr -d ' ' || true)
[ "$MYSQL_DIRECT" -eq 0 ] && pass "No direct mysql/mysqli calls" || fail "Direct mysql/mysqli calls ($MYSQL_DIRECT)"

ERR_MANIP=$(grep -rEn 'error_reporting\s*\(|ini_set.*display_errors' --include='*.php' src/ 2>/dev/null | wc -l | tr -d ' ' || true)
[ "$ERR_MANIP" -eq 0 ] && pass "No error_reporting manipulation" || warn "Error reporting manipulation ($ERR_MANIP)"

CRYPTO=$(grep -riEn 'coinhive|cryptonight|CryptoLoot|WebMiner|minero' --include='*.php' --include='*.js' src/ assets/ 2>/dev/null | wc -l | tr -d ' ' || true)
[ "$CRYPTO" -eq 0 ] && pass "No cryptocurrency mining code" || fail "Cryptocurrency mining code ($CRYPTO)"

# Modifying active_plugins option (P2).
ACTIVE_PLUGINS=$(grep -rEn "(update_option|delete_option)\s*\(\s*['\"]active_plugins" --include='*.php' src/ 2>/dev/null | wc -l | tr -d ' ' || true)
[ "$ACTIVE_PLUGINS" -eq 0 ] && pass "No direct active_plugins modification" || fail "Modifying active_plugins option ($ACTIVE_PLUGINS)"

# Minified JS/CSS without corresponding source (G14 - human-readable code).
MINIFIED_NO_SRC=0
while IFS= read -r minfile; do
	[ -z "$minfile" ] && continue
	# Derive expected source file name (foo.min.js -> foo.js).
	SRC_FILE=$(echo "$minfile" | sed 's/\.min\.\(js\|css\)$/.\1/')
	if [ ! -f "$SRC_FILE" ]; then
		# Check if readme mentions source/repo link.
		HAS_SRC_LINK=0
		if [ -f "readme.txt" ]; then
			grep -qiE 'source.code\|github\.com\|gitlab\.com\|bitbucket\.org\|repository' readme.txt && HAS_SRC_LINK=1
		fi
		if [ "$HAS_SRC_LINK" -eq 0 ]; then
			MINIFIED_NO_SRC=$((MINIFIED_NO_SRC + 1))
			detail "No source for: $minfile"
		fi
	fi
done < <(find assets/ -name '*.min.js' -o -name '*.min.css' 2>/dev/null | grep -v 'node_modules\|vendor' || true)
[ "$MINIFIED_NO_SRC" -eq 0 ] && pass "All minified files have corresponding source or readme link" || warn "Minified files without source ($MINIFIED_NO_SRC) — include source or link in readme"

# if (!function_exists()) wrapping all plugin functions — anti-pattern (G15).
FUNC_EXISTS_WRAP=$(grep -rEn "if\s*\(\s*!\s*function_exists\s*\(" --include='*.php' src/ 2>/dev/null | grep -v 'phpcs:ignore' | wc -l | tr -d ' ' || true)
if [ "$FUNC_EXISTS_WRAP" -gt 3 ]; then
	warn "Excessive if(!function_exists()) wrapping ($FUNC_EXISTS_WRAP) — use unique prefixes or namespaces instead"
elif [ "$FUNC_EXISTS_WRAP" -gt 0 ]; then
	info "Found $FUNC_EXISTS_WRAP if(!function_exists()) wrappers — OK for shared libraries only"
else
	pass "No if(!function_exists()) wrapping anti-pattern"
fi

# register_setting() without sanitize_callback (S12).
REG_SETTING=$(grep -rEn 'register_setting\s*\(' --include='*.php' src/ 2>/dev/null || true)
REG_SETTING_COUNT=$(echo "$REG_SETTING" | grep -c . 2>/dev/null || true)
if [ "$REG_SETTING_COUNT" -gt 0 ]; then
	REG_SETTING_NO_SANITIZE=$(echo "$REG_SETTING" | grep -v 'sanitize_callback' | grep -v 'phpcs:ignore' | wc -l | tr -d ' ' || true)
	if [ "$REG_SETTING_NO_SANITIZE" -eq 0 ]; then
		pass "All register_setting() calls include sanitize_callback"
	else
		warn "register_setting() without sanitize_callback ($REG_SETTING_NO_SANITIZE) — settings won't be auto-sanitized"
	fi
fi

# Bundled WP core libraries (C2/G13).
BUNDLED_LIBS=0
for lib in jquery.js jquery.min.js jquery-ui underscore.js underscore-min.js backbone.js backbone-min.js lodash.js lodash.min.js moment.js moment.min.js react.js react.min.js react-dom.js react-dom.min.js; do
	if find assets/ -name "$lib" -not -path '*/node_modules/*' -not -path '*/vendor/*' 2>/dev/null | grep -q .; then
		fail "Bundled WP core library: $lib — use wp_enqueue_script with WP handle"
		BUNDLED_LIBS=$((BUNDLED_LIBS + 1))
	fi
done
[ "$BUNDLED_LIBS" -eq 0 ] && pass "No bundled WordPress core libraries"

# ── 10. Distribution Readiness ───────────────────────────────────────────────

section "Distribution"

if [ -f ".distignore" ]; then
	pass ".distignore file exists"
	for pattern in ".git" ".github" "tests" "phpunit" "phpstan" "phpcs" ".claude" "CLAUDE.md" "Makefile" "bin/"; do
		if grep -q "$pattern" .distignore 2>/dev/null; then
			pass ".distignore excludes $pattern"
		else
			warn ".distignore missing exclusion for $pattern"
		fi
	done
else
	fail ".distignore file missing"
fi

# composer.json must be included if using Composer (G16).
if [ -d "vendor" ] || [ -f "composer.lock" ]; then
	if [ -f "composer.json" ]; then
		pass "composer.json included with Composer dependencies"
		# Verify it wouldn't be excluded by .distignore.
		if [ -f ".distignore" ] && grep -q 'composer.json' .distignore 2>/dev/null; then
			warn "composer.json is excluded by .distignore — WordPress.org requires it to be included for open source review"
		fi
	else
		fail "vendor/ or composer.lock exists but composer.json is missing — required for open source review"
	fi
fi

# ── 11. Prohibited Files & Dev Artifacts ──────────────────────────────────────

section "Prohibited Files"

# Prohibited file types in plugin (P6).
PROHIBITED_FILES=0
for ext in exe phar sql zip rar tar gz bak swp; do
	FOUND=$(find . -name "*.${ext}" -not -path './.git/*' -not -path './vendor/*' -not -path './node_modules/*' -not -path './build/*' 2>/dev/null | head -5)
	if [ -n "$FOUND" ]; then
		fail "Prohibited file type found: .${ext}"
		echo "$FOUND" | while read -r f; do detail "$f"; done
		PROHIBITED_FILES=$((PROHIBITED_FILES + 1))
	fi
done
[ "$PROHIBITED_FILES" -eq 0 ] && pass "No prohibited file types (.exe, .phar, .sql, .zip, etc.)"

# Dev artifacts that should not be in plugin directory (P5).
DEV_ARTIFACTS=0
for artifact in .git node_modules .sass-cache .idea .vscode Thumbs.db; do
	# Check if they'd be included in a dist (i.e., not in .distignore).
	if [ -e "$artifact" ] && ! grep -q "$artifact" .distignore 2>/dev/null; then
		warn "Dev artifact '$artifact' exists and not in .distignore"
		DEV_ARTIFACTS=$((DEV_ARTIFACTS + 1))
	fi
done
[ "$DEV_ARTIFACTS" -eq 0 ] && pass "No dev artifacts would be included in distribution"

# ── 12. Plugin Compliance ─────────────────────────────────────────────────────

section "Plugin Compliance"

# Uninstall handler (P7).
if [ -f "uninstall.php" ]; then
	pass "uninstall.php exists"
	# uninstall.php must check WP_UNINSTALL_PLUGIN constant.
	if grep -q 'WP_UNINSTALL_PLUGIN' uninstall.php 2>/dev/null; then
		pass "uninstall.php checks WP_UNINSTALL_PLUGIN"
	else
		fail "uninstall.php missing WP_UNINSTALL_PLUGIN check — add: if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) exit;"
	fi
else
	UNINSTALL_HOOK=$(grep -rn 'register_uninstall_hook' --include='*.php' src/ "$MAIN_FILE" 2>/dev/null | wc -l | tr -d ' ' || true)
	if [ "$UNINSTALL_HOOK" -gt 0 ]; then
		pass "register_uninstall_hook() found"
	else
		warn "No uninstall.php or register_uninstall_hook() — plugin should clean up on uninstall"
	fi
fi

# Trademark names in plugin slug/name (G17).
PLUGIN_NAME=$(sed -n 's/.*Plugin Name:[[:space:]]*//p' "$MAIN_FILE" | tr -d '[:space:]' | tr '[:upper:]' '[:lower:]' || true)
TRADEMARKS='wordpress\|woocommerce\|gutenberg\|automattic\|jetpack\|elementor\|yoast\|gravity\s*forms\|wpengine\|wp\s*engine\|sucuri\|wordfence\|mailchimp\|hubspot\|salesforce\|stripe\|paypal\|square\|shopify\|magento\|drupal\|joomla'
TM_IN_SLUG=$(echo "$SLUG" | grep -ci "$TRADEMARKS" || true)
TM_IN_NAME=$(echo "$PLUGIN_NAME" | grep -ci "$TRADEMARKS" || true)
if [ "$TM_IN_SLUG" -eq 0 ] && [ "$TM_IN_NAME" -eq 0 ]; then
	pass "No known trademarks in plugin name/slug"
else
	warn "Possible trademark in plugin name/slug — verify you have rights or add 'for [Trademark]' suffix"
fi

# Non-optional powered-by / credit links (G10).
CREDIT_LINKS=$(grep -rEin 'powered.by\|credit.*link\|author.*link\|branding.*link' --include='*.php' src/ templates/ 2>/dev/null | grep -v 'phpcs:ignore\|option\|setting\|get_option\|filter' | wc -l | tr -d ' ' || true)
[ "$CREDIT_LINKS" -eq 0 ] && pass "No hardcoded powered-by/credit links" || warn "Possible non-optional credit links ($CREDIT_LINKS) — must be opt-in, default off"

# Trialware / license-gated features (G5).
TRIALWARE=$(grep -rEin 'license_key\|trial_expired\|is_premium\|is_pro\|pro_only\|premium_only\|upgrade_to_pro\|activate_license\|deactivate_license' --include='*.php' src/ 2>/dev/null | wc -l | tr -d ' ' || true)
[ "$TRIALWARE" -eq 0 ] && pass "No trialware/license-gating patterns" || warn "Possible trialware patterns ($TRIALWARE) — all features must work without payment"

# Compliance disclaimers — must not claim 100% legal compliance (G9).
COMPLIANCE_CLAIMS=$(grep -rEin '100%.*complian|fully.*compliant|guarantee.*complian|ensures.*complian' --include='*.php' readme.txt templates/ 2>/dev/null | grep -v 'phpcs:ignore' | wc -l | tr -d ' ' || true)
[ "$COMPLIANCE_CLAIMS" -eq 0 ] && pass "No false compliance claims" || warn "Possible false compliance claims ($COMPLIANCE_CLAIMS) — say 'assists with' not 'guarantees' compliance"

# Activation/deactivation hooks exist (P1).
ACTIVATION=$(grep -rn 'register_activation_hook\|activate_plugin' --include='*.php' src/ "$MAIN_FILE" 2>/dev/null | wc -l | tr -d ' ' || true)
DEACTIVATION=$(grep -rn 'register_deactivation_hook' --include='*.php' src/ "$MAIN_FILE" 2>/dev/null | wc -l | tr -d ' ' || true)
[ "$ACTIVATION" -gt 0 ] && pass "Activation hook registered" || info "No activation hook (OK if not needed)"
[ "$DEACTIVATION" -gt 0 ] && pass "Deactivation hook registered" || info "No deactivation hook (OK if not needed)"

# Admin notices should be dismissible (G11).
ADMIN_NOTICES=$(grep -rn 'admin_notices\|all_admin_notices' --include='*.php' src/ 2>/dev/null | wc -l | tr -d ' ' || true)
if [ "$ADMIN_NOTICES" -gt 0 ]; then
	DISMISSIBLE=$(grep -rn 'is-dismissible\|notice-dismiss' --include='*.php' src/ templates/ 2>/dev/null | wc -l | tr -d ' ' || true)
	if [ "$DISMISSIBLE" -gt 0 ] || [ "$ADMIN_NOTICES" -le 1 ]; then
		pass "Admin notices appear dismissible"
	else
		warn "Admin notices ($ADMIN_NOTICES) — ensure they are dismissible or self-dismissing"
	fi
else
	info "No admin notices registered"
fi

# ── Summary ──────────────────────────────────────────────────────────────────

echo ""
echo "════════════════════════════════════════════════"
printf "  Plugin:   \033[1m%s\033[0m\n" "$SLUG"
printf "  Errors:   \033[31m%d\033[0m\n" "$ERRORS"
printf "  Warnings: \033[33m%d\033[0m\n" "$WARNINGS"
echo "════════════════════════════════════════════════"

if [ "$ERRORS" -gt 0 ]; then
	printf "\n  \033[31mRESULT: FAIL\033[0m — %d error(s) must be fixed.\n" "$ERRORS"
	exit 1
else
	printf "\n  \033[32mRESULT: PASS\033[0m — all guidelines checks passed.\n"
	exit 0
fi
