#!/usr/bin/env bash
#
# Fetches the entire WordPress Plugin Developer Handbook
# and saves it as a single llms.txt file for reference.
#
# Usage: bash bin/fetch-handbook.sh
#
# Requires: curl, python3

set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "$0")" && pwd)"
PROJECT_DIR="$(dirname "$SCRIPT_DIR")"
OUTPUT_FILE="${PROJECT_DIR}/llms.txt"
TEMP_DIR=$(mktemp -d)

trap 'rm -rf "$TEMP_DIR"' EXIT

# All handbook pages in order
URLS=(
	"https://developer.wordpress.org/plugins/"
	"https://developer.wordpress.org/plugins/intro/"
	"https://developer.wordpress.org/plugins/intro/what-is-a-plugin/"
	"https://developer.wordpress.org/plugins/plugin-basics/"
	"https://developer.wordpress.org/plugins/plugin-basics/header-requirements/"
	"https://developer.wordpress.org/plugins/plugin-basics/activation-deactivation-hooks/"
	"https://developer.wordpress.org/plugins/plugin-basics/best-practices/"
	"https://developer.wordpress.org/plugins/plugin-basics/determining-plugin-and-content-directories/"
	"https://developer.wordpress.org/plugins/plugin-basics/including-a-software-license/"
	"https://developer.wordpress.org/plugins/plugin-basics/uninstall-methods/"
	"https://developer.wordpress.org/plugins/security/"
	"https://developer.wordpress.org/plugins/security/checking-user-capabilities/"
	"https://developer.wordpress.org/plugins/security/data-validation/"
	"https://developer.wordpress.org/plugins/security/nonces/"
	"https://developer.wordpress.org/plugins/security/securing-output/"
	"https://developer.wordpress.org/plugins/security/securing-input/"
	"https://developer.wordpress.org/plugins/hooks/"
	"https://developer.wordpress.org/plugins/hooks/actions/"
	"https://developer.wordpress.org/plugins/hooks/filters/"
	"https://developer.wordpress.org/plugins/hooks/custom-hooks/"
	"https://developer.wordpress.org/plugins/hooks/advanced-topics/"
	"https://developer.wordpress.org/plugins/privacy/"
	"https://developer.wordpress.org/plugins/privacy/adding-the-personal-data-eraser-to-your-plugin/"
	"https://developer.wordpress.org/plugins/privacy/adding-the-personal-data-exporter-to-your-plugin/"
	"https://developer.wordpress.org/plugins/privacy/privacy-related-options-hooks-and-capabilities/"
	"https://developer.wordpress.org/plugins/privacy/suggesting-text-for-the-site-privacy-policy/"
	"https://developer.wordpress.org/plugins/administration-menus/"
	"https://developer.wordpress.org/plugins/administration-menus/sub-menus/"
	"https://developer.wordpress.org/plugins/administration-menus/top-level-menus/"
	"https://developer.wordpress.org/plugins/shortcodes/"
	"https://developer.wordpress.org/plugins/shortcodes/basic-shortcodes/"
	"https://developer.wordpress.org/plugins/shortcodes/enclosing-shortcodes/"
	"https://developer.wordpress.org/plugins/shortcodes/shortcodes-with-parameters/"
	"https://developer.wordpress.org/plugins/shortcodes/tinymce-enhanced-shortcodes/"
	"https://developer.wordpress.org/plugins/settings/"
	"https://developer.wordpress.org/plugins/settings/custom-settings-page/"
	"https://developer.wordpress.org/plugins/settings/options-api/"
	"https://developer.wordpress.org/plugins/settings/settings-api/"
	"https://developer.wordpress.org/plugins/settings/using-settings-api/"
	"https://developer.wordpress.org/plugins/metadata/"
	"https://developer.wordpress.org/plugins/metadata/managing-post-metadata/"
	"https://developer.wordpress.org/plugins/metadata/custom-meta-boxes/"
	"https://developer.wordpress.org/plugins/metadata/rendering-post-metadata/"
	"https://developer.wordpress.org/plugins/post-types/"
	"https://developer.wordpress.org/plugins/post-types/registering-custom-post-types/"
	"https://developer.wordpress.org/plugins/post-types/working-with-custom-post-types/"
	"https://developer.wordpress.org/plugins/taxonomies/"
	"https://developer.wordpress.org/plugins/taxonomies/split-terms-wp-4-2/"
	"https://developer.wordpress.org/plugins/taxonomies/working-with-custom-taxonomies/"
	"https://developer.wordpress.org/plugins/users/"
	"https://developer.wordpress.org/plugins/users/roles-and-capabilities/"
	"https://developer.wordpress.org/plugins/users/working-with-user-metadata/"
	"https://developer.wordpress.org/plugins/users/working-with-users/"
	"https://developer.wordpress.org/plugins/http-api/"
	"https://developer.wordpress.org/plugins/rest-api/"
	"https://developer.wordpress.org/plugins/rest-api/rest-api-overview/"
	"https://developer.wordpress.org/plugins/rest-api/routes-endpoints/"
	"https://developer.wordpress.org/plugins/rest-api/requests/"
	"https://developer.wordpress.org/plugins/rest-api/responses-2/"
	"https://developer.wordpress.org/plugins/rest-api/schema/"
	"https://developer.wordpress.org/plugins/rest-api/controller-classes/"
	"https://developer.wordpress.org/plugins/javascript/"
	"https://developer.wordpress.org/plugins/javascript/heartbeat-api/"
	"https://developer.wordpress.org/plugins/javascript/jquery/"
	"https://developer.wordpress.org/plugins/javascript/ajax/"
	"https://developer.wordpress.org/plugins/javascript/enqueuing/"
	"https://developer.wordpress.org/plugins/javascript/summary/"
	"https://developer.wordpress.org/plugins/cron/"
	"https://developer.wordpress.org/plugins/cron/scheduling-wp-cron-events/"
	"https://developer.wordpress.org/plugins/cron/simple-testing/"
	"https://developer.wordpress.org/plugins/cron/understanding-wp-cron-scheduling/"
	"https://developer.wordpress.org/plugins/cron/hooking-wp-cron-into-the-system-task-scheduler/"
	"https://developer.wordpress.org/plugins/internationalization/"
	"https://developer.wordpress.org/plugins/internationalization/how-to-internationalize-your-plugin/"
	"https://developer.wordpress.org/plugins/internationalization/security/"
	"https://developer.wordpress.org/plugins/internationalization/localization/"
	"https://developer.wordpress.org/plugins/wordpress-org/"
	"https://developer.wordpress.org/plugins/wordpress-org/add-your-plugin-to-the-block-directory/"
	"https://developer.wordpress.org/plugins/wordpress-org/alerts-and-warnings/"
	"https://developer.wordpress.org/plugins/wordpress-org/block-specific-plugin-guidelines/"
	"https://developer.wordpress.org/plugins/wordpress-org/common-issues/"
	"https://developer.wordpress.org/plugins/wordpress-org/compliance-disclaimers/"
	"https://developer.wordpress.org/plugins/wordpress-org/detailed-plugin-guidelines/"
	"https://developer.wordpress.org/plugins/wordpress-org/plugin-assets/"
	"https://developer.wordpress.org/plugins/wordpress-org/planning-submitting-and-maintaining-plugins/"
	"https://developer.wordpress.org/plugins/wordpress-org/plugin-developer-faq/"
	"https://developer.wordpress.org/plugins/wordpress-org/how-your-readme-txt-works/"
	"https://developer.wordpress.org/plugins/wordpress-org/preventing-wordpress-from-updating-your-external-plugin/"
	"https://developer.wordpress.org/plugins/wordpress-org/previews-and-blueprints/"
	"https://developer.wordpress.org/plugins/wordpress-org/release-confirmation-emails/"
	"https://developer.wordpress.org/plugins/wordpress-org/reporting-plugin-security-issues/"
	"https://developer.wordpress.org/plugins/wordpress-org/special-user-roles-capabilities/"
	"https://developer.wordpress.org/plugins/wordpress-org/take-over-an-existing-plugin/"
	"https://developer.wordpress.org/plugins/wordpress-org/transferring-your-plugin-to-a-new-owner/"
	"https://developer.wordpress.org/plugins/wordpress-org/how-to-use-subversion/"
	"https://developer.wordpress.org/plugins/wordpress-org/using-the-forums/"
	"https://developer.wordpress.org/plugins/developer-tools/"
	"https://developer.wordpress.org/plugins/developer-tools/debug-bar-and-add-ons/"
	"https://developer.wordpress.org/plugins/developer-tools/helper-plugins/"
	"https://developer.wordpress.org/plugins/creating-tables-with-plugins/"
	"https://developer.wordpress.org/plugins/credits/"
)

