#!/usr/bin/env bash
# Uploads a release made by build.sh to Hostinger and puts it live. Run by the deploy workflow.
# usage: deploy.sh <release folder>, with the HOSTINGER_* settings in the environment (see README.md)
set -euo pipefail
release=${1:?usage: deploy.sh <release folder>}
port=${HOSTINGER_PORT:-65002}

for name in HOSTINGER_HOST HOSTINGER_USER HOSTINGER_FINGERPRINT HOSTINGER_SSH_KEY HOSTINGER_DOMAIN; do
    [ -n "${!name:-}" ] || { echo "ERROR: the secret $name is missing. See webapp/README.md." >&2; exit 1; }
done
[[ $HOSTINGER_DOMAIN =~ ^[A-Za-z0-9.-]+$ ]] || { echo "ERROR: HOSTINGER_DOMAIN must be only the domain, without https:// or /." >&2; exit 1; }

tries=${DEPLOY_TRIES:-6}
pause=${DEPLOY_PAUSE:-15} # seconds

tmp=$(mktemp -d)
ssh=()
server=
cleanup() {
    if [ -S "$tmp/link" ]; then "${ssh[@]}" -O exit "$server" 2>/dev/null || true; fi
    rm -rf "$tmp"
}
trap cleanup EXIT
(umask 077 && printf '%s\n' "$HOSTINGER_SSH_KEY" | tr -d '\r' > "$tmp/key")

# Hostinger's SSH sometimes does not answer for a moment, so connecting is tried a few times.
# Only connecting: once the site is being changed, nothing is repeated.
no_answer() {
    if [ "$1" -ge "$tries" ]; then
        echo "ERROR: no answer from the server after $tries tries. Is SSH switched on in hPanel?" >&2
        exit 1
    fi
    echo "No answer from the server (try $1 of $tries). Trying again in $pause seconds."
    sleep "$pause"
}

# Trust the server only if its key is the one hPanel shows
for ((try = 1; ; try++)); do
    ssh-keyscan -T 15 -t ed25519 -p "$port" "$HOSTINGER_HOST" > "$tmp/known_hosts" 2>/dev/null || true
    if [ -s "$tmp/known_hosts" ]; then break; fi
    no_answer "$try"
done
if [ "$(ssh-keygen -lf "$tmp/known_hosts" | awk '{print $2}')" != "$HOSTINGER_FINGERPRINT" ]; then
    echo "ERROR: the server's ED25519 fingerprint is not HOSTINGER_FINGERPRINT. Nothing was sent." >&2
    exit 1
fi

ssh=(ssh -p "$port" -i "$tmp/key" -o IdentitiesOnly=yes -o BatchMode=yes -o ConnectTimeout=20
    -o StrictHostKeyChecking=yes -o "UserKnownHostsFile=$tmp/known_hosts"
    -o "ControlPath=$tmp/link" -o ServerAliveInterval=15)
server="$HOSTINGER_USER@$HOSTINGER_HOST"
site="domains/$HOSTINGER_DOMAIN" # relative to the home folder

# Open one connection that every step below shares
for ((try = 1; ; try++)); do
    if "${ssh[@]}" -o ControlMaster=yes -o ControlPersist=yes -fN "$server" 2> "$tmp/error"; then break; fi
    cat "$tmp/error" >&2
    if grep -q 'Permission denied' "$tmp/error"; then
        echo "ERROR: the server refused the key. Check HOSTINGER_USER, HOSTINGER_SSH_KEY and the SSH keys in hPanel." >&2
        exit 1
    fi
    no_answer "$try"
done

"${ssh[@]}" "$server" "test -f $site/inapro-app/.env" || {
    echo "ERROR: $site/inapro-app/.env does not exist on the server. Check HOSTINGER_DOMAIN." >&2
    exit 1
}
"${ssh[@]}" "$server" "mkdir -p -m 700 $site/inapro-deploy/new"
rsync -az --delete -e "${ssh[*]}" "$release/" "$server:$site/inapro-deploy/new/"
rsync -az -e "${ssh[*]}" "$(dirname "$0")/remote-deploy.sh" "$server:$site/inapro-deploy/"

mode=
if [ "${RESET_DEMO:-}" = true ]; then mode=reset; fi
printf '%s\n' "${DEMO_PASSWORD:-}" | "${ssh[@]}" "$server" "bash $site/inapro-deploy/remote-deploy.sh \"\$HOME/$site\" $mode"

status=$(curl -sS -o /dev/null --max-time 20 --retry 3 -w '%{http_code}' "https://$HOSTINGER_DOMAIN/login" || true)
echo "https://$HOSTINGER_DOMAIN/login answered $status"
case $status in
    2* | 3*) ;;
    403 | 429) echo "::warning::Hostinger blocked the automatic check. Open the site to confirm it works." ;;
    *) echo "ERROR: the new version is in place but the site does not answer properly." >&2; exit 1 ;;
esac
