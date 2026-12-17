#!/usr/bin/env bash
set -Eeuo pipefail
umask 077

site=/home/i/infonwt4/nwdelectricity.ru/public_html
private="$HOME/.nwd-production"
repo=powder-rose/Nwdelectricity
api="https://api.github.com/repos/$repo"
raw="https://raw.githubusercontent.com/$repo"
helper="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd -P)/release.php"
[[ -f "$site/config.php" && -f "$helper" ]] || { echo 'FILE_RELEASE_FAILED=Site or tool not found'; exit 1; }
site=$(cd "$site" && pwd -P)
mkdir -p "$private"
private=$(cd "$private" && pwd -P)
[[ "$private/" != "$site/"* && "$site/" != "$private/"* ]] || { echo 'FILE_RELEASE_FAILED=Backup must be outside site'; exit 1; }
exec 9>"$private/deployment.lock"
flock -n 9 || { echo 'FILE_RELEASE_FAILED=Another deployment is active'; exit 1; }

phpbin=''
for p in /usr/local/php7.3/bin/php /usr/local/bin/php7.3 /opt/php73/bin/php /opt/php/7.3/bin/php php7.3 php73 /usr/local/php-cgi/7.3/bin/php /usr/local/php/7.3/bin/php php; do
    if command -v "$p" >/dev/null 2>&1 && "$p" -r 'exit(PHP_MAJOR_VERSION===7 && PHP_MINOR_VERSION===3 ? 0 : 1);' 2>/dev/null; then
        phpbin=$p; break
    fi
done
[[ -n "$phpbin" ]] || { echo 'FILE_RELEASE_FAILED=PHP 7.3 required'; exit 1; }
php_release() { "$phpbin" -d display_errors=0 -d log_errors=0 "$helper" "$@"; }

if [[ ${1:-} == --rollback ]]; then
    [[ $# == 2 && -d "$2" && ! -L "$2" ]] || { echo 'FILE_RELEASE_FAILED=Supply existing backup'; exit 1; }
    backup=$(cd "$2" && pwd -P)
    [[ $(dirname "$backup") == "$private" && $(basename "$backup") =~ ^file-release-[A-Za-z0-9]+$ ]] || { echo 'FILE_RELEASE_FAILED=Invalid backup location'; exit 1; }
    php_release rollback "$site" "$backup"
    echo 'FILE_RELEASE_ROLLBACK_OK'
    exit 0
fi

commit=${1:-}
[[ "$commit" =~ ^[a-f0-9]{40}$ && $# -le 2 && (${2:-} == '' || ${2:-} == --preflight) ]] || {
    echo 'Usage: deploy-beget.sh <main SHA> [--preflight] | --rollback <backup>'; exit 1;
}
backup=$(mktemp -d "$private/file-release-XXXXXXXX")
echo "FILE_RELEASE_BACKUP=$backup"
step=github
active=0
finish() {
    code=$?
    trap - EXIT
    if [[ "$code" != 0 ]]; then
        echo "FILE_RELEASE_FAILED=$code STEP=$step"
        if [[ "$active" == 1 ]]; then
            if php_release rollback "$site" "$backup"; then
                echo 'FILE_RELEASE_ROLLBACK_OK'
            else
                echo 'FILE_RELEASE_ROLLBACK_FAILED'
            fi
        fi
    fi
    exit "$code"
}
trap finish EXIT
trap 'exit 130' INT
trap 'exit 143' TERM

download() { curl -fsSL --retry 2 --max-time 90 "$1" -o "$2"; }
download "$api/git/ref/heads/main" "$backup/main.json"
download "$api/commits/$commit/check-runs?per_page=100&filter=latest" "$backup/checks.json"
download "$api/commits/$commit" "$backup/commit.json"
php_release github "$commit" "$backup/main.json" "$backup/checks.json" "$backup/commit.json"
echo 'GITHUB_CHECKS_OK'

step=manifest
download "$raw/$commit/tools/file-release/release.json" "$backup/release.json"
base=$(php_release base "$backup/release.json")
download "$api/compare/$base...$commit?per_page=100" "$backup/comparison.json"
php_release plan "$backup/release.json" "$backup/comparison.json" > "$backup/plan.tsv"

step=source-preflight
while IFS=$'\t' read -r status path; do
    mkdir -p "$backup/source/$(dirname "$path")"
    download "$raw/$commit/$path" "$backup/source/$path"
    if [[ "$status" == modified ]]; then
        mkdir -p "$backup/base/$(dirname "$path")"
        download "$raw/$base/$path" "$backup/base/$path"
    fi
    if [[ "$path" == *.php ]]; then "$phpbin" -n -d short_open_tag=1 -l "$backup/source/$path"; fi
done < "$backup/plan.tsv"
php_release preflight "$site" "$backup"
echo 'FILE_RELEASE_PREFLIGHT_OK'
if [[ ${2:-} == --preflight ]]; then exit 0; fi

step=main-recheck
download "$api/git/ref/heads/main" "$backup/main-before-activate.json"
php_release github "$commit" "$backup/main-before-activate.json" "$backup/checks.json" "$backup/commit.json"

step=activate
active=1
php_release activate "$site" "$backup"
step=smoke
check=$(php_release check "$backup/release.json")
IFS=$'\t' read -r type path expected marker <<< "$check"
case "$type" in
    article-list) php_release article-list "$site" ;;
    php-compatibility)
        # Read-only checks on the existing PHP runtime; no configuration or DB migrations.
        php_release article-list "$site"
        for route in / /redaktsiya/index.php; do
            if [[ "$route" == / ]]; then response="$backup/smoke-home.html"; else response="$backup/smoke-editor.html"; fi
            code=$(curl -sS --max-time 45 -o "$response" -w '%{http_code}' "https://nwdelectricity.ru${route}?nwd_release=$commit")
            [[ "$code" == 200 && -s "$response" ]]
            grep -Eiq '<html([[:space:]>])' "$response"
            if grep -Eiq 'DIAFAN\.CMS Fatal Error|Fatal error|Parse error|Uncaught (Error|TypeError|Exception)|\[ERROR#[0-9]+\]' "$response"; then
                echo "PHP_COMPATIBILITY_SMOKE_FAILED=$route"
                exit 1
            fi
            if [[ "$route" == /redaktsiya/index.php ]]; then
                grep -Fq 'name="password"' "$response"
                grep -Fq 'name="csrf"' "$response"
            fi
            echo "PHP_COMPATIBILITY_HTTP_OK=$route"
        done
        ;;
    http)
        separator='?'; [[ "$path" != *\?* ]] || separator='&'
        code=$(curl -sS --max-time 45 -o "$backup/smoke-response" -w '%{http_code}' "https://nwdelectricity.ru${path}${separator}nwd_release=$commit")
        [[ "$code" == "$expected" ]]
        grep -Fq -- "$marker" "$backup/smoke-response"
        echo 'FILE_RELEASE_HTTP_OK'
        ;;
    *) exit 1 ;;
esac
active=0
echo "FILE_RELEASE_DEPLOY_OK=$commit"
