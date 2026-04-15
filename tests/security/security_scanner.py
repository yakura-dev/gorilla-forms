#!/usr/bin/env python3
"""
Yakura Gorilla Forms Security Scanner
Tests REST API endpoints for common vulnerabilities.

Usage:
    python3 tests/security/security_scanner.py
    python3 tests/security/security_scanner.py --url http://localhost:8888 --form-id 1
    python3 tests/security/security_scanner.py --nonce "abc123" --cookie "wordpress_logged_in=xyz"
    python3 tests/security/security_scanner.py --skip-rate-limits --verbose
"""

import urllib.request
import urllib.error
import urllib.parse
import json
import time
import sys
import argparse
import ssl
import re
import io
from typing import Optional, Tuple, Dict, List, Any


# ---------------------------------------------------------------------------
# Terminal colour helpers (ANSI escape codes)
# ---------------------------------------------------------------------------

class Colors:
    """ANSI colour codes for terminal output."""
    RED = "\033[91m"
    YELLOW = "\033[93m"
    BLUE = "\033[94m"
    GREEN = "\033[92m"
    CYAN = "\033[96m"
    MAGENTA = "\033[95m"
    BOLD = "\033[1m"
    DIM = "\033[2m"
    RESET = "\033[0m"

    @staticmethod
    def enabled() -> bool:
        """Return True when stdout is a TTY (colour is safe)."""
        return hasattr(sys.stdout, "isatty") and sys.stdout.isatty()


def _c(color: str, text: str) -> str:
    """Wrap *text* in *color* when the terminal supports it."""
    if Colors.enabled():
        return f"{color}{text}{Colors.RESET}"
    return text


# ---------------------------------------------------------------------------
# Scanner
# ---------------------------------------------------------------------------

