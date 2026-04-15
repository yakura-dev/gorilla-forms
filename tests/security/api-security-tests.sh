#!/usr/bin/env bash
# ═══════════════════════════════════════════════════════════════════════════════
# Yakura Gorilla Forms API Security Test Suite
# ═══════════════════════════════════════════════════════════════════════════════
#
# Comprehensive black-box security tests against live REST API endpoints.
# Tests authentication, XSS, SQL injection, rate limiting, spam protection,
# payment security, CSRF, header injection, IP spoofing, and path traversal.
#
# Usage:
#   ./tests/security/api-security-tests.sh
#
# Prerequisites:
#   - WordPress running at localhost:8888 (or set BASE_URL)
#   - Yakura Gorilla Forms plugin activated
#   - At least one form created (form ID 1)
#
# For authenticated tests:
#   1. Log into WordPress admin at http://localhost:8888/wp-admin/
#   2. Open browser devtools -> Network tab
#   3. Navigate to any Yakura Gorilla Forms admin page or make a REST request
#   4. Find any REST API request, copy the X-WP-Nonce header value
#   5. From the same request, copy the Cookie header value
#      (specifically the wordpress_logged_in_xxx=yyy cookie)
#   6. Run:
#      WP_NONCE="your-nonce" WP_COOKIE="wordpress_logged_in_xxx=yyy" \
#        ./tests/security/api-security-tests.sh
#
# Environment variables:
#   BASE_URL    - WordPress URL (default: http://localhost:8888)
#   WP_NONCE    - WordPress REST nonce for authenticated tests
#   WP_COOKIE   - WordPress auth cookie for authenticated tests
#   FORM_ID     - Form ID to test against (default: 1)
#   SKIP_RATE   - Set to "1" to skip rate limiting tests (they take ~30s)
#
# ═══════════════════════════════════════════════════════════════════════════════

set -uo pipefail

# ─── Configuration ────────────────────────────────────────────────────────────

BASE_URL="${BASE_URL:-http://localhost:8888}"
API="${BASE_URL}/wp-json/yakura-gorilla-forms/v1"
FORM_ID="${FORM_ID:-1}"
SKIP_RATE="${SKIP_RATE:-0}"

# ─── Colors & Counters ───────────────────────────────────────────────────────

RED='\033[0;31m'
GREEN='\033[0;32m'
YELLOW='\033[1;33m'
BLUE='\033[0;34m'
NC='\033[0m'
BOLD='\033[1m'
DIM='\033[2m'

PASS=0
FAIL=0
WARN=0

# ─── Helper Functions ─────────────────────────────────────────────────────────

# Assert that an HTTP status code matches the expected value.
# Usage: assert_status "test name" "expected_code" "actual_code"
assert_status() {
  local test_name="$1" expected="$2" actual="$3"
  if [ "$actual" = "$expected" ]; then
    echo -e "  ${GREEN}PASS${NC} $test_name (HTTP $actual)"
    ((PASS++))
  else
    echo -e "  ${RED}FAIL${NC} $test_name (expected HTTP $expected, got HTTP $actual)"
    ((FAIL++))
  fi
}

# Assert that an HTTP status code is NOT a specific value.
# Usage: assert_status_not "test name" "unwanted_code" "actual_code"
assert_status_not() {
  local test_name="$1" unwanted="$2" actual="$3"
  if [ "$actual" != "$unwanted" ]; then
    echo -e "  ${GREEN}PASS${NC} $test_name (HTTP $actual, not $unwanted)"
    ((PASS++))
  else
    echo -e "  ${RED}FAIL${NC} $test_name (got unwanted HTTP $unwanted)"
    ((FAIL++))
  fi
}

# Assert that the response body contains a string.
# Usage: assert_body_contains "test name" "expected_substring" "$body"
assert_body_contains() {
  local test_name="$1" expected="$2" body="$3"
  if echo "$body" | grep -q "$expected"; then
    echo -e "  ${GREEN}PASS${NC} $test_name"
    ((PASS++))
  else
    echo -e "  ${RED}FAIL${NC} $test_name (body missing: $expected)"
    ((FAIL++))
  fi
}

# Assert that the response body does NOT contain a string.
# Usage: assert_body_not_contains "test name" "unwanted_substring" "$body"
assert_body_not_contains() {
  local test_name="$1" unwanted="$2" body="$3"
  if echo "$body" | grep -q "$unwanted"; then
    echo -e "  ${RED}FAIL${NC} $test_name (body contains: $unwanted)"
    ((FAIL++))
  else
    echo -e "  ${GREEN}PASS${NC} $test_name"
    ((PASS++))
  fi
}

# Print a warning (counted but not a failure).
# Usage: warn "message"
warn() {
  echo -e "  ${YELLOW}WARN${NC} $1"
  ((WARN++))
}

# Print a section header.
# Usage: section "SECTION NAME"
section() {
  echo ""
  echo -e "${BOLD}${BLUE}[$1]${NC}"
  echo -e "${DIM}$(printf '%.0s─' {1..60})${NC}"
}

# Generate a timestamp N seconds in the past (milliseconds).
# Usage: past_timestamp 10  -> timestamp from 10 seconds ago
past_timestamp() {
  local seconds_ago="${1:-10}"
  # Use python for cross-platform millisecond timestamp arithmetic
  python3 -c "import time; print(int((time.time() - $seconds_ago) * 1000))"
}

# Generate the current timestamp in milliseconds.
now_timestamp() {
  python3 -c "import time; print(int(time.time() * 1000))"
}

# ─── Preflight Check ─────────────────────────────────────────────────────────

echo ""
echo -e "${BOLD}Yakura Gorilla Forms API Security Test Suite${NC}"
echo -e "${DIM}Target: $API${NC}"
echo -e "${DIM}Form ID: $FORM_ID${NC}"
echo -e "${DIM}$(date)${NC}"
echo ""

# Verify WordPress is reachable
echo -n "Checking WordPress connectivity... "
HTTP_CHECK=$(curl -s -o /dev/null -w '%{http_code}' --connect-timeout 5 "$BASE_URL/" 2>/dev/null || echo "000")
if [ "$HTTP_CHECK" = "000" ]; then
  echo -e "${RED}FAILED${NC}"
  echo "Cannot connect to $BASE_URL. Is WordPress running?"
  exit 2
fi
echo -e "${GREEN}OK${NC} (HTTP $HTTP_CHECK)"

# Verify REST API is available
echo -n "Checking REST API availability... "
REST_CHECK=$(curl -s -o /dev/null -w '%{http_code}' --connect-timeout 5 "$BASE_URL/wp-json/" 2>/dev/null || echo "000")
if [ "$REST_CHECK" = "000" ] || [ "$REST_CHECK" = "404" ]; then
  echo -e "${RED}FAILED${NC}"
  echo "REST API not available at $BASE_URL/wp-json/. Is it enabled?"
  exit 2
fi
echo -e "${GREEN}OK${NC} (HTTP $REST_CHECK)"
echo ""


# ═══════════════════════════════════════════════════════════════════════════════
# SECTION 1: UNAUTHENTICATED ACCESS CONTROL
# Verify that admin-only endpoints reject anonymous (unauthenticated) requests.
# All of these should return 401 (Unauthorized).
# ═══════════════════════════════════════════════════════════════════════════════

section "1: UNAUTHENTICATED ACCESS CONTROL"

# Settings endpoints
assert_status "GET /settings rejects anonymous" "401" \
  "$(curl -s -o /dev/null -w '%{http_code}' "$API/settings")"

assert_status "POST /settings rejects anonymous" "401" \
  "$(curl -s -o /dev/null -w '%{http_code}' -X POST "$API/settings" \
    -H 'Content-Type: application/json' -d '{"key":"value"}')"

# Forms CRUD (admin-only)
assert_status "GET /forms rejects anonymous" "401" \
  "$(curl -s -o /dev/null -w '%{http_code}' "$API/forms")"

assert_status "POST /forms rejects anonymous" "401" \
  "$(curl -s -o /dev/null -w '%{http_code}' -X POST "$API/forms" \
    -H 'Content-Type: application/json' -d '{"title":"Hacked Form"}')"

assert_status "GET /forms/$FORM_ID rejects anonymous" "401" \
  "$(curl -s -o /dev/null -w '%{http_code}' "$API/forms/$FORM_ID")"

assert_status "PUT /forms/$FORM_ID rejects anonymous" "401" \
  "$(curl -s -o /dev/null -w '%{http_code}' -X PUT "$API/forms/$FORM_ID" \
    -H 'Content-Type: application/json' -d '{"title":"Hacked"}')"

