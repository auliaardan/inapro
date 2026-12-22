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

tmp=$(mktemp -d)
trap 'rm -rf "$tmp"' EXIT
(umask 077 && printf '%s\n' "$HOSTINGER_SSH_KEY" | tr -d '\r' > "$tmp/key")

# Trust the server only if its key is the one hPanel shows
ssh-keyscan -T 15 -t ed25519 -p "$port" "$HOSTINGER_HOST" > "$tmp/known_hosts" 2>/dev/null || true
[ -s "$tmp/known_hosts" ] || { echo "ERROR: no answer from the server. Is SSH switched on in hPanel?" >&2; exit 1; }
if [ "$(ssh-keygen -lf "$tmp/known_hosts" | awk '{print $2}')" != "$HOSTINGER_FINGERPRINT" ]; then
    echo "ERROR: the server's ED25519 fingerprint is not HOSTINGER_FINGERPRINT. Nothing was sent." >&2
    exit 1
fi

ssh=(ssh -p "$port" -i "$tmp/key" -o IdentitiesOnly=yes -o BatchMode=yes -o ConnectTimeout=20
    -o StrictHostKeyChecking=yes -o "UserKnownHostsFile=$tmp/known_hosts")
server="$HOSTINGER_USER@$HOSTINGER_HOST"
site="domains/$HOSTINGER_DOMAIN" # relative to the home folder

"${ssh[@]}" "$server" "test -f $site/inapro-app/.env" || {
    echo "ERROR: could not sign in, or $site/inapro-app/.env does not exist on the server." >&2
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