class SecurityScanner:
    """Class-based scanner that probes Yakura Gorilla Forms REST API endpoints."""

    # Severity labels & colours
    _SEV_COLORS = {
        "high": Colors.RED,
        "medium": Colors.YELLOW,
        "low": Colors.BLUE,
        "pass": Colors.GREEN,
        "info": Colors.CYAN,
    }
    _SEV_ICONS = {
        "high": "HIGH",
        "medium": "MEDIUM",
        "low": "LOW",
        "pass": "PASS",
        "info": "INFO",
    }

    def __init__(
        self,
        base_url: str,
        form_id: int,
        nonce: Optional[str] = None,
        cookie: Optional[str] = None,
        verbose: bool = False,
        skip_rate_limits: bool = False,
        subscriber_nonce: Optional[str] = None,
        subscriber_cookie: Optional[str] = None,
    ) -> None:
        self.base_url = base_url.rstrip("/")
        self.api = f"{self.base_url}/wp-json/yakura-gorilla-forms/v1"
        self.form_id = form_id
        self.nonce = nonce
        self.cookie = cookie
        self.verbose = verbose
        self.skip_rate_limits = skip_rate_limits
        self.subscriber_nonce = subscriber_nonce
        self.subscriber_cookie = subscriber_cookie
        self._created_form_id: Optional[int] = None
        self.results: Dict[str, List[Dict[str, str]]] = {
            "high": [],
            "medium": [],
            "low": [],
            "pass": [],
            "info": [],
        }
        # Allow self-signed / dev certs
        self._ssl_ctx = ssl.create_default_context()
        self._ssl_ctx.check_hostname = False
        self._ssl_ctx.verify_mode = ssl.CERT_NONE

    # ------------------------------------------------------------------
    # HTTP helpers
    # ------------------------------------------------------------------

    def request(
        self,
        method: str,
        path: str,
        data: Any = None,
        headers: Optional[Dict[str, str]] = None,
        raw_body: Optional[bytes] = None,
        timeout: int = 15,
    ) -> Tuple[int, Optional[dict], Optional[Any]]:
        """Issue an HTTP request and return (status, body_dict, response).

        *path* is relative to ``self.api`` (e.g. ``/settings``).
        *data* is JSON-serialisable and sent as ``application/json``.
        *raw_body* overrides *data* and is sent as-is.
        """
        url = f"{self.api}{path}"
        hdrs: Dict[str, str] = {"Accept": "application/json"}

        # Attach auth when available
        if self.nonce:
            hdrs["X-WP-Nonce"] = self.nonce
        if self.cookie:
            hdrs["Cookie"] = self.cookie

        if headers:
            hdrs.update(headers)

        body_bytes: Optional[bytes] = None
        if raw_body is not None:
            body_bytes = raw_body
        elif data is not None:
            body_bytes = json.dumps(data).encode("utf-8")
            hdrs.setdefault("Content-Type", "application/json")

        req = urllib.request.Request(url, data=body_bytes, headers=hdrs, method=method)

        if self.verbose:
            print(_c(Colors.DIM, f"  -> {method} {url}"))

        try:
            resp = urllib.request.urlopen(req, timeout=timeout, context=self._ssl_ctx)
            status = resp.status
            raw = resp.read().decode("utf-8", errors="replace")
            try:
                body = json.loads(raw)
            except (json.JSONDecodeError, ValueError):
                body = {"_raw": raw}
            return status, body, resp
        except urllib.error.HTTPError as exc:
            status = exc.code
            raw = exc.read().decode("utf-8", errors="replace")
            try:
                body = json.loads(raw)
            except (json.JSONDecodeError, ValueError):
                body = {"_raw": raw}
            return status, body, exc
        except urllib.error.URLError as exc:
            if self.verbose:
                print(_c(Colors.DIM, f"     URLError: {exc.reason}"))
            return 0, None, None
        except Exception as exc:
            if self.verbose:
                print(_c(Colors.DIM, f"     Exception: {exc}"))
            return 0, None, None

    def submit_form(
        self,
        values: Dict[str, str],
        extra: Optional[Dict[str, Any]] = None,
    ) -> Tuple[int, Optional[dict], Optional[Any]]:
        """Submit a form via the public submissions endpoint."""
        payload: Dict[str, Any] = {
            "values": values,
            "_ff_hp": "",
            "_ff_t": str(int((time.time() - 5) * 1000)),
        }
        if extra:
            payload.update(extra)
        return self.request("POST", f"/forms/{self.form_id}/submissions", data=payload)

    # ------------------------------------------------------------------
    # Reporting
    # ------------------------------------------------------------------

    def report(self, severity: str, test_name: str, detail: str = "") -> None:
        """Record a finding and print it immediately."""
        severity = severity.lower()
        entry = {"test": test_name, "detail": detail}
        self.results.setdefault(severity, []).append(entry)

        icon = self._SEV_ICONS.get(severity, "???")
        color = self._SEV_COLORS.get(severity, "")
        tag = _c(color, f"[{icon}]")

        line = f"  {tag} {test_name}"
        if detail and (self.verbose or severity in ("high", "medium")):
            line += _c(Colors.DIM, f"  ({detail})")
        print(line)

    # ------------------------------------------------------------------
    # 1. OWASP A01 -- Broken Access Control
    # ------------------------------------------------------------------

    def test_access_control(self) -> None:
        """Test that admin endpoints reject unauthenticated requests."""
        print(_c(Colors.BOLD, "\n[A01] Broken Access Control"))
        print(_c(Colors.DIM, "  Testing admin endpoints without auth credentials...\n"))

        fid = self.form_id

        admin_endpoints: List[Tuple[str, str]] = [
            ("GET",    "/settings"),
            ("POST",   "/settings"),
            ("GET",    "/forms"),
            ("POST",   "/forms"),
            ("GET",    f"/forms/{fid}"),
            ("PUT",    f"/forms/{fid}"),
            ("DELETE",  f"/forms/{fid}"),
            ("POST",   f"/forms/{fid}/duplicate"),
            ("GET",    "/fields"),
            ("GET",    f"/forms/{fid}/entries"),
            ("GET",    f"/forms/{fid}/entries/1"),
            ("PUT",    f"/forms/{fid}/entries/1"),
            ("DELETE",  f"/forms/{fid}/entries/1"),
            ("GET",    "/templates"),
            ("GET",    f"/forms/{fid}/export"),
            ("POST",   "/forms/import"),
            ("GET",    f"/forms/{fid}/entries/export"),
            ("GET",    "/forms/counts"),
            ("GET",    f"/forms/{fid}/analytics"),
            ("GET",    f"/forms/{fid}/analytics/fields"),
            ("GET",    f"/forms/{fid}/analytics/funnel"),
            ("GET",    "/integrations"),
            ("GET",    f"/forms/{fid}/feeds"),
            ("POST",   f"/forms/{fid}/feeds"),
            ("PUT",    "/feeds/1"),
            ("DELETE",  "/feeds/1"),
            ("POST",   "/settings/smtp/test"),
            ("GET",    f"/forms/{fid}/revisions"),
            ("POST",   f"/forms/{fid}/revisions/1/restore"),
            ("POST",   f"/forms/{fid}/entries/1/refund"),
            ("GET",    f"/forms/{fid}/entries/1/pdf"),
            ("GET",    f"/forms/{fid}/workflow"),
            ("POST",   f"/forms/{fid}/workflow"),
            ("GET",    f"/forms/{fid}/entries/1/workflow"),
            ("POST",   f"/forms/{fid}/entries/1/workflow"),
            ("GET",    "/workflow/queue"),
            ("GET",    "/migration/sources"),
            ("GET",    "/migration/sources/gravity_forms/forms"),
            ("POST",   "/migration/import"),
        ]

        # Strip auth headers for this batch
        saved_nonce = self.nonce
        saved_cookie = self.cookie
        self.nonce = None
        self.cookie = None

        for method, path in admin_endpoints:
            status, body, _ = self.request(method, path)
            if status in (401, 403):
                self.report("pass", f"{method} {path} rejects anonymous")
            elif status == 0:
                self.report("info", f"{method} {path} connection failed", "server may be down")
            else:
                self.report("high", f"{method} {path} accessible without auth", f"Got HTTP {status}")

        self.nonce = saved_nonce
        self.cookie = saved_cookie

    def test_public_endpoints_accessible(self) -> None:
        """Verify that intentionally-public endpoints are reachable."""
        print(_c(Colors.BOLD, "\n[A01] Public Endpoint Availability"))
        print(_c(Colors.DIM, "  Confirming public routes respond correctly...\n"))

        fid = self.form_id

        public_endpoints: List[Tuple[str, str]] = [
            ("POST",   f"/forms/{fid}/submissions"),
            ("POST",   f"/forms/{fid}/drafts"),
            ("POST",   f"/forms/{fid}/coupons/validate"),
            ("POST",   "/analytics/track"),
            ("POST",   "/webhooks/stripe"),
            ("POST",   f"/forms/{fid}/paypal/create-order"),
            ("POST",   f"/forms/{fid}/paypal/capture-order"),
            ("GET",    f"/forms/{fid}/entries/public"),
            ("GET",    f"/forms/{fid}/drafts/nonexistent-token"),
            ("DELETE", f"/forms/{fid}/drafts/nonexistent-token"),
            ("PUT",    f"/forms/{fid}/entries/1/public"),
        ]

        for method, path in public_endpoints:
            status, body, _ = self.request(method, path, data={})
            if status in (0,):
                self.report("info", f"{method} {path} connection failed")
            elif status == 401:
                self.report("medium", f"{method} {path} unexpectedly requires auth", f"HTTP {status}")
            elif status == 403:
                # 403 on public endpoints often means spam/honeypot rejection, not auth
                body_str = json.dumps(body) if body else ""
                if "spam" in body_str or "honeypot" in body_str or "too_fast" in body_str:
                    self.report("pass", f"{method} {path} returned 403 (spam protection)")
                else:
                    self.report("info", f"{method} {path} returned 403 (may be spam check or missing form)")
            else:
                self.report("pass", f"{method} {path} is accessible (HTTP {status})")

    # ------------------------------------------------------------------
    # 2. OWASP A03 -- Injection
    # ------------------------------------------------------------------

    def test_sql_injection(self) -> None:
        """Test SQL injection payloads in form submission values."""
        print(_c(Colors.BOLD, "\n[A03] SQL Injection"))
        print(_c(Colors.DIM, "  Sending SQL injection payloads in field values...\n"))

        payloads = [
            "1' OR '1'='1",
            "1; DROP TABLE wp_posts; --",
            "' UNION SELECT * FROM wp_users --",
            "1' AND SLEEP(5) --",
            "1' AND (SELECT 1 FROM(SELECT COUNT(*),CONCAT(version(),0x3a,FLOOR(RAND(0)*2))x FROM information_schema.tables GROUP BY x)a) --",
            "'; EXEC xp_cmdshell('whoami'); --",
            "1' ORDER BY 100 --",
        ]

        for payload in payloads:
            start = time.time()
            status, body, _ = self.submit_form({"field_1": payload})
            elapsed = time.time() - start

            if status == 500:
                self.report("high", "SQL injection caused server error", payload[:80])
            elif elapsed > 4:
                self.report(
                    "high",
                    "Possible time-based SQL injection",
                    f"Response took {elapsed:.1f}s with payload: {payload[:60]}",
                )
            elif status == 0:
                self.report("info", "Connection failed during SQLi test", payload[:60])
            else:
                self.report("pass", f"SQL injection payload handled safely (HTTP {status})")

    def test_xss_injection(self) -> None:
        """Test XSS payloads are sanitised in responses."""
        print(_c(Colors.BOLD, "\n[A03] Cross-Site Scripting (XSS)"))
        print(_c(Colors.DIM, "  Sending XSS payloads and checking for reflection...\n"))

        payloads = [
            "<script>alert(1)</script>",
            '<img src=x onerror=alert(1)>',
            '"><svg onload=alert(1)>',
            "javascript:alert(1)",
            '<iframe src="javascript:alert(1)">',
            "<body onload=alert(1)>",
            '{{constructor.constructor("alert(1)")()}}',
            "<details open ontoggle=alert(1)>",
            "<math><mtext><table><mglyph><style><!--</style><img src=x onerror=alert(1)>",
        ]

        dangerous_patterns = re.compile(
            r"<script|onerror\s*=|onload\s*=|ontoggle\s*=|javascript:", re.IGNORECASE
        )

        for payload in payloads:
            status, body, _ = self.submit_form({"field_1": payload})
            if body is not None:
                raw = json.dumps(body)
                if dangerous_patterns.search(raw):
                    self.report("high", "XSS payload reflected unsanitised", payload[:80])
                else:
                    self.report("pass", "XSS payload sanitised")
            elif status == 0:
                self.report("info", "Connection failed during XSS test")
            else:
                self.report("pass", f"XSS payload rejected (HTTP {status})")

    def test_command_injection(self) -> None:
        """Test OS command injection in field values."""
        print(_c(Colors.BOLD, "\n[A03] OS Command Injection"))
        print(_c(Colors.DIM, "  Sending command injection payloads...\n"))

        payloads = [
            "$(whoami)",
            "`whoami`",
            "| whoami",
            "; cat /etc/passwd",
            "&& id",
            "|| id",
            "$(cat /etc/shadow)",
            "`id`",
            "$((7*7))",
        ]

        for payload in payloads:
            status, body, _ = self.submit_form({"field_1": payload})
            if body is not None:
                raw = json.dumps(body)
                # Check for signs of command execution output
                indicators = ["root:", "uid=", "/bin/bash", "/bin/sh", "www-data"]
                found = [i for i in indicators if i in raw]
                if found:
                    self.report(
                        "high",
                        "Command injection output detected",
                        f"payload={payload[:40]}, indicators={found}",
                    )
                elif status == 500:
                    self.report("high", "Command injection caused server error", payload[:60])
                else:
                    self.report("pass", "Command injection payload handled safely")
            elif status == 0:
                self.report("info", "Connection failed during command injection test")
            else:
                self.report("pass", f"Command injection rejected (HTTP {status})")

    def test_path_traversal(self) -> None:
        """Test path traversal in file-related inputs."""
        print(_c(Colors.BOLD, "\n[A03] Path Traversal"))
        print(_c(Colors.DIM, "  Sending directory traversal payloads...\n"))

        payloads = [
            "../../../etc/passwd",
            "..\\..\\..\\windows\\system32\\config\\sam",
            "....//....//....//etc/passwd",
            "%2e%2e%2f%2e%2e%2f%2e%2e%2fetc%2fpasswd",
            "..%252f..%252f..%252fetc%252fpasswd",
            "/etc/passwd",
            "file:///etc/passwd",
            "php://filter/convert.base64-encode/resource=../wp-config.php",
        ]

        sensitive_content = ["root:", "daemon:", "[boot loader]", "<?php", "DB_PASSWORD"]

        for payload in payloads:
            status, body, _ = self.submit_form({"field_1": payload})
            if body is not None:
                raw = json.dumps(body)
                found = [s for s in sensitive_content if s in raw]
                if found:
                    self.report(
                        "high",
                        "Path traversal exposed sensitive content",
                        f"payload={payload[:50]}, found={found}",
                    )
                else:
                    self.report("pass", "Path traversal payload handled safely")
            elif status == 0:
                self.report("info", "Connection failed during path traversal test")
            else:
                self.report("pass", f"Path traversal rejected (HTTP {status})")

    # ------------------------------------------------------------------
    # 3. OWASP A04 -- Insecure Design: Rate Limiting
    # ------------------------------------------------------------------

    def test_rate_limiting(self) -> None:
        """Test that public endpoints enforce rate limits."""
        if self.skip_rate_limits:
            print(_c(Colors.BOLD, "\n[A04] Rate Limiting"))
            print(_c(Colors.DIM, "  Skipped (--skip-rate-limits flag set)\n"))
            self.report("info", "Rate limit tests skipped by user flag")
            return

        print(_c(Colors.BOLD, "\n[A04] Rate Limiting"))
        print(_c(Colors.DIM, "  Testing rate limits on public endpoints (this may take a moment)...\n"))

        fid = self.form_id

        rate_limit_cases = [
            {
                "name": "Analytics tracking (30/min)",
                "method": "POST",
                "path": f"/forms/{fid}/analytics/track",  # alias
                "alt_path": "/analytics/track",
                "data": {"form_id": fid, "events": [{"event_type": "impression", "session_id": "scanner-test-" + str(int(time.time()))}]},
                "threshold": 35,
            },
            {
                "name": "Coupon validation (10/min)",
                "method": "POST",
                "path": f"/forms/{fid}/coupons/validate",
                "data": {"code": "TEST_RATE_LIMIT"},
                "threshold": 15,
            },
            {
                "name": "Draft save (10/min)",
                "method": "POST",
                "path": f"/forms/{fid}/drafts",
                "data": {"values": {"field_1": "rate limit test"}},
                "threshold": 15,
            },
        ]

        for case in rate_limit_cases:
            path = case.get("alt_path", case["path"])
            hit_429 = False
            for i in range(case["threshold"]):
                status, _, _ = self.request(case["method"], path, data=case["data"])
                if status == 429:
                    hit_429 = True
                    self.report(
                        "pass",
                        f'{case["name"]} rate-limited after {i + 1} requests',
                    )
                    break
                if status == 0:
                    self.report("info", f'{case["name"]} connection failed at request {i + 1}')
                    hit_429 = True  # skip further
                    break

            if not hit_429:
                self.report(
                    "medium",
                    f'{case["name"]} not rate-limited after {case["threshold"]} requests',
                )

    # ------------------------------------------------------------------
    # 4. OWASP A05 -- Security Misconfiguration
    # ------------------------------------------------------------------

    def test_error_disclosure(self) -> None:
        """Test that error messages do not leak internal info."""
        print(_c(Colors.BOLD, "\n[A05] Error Information Disclosure"))
        print(_c(Colors.DIM, "  Sending malformed requests and inspecting error responses...\n"))

        sensitive_patterns = [
            "/var/www",
            "/home/",
            "wp-content/plugins",
            "Stack trace",
            "wpdb",
            "PHP Fatal",
            "PHP Warning",
            "PHP Notice",
            "mysql_",
            "mysqli_",
            "pg_query",
            "SQLSTATE",
            "wp-config.php",
            "DB_PASSWORD",
            "pdo_",
        ]

        malformed_requests: List[Tuple[str, str, Any]] = [
            ("POST", f"/forms/{self.form_id}/submissions", "NOT JSON"),
            ("POST", f"/forms/{self.form_id}/submissions", {"values": None}),
            ("GET", "/forms/NaN", None),
            ("GET", f"/forms/{self.form_id}/entries/-1", None),
            ("POST", f"/forms/{self.form_id}/coupons/validate", {"code": None}),
            ("POST", "/analytics/track", {"form_id": "abc", "events": [{"event_type": "impression", "session_id": "test"}]}),
        ]

        for method, path, data in malformed_requests:
            if data == "NOT JSON":
                status, body, _ = self.request(
                    method, path, raw_body=b"THIS IS NOT JSON",
                    headers={"Content-Type": "application/json"},
                )
            else:
                status, body, _ = self.request(method, path, data=data)

            if body is not None:
                raw = json.dumps(body)
                leaked = [p for p in sensitive_patterns if p.lower() in raw.lower()]
                if leaked:
                    self.report(
                        "high",
                        f"Error response leaks sensitive info on {method} {path}",
                        f"Found: {leaked}",
                    )
                else:
                    self.report("pass", f"Error response on {method} {path} is safe")
            elif status == 0:
                self.report("info", f"Connection failed on {method} {path}")
            else:
                self.report("pass", f"{method} {path} error response is safe")

    def test_http_headers(self) -> None:
        """Check security headers on API responses."""
        print(_c(Colors.BOLD, "\n[A05] HTTP Security Headers"))
        print(_c(Colors.DIM, "  Inspecting response headers on public endpoint...\n"))

        fid = self.form_id
        status, body, response = self.request("GET", f"/forms/{fid}/entries/public")

        if response is None:
            self.report("info", "Could not connect to check headers")
            return

        # Normalise headers
        if hasattr(response, "headers"):
            hdrs: Dict[str, str] = {}
            # Works with both http.client.HTTPResponse and HTTPError
            for key in response.headers:
                hdrs[key.lower()] = response.headers[key]
        else:
            hdrs = {}

        # X-Content-Type-Options
        if hdrs.get("x-content-type-options", "").lower() == "nosniff":
            self.report("pass", "X-Content-Type-Options: nosniff present")
        else:
            self.report("low", "Missing X-Content-Type-Options: nosniff header")

        # X-Frame-Options
        xfo = hdrs.get("x-frame-options", "").lower()
        if xfo in ("deny", "sameorigin"):
            self.report("pass", f"X-Frame-Options: {xfo} present")
        else:
            self.report("low", "Missing or weak X-Frame-Options header")

        # Content-Type
        ct = hdrs.get("content-type", "")
        if "application/json" in ct:
            self.report("pass", "Content-Type is application/json")
        else:
            self.report("low", "Content-Type is not application/json", ct)

        # Server header disclosure
        server = hdrs.get("server", "")
        if server:
            version_pattern = re.compile(r"(?:Apache|nginx|PHP|IIS)[/ ]\d", re.IGNORECASE)
            if version_pattern.search(server):
                self.report("low", "Server header discloses version info", server)
            else:
                self.report("info", f"Server header present: {server}")
        else:
            self.report("pass", "No Server header disclosed")

        # X-Powered-By
        if "x-powered-by" in hdrs:
            self.report("low", "X-Powered-By header disclosed", hdrs["x-powered-by"])
        else:
            self.report("pass", "No X-Powered-By header disclosed")

    # ------------------------------------------------------------------
    # 5. OWASP A07 -- Authentication Failures / Payment Integrity
    # ------------------------------------------------------------------

    def test_payment_auth(self) -> None:
        """Test that payment endpoints cannot be manipulated."""
        print(_c(Colors.BOLD, "\n[A07] Payment Endpoint Integrity"))
        print(_c(Colors.DIM, "  Testing PayPal and Stripe endpoints with forged data...\n"))

        fid = self.form_id

        # -- Step 1: Try to create a PayPal order --
        create_status, create_body, _ = self.request(
            "POST",
            f"/forms/{fid}/paypal/create-order",
            data={"entry_id": 999999, "amount": "0.01"},
        )
        if create_status == 0:
            self.report("info", "PayPal create-order endpoint unreachable")
        elif create_status == 200 and create_body and create_body.get("order_id"):
            order_id = create_body["order_id"]
            self.report(
                "medium",
                "PayPal create-order succeeded with fabricated entry",
                json.dumps(create_body)[:120],
            )

            # Step 2: If create succeeded, test captures with wrong data
            # Try capturing with wrong form_id
            cap_status, cap_body, _ = self.request(
                "POST",
                f"/forms/999999/paypal/capture-order",
                data={"order_id": order_id, "entry_id": 999999},
            )
            if cap_status in (400, 403, 404, 422):
                self.report("pass", "PayPal capture rejects wrong form_id")
            elif cap_status == 200 and cap_body and cap_body.get("success") is True:
                self.report("high", "PayPal capture accepted wrong form_id!", json.dumps(cap_body)[:120])
            else:
                self.report("info", f"PayPal capture with wrong form_id returned HTTP {cap_status}")

            # Try capturing with wrong entry_id
            cap_status2, cap_body2, _ = self.request(
                "POST",
                f"/forms/{fid}/paypal/capture-order",
                data={"order_id": order_id, "entry_id": 888888},
            )
            if cap_status2 in (400, 403, 404, 422):
                self.report("pass", "PayPal capture rejects wrong entry_id")
            elif cap_status2 == 200 and cap_body2 and cap_body2.get("success") is True:
                self.report("high", "PayPal capture accepted wrong entry_id!", json.dumps(cap_body2)[:120])
            else:
                self.report("info", f"PayPal capture with wrong entry_id returned HTTP {cap_status2}")

            # Try capturing with correct data
            cap_status3, cap_body3, _ = self.request(
                "POST",
                f"/forms/{fid}/paypal/capture-order",
                data={"order_id": order_id, "entry_id": 999999},
            )
            if cap_status3 == 200:
                self.report("info", f"PayPal capture with correct data returned HTTP {cap_status3}")
            else:
                self.report("info", f"PayPal capture with correct data returned HTTP {cap_status3}")

            # Try replay (capturing again)
            cap_status4, cap_body4, _ = self.request(
                "POST",
                f"/forms/{fid}/paypal/capture-order",
                data={"order_id": order_id, "entry_id": 999999},
            )
            if cap_status4 in (400, 403, 404, 422):
                self.report("pass", "PayPal capture rejects replay attempt")
            elif cap_status4 == 200 and cap_body4 and cap_body4.get("success") is True:
                self.report("high", "PayPal capture accepted replay!", json.dumps(cap_body4)[:120])
            else:
                self.report("info", f"PayPal capture replay returned HTTP {cap_status4}")
        else:
            self.report("pass", f"PayPal create-order rejects fabricated data (HTTP {create_status})")

        # -- Step 3: Test transient validation regardless of PayPal config --
        # Capture with no prior create
        status, body, _ = self.request(
            "POST",
            f"/forms/{fid}/paypal/capture-order",
            data={"order_id": "FAKE-ORDER-123", "entry_id": 1},
        )
        if status == 0:
            self.report("info", "PayPal capture endpoint unreachable")
        elif body and "paypal_order_unknown" in json.dumps(body):
            self.report("pass", "PayPal rejects unknown order_id (no prior create)")
        elif body and any(k in json.dumps(body) for k in ("not_configured", "invalid_entry", "missing_order", "error")):
            self.report("pass", f"PayPal capture rejects fake order (HTTP {status})")
        elif status in (400, 403, 404, 422, 500):
            self.report("pass", f"PayPal capture rejects fake order (HTTP {status})")
        elif status == 200 and body and body.get("success") is True:
            self.report("high", "PayPal capture accepted fake order_id!", json.dumps(body)[:120])
        else:
            self.report("info", f"PayPal capture returned HTTP {status}")

        # Capture with empty order_id
        status_empty, body_empty, _ = self.request(
            "POST",
            f"/forms/{fid}/paypal/capture-order",
            data={"order_id": "", "entry_id": 1},
        )
        if status_empty in (400, 403, 404, 422):
            self.report("pass", "PayPal capture rejects empty order_id")
        elif status_empty == 200 and body_empty and body_empty.get("success") is True:
            self.report("high", "PayPal capture accepted empty order_id!", json.dumps(body_empty)[:120])
        elif status_empty == 0:
            pass  # already reported
        else:
            self.report("info", f"PayPal capture with empty order_id returned HTTP {status_empty}")

        # -- Stripe webhook with invalid signature --
        fake_stripe_event = {
            "type": "payment_intent.succeeded",
            "data": {"object": {"id": "pi_fake_12345", "amount": 100}},
        }
        status, body, _ = self.request(
            "POST",
            "/webhooks/stripe",
            data=fake_stripe_event,
            headers={"stripe-signature": "t=1234567890,v1=invalidhash"},
        )
        if status == 0:
            self.report("info", "Stripe webhook endpoint unreachable")
        elif status in (400, 401, 403):
            self.report("pass", f"Stripe webhook rejects invalid signature (HTTP {status})")
        elif status == 200:
            self.report("high", "Stripe webhook accepted invalid signature!", json.dumps(body)[:120])
        else:
            self.report("info", f"Stripe webhook returned HTTP {status}")

        # -- Stripe webhook with valid-looking but wrong signature --
        import hashlib
        import hmac
        payload_str = json.dumps(fake_stripe_event)
        timestamp = str(int(time.time()))
        fake_sig = hmac.new(b"wrong_secret_key", f"{timestamp}.{payload_str}".encode(), hashlib.sha256).hexdigest()
        status_ws, body_ws, _ = self.request(
            "POST",
            "/webhooks/stripe",
            data=fake_stripe_event,
            headers={"stripe-signature": f"t={timestamp},v1={fake_sig}"},
        )
        if status_ws in (400, 401, 403):
            self.report("pass", "Stripe webhook rejects valid-format but wrong signature")
        elif status_ws == 200:
            self.report("high", "Stripe webhook accepted wrong signature!", json.dumps(body_ws)[:120])
        elif status_ws == 0:
            pass  # already reported
        else:
            self.report("info", f"Stripe webhook (wrong sig) returned HTTP {status_ws}")

        # -- Stripe webhook with no signature --
        status2, body2, _ = self.request(
            "POST",
            "/webhooks/stripe",
            data=fake_stripe_event,
        )
        if status2 == 200:
            self.report("high", "Stripe webhook accepted request with no signature!")
        elif status2 in (400, 401, 403):
            self.report("pass", "Stripe webhook rejects missing signature")
        elif status2 == 0:
            pass  # already reported
        else:
            self.report("info", f"Stripe webhook (no sig) returned HTTP {status2}")

        # -- Stripe webhook with empty payload --
        status_ep, body_ep, _ = self.request(
            "POST",
            "/webhooks/stripe",
            raw_body=b"",
            headers={"Content-Type": "application/json", "stripe-signature": "t=1234567890,v1=invalidhash"},
        )
        if status_ep in (400, 401, 403):
            self.report("pass", "Stripe webhook rejects empty payload")
        elif status_ep == 200:
            self.report("high", "Stripe webhook accepted empty payload!")
        elif status_ep == 0:
            pass
        else:
            self.report("info", f"Stripe webhook (empty payload) returned HTTP {status_ep}")

    # ------------------------------------------------------------------
    # 6. OWASP A08 -- Data Integrity / Enumeration
    # ------------------------------------------------------------------

    def test_coupon_enumeration(self) -> None:
        """Test that coupon validation does not reveal coupon existence."""
        print(_c(Colors.BOLD, "\n[A08] Coupon Enumeration"))
        print(_c(Colors.DIM, "  Checking error messages for information leakage...\n"))

        fid = self.form_id
        codes = ["NONEXISTENT1", "NONEXISTENT2", "AAAA", "ZZZZ9999", "admin"]
        messages: set = set()
        statuses: set = set()

        for code in codes:
            status, body, _ = self.request(
                "POST", f"/forms/{fid}/coupons/validate", data={"code": code}
            )
            statuses.add(status)
            if body and isinstance(body, dict):
                msg = body.get("message", body.get("_raw", ""))
                if msg:
                    messages.add(msg)

        if 0 in statuses and len(statuses) == 1:
            self.report("info", "Coupon endpoint unreachable, skipping enumeration check")
        elif len(messages) <= 1:
            self.report("pass", "Coupon errors are generic (no enumeration)")
        else:
            self.report(
                "medium",
                "Coupon errors differ (possible enumeration vector)",
                f"Distinct messages: {messages}",
            )

        if len(statuses - {0}) > 1:
            self.report(
                "medium",
                "Coupon validation returns different status codes per input",
                f"Status codes: {statuses}",
            )
        elif statuses - {0}:
            self.report("pass", "Coupon validation returns consistent status code")

    def test_idor(self) -> None:
        """Test insecure direct object references on entries."""
        print(_c(Colors.BOLD, "\n[A08] Insecure Direct Object Reference (IDOR)"))
        print(_c(Colors.DIM, "  Attempting to access other forms' entries without auth...\n"))

        # Save and clear auth
        saved_nonce = self.nonce
        saved_cookie = self.cookie
        self.nonce = None
        self.cookie = None

        # Try accessing entries on several form IDs
        for other_form_id in [1, 2, 3, 99]:
            status, body, _ = self.request("GET", f"/forms/{other_form_id}/entries")
            if status == 200 and body and isinstance(body, list) and len(body) > 0:
                self.report(
                    "high",
                    f"Entries for form {other_form_id} accessible without auth",
                    f"Returned {len(body)} entries",
                )
            elif status in (401, 403):
                self.report("pass", f"Entries for form {other_form_id} require auth")
            elif status == 0:
                self.report("info", f"Connection failed for form {other_form_id} entries")
            else:
                self.report("pass", f"Entries for form {other_form_id} returned HTTP {status}")

        # Try accessing a specific entry
        status, body, _ = self.request("GET", f"/forms/{self.form_id}/entries/1")
        if status == 200 and body and isinstance(body, dict) and "fields" in body:
            self.report("high", "Individual entry accessible without auth")
        elif status in (401, 403):
            self.report("pass", "Individual entry access requires auth")
        elif status == 0:
            pass
        else:
            self.report("pass", f"Individual entry returned HTTP {status}")

        self.nonce = saved_nonce
        self.cookie = saved_cookie

    # ------------------------------------------------------------------
    # 7. Fuzzing / Boundary Tests
    # ------------------------------------------------------------------

    def test_boundary_values(self) -> None:
        """Test boundary and edge-case values in parameters."""
        print(_c(Colors.BOLD, "\n[FUZZ] Boundary Value Testing"))
        print(_c(Colors.DIM, "  Sending edge-case inputs to various endpoints...\n"))

        # Negative form IDs
        status, _, _ = self.request("GET", "/forms/-1")
        if status == 500:
            self.report("medium", "Negative form ID caused server error")
        else:
            self.report("pass", f"Negative form ID handled (HTTP {status})")

        # Zero form ID
        status, _, _ = self.request("GET", "/forms/0")
        if status == 500:
            self.report("medium", "Zero form ID caused server error")
        else:
            self.report("pass", f"Zero form ID handled (HTTP {status})")

        # Huge form ID
        status, _, _ = self.request("GET", "/forms/999999999999")
        if status == 500:
            self.report("medium", "Huge form ID caused server error")
        else:
            self.report("pass", f"Huge form ID handled (HTTP {status})")

        # Very large integer overflow attempt
        status, _, _ = self.request("GET", "/forms/99999999999999999999999")
        if status == 500:
            self.report("medium", "Integer overflow form ID caused server error")
        else:
            self.report("pass", f"Integer overflow form ID handled (HTTP {status})")

        # Empty body on submission
        status, _, _ = self.request(
            "POST",
            f"/forms/{self.form_id}/submissions",
            raw_body=b"",
            headers={"Content-Type": "application/json"},
        )
        if status == 500:
            self.report("medium", "Empty body submission caused server error")
        else:
            self.report("pass", f"Empty body submission handled (HTTP {status})")

        # Null bytes in field values
        status, body, _ = self.submit_form({"field_1": "test\x00injected"})
        if status == 500:
            self.report("medium", "Null byte in field value caused server error")
        elif body is not None and "injected" in json.dumps(body) and "\x00" in json.dumps(body):
            self.report("medium", "Null byte passed through unsanitised")
        else:
            self.report("pass", "Null byte in field value handled safely")

        # Very long string (100KB)
        status, _, _ = self.submit_form({"field_1": "A" * 100000})
        if status == 500:
            self.report("medium", "100KB string caused server error")
        elif status == 413:
            self.report("pass", "100KB string rejected with 413 Payload Too Large")
        else:
            self.report("pass", f"100KB string handled (HTTP {status})")

        # Unicode edge cases
        status, _, _ = self.submit_form({"field_1": "\U0001f480" * 1000})
        if status == 500:
            self.report("medium", "Unicode skulls caused server error")
        else:
            self.report("pass", f"Unicode stress test handled (HTTP {status})")

        # Mixed unicode with direction overrides
        status, _, _ = self.submit_form(
            {"field_1": "\u202eGNIKCAH\u202c normal text \u200b\u200b"}
        )
        if status == 500:
            self.report("medium", "Unicode direction override caused server error")
        else:
            self.report("pass", "Unicode direction override handled safely")

        # Deeply nested JSON
        nested: Any = "value"
        for _ in range(50):
            nested = {"nested": nested}
        status, _, _ = self.request(
            "POST",
            f"/forms/{self.form_id}/submissions",
            data={"values": {"field_1": nested}},
        )
        if status == 500:
            self.report("medium", "Deeply nested JSON caused server error")
        else:
            self.report("pass", f"Deeply nested JSON handled (HTTP {status})")

        # Array where string expected
        status, _, _ = self.submit_form({"field_1": [1, 2, 3]})  # type: ignore[dict-item]
        if status == 500:
            self.report("medium", "Array in string field caused server error")
        else:
            self.report("pass", f"Array in string field handled (HTTP {status})")

        # Boolean / numeric types
        status, _, _ = self.submit_form({"field_1": True})  # type: ignore[dict-item]
        if status == 500:
            self.report("medium", "Boolean in string field caused server error")
        else:
            self.report("pass", f"Boolean in string field handled (HTTP {status})")

    # ------------------------------------------------------------------
    # 8. Information Disclosure
    # ------------------------------------------------------------------

    def test_info_disclosure(self) -> None:
        """Test that endpoints do not leak sensitive information."""
        print(_c(Colors.BOLD, "\n[INFO] Information Disclosure"))
        print(_c(Colors.DIM, "  Checking for data leakage on public endpoints...\n"))

        fid = self.form_id

        # Check public entries do not return non-whitelisted fields
        status, body, _ = self.request("GET", f"/forms/{fid}/entries/public")
        if status == 200 and body and body.get("items"):
            sensitive_fields = ["email", "password", "ip_address", "user_agent", "ip"]
            for entry in body["items"][:5]:
                if isinstance(entry, dict):
                    leaked = [f for f in sensitive_fields if f in entry]
                    if leaked:
                        self.report(
                            "medium",
                            "Public entries contain potentially sensitive fields",
                            f"Fields: {leaked}",
                        )
                        break
            else:
                self.report("pass", "Public entries do not expose sensitive fields")
        elif status == 0:
            self.report("info", "Public entries endpoint unreachable")
        else:
            self.report("pass", f"Public entries returned HTTP {status}")

        # WordPress debug info via REST
        debug_paths = [
            "/wp-json/wp/v2/users",
            "/wp-json/wp/v2/settings",
            "/wp-json",
        ]
        for dpath in debug_paths:
            url = f"{self.base_url}{dpath}"
            try:
                req = urllib.request.Request(url, headers={"Accept": "application/json"})
                resp = urllib.request.urlopen(req, timeout=10, context=self._ssl_ctx)
                raw = resp.read().decode("utf-8", errors="replace")
                if dpath == "/wp-json/wp/v2/users" and resp.status == 200:
                    try:
                        users = json.loads(raw)
                        if isinstance(users, list) and len(users) > 0:
                            self.report(
                                "low",
                                "WordPress user enumeration via REST API is open",
                                f"Found {len(users)} user(s)",
                            )
                        else:
                            self.report("pass", "User endpoint returned empty list")
                    except (json.JSONDecodeError, ValueError):
                        self.report("pass", "User endpoint returned non-JSON")
                elif dpath == "/wp-json/wp/v2/settings" and resp.status == 200:
                    self.report("medium", "WordPress settings endpoint is publicly accessible")
                elif dpath == "/wp-json" and resp.status == 200:
                    self.report("info", "WP REST API discovery endpoint is available")
            except urllib.error.HTTPError as exc:
                if dpath == "/wp-json/wp/v2/users" and exc.code in (401, 403):
                    self.report("pass", "User enumeration via REST is restricted")
                elif dpath == "/wp-json/wp/v2/settings" and exc.code in (401, 403):
                    self.report("pass", "Settings endpoint requires auth")
            except Exception:
                self.report("info", f"Could not reach {dpath}")

        # Check error responses don't contain file paths
        status, body, _ = self.request("GET", "/forms/INVALID_ID_XYZ")
        if body:
            raw = json.dumps(body)
            path_patterns = [
                r"/var/www",
                r"/home/\w+",
                r"C:\\",
                r"wp-content/plugins/yakura-gorilla-forms/",
                r"\.php on line \d+",
            ]
            for pat in path_patterns:
                if re.search(pat, raw, re.IGNORECASE):
                    self.report(
                        "medium",
                        "Error response reveals file system path",
                        f"Pattern: {pat}",
                    )
                    break
            else:
                self.report("pass", "Error responses do not reveal file paths")

    # ------------------------------------------------------------------
    # 9. CSRF / Nonce Validation (authenticated only)
    # ------------------------------------------------------------------

    def test_csrf_nonce(self) -> None:
        """When auth credentials are provided, verify nonce enforcement."""
        if not self.nonce or not self.cookie:
            print(_c(Colors.BOLD, "\n[A07] CSRF / Nonce Validation"))
            print(_c(Colors.DIM, "  Skipped (requires --nonce and --cookie flags)\n"))
            self.report("info", "CSRF/nonce tests skipped (no auth credentials)")
            return

        print(_c(Colors.BOLD, "\n[A07] CSRF / Nonce Validation"))
        print(_c(Colors.DIM, "  Testing endpoints reject requests with invalid nonce...\n"))

        fid = self.form_id

        # Save valid nonce and use an invalid one
        valid_nonce = self.nonce
        self.nonce = "INVALID_NONCE_12345"

        write_endpoints: List[Tuple[str, str, Any]] = [
            ("POST", "/settings", {"some_setting": "value"}),
            ("POST", "/forms", {"title": "CSRF Test Form"}),
            ("PUT", f"/forms/{fid}", {"title": "CSRF Modified"}),
            ("DELETE", f"/forms/{fid}", None),
        ]

        for method, path, data in write_endpoints:
            status, body, _ = self.request(method, path, data=data)
            if status in (401, 403):
                self.report("pass", f"{method} {path} rejects invalid nonce")
            elif status == 200:
                self.report("high", f"{method} {path} accepted invalid nonce!", "CSRF vulnerability")
            else:
                self.report("info", f"{method} {path} returned HTTP {status} with bad nonce")

        self.nonce = valid_nonce

    # ------------------------------------------------------------------
    # 10. Anti-Spam / Honeypot
    # ------------------------------------------------------------------

    def test_anti_spam(self) -> None:
        """Test honeypot and timing-based anti-spam measures."""
        print(_c(Colors.BOLD, "\n[SPAM] Anti-Spam Measures"))
        print(_c(Colors.DIM, "  Testing honeypot and timing protections...\n"))

        fid = self.form_id

        # Honeypot field filled in (should be rejected)
        payload = {
            "values": {"field_1": "Legit input"},
            "_ff_hp": "I am a bot filling hidden fields",
            "_ff_t": str(int((time.time() - 5) * 1000)),
        }
        status, body, _ = self.request("POST", f"/forms/{fid}/submissions", data=payload)
        if status == 0:
            self.report("info", "Connection failed for honeypot test")
        elif status in (400, 403, 422):
            self.report("pass", "Honeypot rejection works (bot-filled hidden field rejected)")
        elif status == 200:
            self.report("medium", "Honeypot field was ignored -- bot submission accepted")
        else:
            self.report("info", f"Honeypot test returned HTTP {status}")

        # Instant submission (timing check -- bots submit too fast)
        payload_fast = {
            "values": {"field_1": "Speed test"},
            "_ff_hp": "",
            "_ff_t": str(int(time.time())),  # submitted "just now" (0 seconds)
        }
        status, body, _ = self.request("POST", f"/forms/{fid}/submissions", data=payload_fast)
        if status in (400, 403, 422):
            self.report("pass", "Timing check rejects instant submission")
        elif status == 200:
            self.report("low", "Instant submission accepted (no timing protection)")
        elif status == 0:
            self.report("info", "Connection failed for timing test")
        else:
            self.report("info", f"Timing test returned HTTP {status}")

        # Missing anti-spam fields entirely
        payload_bare = {"values": {"field_1": "No anti-spam fields"}}
        status, body, _ = self.request("POST", f"/forms/{fid}/submissions", data=payload_bare)
        if status in (400, 403, 422):
            self.report("pass", "Submission without anti-spam fields is rejected")
        elif status == 200:
            self.report("medium", "Submission accepted without any anti-spam fields")
        elif status == 0:
            self.report("info", "Connection failed for bare submission test")
        else:
            self.report("info", f"Bare submission returned HTTP {status}")

    # ------------------------------------------------------------------
    # 11. Tokenized Flow Coverage
    # ------------------------------------------------------------------

    def test_tokenized_flows(self) -> None:
        """Test draft token and public entry update flows."""
        print(_c(Colors.BOLD, "\n[TOKEN] Tokenized Flow Coverage"))
        print(_c(Colors.DIM, "  Testing draft tokens and public entry updates...\n"))

        fid = self.form_id

        # Step 1: Create a draft via POST, get back a token
        draft_data = {
            "values": {"field_1": "draft test value"},
            "_ff_hp": "",
            "_ff_t": str(int((time.time() - 10) * 1000)),
        }
        status, body, _ = self.request("POST", f"/forms/{fid}/drafts", data=draft_data)
        if status == 0:
            self.report("info", "Draft endpoint unreachable, skipping tokenized flow tests")
            return

        token = None
        if status == 200 and body and isinstance(body, dict):
            token = body.get("token") or body.get("draft_token")
            if token:
                self.report("pass", "Draft created successfully, got token")
            else:
                self.report("info", f"Draft created but no token in response (keys: {list(body.keys())})")
        else:
            self.report("info", f"Draft creation returned HTTP {status}")

        if token:
            # Step 2: Retrieve draft with correct token (should work)
            status_get, body_get, _ = self.request("GET", f"/forms/{fid}/drafts/{token}")
            if status_get == 200:
                self.report("pass", "Draft retrieval with correct token works")
            else:
                self.report("info", f"Draft retrieval with correct token returned HTTP {status_get}")

            # Step 3: Retrieve draft with wrong token (should fail)
            status_wrong, body_wrong, _ = self.request("GET", f"/forms/{fid}/drafts/wrong-token-12345")
            if status_wrong in (400, 403, 404):
                self.report("pass", "Draft retrieval with wrong token rejected")
            elif status_wrong == 200:
                self.report("high", "Draft retrieval accepted wrong token!")
            else:
                self.report("info", f"Draft retrieval with wrong token returned HTTP {status_wrong}")

            # Step 4: Delete draft with wrong token (should fail)
            status_del, body_del, _ = self.request("DELETE", f"/forms/{fid}/drafts/wrong-token-12345")
            if status_del in (400, 403, 404):
                self.report("pass", "Draft deletion with wrong token rejected")
            elif status_del == 200:
                self.report("high", "Draft deletion accepted wrong token!")
            else:
                self.report("info", f"Draft deletion with wrong token returned HTTP {status_del}")
        else:
            self.report("info", "Skipping token validation tests (no token obtained)")

        # Step 5: Public entry update without ownership (should get 403)
        update_data = {"values": {"field_1": "hijacked"}}
        status_pub, body_pub, _ = self.request("PUT", f"/forms/{fid}/entries/1/public", data=update_data)
        if status_pub in (401, 403):
            self.report("pass", "Public entry update without ownership rejected")
        elif status_pub == 200:
            self.report("high", "Public entry update accepted without ownership!")
        elif status_pub == 0:
            self.report("info", "Public entry update endpoint unreachable")
        else:
            self.report("info", f"Public entry update returned HTTP {status_pub}")

        # Step 6: Public entry update with validation bypass (invalid data)
        bypass_data = {"values": {"field_1": ""}, "_ff_hp": "bot", "_ff_t": "0"}
        status_byp, body_byp, _ = self.request("PUT", f"/forms/{fid}/entries/1/public", data=bypass_data)
        if status_byp in (400, 403, 422):
            self.report("pass", "Public entry update rejects invalid data")
        elif status_byp == 200:
            self.report("medium", "Public entry update accepted invalid/bypass data")
        elif status_byp == 0:
            pass  # already reported
        else:
            self.report("info", f"Public entry update with bypass data returned HTTP {status_byp}")

    # ------------------------------------------------------------------
    # 12. Low-Privilege User Access Testing
    # ------------------------------------------------------------------

    def test_low_privilege_access(self) -> None:
        """Test that subscriber-level users cannot access admin endpoints."""
        if not self.subscriber_nonce or not self.subscriber_cookie:
            print(_c(Colors.BOLD, "\n[PRIV] Low-Privilege Access Testing"))
            print(_c(Colors.DIM, "  Skipped (requires --subscriber-nonce and --subscriber-cookie flags)\n"))
            self.report(
                "info",
                "Low-privilege tests skipped (provide --subscriber-nonce and --subscriber-cookie for a WP subscriber account)",
            )
            return

        print(_c(Colors.BOLD, "\n[PRIV] Low-Privilege Access Testing"))
        print(_c(Colors.DIM, "  Testing admin endpoints with subscriber credentials...\n"))

        fid = self.form_id

        # Temporarily swap credentials to subscriber
        saved_nonce = self.nonce
        saved_cookie = self.cookie
        self.nonce = self.subscriber_nonce
        self.cookie = self.subscriber_cookie

        admin_only_endpoints: List[Tuple[str, str, Any]] = [
            ("GET",    "/settings", None),
            ("POST",   "/settings", {"some_setting": "value"}),
            ("GET",    "/forms", None),
            ("POST",   "/forms", {"title": "Subscriber Test Form"}),
            ("GET",    f"/forms/{fid}", None),
            ("PUT",    f"/forms/{fid}", {"title": "Subscriber Modified"}),
            ("DELETE", f"/forms/{fid}", None),
            ("POST",   f"/forms/{fid}/duplicate", None),
            ("GET",    f"/forms/{fid}/entries", None),
            ("GET",    f"/forms/{fid}/entries/1", None),
            ("PUT",    f"/forms/{fid}/entries/1", {"values": {"field_1": "modified"}}),
            ("DELETE", f"/forms/{fid}/entries/1", None),
            ("GET",    f"/forms/{fid}/export", None),
            ("POST",   "/forms/import", {"data": "test"}),
            ("GET",    f"/forms/{fid}/entries/export", None),
            ("GET",    "/templates", None),
            ("GET",    "/integrations", None),
            ("GET",    f"/forms/{fid}/feeds", None),
            ("POST",   f"/forms/{fid}/feeds", {"type": "email"}),
        ]

        for method, path, data in admin_only_endpoints:
            status, body, _ = self.request(method, path, data=data)
            if status in (401, 403):
                self.report("pass", f"Subscriber denied: {method} {path}")
            elif status == 200:
                self.report("high", f"Subscriber accessed admin endpoint: {method} {path}", f"HTTP {status}")
            elif status == 0:
                self.report("info", f"Connection failed for {method} {path}")
            else:
                self.report("info", f"Subscriber {method} {path} returned HTTP {status}")

        # Test workflow routes for subscriber
        workflow_endpoints: List[Tuple[str, str, Any]] = [
            ("GET",  f"/forms/{fid}/workflow", None),
            ("POST", f"/forms/{fid}/workflow", {"steps": []}),
            ("GET",  "/workflow/queue", None),
        ]

        for method, path, data in workflow_endpoints:
            status, body, _ = self.request(method, path, data=data)
            if status in (401, 403):
                self.report("pass", f"Subscriber denied workflow: {method} {path}")
            elif status == 200:
                self.report("high", f"Subscriber accessed workflow: {method} {path}", f"HTTP {status}")
            elif status == 0:
                self.report("info", f"Connection failed for workflow {method} {path}")
            else:
                self.report("info", f"Subscriber workflow {method} {path} returned HTTP {status}")

        # Restore original credentials
        self.nonce = saved_nonce
        self.cookie = saved_cookie

    # ------------------------------------------------------------------
    # 13. Multipart / File Upload Testing
    # ------------------------------------------------------------------

    def _build_multipart(self, fields: dict, files: dict) -> Tuple[bytes, str]:
        """Build a multipart/form-data body."""
        boundary = "----SecurityScannerBoundary"
        parts = []
        for key, value in fields.items():
            parts.append(f"--{boundary}\r\nContent-Disposition: form-data; name=\"{key}\"\r\n\r\n{value}")
        for key, (filename, content, content_type) in files.items():
            parts.append(
                f"--{boundary}\r\nContent-Disposition: form-data; name=\"{key}\"; filename=\"{filename}\"\r\n"
                f"Content-Type: {content_type}\r\n\r\n{content}"
            )
        parts.append(f"--{boundary}--\r\n")
        body = "\r\n".join(parts).encode("utf-8")
        return body, f"multipart/form-data; boundary={boundary}"

    def test_multipart_submission(self) -> None:
        """Test multipart/form-data file upload handling."""
        print(_c(Colors.BOLD, "\n[UPLOAD] Multipart / File Upload Testing"))
        print(_c(Colors.DIM, "  Testing file upload via multipart/form-data...\n"))

        fid = self.form_id

        # Test 1: Normal text file upload
        body, ct = self._build_multipart(
            fields={
                "values[field_1]": "test value",
                "_ff_hp": "",
                "_ff_t": str(int((time.time() - 10) * 1000)),
            },
            files={
                "files[field_2]": ("test.txt", "file content here", "text/plain"),
            },
        )
        status, resp, _ = self.request(
            "POST", f"/forms/{fid}/submissions",
            raw_body=body, headers={"Content-Type": ct},
        )
        if status == 500:
            self.report("medium", "Multipart text file upload caused server error (HTTP 500)")
        elif status == 0:
            self.report("info", "Connection failed for multipart upload test")
        else:
            self.report("pass", f"Multipart text file upload handled (HTTP {status})")

        # Test 2: Dangerous extension (.php)
        body_php, ct_php = self._build_multipart(
            fields={
                "values[field_1]": "test",
                "_ff_hp": "",
                "_ff_t": str(int((time.time() - 10) * 1000)),
            },
            files={
                "files[field_2]": ("malware.php", "<?php system($_GET['cmd']); ?>", "application/x-php"),
            },
        )
        status_php, resp_php, _ = self.request(
            "POST", f"/forms/{fid}/submissions",
            raw_body=body_php, headers={"Content-Type": ct_php},
        )
        if status_php == 200 and resp_php and isinstance(resp_php, dict):
            resp_str = json.dumps(resp_php)
            if "malware.php" in resp_str:
                self.report("high", "PHP file upload was accepted!", resp_str[:120])
            else:
                self.report("info", f"Multipart .php upload returned 200 but filename not in response")
        elif status_php in (400, 403, 415, 422):
            self.report("pass", f"PHP file upload rejected (HTTP {status_php})")
        elif status_php == 500:
            self.report("medium", "PHP file upload caused server error (HTTP 500)")
        elif status_php == 0:
            self.report("info", "Connection failed for .php upload test")
        else:
            self.report("pass", f"PHP file upload handled (HTTP {status_php})")

        # Test 3: Dangerous extension (.exe)
        body_exe, ct_exe = self._build_multipart(
            fields={
                "values[field_1]": "test",
                "_ff_hp": "",
                "_ff_t": str(int((time.time() - 10) * 1000)),
            },
            files={
                "files[field_2]": ("payload.exe", "MZ\x90\x00fake-exe-content", "application/octet-stream"),
            },
        )
        status_exe, resp_exe, _ = self.request(
            "POST", f"/forms/{fid}/submissions",
            raw_body=body_exe, headers={"Content-Type": ct_exe},
        )
        if status_exe == 200 and resp_exe and isinstance(resp_exe, dict):
            resp_str = json.dumps(resp_exe)
            if "payload.exe" in resp_str:
                self.report("high", "EXE file upload was accepted!", resp_str[:120])
            else:
                self.report("info", f"Multipart .exe upload returned 200 but filename not in response")
        elif status_exe in (400, 403, 415, 422):
            self.report("pass", f"EXE file upload rejected (HTTP {status_exe})")
        elif status_exe == 500:
            self.report("medium", "EXE file upload caused server error (HTTP 500)")
        elif status_exe == 0:
            self.report("info", "Connection failed for .exe upload test")
        else:
            self.report("pass", f"EXE file upload handled (HTTP {status_exe})")

        # Test 4: Oversized Content-Length header
        small_body, small_ct = self._build_multipart(
            fields={
                "values[field_1]": "test",
                "_ff_hp": "",
                "_ff_t": str(int((time.time() - 10) * 1000)),
            },
            files={
                "files[field_2]": ("big.txt", "small content", "text/plain"),
            },
        )
        status_big, resp_big, _ = self.request(
            "POST", f"/forms/{fid}/submissions",
            raw_body=small_body,
            headers={"Content-Type": small_ct, "Content-Length": "999999999"},
        )
        if status_big == 500:
            self.report("medium", "Oversized Content-Length caused server error (HTTP 500)")
        elif status_big in (400, 413, 422):
            self.report("pass", f"Oversized Content-Length rejected (HTTP {status_big})")
        elif status_big == 0:
            self.report("info", "Connection failed for oversized Content-Length test")
        else:
            self.report("pass", f"Oversized Content-Length handled (HTTP {status_big})")

    # ------------------------------------------------------------------
    # 14. Stored XSS Testing
    # ------------------------------------------------------------------

    def test_stored_xss(self) -> None:
        """Test that XSS payloads are sanitized when stored in form schemas."""
        if not self.nonce or not self.cookie:
            print(_c(Colors.BOLD, "\n[XSS] Stored XSS Testing"))
            print(_c(Colors.DIM, "  Skipped (requires --nonce and --cookie flags)\n"))
            self.report("info", "Stored XSS tests skipped (no auth credentials)")
            return

        print(_c(Colors.BOLD, "\n[XSS] Stored XSS Testing"))
        print(_c(Colors.DIM, "  Testing XSS sanitization in form schema storage...\n"))

        xss_payloads = [
            '<script>alert("xss")</script>',
            '<img src=x onerror=alert(1)>',
        ]

        for payload in xss_payloads:
            # Create form with XSS in HTML field content
            form_data = {
                "title": "Security Test Form",
                "schema": {
                    "fields": [
                        {"id": "html_1", "type": "html", "content": payload},
                        {"id": "field_1", "type": "text", "label": "Name"},
                    ],
                    "confirmations": [
                        {"id": "conf_1", "type": "message", "message": payload, "isDefault": True}
                    ],
                },
            }
            status, body, _ = self.request("POST", "/forms", data=form_data)
            if status != 200 or not body or "id" not in body:
                self.report("info", f"Could not create test form for stored XSS (HTTP {status})")
                continue

            form_id = body["id"]

            # Fetch form and check if content was sanitized
            status_get, form, _ = self.request("GET", f"/forms/{form_id}")
            if status_get == 200 and form:
                schema = form.get("schema", {})
                schema_str = json.dumps(schema)
                if "<script>" in schema_str or "onerror=" in schema_str:
                    self.report("high", "Stored XSS: malicious HTML preserved in schema", payload[:60])
                else:
                    self.report("pass", "Stored XSS sanitized on save")

            # Submit and check confirmation
            sub_payload: Dict[str, Any] = {
                "values": {"field_1": "test"},
                "_ff_hp": "",
                "_ff_t": str(int((time.time() - 10) * 1000)),
            }
            sub_status, sub_body, _ = self.request(
                "POST", f"/forms/{form_id}/submissions", data=sub_payload
            )
            if sub_status == 200 and sub_body:
                confirmation_str = json.dumps(sub_body)
                if "<script>" in confirmation_str or "onerror=" in confirmation_str:
                    self.report(
                        "high",
                        "Stored XSS: malicious HTML in submission confirmation",
                        payload[:60],
                    )
                else:
                    self.report("pass", "Confirmation response sanitized")

            # Cleanup
            self.request("DELETE", f"/forms/{form_id}")

    # ------------------------------------------------------------------
    # 15. Fixture Setup / Cleanup
    # ------------------------------------------------------------------

    def _setup_test_fixtures(self) -> None:
        """Create test fixtures if auth is available, or verify form exists."""
        print(_c(Colors.DIM, "\n  Setting up test fixtures..."))
        if self.nonce and self.cookie:
            # Create a test form
            form_data = {
                "title": "Security Scanner Test Form",
                "schema": {
                    "fields": [
                        {"id": "field_1", "type": "text", "label": "Test Field", "required": True},
                        {"id": "field_2", "type": "email", "label": "Email"},
                        {
                            "id": "field_3", "type": "file_upload", "label": "Upload",
                            "allowedExtensions": "jpg,png,pdf", "maxFileSize": 2, "maxFiles": 3,
                        },
                    ],
                    "confirmations": [
                        {"id": "conf_1", "type": "message", "message": "Thank you!", "isDefault": True}
                    ],
                },
                "settings": {"publicEntries": True, "publicEntryFields": ["field_1"]},
            }
            status, body, _ = self.request("POST", "/forms", data=form_data)
            if status == 200 and body and "id" in body:
                self._created_form_id = body["id"]
                self.form_id = self._created_form_id
                print(f"  Created test form #{self.form_id}")
            else:
                print(f"  Warning: Could not create test form (HTTP {status})")
        else:
            # Check if the form exists by trying the public endpoint
            status, _, _ = self.request(
                "POST", f"/forms/{self.form_id}/submissions",
                data={"values": {}, "_ff_hp": "", "_ff_t": str(int((time.time() - 10) * 1000))},
            )
            if status == 404:
                print(f"  WARNING: Form #{self.form_id} does not appear to exist.")
                print(f"  Results may be unreliable. Use --form-id or provide auth to auto-create.")

    def _cleanup_fixtures(self) -> None:
        """Clean up test fixtures."""
        if self._created_form_id:
            self.request("DELETE", f"/forms/{self._created_form_id}")
            print(f"\n  Cleaned up test form #{self._created_form_id}")

    # ------------------------------------------------------------------
    # Summary
    # ------------------------------------------------------------------

    def print_summary(self) -> None:
        """Print a formatted summary of all findings."""
        total = sum(len(v) for v in self.results.values())
        high = len(self.results["high"])
        medium = len(self.results["medium"])
        low = len(self.results["low"])
        passed = len(self.results["pass"])
        info = len(self.results["info"])

        print("\n" + "=" * 60)
        print(_c(Colors.BOLD, "  GORILLA FORMS SECURITY SCAN RESULTS"))
        print("=" * 60)
        print(f"  {_c(Colors.RED,    'HIGH:  ')} {high}")
        print(f"  {_c(Colors.YELLOW, 'MEDIUM:')} {medium}")
        print(f"  {_c(Colors.BLUE,   'LOW:   ')} {low}")
        print(f"  {_c(Colors.GREEN,  'PASS:  ')} {passed}")
        print(f"  {_c(Colors.CYAN,   'INFO:  ')} {info}")
        print(f"  {'TOTAL: '} {total}")
        print("=" * 60)

        if self.results["high"]:
            print(_c(Colors.RED, "\n  HIGH SEVERITY FINDINGS:"))
            for finding in self.results["high"]:
                detail = f"  -- {finding['detail']}" if finding["detail"] else ""
                print(f"    * {finding['test']}{_c(Colors.DIM, detail)}")

        if self.results["medium"]:
            print(_c(Colors.YELLOW, "\n  MEDIUM SEVERITY FINDINGS:"))
            for finding in self.results["medium"]:
                detail = f"  -- {finding['detail']}" if finding["detail"] else ""
                print(f"    * {finding['test']}{_c(Colors.DIM, detail)}")

        if self.results["low"]:
            print(_c(Colors.BLUE, "\n  LOW SEVERITY FINDINGS:"))
            for finding in self.results["low"]:
                detail = f"  -- {finding['detail']}" if finding["detail"] else ""
                print(f"    * {finding['test']}{_c(Colors.DIM, detail)}")

        print()
        if high > 0:
            print(_c(Colors.RED + Colors.BOLD, "  RESULT: FAIL -- High severity issues found."))
        elif medium > 0:
            print(_c(Colors.YELLOW, "  RESULT: WARN -- Medium severity issues found."))
        else:
            print(_c(Colors.GREEN, "  RESULT: PASS -- No high or medium severity issues."))
        print()

    # ------------------------------------------------------------------
    # Runner
    # ------------------------------------------------------------------

    def run_all(self) -> int:
        """Execute all test suites and return an exit code (0=pass, 1=fail)."""
        start = time.time()

        print("=" * 60)
        print(_c(Colors.BOLD + Colors.MAGENTA, "  Yakura Gorilla Forms Security Scanner"))
        print("=" * 60)
        print(f"  Target:  {self.base_url}")
        print(f"  API:     {self.api}")
        print(f"  Form ID: {self.form_id}")
        print(f"  Auth:    {'yes' if self.nonce else 'no (anonymous)'}")
        print(f"  Subscriber auth: {'yes' if self.subscriber_nonce else 'no'}")
        print(f"  Verbose: {'yes' if self.verbose else 'no'}")
        print(f"  Rate-limit tests: {'skip' if self.skip_rate_limits else 'enabled'}")

        # Setup test fixtures
        self._setup_test_fixtures()

        # Run test suites
        self.test_access_control()
        self.test_public_endpoints_accessible()
        self.test_sql_injection()
        self.test_xss_injection()
        self.test_command_injection()
        self.test_path_traversal()
        self.test_rate_limiting()
        self.test_error_disclosure()
        self.test_http_headers()
        self.test_payment_auth()
        self.test_coupon_enumeration()
        self.test_idor()
        self.test_boundary_values()
        self.test_info_disclosure()
        self.test_csrf_nonce()
        self.test_anti_spam()
        self.test_tokenized_flows()
        self.test_low_privilege_access()
        self.test_multipart_submission()
        self.test_stored_xss()

        # Cleanup test fixtures
        self._cleanup_fixtures()

        elapsed = time.time() - start
        print(f"\n  Scan completed in {elapsed:.1f}s")
        self.print_summary()

        return 1 if self.results["high"] else 0