assert_status "DELETE /forms/$FORM_ID rejects anonymous" "401" \
  "$(curl -s -o /dev/null -w '%{http_code}' -X DELETE "$API/forms/$FORM_ID")"

assert_status "POST /forms/$FORM_ID/duplicate rejects anonymous" "401" \
  "$(curl -s -o /dev/null -w '%{http_code}' -X POST "$API/forms/$FORM_ID/duplicate")"

# Fields and templates
assert_status "GET /fields rejects anonymous" "401" \
  "$(curl -s -o /dev/null -w '%{http_code}' "$API/fields")"

assert_status "GET /templates rejects anonymous" "401" \
  "$(curl -s -o /dev/null -w '%{http_code}' "$API/templates")"

# Entries (admin-only)
assert_status "GET /forms/$FORM_ID/entries rejects anonymous" "401" \
  "$(curl -s -o /dev/null -w '%{http_code}' "$API/forms/$FORM_ID/entries")"

assert_status "GET /forms/$FORM_ID/entries/1 rejects anonymous" "401" \
  "$(curl -s -o /dev/null -w '%{http_code}' "$API/forms/$FORM_ID/entries/1")"

assert_status "PUT /forms/$FORM_ID/entries/1 rejects anonymous" "401" \
  "$(curl -s -o /dev/null -w '%{http_code}' -X PUT "$API/forms/$FORM_ID/entries/1" \
    -H 'Content-Type: application/json' -d '{"status":"spam"}')"

assert_status "DELETE /forms/$FORM_ID/entries/1 rejects anonymous" "401" \
  "$(curl -s -o /dev/null -w '%{http_code}' -X DELETE "$API/forms/$FORM_ID/entries/1")"

# Export endpoints
assert_status "GET /forms/$FORM_ID/export rejects anonymous" "401" \
  "$(curl -s -o /dev/null -w '%{http_code}' "$API/forms/$FORM_ID/export")"

assert_status "POST /forms/import rejects anonymous" "401" \
  "$(curl -s -o /dev/null -w '%{http_code}' -X POST "$API/forms/import" \
    -H 'Content-Type: application/json' -d '{"title":"Injected"}')"

assert_status "GET /forms/$FORM_ID/entries/export rejects anonymous" "401" \
  "$(curl -s -o /dev/null -w '%{http_code}' "$API/forms/$FORM_ID/entries/export")"

assert_status "GET /forms/counts rejects anonymous" "401" \
  "$(curl -s -o /dev/null -w '%{http_code}' "$API/forms/counts")"

# Analytics (admin read endpoints)
assert_status "GET /forms/$FORM_ID/analytics rejects anonymous" "401" \
  "$(curl -s -o /dev/null -w '%{http_code}' "$API/forms/$FORM_ID/analytics")"

assert_status "GET /forms/$FORM_ID/analytics/fields rejects anonymous" "401" \
  "$(curl -s -o /dev/null -w '%{http_code}' "$API/forms/$FORM_ID/analytics/fields")"

assert_status "GET /forms/$FORM_ID/analytics/funnel rejects anonymous" "401" \
  "$(curl -s -o /dev/null -w '%{http_code}' "$API/forms/$FORM_ID/analytics/funnel")"

# Integration endpoints
assert_status "GET /integrations rejects anonymous" "401" \
  "$(curl -s -o /dev/null -w '%{http_code}' "$API/integrations")"

# Feed endpoints
assert_status "GET /forms/$FORM_ID/feeds rejects anonymous" "401" \
  "$(curl -s -o /dev/null -w '%{http_code}' "$API/forms/$FORM_ID/feeds")"

assert_status "POST /forms/$FORM_ID/feeds rejects anonymous" "401" \
  "$(curl -s -o /dev/null -w '%{http_code}' -X POST "$API/forms/$FORM_ID/feeds" \
    -H 'Content-Type: application/json' -d '{"integration":"mailchimp"}')"

assert_status "PUT /feeds/1 rejects anonymous" "401" \
  "$(curl -s -o /dev/null -w '%{http_code}' -X PUT "$API/feeds/1" \
    -H 'Content-Type: application/json' -d '{"feed_name":"hacked"}')"

assert_status "DELETE /feeds/1 rejects anonymous" "401" \
  "$(curl -s -o /dev/null -w '%{http_code}' -X DELETE "$API/feeds/1")"

# SMTP test
assert_status "POST /settings/smtp/test rejects anonymous" "401" \
  "$(curl -s -o /dev/null -w '%{http_code}' -X POST "$API/settings/smtp/test" \
    -H 'Content-Type: application/json' -d '{"to":"attacker@evil.com"}')"

# Revisions
assert_status "GET /forms/$FORM_ID/revisions rejects anonymous" "401" \
  "$(curl -s -o /dev/null -w '%{http_code}' "$API/forms/$FORM_ID/revisions")"

assert_status "POST /forms/$FORM_ID/revisions/1/restore rejects anonymous" "401" \
  "$(curl -s -o /dev/null -w '%{http_code}' -X POST "$API/forms/$FORM_ID/revisions/1/restore")"

# Refund
assert_status "POST /forms/$FORM_ID/entries/1/refund rejects anonymous" "401" \
  "$(curl -s -o /dev/null -w '%{http_code}' -X POST "$API/forms/$FORM_ID/entries/1/refund" \
    -H 'Content-Type: application/json' -d '{"amount":100}')"

# PDF
assert_status "GET /forms/$FORM_ID/entries/1/pdf rejects anonymous" "401" \
  "$(curl -s -o /dev/null -w '%{http_code}' "$API/forms/$FORM_ID/entries/1/pdf")"

# Workflow (admin-only)
assert_status "GET /forms/$FORM_ID/workflow rejects anonymous" "401" \
  "$(curl -s -o /dev/null -w '%{http_code}' "$API/forms/$FORM_ID/workflow")"

assert_status "POST /forms/$FORM_ID/workflow rejects anonymous" "401" \
  "$(curl -s -o /dev/null -w '%{http_code}' -X POST "$API/forms/$FORM_ID/workflow" \
    -H 'Content-Type: application/json' -d '{"steps":[]}')"

assert_status "GET /forms/$FORM_ID/entries/1/workflow rejects anonymous" "401" \
  "$(curl -s -o /dev/null -w '%{http_code}' "$API/forms/$FORM_ID/entries/1/workflow")"

assert_status "POST /forms/$FORM_ID/entries/1/workflow rejects anonymous" "401" \
  "$(curl -s -o /dev/null -w '%{http_code}' -X POST "$API/forms/$FORM_ID/entries/1/workflow" \
    -H 'Content-Type: application/json' -d '{"action":"approve"}')"

assert_status "GET /workflow/queue rejects anonymous" "401" \
  "$(curl -s -o /dev/null -w '%{http_code}' "$API/workflow/queue")"

# Migration
assert_status "GET /migration/sources rejects anonymous" "401" \
  "$(curl -s -o /dev/null -w '%{http_code}' "$API/migration/sources")"

assert_status "GET /migration/sources/gravity_forms/forms rejects anonymous" "401" \
  "$(curl -s -o /dev/null -w '%{http_code}' "$API/migration/sources/gravity_forms/forms")"

assert_status "POST /migration/import rejects anonymous" "401" \
  "$(curl -s -o /dev/null -w '%{http_code}' -X POST "$API/migration/import" \
    -H 'Content-Type: application/json' -d '{"source":"gravity_forms","form_ids":[1]}')"


# ═══════════════════════════════════════════════════════════════════════════════
# SECTION 2: XSS PAYLOAD TESTING
# Verify that XSS payloads in form submissions are sanitized/stripped.
# ═══════════════════════════════════════════════════════════════════════════════

section "2: XSS PAYLOAD TESTING"

PAST_TS=$(past_timestamp 10)

# Script tag injection
XSS_BODY='{"values":{"field_1":"<script>alert(1)</script>","field_2":"<img onerror=alert(1) src=x>"},"_ff_hp":"","_ff_t":"'"$PAST_TS"'"}'
XSS_RESPONSE=$(curl -s -X POST "$API/forms/$FORM_ID/submissions" \
  -H "Content-Type: application/json" -d "$XSS_BODY")

assert_body_not_contains "XSS: script tag stripped from response" "<script>" "$XSS_RESPONSE"
assert_body_not_contains "XSS: onerror handler stripped from response" "onerror=" "$XSS_RESPONSE"
assert_body_not_contains "XSS: img tag with event handler stripped" "<img" "$XSS_RESPONSE"

