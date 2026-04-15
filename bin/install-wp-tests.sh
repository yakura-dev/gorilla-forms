#!/usr/bin/env bash

if [ $# -lt 3 ]; then
	echo "usage: $0 <db-name> <db-user> <db-pass> [db-host] [wp-version] [skip-database-creation]"
	exit 1
fi

DB_NAME=$1
DB_USER=$2
DB_PASS=$3
DB_HOST=${4-localhost}
WP_VERSION=${5-latest}
SKIP_DB_CREATE=${6-false}

TMPDIR=${TMPDIR-/tmp}
TMPDIR=$(echo "$TMPDIR" | sed -e "s/\/$//")
WP_TESTS_DIR=${WP_TESTS_DIR-$TMPDIR/wordpress-tests-lib}
WP_CORE_DIR=${WP_CORE_DIR-$TMPDIR/wordpress}

download() {
	if [ "$(which curl)" ]; then
		curl -fsSL "$1" > "$2"
	elif [ "$(which wget)" ]; then
		wget -nv -O "$2" "$1"
	fi
}

if [ -d "$WP_CORE_DIR" ] && [ -f "$WP_CORE_DIR/wp-includes/version.php" ]; then
	INSTALLED_VERSION=$(grep 'wp_version =' "$WP_CORE_DIR/wp-includes/version.php" | cut -d"'" -f2)
	if [ "$WP_VERSION" != "latest" ] && [ "$INSTALLED_VERSION" != "$WP_VERSION" ]; then
		rm -rf "$WP_CORE_DIR"
	fi
fi

# Map WP_VERSION to a GitHub ref for the develop repo.
if [[ $WP_VERSION =~ ^[0-9]+\.[0-9]+\-(beta|RC)[0-9]+$ ]]; then
	WP_BRANCH=${WP_VERSION%\-*}
	GH_REF="$WP_BRANCH"
elif [[ $WP_VERSION =~ ^[0-9]+\.[0-9]+$ ]]; then
	GH_REF="$WP_VERSION"
elif [[ $WP_VERSION =~ [0-9]+\.[0-9]+\.[0-9]+ ]]; then
	if [[ $WP_VERSION =~ [0-9]+\.[0-9]+\.[0] ]]; then
		GH_REF="${WP_VERSION%??}"
	else
		GH_REF="$WP_VERSION"
	fi
elif [ "$WP_VERSION" = "nightly" ] || [ "$WP_VERSION" = "trunk" ]; then
	GH_REF="trunk"
else
	local_wp_version=$(
		download https://api.wordpress.org/core/version-check/1.7/ - 2>/dev/null \
		| grep -o '"version":"[^"]*"' \
		| head -1 \
		| cut -d'"' -f4
	)
	if [ -z "$local_wp_version" ]; then
		echo "Error: Could not determine latest WordPress version."
		exit 1
	fi
	GH_REF="$local_wp_version"
fi

set -ex

install_wp() {
	if [ -d "$WP_CORE_DIR" ]; then
		return
	fi

	mkdir -p "$WP_CORE_DIR"

	if [[ $WP_VERSION == 'nightly' || $WP_VERSION == 'trunk' ]]; then
		download "https://github.com/WordPress/wordpress-develop/archive/refs/heads/trunk.zip" "$TMPDIR/wp-develop.zip"
		unzip -q -o "$TMPDIR/wp-develop.zip" -d "$TMPDIR"
		cp -a "$TMPDIR/wordpress-develop-trunk/src/." "$WP_CORE_DIR"
	else
		if [ "$WP_VERSION" = 'latest' ]; then
			local ARCHIVE_NAME='latest'
		elif [[ $WP_VERSION =~ [0-9]+\.[0-9]+ ]]; then
			local ARCHIVE_NAME="wordpress-$WP_VERSION"
		else
			local ARCHIVE_NAME="wordpress-$WP_VERSION"
		fi
		download "https://wordpress.org/${ARCHIVE_NAME}.tar.gz" "$TMPDIR/wordpress.tar.gz"
		tar --strip-components=1 -zxmf "$TMPDIR/wordpress.tar.gz" -C "$WP_CORE_DIR"
	fi
}

install_test_suite() {
	if [ ! -d "$WP_TESTS_DIR" ]; then
		mkdir -p "$WP_TESTS_DIR"

		# Download the develop repo zip for this branch/tag and extract only the test suite.
		local ZIP_URL="https://github.com/WordPress/wordpress-develop/archive/refs/heads/${GH_REF}.zip"
		local ZIP_FILE="$TMPDIR/wp-develop-${GH_REF}.zip"
		local EXTRACT_DIR="$TMPDIR/wp-develop-${GH_REF}"

		download "$ZIP_URL" "$ZIP_FILE"
		unzip -q -o "$ZIP_FILE" -d "$TMPDIR"

		# The zip extracts to wordpress-develop-<ref>/
		local EXTRACTED="$TMPDIR/wordpress-develop-${GH_REF}"

		cp -a "$EXTRACTED/tests/phpunit/includes" "$WP_TESTS_DIR/includes"
		cp -a "$EXTRACTED/tests/phpunit/data" "$WP_TESTS_DIR/data"

		rm -rf "$EXTRACTED" "$ZIP_FILE"
	fi

	if [ ! -f "$WP_TESTS_DIR/wp-tests-config.php" ]; then
		download "https://raw.githubusercontent.com/WordPress/wordpress-develop/refs/heads/${GH_REF}/wp-tests-config-sample.php" "$WP_TESTS_DIR/wp-tests-config.php"
		WP_CORE_DIR_ESCAPED=$(echo "$WP_CORE_DIR" | sed 's/\//\\\//g')
		sed -i "s:dirname( __FILE__ ) . '/src/':'$WP_CORE_DIR_ESCAPED/':" "$WP_TESTS_DIR/wp-tests-config.php"
		sed -i "s/youremptytestdbnamehere/$DB_NAME/" "$WP_TESTS_DIR/wp-tests-config.php"
		sed -i "s/yourusernamehere/$DB_USER/" "$WP_TESTS_DIR/wp-tests-config.php"
		sed -i "s/yourpasswordhere/$DB_PASS/" "$WP_TESTS_DIR/wp-tests-config.php"
		sed -i "s|localhost|${DB_HOST}|" "$WP_TESTS_DIR/wp-tests-config.php"
	fi
}

install_db() {
	if [ "$SKIP_DB_CREATE" = "true" ]; then
		return 0
	fi

	local EXTRA=""
	if echo "$DB_HOST" | grep -qE ':[0-9]+$'; then
		local DB_HOSTNAME=${DB_HOST%:*}
		local DB_SOCK_OR_PORT=${DB_HOST#*:}
		EXTRA=" --host=$DB_HOSTNAME --port=$DB_SOCK_OR_PORT --protocol=tcp"
	elif [ "$DB_HOST" != "localhost" ]; then
		EXTRA=" --host=$DB_HOST --protocol=tcp"
	fi

	# On GitHub Actions the service healthcheck guarantees MySQL is ready.
	mysqladmin create "$DB_NAME" --user="$DB_USER" --password="$DB_PASS"$EXTRA 2>/dev/null || true
}

install_wp
install_test_suite
install_db
