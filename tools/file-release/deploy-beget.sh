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

existing_backup() {
    [[ -d "$1" && ! -L "$1" ]] || { echo 'FILE_RELEASE_FAILED=Supply existing backup' >&2; return 1; }
    local resolved
    resolved=$(cd "$1" && pwd -P)
    [[ $(dirname "$resolved") == "$private" && $(basename "$resolved") =~ ^file-release-[A-Za-z0-9]+$ ]] || {
        echo 'FILE_RELEASE_FAILED=Invalid backup location' >&2; return 1;
    }
    printf '%s\n' "$resolved"
}

if [[ ${1:-} == --rollback ]]; then
    [[ $# == 2 ]] || { echo 'FILE_RELEASE_FAILED=Supply existing backup'; exit 1; }
    backup=$(existing_backup "$2")
    php_release rollback "$site" "$backup"
    echo 'FILE_RELEASE_ROLLBACK_OK'
    exit 0
fi

commit=${1:-}
mode=${2:-}
[[ "$commit" =~ ^[a-f0-9]{40}$ && (( $# == 1 ) || ( $# == 2 && $mode == --preflight ) || ( $# == 3 && $mode == --prepared )) ]] || {
    echo 'Usage: deploy-beget.sh <main SHA> [--preflight | --prepared <backup>] | --rollback <backup>'; exit 1;
}
if [[ "$mode" == --prepared ]]; then
    backup=$(existing_backup "$3")
else
    backup=$(mktemp -d "$private/file-release-XXXXXXXX")
fi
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

download() { curl -qfsSL --retry 2 --max-time 90 "$1" -o "$2"; }
github_metadata() {
    local dir=$1
    download "$api/git/ref/heads/main" "$dir/main.json"
    download "$api/commits/$commit/check-runs?per_page=100&filter=latest" "$dir/checks.json"
    download "$api/commits/$commit" "$dir/commit.json"
    php_release github "$commit" "$dir/main.json" "$dir/checks.json" "$dir/commit.json"
    echo 'GITHUB_CHECKS_OK'
}
manifest_metadata() {
    local dir=$1 base
    php_release manifest-blob "$commit" "$dir/commit.json" "$backup/release.json"
    base=$(php_release base "$backup/release.json")
    download "$api/compare/$base...$commit?per_page=100" "$dir/comparison.json"
}
if [[ "$mode" != --prepared ]]; then
    github_metadata "$backup"
    step=manifest
    download "$raw/$commit/tools/file-release/release.json" "$backup/release.json"
    manifest_metadata "$backup"
    base=$(php_release base "$backup/release.json")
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
    php_release seal "$site" "$backup" "$commit" "$backup/commit.json" "$backup/comparison.json"
    echo 'FILE_RELEASE_PREFLIGHT_OK'
    echo "FILE_RELEASE_PREPARED=$commit"
    if [[ "$mode" == --preflight ]]; then exit 0; fi
fi

# Recheck under the same lock as activation. For a resumed release, fetch
# only fresh metadata; never recreate a source tree or backup.
step=prepared-recheck
recheck=$(mktemp -d "$backup/recheck-XXXXXXXX")
github_metadata "$recheck"
manifest_metadata "$recheck"
php_release verify-prepared "$site" "$backup" "$commit" "$recheck/commit.json" "$recheck/comparison.json"
# Check current main once more immediately before touching live files.
download "$api/git/ref/heads/main" "$recheck/main-before-activate.json"
php_release github "$commit" "$recheck/main-before-activate.json" "$recheck/checks.json" "$recheck/commit.json"
echo "FILE_RELEASE_VERIFIED=$commit"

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
            code=$(curl -qsS --max-time 45 -o "$response" -w '%{http_code}' "https://nwdelectricity.ru${route}?nwd_release=$commit")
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
    http|http-suite)
        php_release http-plan "$backup/release.json" > "$backup/http-plan.tsv"
        index=0
        while IFS=$'\t' read -r device path expected marker; do
            index=$((index+1))
            ua=()
            case "$device" in
                default) ;;
                desktop) ua=(-A 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/130.0.0.0 Safari/537.36') ;;
                mobile) ua=(-A 'Mozilla/5.0 (Linux; Android 13; Pixel 7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/130.0.0.0 Mobile Safari/537.36') ;;
                *) exit 1 ;;
            esac
            separator='?'; [[ "$path" != *\?* ]] || separator='&'
            response="$backup/smoke-response-$index"
            if [[ "$device" == default ]]; then response="$backup/smoke-response"; fi
            code=$(curl -qsS --max-time 45 "${ua[@]}" -H 'Cache-Control: no-cache' -o "$response" -w '%{http_code}' "https://nwdelectricity.ru${path}${separator}nwd_release=$commit&nwd_check=$index")
            if [[ "$code" != "$expected" ]] || ! grep -Fq -- "$marker" "$response"; then
                echo "FILE_RELEASE_HTTP_FAILED=$device:$path HTTP=$code"
                exit 1
            fi
            echo "FILE_RELEASE_HTTP_ROUTE_OK=$device:$path"
        done < "$backup/http-plan.tsv"
        [[ "$index" -gt 0 ]]
        echo "FILE_RELEASE_HTTP_CASES=$index/$index"
        echo 'FILE_RELEASE_HTTP_OK'
        ;;
    *) exit 1 ;;
esac
step=complete
php_release complete "$site" "$backup" "$commit"
active=0
echo "FILE_RELEASE_DEPLOY_OK=$commit"