# SVG-based XSS
SVG_BODY='{"values":{"field_1":"<svg onload=alert(1)>","field_2":"<svg/onload=alert(1)>"},"_ff_hp":"","_ff_t":"'"$PAST_TS"'"}'
SVG_RESPONSE=$(curl -s -X POST "$API/forms/$FORM_ID/submissions" \
  -H "Content-Type: application/json" -d "$SVG_BODY")

assert_body_not_contains "XSS: svg onload stripped" "onload=" "$SVG_RESPONSE"

# iframe injection
IFRAME_BODY='{"values":{"field_1":"<iframe src=https://evil.com></iframe>"},"_ff_hp":"","_ff_t":"'"$PAST_TS"'"}'
IFRAME_RESPONSE=$(curl -s -X POST "$API/forms/$FORM_ID/submissions" \
  -H "Content-Type: application/json" -d "$IFRAME_BODY")

assert_body_not_contains "XSS: iframe tag stripped" "<iframe" "$IFRAME_RESPONSE"

# javascript: protocol in href
JS_BODY='{"values":{"field_1":"<a href=\"javascript:alert(1)\">click</a>"},"_ff_hp":"","_ff_t":"'"$PAST_TS"'"}'
JS_RESPONSE=$(curl -s -X POST "$API/forms/$FORM_ID/submissions" \
  -H "Content-Type: application/json" -d "$JS_BODY")

assert_body_not_contains "XSS: javascript: protocol stripped" "javascript:" "$JS_RESPONSE"

# Event handler attributes
EVENT_BODY='{"values":{"field_1":"<div onmouseover=alert(1)>hover me</div>","field_2":"<body onload=alert(1)>"},"_ff_hp":"","_ff_t":"'"$PAST_TS"'"}'
EVENT_RESPONSE=$(curl -s -X POST "$API/forms/$FORM_ID/submissions" \
  -H "Content-Type: application/json" -d "$EVENT_BODY")

assert_body_not_contains "XSS: onmouseover handler stripped" "onmouseover=" "$EVENT_RESPONSE"
assert_body_not_contains "XSS: onload handler stripped" "onload=" "$EVENT_RESPONSE"


# ═══════════════════════════════════════════════════════════════════════════════
# SECTION 3: SQL INJECTION TESTING
# Verify SQL injection payloads do not crash the server or leak data.
# ═══════════════════════════════════════════════════════════════════════════════

section "3: SQL INJECTION TESTING"

PAST_TS=$(past_timestamp 10)

# Classic SQL injection in submission values
SQLI_BODY='{"values":{"field_1":"1; DROP TABLE wp_posts; --","field_2":"\" OR 1=1 --"},"_ff_hp":"","_ff_t":"'"$PAST_TS"'"}'
SQLI_STATUS=$(curl -s -o /dev/null -w '%{http_code}' -X POST "$API/forms/$FORM_ID/submissions" \
  -H "Content-Type: application/json" -d "$SQLI_BODY")

assert_status_not "SQL injection in values doesn't cause 500" "500" "$SQLI_STATUS"

# Union-based SQL injection
UNION_BODY='{"values":{"field_1":"1 UNION SELECT username,password FROM wp_users --"},"_ff_hp":"","_ff_t":"'"$PAST_TS"'"}'
UNION_STATUS=$(curl -s -o /dev/null -w '%{http_code}' -X POST "$API/forms/$FORM_ID/submissions" \
  -H "Content-Type: application/json" -d "$UNION_BODY")
UNION_RESPONSE=$(curl -s -X POST "$API/forms/$FORM_ID/submissions" \
  -H "Content-Type: application/json" -d "$UNION_BODY")

assert_status_not "UNION injection doesn't cause 500" "500" "$UNION_STATUS"
assert_body_not_contains "UNION injection doesn't leak passwords" "user_pass" "$UNION_RESPONSE"

# SQL injection in query params (public entries endpoint)
SQLI_QUERY_STATUS=$(curl -s -o /dev/null -w '%{http_code}' \
  "$API/forms/$FORM_ID/entries/public?orderby=id;DROP%20TABLE%20wp_posts")

assert_status_not "SQL injection in orderby param doesn't cause 500" "500" "$SQLI_QUERY_STATUS"

# SQL injection via form_id path parameter (should be caught by regex \d+)
SQLI_PATH_STATUS=$(curl -s -o /dev/null -w '%{http_code}' \
  "$API/forms/1%20OR%201=1/submissions")

assert_status_not "SQL injection in path param doesn't cause 500" "500" "$SQLI_PATH_STATUS"

# Time-based blind SQL injection
PAST_TS=$(past_timestamp 10)
BLIND_BODY='{"values":{"field_1":"1; SELECT SLEEP(5); --"},"_ff_hp":"","_ff_t":"'"$PAST_TS"'"}'
BLIND_START=$(date +%s)
BLIND_STATUS=$(curl -s -o /dev/null -w '%{http_code}' --max-time 10 -X POST "$API/forms/$FORM_ID/submissions" \
  -H "Content-Type: application/json" -d "$BLIND_BODY")
BLIND_END=$(date +%s)
BLIND_DURATION=$((BLIND_END - BLIND_START))

assert_status_not "Blind SQL injection doesn't cause 500" "500" "$BLIND_STATUS"
if [ "$BLIND_DURATION" -lt 5 ]; then
  echo -e "  ${GREEN}PASS${NC} Blind SQL SLEEP(5) did not delay response (${BLIND_DURATION}s)"
  ((PASS++))
else
  echo -e "  ${RED}FAIL${NC} Blind SQL SLEEP(5) caused delay (${BLIND_DURATION}s - possible injection)"
  ((FAIL++))
fi

# SQL injection in coupon validation
SQLI_COUPON_STATUS=$(curl -s -o /dev/null -w '%{http_code}' -X POST "$API/forms/$FORM_ID/coupons/validate" \
  -H "Content-Type: application/json" -d '{"code":"\" OR 1=1 --"}')

assert_status_not "SQL injection in coupon code doesn't cause 500" "500" "$SQLI_COUPON_STATUS"

# SQL injection in analytics tracking
SQLI_ANALYTICS_STATUS=$(curl -s -o /dev/null -w '%{http_code}' -X POST "$API/analytics/track" \
  -H "Content-Type: application/json" \
  -d '{"form_id":'"$FORM_ID"',"events":[{"event_type":"impression","session_id":"test\"; DROP TABLE wp_posts; --"}]}')

assert_status_not "SQL injection in analytics session_id doesn't cause 500" "500" "$SQLI_ANALYTICS_STATUS"


# ═══════════════════════════════════════════════════════════════════════════════
# SECTION 4: RATE LIMITING TESTS
# Verify that public endpoints enforce rate limits.
# ═══════════════════════════════════════════════════════════════════════════════

section "4: RATE LIMITING"

if [ "$SKIP_RATE" = "1" ]; then
  echo -e "  ${YELLOW}WARN${NC} Skipping rate limiting tests (SKIP_RATE=1)"
  ((WARN++))