TOTAL=${#URLS[@]}

# Python script to extract entry-content text from HTML
EXTRACT_PY=$(cat <<'PYEOF'
import sys
import re
from html.parser import HTMLParser

class ContentExtractor(HTMLParser):
    def __init__(self):
        super().__init__()
        self.in_content = False
        self.depth = 0
        self.text_parts = []
        self.skip_tags = {'script', 'style', 'nav', 'header', 'footer'}
        self.in_skip = 0
        self.in_heading = False
        self.heading_level = ''
        self.in_code = False
        self.in_pre = False
        self.in_li = False
        self.li_count = 0

    def handle_starttag(self, tag, attrs):
        attrs_dict = dict(attrs)
        cls = attrs_dict.get('class', '')

        # Detect entry-content div
        if tag == 'div' and 'entry-content' in cls:
            self.in_content = True
            self.depth = 1
            return

        if not self.in_content:
            return

        if tag == 'div':
            self.depth += 1

        if tag in self.skip_tags:
            self.in_skip += 1

        if tag in ('h1', 'h2', 'h3', 'h4', 'h5', 'h6'):
            self.in_heading = True
            level = tag[1]
            self.heading_level = '#' * int(level) + ' '
            self.text_parts.append('\n\n')

        if tag == 'p':
            self.text_parts.append('\n\n')

        if tag == 'br':
            self.text_parts.append('\n')

        if tag == 'li':
            self.in_li = True
            self.li_count += 1
            self.text_parts.append('\n- ')

        if tag in ('ul', 'ol'):
            self.text_parts.append('\n')

        if tag == 'pre':
            self.in_pre = True
            self.text_parts.append('\n\n```\n')

        if tag == 'code' and not self.in_pre:
            self.in_code = True
            self.text_parts.append('`')

        if tag == 'strong' or tag == 'b':
            self.text_parts.append('**')

        if tag == 'em' or tag == 'i':
            self.text_parts.append('*')

    def handle_endtag(self, tag):
        if not self.in_content:
            return

        if tag == 'div':
            self.depth -= 1
            if self.depth <= 0:
                self.in_content = False
                return

        if tag in self.skip_tags:
            self.in_skip = max(0, self.in_skip - 1)

        if tag in ('h1', 'h2', 'h3', 'h4', 'h5', 'h6'):
            self.in_heading = False
            self.text_parts.append('\n')

        if tag == 'pre':
            self.in_pre = False
            self.text_parts.append('\n```\n')

        if tag == 'code' and not self.in_pre:
            self.in_code = False
            self.text_parts.append('`')

        if tag == 'strong' or tag == 'b':
            self.text_parts.append('**')

        if tag == 'em' or tag == 'i':
            self.text_parts.append('*')

        if tag in ('ul', 'ol'):
            self.text_parts.append('\n')

    def handle_data(self, data):
        if not self.in_content or self.in_skip > 0:
            return

        if self.in_heading:
            self.text_parts.append(self.heading_level)
            self.heading_level = ''

        self.text_parts.append(data)

    def handle_entityref(self, name):
        if not self.in_content or self.in_skip > 0:
            return
        entities = {'nbsp': ' ', 'amp': '&', 'lt': '<', 'gt': '>', 'quot': '"', 'apos': "'"}
        self.text_parts.append(entities.get(name, f'&{name};'))

    def handle_charref(self, name):
        if not self.in_content or self.in_skip > 0:
            return
        try:
            if name.startswith('x'):
                char = chr(int(name[1:], 16))
            else:
                char = chr(int(name))
            self.text_parts.append(char)
        except (ValueError, OverflowError):
            self.text_parts.append(f'&#{name};')

    def get_text(self):
        text = ''.join(self.text_parts)
        # Clean up excessive blank lines
        text = re.sub(r'\n{3,}', '\n\n', text)
        return text.strip()

html = sys.stdin.read()
parser = ContentExtractor()
parser.feed(html)
print(parser.get_text())
PYEOF
)

echo "WordPress Plugin Developer Handbook Fetcher"
echo "============================================"
echo ""
echo "Fetching ${TOTAL} pages..."
echo "Output: ${OUTPUT_FILE}"
echo ""

# Write header
cat > "$OUTPUT_FILE" <<HEADER
================================================================================
WORDPRESS PLUGIN DEVELOPER HANDBOOK
================================================================================
Source: https://developer.wordpress.org/plugins/
Fetched: $(date '+%Y-%m-%d %H:%M:%S %Z')

This file contains the complete text of the WordPress Plugin Developer Handbook
for reference and cross-verification of plugin guideline compliance checks.
================================================================================

HEADER

# Fetch each page
for i in "${!URLS[@]}"; do
	url="${URLS[$i]}"
	num=$((i + 1))
	page_file="${TEMP_DIR}/page_${i}.html"

	# Extract a readable page title from the URL
	page_path="${url#https://developer.wordpress.org/plugins}"
	page_path="${page_path%/}"
	if [ -z "$page_path" ]; then
		page_title="Plugin Handbook (Index)"
	else
		page_title="${page_path}"
	fi

	printf "[%3d/%d] Fetching: %s ... " "$num" "$TOTAL" "$page_title"

	# Fetch with curl, retry once on failure
	if curl -sL --max-time 30 --retry 1 -o "$page_file" "$url" 2>/dev/null; then
		# Extract and append content using Python
		content=$(python3 -c "$EXTRACT_PY" < "$page_file" 2>/dev/null || true)

		{
			echo ""
			echo "================================================================================"
			echo "PAGE: ${page_title}"
			echo "URL:  ${url}"
			echo "================================================================================"
			echo ""
			if [ -n "$content" ]; then
				echo "$content"
			else
				echo "[No content extracted]"
			fi
			echo ""
		} >> "$OUTPUT_FILE"
		echo "OK"
	else
		echo "FAILED (skipping)"
		{
			echo ""
			echo "================================================================================"
			echo "PAGE: ${page_title} [FETCH FAILED]"
			echo "URL:  ${url}"
			echo "================================================================================"
			echo ""
		} >> "$OUTPUT_FILE"
	fi

	# Be polite — small delay between requests
	sleep 0.3
done

# Summary
FILE_SIZE=$(wc -c < "$OUTPUT_FILE" | tr -d ' ')
LINE_COUNT=$(wc -l < "$OUTPUT_FILE" | tr -d ' ')

echo ""
echo "============================================"
echo "Done! Fetched ${TOTAL} pages."
echo "Output: ${OUTPUT_FILE}"
echo "Size:   ${FILE_SIZE} bytes ($(( FILE_SIZE / 1024 )) KB)"
echo "Lines:  ${LINE_COUNT}"
echo "============================================"
