#!/usr/bin/env bash
#
# OWASP ZAP security scan against the local wp-env instance.
#
# Usage:
#   bin/zap-scan.sh              # baseline scan (passive only, fast ~2 min)
#   bin/zap-scan.sh --full       # full scan (active fuzzing, ~10-20 min)
#   bin/zap-scan.sh --api        # API scan against REST endpoints
#
# Prerequisites:
#   - Docker running
#   - wp-env up (localhost:8888)
#
set -euo pipefail

TARGET="${WP_ENV_URL:-http://host.docker.internal:8888}"
REPORT_DIR="$(cd "$(dirname "$0")/.." && pwd)/build/zap-reports"
TIMESTAMP=$(date +%Y%m%d-%H%M%S)
ZAP_IMAGE="ghcr.io/zaproxy/zaproxy:stable"
MODE="${1:-}"

mkdir -p "$REPORT_DIR"

echo "Target: $TARGET"
echo "Report dir: $REPORT_DIR"
echo ""

DOCKER_FLAGS=(
    --rm
    -v "$REPORT_DIR:/zap/wrk:rw"
)

if [[ "$(uname)" == "Linux" ]]; then
    DOCKER_FLAGS+=(--network host)
    TARGET="${WP_ENV_URL:-http://localhost:8888}"
fi

case "$MODE" in
    --full)
        echo "Running FULL active scan (this takes 10-20 minutes)..."
        echo ""
        docker run "${DOCKER_FLAGS[@]}" "$ZAP_IMAGE" zap-full-scan.py \
            -t "$TARGET" \
            -r "zap-full-${TIMESTAMP}.html" \
            -J "zap-full-${TIMESTAMP}.json" \
            -I \
            -d
        ;;

    --api)
        echo "Running API scan against REST endpoints..."
        echo ""

        # ── OpenAPI spec for this plugin's REST API ──
        # Update the paths below as you add more endpoints.
        API_SPEC="$REPORT_DIR/openapi-yakura-gorilla-forms.yaml"
        cat > "$API_SPEC" <<'SPEC'
openapi: "3.0.0"
info:
  title: "GorillaForms REST API"
  version: "1.0"
servers:
  - url: TARGET_PLACEHOLDER/wp-json/yakura-gorilla-forms/v1
paths:
  /settings:
    get:
      summary: Get settings
    post:
      summary: Update settings
      requestBody:
        content:
          application/json:
            schema:
              type: object
  /forms:
    get:
      summary: List forms
    post:
      summary: Create form
      requestBody:
        content:
          application/json:
            schema:
              type: object
  /forms/{id}:
    get:
      summary: Get form
      parameters:
        - name: id
          in: path
          required: true
          schema:
            type: integer
    put:
      summary: Update form
      parameters:
        - name: id
          in: path
          required: true
          schema:
            type: integer
      requestBody:
        content:
          application/json:
            schema:
              type: object
    delete:
      summary: Delete form
      parameters:
        - name: id
          in: path
          required: true
          schema:
            type: integer
  /forms/{id}/submissions:
    post:
      summary: Submit form (public)
      parameters:
        - name: id
          in: path
          required: true
          schema:
            type: integer
      requestBody:
        content:
          application/json:
            schema:
              type: object
  /forms/{form_id}/entries:
    get:
      summary: List entries
      parameters:
        - name: form_id
          in: path
          required: true
          schema:
            type: integer
  /analytics/track:
    post:
      summary: Track analytics event (public)
      requestBody:
        content:
          application/json:
            schema:
              type: object
  /webhooks/stripe:
    post:
      summary: Stripe webhook
      requestBody:
        content:
          application/json:
            schema:
              type: object
SPEC

        sed -i.bak "s|TARGET_PLACEHOLDER|${TARGET}|g" "$API_SPEC"
        rm -f "${API_SPEC}.bak"

        # Copy spec into the report dir (mounted as /zap/wrk in the container)
        cp "$API_SPEC" "$REPORT_DIR/openapi.yaml"

        docker run "${DOCKER_FLAGS[@]}" \
            "$ZAP_IMAGE" zap-api-scan.py \
            -t /zap/wrk/openapi.yaml \
            -f openapi \
            -r "zap-api-${TIMESTAMP}.html" \
            -J "zap-api-${TIMESTAMP}.json" \
            -I \
            -d
        ;;

    *)
        echo "Running BASELINE scan (passive, ~2 minutes)..."
        echo ""
        docker run "${DOCKER_FLAGS[@]}" "$ZAP_IMAGE" zap-baseline.py \
            -t "$TARGET" \
            -r "zap-baseline-${TIMESTAMP}.html" \
            -J "zap-baseline-${TIMESTAMP}.json" \
            -I \
            -d
        ;;
esac

echo ""
echo "Reports saved to: $REPORT_DIR/"
ls -la "$REPORT_DIR/"*"${TIMESTAMP}"* 2>/dev/null || true