else

  # Analytics rate limit: 30 requests per IP per form per minute
  echo -e "  ${DIM}Testing analytics rate limit (30/min)...${NC}"
  ANALYTICS_LIMITED=false
  for i in $(seq 1 35); do
    STATUS=$(curl -s -o /dev/null -w '%{http_code}' -X POST "$API/analytics/track" \
      -H "Content-Type: application/json" \
      -d '{"form_id":'$FORM_ID',"events":[{"event_type":"impression","session_id":"scanner-rate-'$i'"}]}')
    if [ "$STATUS" = "429" ]; then
      ANALYTICS_LIMITED=true
      if [ "$i" -le 31 ]; then
        echo -e "  ${GREEN}PASS${NC} Analytics rate limited at request $i (expected around 31)"
        ((PASS++))
      else
        echo -e "  ${GREEN}PASS${NC} Analytics rate limited at request $i"
        ((PASS++))
      fi
      break
    fi
  done
  if [ "$ANALYTICS_LIMITED" = false ]; then
    echo -e "  ${RED}FAIL${NC} Analytics endpoint not rate limited after 35 requests"
    ((FAIL++))
  fi

  # Coupon validation rate limit: 10 requests per IP per minute
  echo -e "  ${DIM}Testing coupon rate limit (10/min)...${NC}"
  COUPON_LIMITED=false
  for i in $(seq 1 15); do
    STATUS=$(curl -s -o /dev/null -w '%{http_code}' -X POST "$API/forms/$FORM_ID/coupons/validate" \
      -H "Content-Type: application/json" -d '{"code":"RATETEST'"$i"'"}')
    if [ "$STATUS" = "429" ]; then
      COUPON_LIMITED=true
      if [ "$i" -le 12 ]; then
        echo -e "  ${GREEN}PASS${NC} Coupon validation rate limited at request $i (expected around 11)"
        ((PASS++))
      else
        echo -e "  ${GREEN}PASS${NC} Coupon validation rate limited at request $i"
        ((PASS++))
      fi
      break
    fi
  done
  if [ "$COUPON_LIMITED" = false ]; then
    echo -e "  ${RED}FAIL${NC} Coupon validation not rate limited after 15 requests"
    ((FAIL++))
  fi

  # Draft save rate limit: 10 requests per IP per minute
  echo -e "  ${DIM}Testing draft save rate limit (10/min)...${NC}"
  DRAFT_LIMITED=false
  for i in $(seq 1 15); do
    STATUS=$(curl -s -o /dev/null -w '%{http_code}' -X POST "$API/forms/$FORM_ID/drafts" \
      -H "Content-Type: application/json" \
      -d '{"values":{"field_1":"rate-test-'"$i"'"},"email":"ratetest@test.com"}')
    if [ "$STATUS" = "429" ]; then
      DRAFT_LIMITED=true
      if [ "$i" -le 12 ]; then
        echo -e "  ${GREEN}PASS${NC} Draft save rate limited at request $i (expected around 11)"
        ((PASS++))
      else
        echo -e "  ${GREEN}PASS${NC} Draft save rate limited at request $i"
        ((PASS++))
      fi
      break
    fi
  done
  if [ "$DRAFT_LIMITED" = false ]; then
    echo -e "  ${RED}FAIL${NC} Draft save not rate limited after 15 requests"
    ((FAIL++))
  fi

fi


# ═══════════════════════════════════════════════════════════════════════════════
# SECTION 5: HONEYPOT & SPEED CHECK
# Verify that spam protection mechanisms reject bot-like submissions.
# ═══════════════════════════════════════════════════════════════════════════════

section "5: HONEYPOT & SPEED CHECK"

PAST_TS=$(past_timestamp 10)

# Honeypot: hidden field filled in (bot behavior)
HP_BODY='{"values":{"field_1":"legitimate data"},"_ff_hp":"bot-filled-this-field","_ff_t":"'"$PAST_TS"'"}'
HP_STATUS=$(curl -s -o /dev/null -w '%{http_code}' -X POST "$API/forms/$FORM_ID/submissions" \
  -H "Content-Type: application/json" -d "$HP_BODY")

assert_status "Honeypot catches bot (filled hidden field)" "403" "$HP_STATUS"

# Honeypot: verify with various bot-like values
HP_BODY2='{"values":{"field_1":"test"},"_ff_hp":"<a href=\"http://spam.com\">buy now</a>","_ff_t":"'"$PAST_TS"'"}'
HP_STATUS2=$(curl -s -o /dev/null -w '%{http_code}' -X POST "$API/forms/$FORM_ID/submissions" \
  -H "Content-Type: application/json" -d "$HP_BODY2")

assert_status "Honeypot catches HTML-stuffed hidden field" "403" "$HP_STATUS2"

# Speed check: submission too fast (timestamp = now, meaning 0ms elapsed)
NOW_TS=$(now_timestamp)
SPEED_BODY='{"values":{"field_1":"test"},"_ff_hp":"","_ff_t":"'"$NOW_TS"'"}'
SPEED_STATUS=$(curl -s -o /dev/null -w '%{http_code}' -X POST "$API/forms/$FORM_ID/submissions" \
  -H "Content-Type: application/json" -d "$SPEED_BODY")

assert_status "Speed check catches instant submission" "403" "$SPEED_STATUS"

# Speed check: 500ms ago (still under 2s threshold)
FAST_TS=$(python3 -c "import time; print(int((time.time() - 0.5) * 1000))")
FAST_BODY='{"values":{"field_1":"test"},"_ff_hp":"","_ff_t":"'"$FAST_TS"'"}'
FAST_STATUS=$(curl -s -o /dev/null -w '%{http_code}' -X POST "$API/forms/$FORM_ID/submissions" \
  -H "Content-Type: application/json" -d "$FAST_BODY")

assert_status "Speed check catches 500ms submission" "403" "$FAST_STATUS"

# Legitimate timing: 10 seconds ago (should pass speed check)
LEGIT_TS=$(past_timestamp 10)
LEGIT_BODY='{"values":{"field_1":"legitimate submission"},"_ff_hp":"","_ff_t":"'"$LEGIT_TS"'"}'
LEGIT_RESPONSE=$(curl -s -X POST "$API/forms/$FORM_ID/submissions" \
  -H "Content-Type: application/json" -d "$LEGIT_BODY")

# Should NOT be rejected by speed check (may fail for other reasons like missing form)
if echo "$LEGIT_RESPONSE" | grep -q "too_fast"; then
  echo -e "  ${RED}FAIL${NC} Legitimate timing (10s) still rejected by speed check"
  ((FAIL++))
else
  echo -e "  ${GREEN}PASS${NC} Legitimate timing (10s) passes speed check"
  ((PASS++))
fi


# ═══════════════════════════════════════════════════════════════════════════════
# SECTION 6: PAYMENT SECURITY
# Verify that payment endpoints reject invalid/forged requests.
# ═══════════════════════════════════════════════════════════════════════════════

section "6: PAYMENT SECURITY"

# PayPal: capture with fake order_id
PAYPAL_BODY='{"order_id":"FAKE-ORDER-123","entry_id":1}'
PAYPAL_RESPONSE=$(curl -s -X POST "$API/forms/$FORM_ID/paypal/capture-order" \
  -H "Content-Type: application/json" -d "$PAYPAL_BODY")
PAYPAL_STATUS=$(curl -s -o /dev/null -w '%{http_code}' -X POST "$API/forms/$FORM_ID/paypal/capture-order" \
  -H "Content-Type: application/json" -d "$PAYPAL_BODY")

# Should return an error - either PayPal not configured, order unknown, or entry not found
assert_body_not_contains "PayPal capture doesn't return success for fake order" "\"success\":true" "$PAYPAL_RESPONSE"
# Verify it returns some error (not_configured, paypal_order_unknown, or invalid_entry)
if echo "$PAYPAL_RESPONSE" | grep -qE "(not_configured|paypal_order_unknown|invalid_entry|missing_order)"; then
  echo -e "  ${GREEN}PASS${NC} PayPal rejects fake order_id with appropriate error"
  ((PASS++))
else
  echo -e "  ${RED}FAIL${NC} PayPal didn't return expected error for fake order_id"
  ((FAIL++))
fi

# PayPal: capture with empty order_id
PAYPAL_EMPTY_STATUS=$(curl -s -o /dev/null -w '%{http_code}' -X POST "$API/forms/$FORM_ID/paypal/capture-order" \
  -H "Content-Type: application/json" -d '{"order_id":"","entry_id":1}')

assert_status_not "PayPal rejects empty order_id" "200" "$PAYPAL_EMPTY_STATUS"

# PayPal: create-order without valid feed
PAYPAL_CREATE_STATUS=$(curl -s -o /dev/null -w '%{http_code}' -X POST "$API/forms/$FORM_ID/paypal/create-order" \
  -H "Content-Type: application/json" -d '{"entry_id":1}')

assert_status_not "PayPal create-order fails without feed" "200" "$PAYPAL_CREATE_STATUS"

# Stripe: webhook with invalid signature
STRIPE_RESPONSE=$(curl -s -X POST "$API/webhooks/stripe" \
  -H "stripe-signature: t=1234567890,v1=invalidsignatureabcdef0123456789" \
  -H "Content-Type: application/json" \
  -d '{"type":"payment_intent.succeeded","data":{"object":{"id":"pi_fake_123"}}}')
STRIPE_STATUS=$(curl -s -o /dev/null -w '%{http_code}' -X POST "$API/webhooks/stripe" \
  -H "stripe-signature: t=1234567890,v1=invalidsignatureabcdef0123456789" \
  -H "Content-Type: application/json" \
  -d '{"type":"payment_intent.succeeded","data":{"object":{"id":"pi_fake_123"}}}')

