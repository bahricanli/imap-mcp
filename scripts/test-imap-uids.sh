#!/usr/bin/env bash
# Run from any directory with Docker and the Composer dependencies installed.
set -euo pipefail
cd "$(dirname "$0")/.."

export APP_KEY="base64:$(php -r 'echo base64_encode(random_bytes(32));')"
image=dovecot/dovecot:2.4.1
fixture_dir="$(mktemp -d)"
trap 'rm -rf "$fixture_dir"' EXIT
config="$fixture_dir/dovecot.conf"
cert="$fixture_dir/tls.crt"
key="$fixture_dir/tls.key"
openssl req -x509 -newkey rsa:2048 -noenc -days 1 -subj /CN=localhost \
    -addext subjectAltName=DNS:localhost -out "$cert" -keyout "$key" 2>/dev/null
touch "$config"
chmod 644 "$config" "$cert" "$key"

run_profile() (
    local profile="$1" capabilities="$2" container endpoint port rawlog
    rawlog="$fixture_dir/rawlog-$profile"
    mkdir -m 777 "$rawlog"

    printf 'protocol imap {\n  imap_capability = %s\n  rawlog_dir = /imap-test-rawlog\n}\n' "$capabilities" > "$config"
    container="$(docker run --detach --publish 127.0.0.1::31993 \
        --mount "type=bind,source=$config,target=/etc/dovecot/conf.d/99-uid-test.conf,readonly" \
        --mount "type=bind,source=$cert,target=/etc/dovecot/ssl/tls.crt,readonly" \
        --mount "type=bind,source=$key,target=/etc/dovecot/ssl/tls.key,readonly" \
        --mount "type=bind,source=$rawlog,target=/imap-test-rawlog" \
        --env USER_PASSWORD=imap-scope-test "$image")"
    trap 'if (( $? != 0 )); then docker logs "$container"; fi; docker rm -f "$container" >/dev/null' EXIT
    endpoint="$(docker port "$container" 31993/tcp)"
    port="${endpoint##*:}"

    for attempt in {1..40}; do
        if (exec 3<>"/dev/tcp/127.0.0.1/$port") 2>/dev/null; then
            printf 'Dovecot profile %s\n' "$profile"
            IMAP_TEST_PORT="$port" IMAP_TEST_PROFILE="$profile" IMAP_ALLOWED_ENDPOINTS="localhost:$port" \
                IMAP_TEST_RAWLOG_DIR="$rawlog" php -d "openssl.cafile=$cert" \
                vendor/bin/phpunit --do-not-cache-result tests/Integration
            return
        fi
        sleep 0.25
    done

    printf 'Dovecot profile %s did not start\n' "$profile" >&2
    return 1
)

run_profile move 'IMAP4rev1 MOVE UIDPLUS'
run_profile uidplus 'IMAP4rev1 UIDPLUS'
run_profile rev2 'IMAP4rev2'
run_profile unsupported 'IMAP4rev1'
