# A disposable Cacti 1.2.x + MariaDB stack for the live suites. Source after lib.sh.
#
# Containers, the network and the volume are named wmgate-live-<pid> and are
# the only things stack_down removes. Passwords are generated into files under a
# private temporary directory and handed to the containers as files; no
# credential appears on a command line or in the repository.
#
# The web container serves Cacti with PHP's built-in server. That is enough to
# render every page and graph; it is not a model of nginx or Apache.

STACK="wmgate-live-$$"
MARIADB_IMAGE='mariadb:11.8@sha256:6422478cb8e159f080fb1d8ccf65101e26fe51385787fde7d16c3b165a331f15'
WWW=/var/www/cacti

stack_secret() {
	# 24 random hexadecimal characters: nothing the shell or SQL would treat specially.
	od -An -N12 -tx1 /dev/urandom | tr -d ' \n' > "$1"
	chmod 644 "$1"
}

stack_up() {
	local php=${1:-8.2} cacti image
	cacti="$(cacti_tree)"
	image="$(image live "$php")"
	STACK_WORK="$(mktemp -d "${TMPDIR:-/tmp}/wmgate-live.XXXXXX")"
	# Only this user may enter the work directory; the containers reach the secrets
	# through their own mounts, where the files must stay readable to the database user.
	chmod 700 "$STACK_WORK"
	mkdir "$STACK_WORK/secrets" "$STACK_WORK/out"
	chmod 755 "$STACK_WORK/secrets" "$STACK_WORK/out"
	trap stack_down EXIT
	for name in db_root db_user admin; do stack_secret "$STACK_WORK/secrets/$name"; done

	docker network create "$STACK" >/dev/null
	docker volume create "$STACK" >/dev/null

	say "starting MariaDB"
	docker run -d --name "$STACK-db" --network "$STACK" \
		--env MARIADB_ROOT_PASSWORD_FILE=/run/secrets/db_root \
		--env MARIADB_USER=cactiuser --env MARIADB_PASSWORD_FILE=/run/secrets/db_user \
		--volume "$STACK_WORK/secrets:/run/secrets:ro" \
		"$MARIADB_IMAGE" --character-set-server=utf8mb4 --collation-server=utf8mb4_unicode_ci \
		--max_heap_table_size=128M --tmp_table_size=64M --innodb_buffer_pool_size=256M >/dev/null

	say "starting the web container"
	# The web container installs Cacti into its volume and runs the poller, so it
	# runs as root; the image itself defaults to an ordinary user.
	docker run -d --name "$STACK-web" --user 0:0 --network "$STACK" --publish 127.0.0.1::8080 \
		--env PHP_CLI_SERVER_WORKERS=4 \
		--volume "$STACK:$WWW" --volume "$cacti:/cacti-src:ro" --volume "$STACK_WORK/secrets:/run/secrets:ro" \
		--volume "$GATE_DIR/suites/stack-config.php:/stack-config.php:ro" \
		--volume "$GATE_DIR/suites/stack-password.php:/stack-password.php:ro" \
		--workdir "$WWW" "$image" sleep infinity >/dev/null
	docker exec "$STACK-web" sh -c "tar -C /cacti-src --exclude=.git --exclude=tests -cf - . | tar -C $WWW -xf - && mkdir -p log rra cache/boost cache/mibcache cache/realtime cache/spikekill cache/graph_cache scripts/ plugins"

	# Wait for the real server: the image first runs a temporary one that has no
	# network, so only a TCP connection proves initialisation has finished.
	local tries=0
	until docker exec "$STACK-db" sh -c 'mariadb -h127.0.0.1 -uroot -p"$(cat /run/secrets/db_root)" -e "SELECT 1"' >/dev/null 2>&1; do
		tries=$((tries + 1))
		[[ "$tries" -lt 60 ]] || { docker logs "$STACK-db" >&2; die "MariaDB did not start"; }
		sleep 2
	done
	say "MariaDB is up"
}

stack_down() {
	local code=$?
	# Only what stack_up created, found by its own name.
	docker rm -f "$STACK-web" "$STACK-db" >/dev/null 2>&1 || true
	docker network rm "$STACK" >/dev/null 2>&1 || true
	docker volume rm "$STACK" >/dev/null 2>&1 || true
	[[ -z "${STACK_WORK:-}" ]] || rm -rf "$STACK_WORK" 2>/dev/null || true
	return "$code"
}