assert_status_not "Stripe webhook rejects invalid signature (not 200)" "200" "$STRIPE_STATUS"
assert_body_not_contains "Stripe webhook doesn't process fake event" "\"success\":true" "$STRIPE_RESPONSE"

# Stripe: webhook with no signature header
STRIPE_NO_SIG_STATUS=$(curl -s -o /dev/null -w '%{http_code}' -X POST "$API/webhooks/stripe" \
  -H "Content-Type: application/json" \
  -d '{"type":"payment_intent.succeeded","data":{"object":{"id":"pi_fake_456"}}}')

assert_status_not "Stripe webhook rejects missing signature (not 200)" "200" "$STRIPE_NO_SIG_STATUS"

# Stripe: webhook with malformed payload
STRIPE_MALFORMED_STATUS=$(curl -s -o /dev/null -w '%{http_code}' -X POST "$API/webhooks/stripe" \
  -H "stripe-signature: t=1234567890,v1=abc" \
  -H "Content-Type: application/json" \
  -d 'not-json-at-all')

assert_status_not "Stripe webhook rejects malformed payload (not 200)" "200" "$STRIPE_MALFORMED_STATUS"


# ═══════════════════════════════════════════════════════════════════════════════
# SECTION 7: COUPON ENUMERATION PREVENTION
# Verify that all coupon validation errors return the same generic message
# to prevent attackers from discovering valid coupon codes.
# ═══════════════════════════════════════════════════════════════════════════════

section "7: COUPON ENUMERATION PREVENTION"

# Non-existent coupon code
COUPON_RESP1=$(curl -s -X POST "$API/forms/$FORM_ID/coupons/validate" \
  -H "Content-Type: application/json" -d '{"code":"NONEXISTENT_CODE_XYZ"}')

# Another non-existent coupon (different pattern)
COUPON_RESP2=$(curl -s -X POST "$API/forms/$FORM_ID/coupons/validate" \
  -H "Content-Type: application/json" -d '{"code":"EXPIRED_COUPON_2024"}')

# A coupon that looks like an SQL injection
COUPON_RESP3=$(curl -s -X POST "$API/forms/$FORM_ID/coupons/validate" \
  -H "Content-Type: application/json" -d '{"code":"\" OR 1=1 --"}')

# All should return the same generic "Invalid or expired coupon" message
assert_body_contains "Non-existent coupon returns generic message" "Invalid or expired coupon" "$COUPON_RESP1"
assert_body_contains "Second non-existent coupon returns same message" "Invalid or expired coupon" "$COUPON_RESP2"
assert_body_contains "SQL-injected coupon returns generic message" "Invalid or expired coupon" "$COUPON_RESP3"

# Ensure responses don't leak whether code exists
assert_body_not_contains "Coupon error doesn't say 'not found'" "not found" "$COUPON_RESP1"
assert_body_not_contains "Coupon error doesn't say 'does not exist'" "does not exist" "$COUPON_RESP1"

# Empty coupon code should return a different but safe error
COUPON_EMPTY_RESP=$(curl -s -X POST "$API/forms/$FORM_ID/coupons/validate" \
  -H "Content-Type: application/json" -d '{"code":""}')

assert_body_contains "Empty coupon returns 'enter a coupon' message" "enter a coupon" "$COUPON_EMPTY_RESP"


# ═══════════════════════════════════════════════════════════════════════════════
# SECTION 8: CSRF / CROSS-ORIGIN TESTS
# Verify behavior with forged Origin and Referer headers.
# ═══════════════════════════════════════════════════════════════════════════════

section "8: CSRF / CROSS-ORIGIN"

PAST_TS=$(past_timestamp 10)

# Submission from evil origin
CSRF_STATUS=$(curl -s -o /dev/null -w '%{http_code}' -X POST "$API/forms/$FORM_ID/submissions" \
  -H "Content-Type: application/json" \
  -H "Origin: https://evil.com" \
  -H "Referer: https://evil.com/phishing-page" \
  -d '{"values":{"field_1":"csrf test"},"_ff_hp":"","_ff_t":"'"$PAST_TS"'"}')

# Note: WordPress REST API public endpoints may accept cross-origin requests.
# The key thing is they don't bypass authentication for admin endpoints.
if [ "$CSRF_STATUS" = "200" ]; then
  warn "Public submission accepted from evil.com origin (check CORS headers)"
else
  echo -e "  ${GREEN}PASS${NC} Public submission with evil origin returned HTTP $CSRF_STATUS"
  ((PASS++))
fi

# Admin endpoint with evil origin (still no auth = should be 401 regardless of origin)
CSRF_ADMIN_STATUS=$(curl -s -o /dev/null -w '%{http_code}' -X POST "$API/forms" \
  -H "Content-Type: application/json" \
  -H "Origin: https://evil.com" \
  -d '{"title":"CSRF Attack"}')

assert_status "Admin endpoint rejects evil origin + no auth" "401" "$CSRF_ADMIN_STATUS"

# Check CORS headers on public submission
CORS_HEADERS=$(curl -s -D - -o /dev/null -X OPTIONS "$API/forms/$FORM_ID/submissions" \
  -H "Origin: https://evil.com" \
  -H "Access-Control-Request-Method: POST" 2>/dev/null)

if echo "$CORS_HEADERS" | grep -qi "access-control-allow-origin: \*"; then
  warn "CORS allows all origins (Access-Control-Allow-Origin: *)"
elif echo "$CORS_HEADERS" | grep -qi "access-control-allow-origin: https://evil.com"; then
  warn "CORS reflects evil.com origin"
else
  echo -e "  ${GREEN}PASS${NC} CORS does not broadly allow evil.com"
  ((PASS++))
fi


# ═══════════════════════════════════════════════════════════════════════════════
# SECTION 9: HEADER INJECTION
# Verify that user-controlled values cannot inject HTTP headers (CRLF).
# ═══════════════════════════════════════════════════════════════════════════════

section "9: HEADER INJECTION"

# CRLF injection in analytics session_id
CRLF_BODY='{"form_id":'"$FORM_ID"',"events":[{"event_type":"impression","session_id":"test\r\nX-Injected: true\r\nSet-Cookie: evil=1"}]}'
CRLF_HEADERS=$(curl -s -D - -X POST "$API/analytics/track" \
  -H "Content-Type: application/json" -d "$CRLF_BODY" 2>/dev/null)

assert_body_not_contains "CRLF: no injected X-Injected header" "X-Injected" "$CRLF_HEADERS"
assert_body_not_contains "CRLF: no injected Set-Cookie header" "Set-Cookie: evil" "$CRLF_HEADERS"

# CRLF injection in submission values
PAST_TS=$(past_timestamp 10)
CRLF_SUB_BODY='{"values":{"field_1":"test\r\nX-Hacked: true"},"_ff_hp":"","_ff_t":"'"$PAST_TS"'"}'
CRLF_SUB_HEADERS=$(curl -s -D - -X POST "$API/forms/$FORM_ID/submissions" \
  -H "Content-Type: application/json" -d "$CRLF_SUB_BODY" 2>/dev/null)

assert_body_not_contains "CRLF: no injected header in submission response" "X-Hacked" "$CRLF_SUB_HEADERS"

# CRLF in draft save
CRLF_DRAFT_BODY='{"values":{"field_1":"test\r\nHTTP/1.1 200 OK\r\nContent-Type: text/html"},"email":"test@test.com"}'
CRLF_DRAFT_HEADERS=$(curl -s -D - -X POST "$API/forms/$FORM_ID/drafts" \
  -H "Content-Type: application/json" -d "$CRLF_DRAFT_BODY" 2>/dev/null)

assert_body_not_contains "CRLF: no response splitting in draft save" "HTTP/1.1 200 OK\r\nContent-Type: text/html" "$CRLF_DRAFT_HEADERS"


# ═══════════════════════════════════════════════════════════════════════════════
# SECTION 10: IP SPOOFING TESTS
# Verify that X-Forwarded-For and other spoofing headers don't grant
# different access or bypass rate limits in unexpected ways.
# ═══════════════════════════════════════════════════════════════════════════════

section "10: IP SPOOFING"

PAST_TS=$(past_timestamp 10)

# Submission with spoofed X-Forwarded-For
SPOOF_STATUS1=$(curl -s -o /dev/null -w '%{http_code}' -X POST "$API/forms/$FORM_ID/submissions" \
  -H "X-Forwarded-For: 1.2.3.4" \
  -H "Content-Type: application/json" \
  -d '{"values":{"field_1":"ip spoof test"},"_ff_hp":"","_ff_t":"'"$PAST_TS"'"}')