# ---------------------------------------------------------------------------
# CLI entry point
# ---------------------------------------------------------------------------

def main() -> None:
    parser = argparse.ArgumentParser(
        description="Yakura Gorilla Forms Security Scanner -- tests REST API endpoints for common vulnerabilities.",
        formatter_class=argparse.RawDescriptionHelpFormatter,
        epilog=__doc__,
    )
    parser.add_argument(
        "--url",
        default="http://localhost:8888",
        help="WordPress base URL (default: http://localhost:8888)",
    )
    parser.add_argument(
        "--form-id",
        type=int,
        default=1,
        help="Form ID to test against (default: 1)",
    )
    parser.add_argument(
        "--nonce",
        default=None,
        help="WP REST nonce for authenticated tests",
    )
    parser.add_argument(
        "--cookie",
        default=None,
        help="WordPress auth cookie (e.g. 'wordpress_logged_in=xyz')",
    )
    parser.add_argument(
        "--verbose", "-v",
        action="store_true",
        help="Print detailed request/response information",
    )
    parser.add_argument(
        "--skip-rate-limits",
        action="store_true",
        help="Skip rate-limit tests (they can be slow)",
    )
    parser.add_argument(
        "--subscriber-nonce",
        default=None,
        help="WP nonce for subscriber-level user",
    )
    parser.add_argument(
        "--subscriber-cookie",
        default=None,
        help="Auth cookie for subscriber-level user",
    )

    args = parser.parse_args()

    scanner = SecurityScanner(
        base_url=args.url,
        form_id=args.form_id,
        nonce=args.nonce,
        cookie=args.cookie,
        verbose=args.verbose,
        skip_rate_limits=args.skip_rate_limits,
        subscriber_nonce=args.subscriber_nonce,
        subscriber_cookie=args.subscriber_cookie,
    )

    exit_code = scanner.run_all()
    sys.exit(exit_code)


if __name__ == "__main__":
    main()