# stack_sql <database> [SQL]: run SQL given as an argument, or read from stdin, as root.
stack_sql() {
	local db=$1
	if [[ $# -gt 1 ]]; then
		docker exec -i "$STACK-db" sh -c "mariadb -uroot -p\"\$(cat /run/secrets/db_root)\" --batch --raw --skip-column-names $db" <<<"$2"
	else
		docker exec -i "$STACK-db" sh -c "mariadb -uroot -p\"\$(cat /run/secrets/db_root)\" --batch --raw --skip-column-names $db"
	fi
}

# stack_exec <command...>: run in the web container from the Cacti directory.
stack_exec() { docker exec -i --workdir "$WWW" "$STACK-web" "$@"; }

# stack_database <name>: create an empty database for cactiuser, load Cacti's schema, point config.php at it.
stack_database() {
	local name=$1
	stack_sql "" "CREATE DATABASE $name CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci; GRANT ALL ON $name.* TO 'cactiuser'@'%'; GRANT SELECT ON mysql.time_zone_name TO 'cactiuser'@'%'; FLUSH PRIVILEGES;"
	docker exec -i "$STACK-web" sh -c "mariadb -h $STACK-db -uroot -p\"\$(cat /run/secrets/db_root)\" --skip-ssl $name < $WWW/cacti.sql"
	stack_exec php /stack-config.php "$WWW" "$STACK-db" "$name" /run/secrets/db_user
}

# stack_install_cacti: finish the install the way the plugin's CI does, then set the admin password.
stack_install_cacti() {
	stack_sql "$1" "INSERT INTO settings (name, value) VALUES ('path_php_binary', '/usr/local/bin/php') ON DUPLICATE KEY UPDATE value=VALUES(value);"
	stack_exec php cli/install_cacti.php --accept-eula --install --force >"$STACK_WORK/out/install.log" 2>&1 \
		|| { cat "$STACK_WORK/out/install.log" >&2; die "install_cacti.php failed"; }
	local hash
	hash="$(stack_exec php /stack-password.php /run/secrets/admin)"
	# The installer's network discovery would scan the container's subnet for minutes on
	# every poll, and a disabled network logs a warning on every forced poll.
	stack_sql "$1" "DELETE FROM automation_networks"
	stack_sql "$1" "UPDATE user_auth SET password='$hash', must_change_password='', password_change='' WHERE username='admin';"
}

# stack_serve: start PHP's built-in server and print the URL on the host.
stack_serve() {
	docker exec -d --workdir "$WWW" "$STACK-web" php -d display_errors=1 -d error_reporting=-1 -d html_errors=1 -S 0.0.0.0:8080 -t "$(dirname "$WWW")"
	local port tries=0
	port="$(docker port "$STACK-web" 8080/tcp | head -n 1 | sed 's/.*://')"
	# Cacti is configured for /cacti/, so serve its parent directory.
	STACK_URL="http://127.0.0.1:$port/cacti"
	until curl -fsS -o /dev/null "$STACK_URL/index.php" 2>/dev/null; do
		tries=$((tries + 1))
		[[ "$tries" -lt 30 ]] || die "the web server did not answer at $STACK_URL"
		sleep 1
	done
}

# stack_quiesce: wait for the poller and the processes it starts in the background
# (maintenance, automation) to finish. They load the plugin, so replacing its files
# under them would log errors that no administrator could reproduce.
stack_quiesce() {
	local tries=0
	while stack_exec pgrep -f 'poller|cmd\.php' >/dev/null 2>&1; do
		tries=$((tries + 1))
		[[ "$tries" -lt 60 ]] || die "the poller did not finish"
		sleep 1
	done
}

# stack_plugin <tree> [tag]: replace plugins/weathermap in the web container with a copy
# of a tree, or with the files of a tag in that tree's repository.
stack_plugin() {
	local tree=$1 tag=${2:-}
	stack_exec rm -rf "$WWW/plugins/weathermap"
	stack_exec mkdir "$WWW/plugins/weathermap"
	if [[ -n "$tag" ]]; then
		git -C "$tree" archive --format=tar "$tag" | docker exec -i "$STACK-web" tar --warning=no-unknown-keyword -C "$WWW/plugins/weathermap" -xf -
	else
		# COPYFILE_DISABLE keeps macOS tar from adding ._* metadata files.
		COPYFILE_DISABLE=1 tar -C "$tree" --exclude=.git -cf - . | docker exec -i "$STACK-web" tar --warning=no-unknown-keyword -C "$WWW/plugins/weathermap" -xf -
	fi
}

# stack_log_mark / stack_log_since <file>: the part of cacti.log written after the mark.
stack_log_mark() { STACK_LOG_MARK="$(stack_exec sh -c 'touch log/cacti.log; wc -c < log/cacti.log' | tr -d ' ')"; }
stack_log_since() { stack_exec sh -c "tail -c +$((STACK_LOG_MARK + 1)) log/cacti.log" > "$1"; }