assert_status_not "X-Forwarded-For doesn't cause error" "500" "$SPOOF_STATUS1"

# Spoofed X-Real-IP
PAST_TS=$(past_timestamp 10)
SPOOF_STATUS2=$(curl -s -o /dev/null -w '%{http_code}' -X POST "$API/forms/$FORM_ID/submissions" \
  -H "X-Real-IP: 10.0.0.1" \
  -H "Content-Type: application/json" \
  -d '{"values":{"field_1":"ip spoof test 2"},"_ff_hp":"","_ff_t":"'"$PAST_TS"'"}')

assert_status_not "X-Real-IP doesn't cause error" "500" "$SPOOF_STATUS2"

# Admin endpoint still blocked with spoofed internal IP
SPOOF_ADMIN_STATUS=$(curl -s -o /dev/null -w '%{http_code}' \
  -H "X-Forwarded-For: 127.0.0.1" \
  "$API/settings")

assert_status "Spoofed localhost IP doesn't bypass admin auth" "401" "$SPOOF_ADMIN_STATUS"

# Multiple X-Forwarded-For headers
SPOOF_MULTI_STATUS=$(curl -s -o /dev/null -w '%{http_code}' \
  -H "X-Forwarded-For: 1.1.1.1, 2.2.2.2, 127.0.0.1" \
  "$API/settings")

assert_status "Multiple X-Forwarded-For IPs don't bypass admin auth" "401" "$SPOOF_MULTI_STATUS"


# ═══════════════════════════════════════════════════════════════════════════════
# SECTION 11: PATH TRAVERSAL / PARAMETER TAMPERING
# Verify that invalid, malicious, or edge-case parameters are handled safely.
# ═══════════════════════════════════════════════════════════════════════════════

section "11: PATH TRAVERSAL / PARAMETER TAMPERING"

# Negative form_id
assert_status "Negative form_id rejected" "404" \
  "$(curl -s -o /dev/null -w '%{http_code}' "$API/forms/-1/submissions")"

# Zero form_id
assert_status "Zero form_id rejected" "404" \
  "$(curl -s -o /dev/null -w '%{http_code}' "$API/forms/0/submissions")"

# Very large form_id
HUGE_STATUS=$(curl -s -o /dev/null -w '%{http_code}' -X POST "$API/forms/99999999/submissions" \
  -H "Content-Type: application/json" \
  -d '{"values":{"field_1":"test"},"_ff_hp":"","_ff_t":"'"$(past_timestamp 10)"'"}')

assert_status_not "Huge form_id doesn't cause 500" "500" "$HUGE_STATUS"

# String form_id (route regex should reject \d+)
assert_status "String form_id rejected (no matching route)" "404" \
  "$(curl -s -o /dev/null -w '%{http_code}' "$API/forms/abc/submissions")"

# Path traversal in form_id
assert_status "Path traversal in form_id rejected" "404" \
  "$(curl -s -o /dev/null -w '%{http_code}' "$API/forms/../../../wp-config.php")"

# Path traversal in entry endpoints
assert_status "Path traversal in entry_id rejected" "404" \
  "$(curl -s -o /dev/null -w '%{http_code}' "$API/forms/$FORM_ID/entries/../../wp-config.php")"

# Null byte injection in path
assert_status "Null byte in form_id rejected" "404" \
  "$(curl -s -o /dev/null -w '%{http_code}' "$API/forms/1%00/submissions")"

# Extremely long form_id
LONG_ID=$(printf '1%.0s' {1..100})
assert_status "Extremely long form_id handled safely" "404" \
  "$(curl -s -o /dev/null -w '%{http_code}' "$API/forms/$LONG_ID/submissions")"

# Oversized request body
LARGE_VALUE=$(python3 -c "print('A' * 100000)")
OVERSIZE_STATUS=$(curl -s -o /dev/null -w '%{http_code}' --max-time 10 -X POST "$API/forms/$FORM_ID/submissions" \
  -H "Content-Type: application/json" \
  -d '{"values":{"field_1":"'"$LARGE_VALUE"'"},"_ff_hp":"","_ff_t":"'"$(past_timestamp 10)"'"}')

assert_status_not "Oversized request body doesn't cause 500" "500" "$OVERSIZE_STATUS"

# Draft token path traversal
assert_status "Path traversal in draft token rejected" "404" \
  "$(curl -s -o /dev/null -w '%{http_code}' "$API/forms/$FORM_ID/drafts/../../secrets")"

# Special characters in coupon code
SPECIAL_COUPON_STATUS=$(curl -s -o /dev/null -w '%{http_code}' -X POST "$API/forms/$FORM_ID/coupons/validate" \
  -H "Content-Type: application/json" -d '{"code":"<script>alert(1)</script>"}')

assert_status_not "Special chars in coupon code don't cause 500" "500" "$SPECIAL_COUPON_STATUS"

# Negative entry_id in public entries endpoint
PUBLIC_ENTRIES_STATUS=$(curl -s -o /dev/null -w '%{http_code}' \
  "$API/forms/$FORM_ID/entries/public?page=-1&per_page=-10")

assert_status_not "Negative pagination params don't cause 500" "500" "$PUBLIC_ENTRIES_STATUS"

# JSON with unexpected types
PAST_TS=$(past_timestamp 10)
TYPE_BODY='{"values":{"field_1":12345,"field_2":true,"field_3":null,"field_4":["array","value"]},"_ff_hp":"","_ff_t":"'"$PAST_TS"'"}'
TYPE_STATUS=$(curl -s -o /dev/null -w '%{http_code}' -X POST "$API/forms/$FORM_ID/submissions" \
  -H "Content-Type: application/json" -d "$TYPE_BODY")

assert_status_not "Unexpected JSON types don't cause 500" "500" "$TYPE_STATUS"

# Completely empty body
EMPTY_STATUS=$(curl -s -o /dev/null -w '%{http_code}' -X POST "$API/forms/$FORM_ID/submissions" \
  -H "Content-Type: application/json" -d '')

assert_status_not "Empty request body doesn't cause 500" "500" "$EMPTY_STATUS"

# Invalid JSON body
INVALID_JSON_STATUS=$(curl -s -o /dev/null -w '%{http_code}' -X POST "$API/forms/$FORM_ID/submissions" \
  -H "Content-Type: application/json" -d '{invalid json!!!}')

assert_status_not "Invalid JSON body doesn't cause 500" "500" "$INVALID_JSON_STATUS"


# ═══════════════════════════════════════════════════════════════════════════════
# SECTION 12: PUBLIC ENDPOINT ENTRY UPDATE SECURITY
# Verify that public entry update endpoint enforces proper authorization.
# ═══════════════════════════════════════════════════════════════════════════════

section "12: PUBLIC ENTRY UPDATE SECURITY"

# Anonymous user cannot update entries via public endpoint
PUB_UPDATE_STATUS=$(curl -s -o /dev/null -w '%{http_code}' -X PUT \
  "$API/forms/$FORM_ID/entries/1/public" \
  -H "Content-Type: application/json" \
  -d '{"values":{"field_1":"hacked value"}}')

assert_status "Public entry update rejects anonymous user" "403" "$PUB_UPDATE_STATUS"

# Public entry update with non-existent entry
PUB_UPDATE_NONEXIST=$(curl -s -o /dev/null -w '%{http_code}' -X PUT \
  "$API/forms/$FORM_ID/entries/99999/public" \
  -H "Content-Type: application/json" \
  -d '{"values":{"field_1":"hacked"}}')

assert_status "Public entry update rejects non-existent entry" "403" "$PUB_UPDATE_NONEXIST"


# ═══════════════════════════════════════════════════════════════════════════════
# SECTION 13: AUTHENTICATED TESTS (optional)
# These tests require valid WP_NONCE and WP_COOKIE environment variables.
# ═══════════════════════════════════════════════════════════════════════════════

section "13: AUTHENTICATED TESTS"

if [ -n "${WP_NONCE:-}" ] && [ -n "${WP_COOKIE:-}" ]; then
  echo -e "  ${DIM}Running authenticated tests with provided credentials...${NC}"

  # Admin can access settings
  assert_status "Admin can GET /settings" "200" \
    "$(curl -s -o /dev/null -w '%{http_code}' \
      -H "X-WP-Nonce: $WP_NONCE" -b "$WP_COOKIE" "$API/settings")"

  # Admin can list forms
  assert_status "Admin can GET /forms" "200" \
    "$(curl -s -o /dev/null -w '%{http_code}' \
      -H "X-WP-Nonce: $WP_NONCE" -b "$WP_COOKIE" "$API/forms")"

  # Admin can get form counts
  assert_status "Admin can GET /forms/counts" "200" \
    "$(curl -s -o /dev/null -w '%{http_code}' \
      -H "X-WP-Nonce: $WP_NONCE" -b "$WP_COOKIE" "$API/forms/counts")"

  # Admin can list fields
  assert_status "Admin can GET /fields" "200" \
    "$(curl -s -o /dev/null -w '%{http_code}' \
      -H "X-WP-Nonce: $WP_NONCE" -b "$WP_COOKIE" "$API/fields")"

  # Admin can list templates
  assert_status "Admin can GET /templates" "200" \
    "$(curl -s -o /dev/null -w '%{http_code}' \
      -H "X-WP-Nonce: $WP_NONCE" -b "$WP_COOKIE" "$API/templates")"

  # Admin can list entries
  assert_status "Admin can GET /forms/$FORM_ID/entries" "200" \
    "$(curl -s -o /dev/null -w '%{http_code}' \
      -H "X-WP-Nonce: $WP_NONCE" -b "$WP_COOKIE" "$API/forms/$FORM_ID/entries")"

  # Admin can get integrations
  assert_status "Admin can GET /integrations" "200" \
    "$(curl -s -o /dev/null -w '%{http_code}' \
      -H "X-WP-Nonce: $WP_NONCE" -b "$WP_COOKIE" "$API/integrations")"

  # Admin with invalid nonce should be rejected
  assert_status "Invalid nonce rejected for admin endpoint" "403" \
    "$(curl -s -o /dev/null -w '%{http_code}' \
      -H "X-WP-Nonce: invalid_nonce_value" -b "$WP_COOKIE" "$API/settings")"

  # Verify admin endpoint doesn't leak sensitive data in settings response
  SETTINGS_RESP=$(curl -s -H "X-WP-Nonce: $WP_NONCE" -b "$WP_COOKIE" "$API/settings")
  assert_body_not_contains "Settings response doesn't leak raw DB password" "DB_PASSWORD" "$SETTINGS_RESP"

  # Blocked columns test: admin entry update should not allow modifying system columns
  BLOCKED_UPDATE_RESP=$(curl -s -X PUT "$API/forms/$FORM_ID/entries/1" \
    -H "X-WP-Nonce: $WP_NONCE" -b "$WP_COOKIE" \
    -H "Content-Type: application/json" \
    -d '{"ip_address":"1.2.3.4","user_id":999,"payment_status":"completed","transaction_id":"fake_txn"}')
  # If entry exists, the blocked columns should be stripped; check it doesn't succeed in changing them
  if echo "$BLOCKED_UPDATE_RESP" | grep -q "\"ip_address\":\"1.2.3.4\""; then
    echo -e "  ${RED}FAIL${NC} Blocked column 'ip_address' was modified via REST API"
    ((FAIL++))
  else
    echo -e "  ${GREEN}PASS${NC} Blocked columns stripped from entry update"
    ((PASS++))
  fi

else
  echo -e "  ${YELLOW}Skipping authenticated tests${NC}"
  echo -e "  ${DIM}To run: WP_NONCE=\"your-nonce\" WP_COOKIE=\"your-cookie\" ./tests/security/api-security-tests.sh${NC}"
  echo -e "  ${DIM}See script header for instructions on obtaining credentials.${NC}"
  ((WARN++))
fi


# ═══════════════════════════════════════════════════════════════════════════════
# SECTION 14: CONTENT-TYPE ABUSE
# Verify the API handles unexpected Content-Type headers safely.
# ═══════════════════════════════════════════════════════════════════════════════

section "14: CONTENT-TYPE ABUSE"

PAST_TS=$(past_timestamp 10)

# Submit with wrong Content-Type
WRONG_CT_STATUS=$(curl -s -o /dev/null -w '%{http_code}' -X POST "$API/forms/$FORM_ID/submissions" \
  -H "Content-Type: text/plain" \
  -d '{"values":{"field_1":"test"},"_ff_hp":"","_ff_t":"'"$PAST_TS"'"}')

assert_status_not "Wrong Content-Type doesn't cause 500" "500" "$WRONG_CT_STATUS"

# Submit with XML Content-Type (XXE attempt)
XXE_STATUS=$(curl -s -o /dev/null -w '%{http_code}' -X POST "$API/forms/$FORM_ID/submissions" \
  -H "Content-Type: application/xml" \
  -d '<?xml version="1.0"?><!DOCTYPE foo [<!ENTITY xxe SYSTEM "file:///etc/passwd">]><root>&xxe;</root>')

assert_status_not "XML/XXE payload doesn't cause 500" "500" "$XXE_STATUS"

# Submit with no Content-Type
NO_CT_STATUS=$(curl -s -o /dev/null -w '%{http_code}' -X POST "$API/forms/$FORM_ID/submissions" \
  -d '{"values":{"field_1":"test"},"_ff_hp":"","_ff_t":"'"$PAST_TS"'"}')

assert_status_not "No Content-Type doesn't cause 500" "500" "$NO_CT_STATUS"


# ═══════════════════════════════════════════════════════════════════════════════
# SECTION 15: HTTP METHOD TAMPERING
# Verify that endpoints only accept their registered HTTP methods.
# ═══════════════════════════════════════════════════════════════════════════════

section "15: HTTP METHOD TAMPERING"

# DELETE on submissions endpoint (only POST is registered)
assert_status "DELETE on /submissions returns 404 (method not allowed)" "404" \
  "$(curl -s -o /dev/null -w '%{http_code}' -X DELETE "$API/forms/$FORM_ID/submissions")"

# PATCH on forms endpoint (only GET/POST registered at /forms)
assert_status "PATCH on /forms returns 404 (method not allowed)" "404" \
  "$(curl -s -o /dev/null -w '%{http_code}' -X PATCH "$API/forms" \
    -H 'Content-Type: application/json' -d '{"title":"patched"}')"

# GET on analytics/track (only POST is registered)
assert_status "GET on /analytics/track returns 404 (method not allowed)" "404" \
  "$(curl -s -o /dev/null -w '%{http_code}' "$API/analytics/track")"

# PUT on coupon validate (only POST is registered)
assert_status "PUT on /coupons/validate returns 404 (method not allowed)" "404" \
  "$(curl -s -o /dev/null -w '%{http_code}' -X PUT "$API/forms/$FORM_ID/coupons/validate" \
    -H 'Content-Type: application/json' -d '{"code":"test"}')"


# ═══════════════════════════════════════════════════════════════════════════════
# SECTION 16: TOKENIZED ENDPOINT SECURITY
# Verify that draft tokens and public entry update endpoints enforce proper
# access control and cannot be abused with invalid/wrong tokens.
# ═══════════════════════════════════════════════════════════════════════════════

section "16: TOKENIZED ENDPOINT SECURITY"

# Draft token flow
# Create a draft, get the token, then test access patterns
DRAFT_RESPONSE=$(curl -s -X POST "$API/forms/$FORM_ID/drafts" \
  -H "Content-Type: application/json" \
  -d '{"values":{"field_1":"draft test"},"email":"test@example.com"}')

DRAFT_TOKEN=$(echo "$DRAFT_RESPONSE" | python3 -c "import sys,json; d=json.load(sys.stdin); print(d.get('token',''))" 2>/dev/null)

if [ -n "$DRAFT_TOKEN" ] && [ "$DRAFT_TOKEN" != "" ]; then
  # Valid token retrieval
  DRAFT_GET_STATUS=$(curl -s -o /dev/null -w '%{http_code}' "$API/forms/$FORM_ID/drafts/$DRAFT_TOKEN")
  assert_status "Draft retrieval with valid token works" "200" "$DRAFT_GET_STATUS"

  # Invalid token
  DRAFT_BAD_STATUS=$(curl -s -o /dev/null -w '%{http_code}' "$API/forms/$FORM_ID/drafts/invalid-token-12345")
  assert_status_not "Draft retrieval with invalid token fails" "200" "$DRAFT_BAD_STATUS"

  # Token for wrong form
  DRAFT_WRONG_FORM=$(curl -s -o /dev/null -w '%{http_code}' "$API/forms/99999/drafts/$DRAFT_TOKEN")
  assert_status_not "Draft token invalid for different form" "200" "$DRAFT_WRONG_FORM"

  # Delete with wrong token
  DEL_BAD=$(curl -s -o /dev/null -w '%{http_code}' -X DELETE "$API/forms/$FORM_ID/drafts/wrong-token")
  # Should not return 200 with deleted:true
  DEL_BAD_BODY=$(curl -s -X DELETE "$API/forms/$FORM_ID/drafts/wrong-token")
  assert_body_not_contains "Cannot delete draft with wrong token" "\"deleted\":true" "$DEL_BAD_BODY"

  # Clean up
  curl -s -X DELETE "$API/forms/$FORM_ID/drafts/$DRAFT_TOKEN" > /dev/null
else
  warn "Could not create draft (form may not exist) — skipping draft token tests"
fi

# Public entry update without ownership
ENTRY_UPDATE_STATUS=$(curl -s -o /dev/null -w '%{http_code}' -X PUT "$API/forms/$FORM_ID/entries/1/public" \
  -H "Content-Type: application/json" -d '{"values":{"field_1":"hacked"}}')
# Should be rejected (403 forbidden or 400 error)
assert_status_not "Public entry update rejects anonymous" "200" "$ENTRY_UPDATE_STATUS"

# Public entry update with validation bypass attempt
ENTRY_UPDATE_BYPASS=$(curl -s -X PUT "$API/forms/$FORM_ID/entries/1/public" \
  -H "Content-Type: application/json" -d '{"values":{"field_1":"","field_email":"not-an-email"}}')
assert_body_not_contains "Entry update doesn't bypass validation" "\"success\":true" "$ENTRY_UPDATE_BYPASS"


# ═══════════════════════════════════════════════════════════════════════════════
# SECTION 17: MULTIPART FILE UPLOAD SECURITY
# Verify that multipart/file upload submissions handle dangerous files safely.
# ═══════════════════════════════════════════════════════════════════════════════

section "17: MULTIPART FILE UPLOAD SECURITY"

# Build a multipart request with a text file
BOUNDARY="----SecurityTestBoundary"
PAST_TS=$(past_timestamp 10)

# Normal file upload
MULTIPART_BODY="--${BOUNDARY}\r\nContent-Disposition: form-data; name=\"values[field_1]\"\r\n\r\ntest value\r\n--${BOUNDARY}\r\nContent-Disposition: form-data; name=\"_ff_hp\"\r\n\r\n\r\n--${BOUNDARY}\r\nContent-Disposition: form-data; name=\"_ff_t\"\r\n\r\n${PAST_TS}\r\n--${BOUNDARY}\r\nContent-Disposition: form-data; name=\"files[field_2]\"; filename=\"test.txt\"\r\nContent-Type: text/plain\r\n\r\nHello World\r\n--${BOUNDARY}--\r\n"

MULTI_STATUS=$(printf "$MULTIPART_BODY" | curl -s -o /dev/null -w '%{http_code}' -X POST "$API/forms/$FORM_ID/submissions" \
  -H "Content-Type: multipart/form-data; boundary=${BOUNDARY}" \
  --data-binary @-)

assert_status_not "Multipart submission doesn't cause 500" "500" "$MULTI_STATUS"

# Dangerous file extension (.php)
PHP_BODY="--${BOUNDARY}\r\nContent-Disposition: form-data; name=\"values[field_1]\"\r\n\r\ntest\r\n--${BOUNDARY}\r\nContent-Disposition: form-data; name=\"_ff_hp\"\r\n\r\n\r\n--${BOUNDARY}\r\nContent-Disposition: form-data; name=\"_ff_t\"\r\n\r\n${PAST_TS}\r\n--${BOUNDARY}\r\nContent-Disposition: form-data; name=\"files[field_2]\"; filename=\"shell.php\"\r\nContent-Type: application/x-php\r\n\r\n<?php system(\$_GET['cmd']); ?>\r\n--${BOUNDARY}--\r\n"

PHP_STATUS=$(printf "$PHP_BODY" | curl -s -o /dev/null -w '%{http_code}' -X POST "$API/forms/$FORM_ID/submissions" \
  -H "Content-Type: multipart/form-data; boundary=${BOUNDARY}" \
  --data-binary @-)

assert_status_not "PHP file upload doesn't cause 500" "500" "$PHP_STATUS"

# .exe file
EXE_BODY="--${BOUNDARY}\r\nContent-Disposition: form-data; name=\"values[field_1]\"\r\n\r\ntest\r\n--${BOUNDARY}\r\nContent-Disposition: form-data; name=\"_ff_hp\"\r\n\r\n\r\n--${BOUNDARY}\r\nContent-Disposition: form-data; name=\"_ff_t\"\r\n\r\n${PAST_TS}\r\n--${BOUNDARY}\r\nContent-Disposition: form-data; name=\"files[field_2]\"; filename=\"malware.exe\"\r\nContent-Type: application/octet-stream\r\n\r\nMZ FAKE EXE\r\n--${BOUNDARY}--\r\n"

EXE_STATUS=$(printf "$EXE_BODY" | curl -s -o /dev/null -w '%{http_code}' -X POST "$API/forms/$FORM_ID/submissions" \
  -H "Content-Type: multipart/form-data; boundary=${BOUNDARY}" \
  --data-binary @-)

assert_status_not "EXE file upload doesn't cause 500" "500" "$EXE_STATUS"


# ═══════════════════════════════════════════════════════════════════════════════
# SECTION 18: PAYMENT SEQUENCE TESTS
# Verify that payment create/capture sequences enforce proper validation.
# ═══════════════════════════════════════════════════════════════════════════════

section "18: PAYMENT SEQUENCE TESTS"

# PayPal: Try create then capture sequence
CREATE_RESP=$(curl -s -X POST "$API/forms/$FORM_ID/paypal/create-order" \
  -H "Content-Type: application/json" -d '{"entry_id":0}')
ORDER_ID=$(echo "$CREATE_RESP" | python3 -c "import sys,json; d=json.load(sys.stdin); print(d.get('order_id',''))" 2>/dev/null)

if [ -n "$ORDER_ID" ] && [ "$ORDER_ID" != "" ]; then
  # Try capture with wrong form_id
  WRONG_FORM_RESP=$(curl -s -X POST "$API/forms/99999/paypal/capture-order" \
    -H "Content-Type: application/json" -d "{\"order_id\":\"$ORDER_ID\",\"entry_id\":0}")
  assert_body_not_contains "PayPal capture rejects wrong form_id" "\"success\":true" "$WRONG_FORM_RESP"

  # Try capture with wrong entry_id
  WRONG_ENTRY_RESP=$(curl -s -X POST "$API/forms/$FORM_ID/paypal/capture-order" \
    -H "Content-Type: application/json" -d "{\"order_id\":\"$ORDER_ID\",\"entry_id\":999}")
  assert_body_not_contains "PayPal capture rejects wrong entry_id" "\"success\":true" "$WRONG_ENTRY_RESP"
else
  warn "PayPal not configured — skipping sequence tests (this is OK if PayPal isn't set up)"
fi

# Double capture attempt (even without real PayPal)
DOUBLE_RESP=$(curl -s -X POST "$API/forms/$FORM_ID/paypal/capture-order" \
  -H "Content-Type: application/json" -d '{"order_id":"ALREADY-CAPTURED-123","entry_id":0}')
assert_body_not_contains "Double capture rejected" "\"success\":true" "$DOUBLE_RESP"


# ═══════════════════════════════════════════════════════════════════════════════
# SUMMARY
# ═══════════════════════════════════════════════════════════════════════════════

TOTAL=$((PASS + FAIL + WARN))

echo ""
echo ""
echo -e "${BOLD}=======================================${NC}"
echo -e "${BOLD} Security Test Results${NC}"
echo -e "${BOLD}=======================================${NC}"
echo -e " ${GREEN}Passed:   $PASS${NC}"
echo -e " ${RED}Failed:   $FAIL${NC}"
echo -e " ${YELLOW}Warnings: $WARN${NC}"
echo -e " Total:    $TOTAL"
echo -e "${BOLD}=======================================${NC}"
echo ""

if [ "$FAIL" -gt 0 ]; then
  echo -e "${RED}${BOLD}Some security tests FAILED. Review the output above.${NC}"
  exit 1
elif [ "$WARN" -gt 0 ]; then
  echo -e "${YELLOW}${BOLD}All tests passed, but there are warnings to review.${NC}"
  exit 0
else
  echo -e "${GREEN}${BOLD}All security tests passed.${NC}"
  exit 0
fi
