#!/usr/bin/env bash
set -Eeuo pipefail
umask 077
commit=${1:-}
[[ "$commit" =~ ^[a-f0-9]{40}$ ]] || { echo 'ARTICLE_SORT_FAILED=Supply the published commit'; exit 1; }
site=${NWD_SITE:-/home/i/infonwt4/nwdelectricity.ru/public_html}
[[ -f "$site/config.php" ]] || { echo 'ARTICLE_SORT_FAILED=Site not found'; exit 1; }
site=$(cd "$site" && pwd -P)
private="$HOME/.nwd-production"
mkdir -p "$private"
exec 9>"$private/deployment.lock"
flock -n 9 || { echo 'ARTICLE_SORT_FAILED=Another deployment is active'; exit 1; }
backup=$(mktemp -d "$private/article-sort-XXXXXXXX")
echo "ARTICLE_SORT_BACKUP=$backup"
phpbin=''
for p in /usr/local/php7.3/bin/php /usr/local/bin/php7.3 /opt/php73/bin/php /opt/php/7.3/bin/php php7.3 php73 /usr/local/php-cgi/7.3/bin/php /usr/local/php/7.3/bin/php php; do
    if command -v "$p" >/dev/null 2>&1 && "$p" -r 'exit(PHP_MAJOR_VERSION===7 && PHP_MINOR_VERSION===3?0:1);' 2>/dev/null; then phpbin=$p;break;fi
done
[[ -n "$phpbin" ]] || { echo 'ARTICLE_SORT_FAILED=PHP 7.3 required'; exit 1; }
step=github
rollback() {
    code=$?;trap - ERR;set +e
    echo "ARTICLE_SORT_FAILED=$code STEP=$step"
    if [[ -f "$backup/activated.json" ]]; then
        "$phpbin" "$source/tools/article-sort/files.php" restore "$source" "$site" "$backup"
    fi
    exit "$code"
}
trap rollback ERR
curl -fsSL --retry 2 --max-time 45 "https://api.github.com/repos/powder-rose/Nwdelectricity/commits/$commit/check-runs" -o "$backup/checks.json"
"$phpbin" -r '$j=json_decode(file_get_contents($argv[1]),true);foreach(array("Git contents and secrets","PHP 7.3 syntax") as $name){$ok=false;foreach($j["check_runs"]??array() as $r){if($r["name"]===$name&&$r["status"]==="completed"&&$r["conclusion"]==="success"){$ok=true;}}if(!$ok){fwrite(STDERR,"GITHUB_CHECK_NOT_READY=".$name."\n");exit(1);}}echo "GITHUB_CHECKS_OK\n";' "$backup/checks.json"
curl -fsSL --retry 2 --max-time 180 "https://codeload.github.com/powder-rose/Nwdelectricity/tar.gz/$commit" -o "$backup/source.tgz"
mkdir "$backup/source"
tar -xzf "$backup/source.tgz" -C "$backup/source" --strip-components=1
source="$backup/source"
step=source-preflight
"$phpbin" "$source/tools/article-sort/files.php" preflight "$source" "$site" "$backup"
for path in redaktsiya/lib/articles.php redaktsiya/index.php scripts/check-article-sort.php tools/article-sort/files.php; do
    "$phpbin" -n -l "$source/$path"
done
step=database-preflight
"$phpbin" "$source/scripts/check-article-sort.php" "$site" --preflight
step=activate
"$phpbin" "$source/tools/article-sort/files.php" install "$source" "$site" "$backup"
"$phpbin" "$source/tools/article-sort/files.php" verify "$source" "$site" "$backup"
step=database-check
"$phpbin" "$source/scripts/check-article-sort.php" "$site"
step=http-check
for asset in editor.js editor.css; do
    curl -fsS --max-time 45 "https://nwdelectricity.ru/redaktsiya/assets/$asset?nwd_release=$commit" -o "$backup/$asset"
    "$phpbin" -r '$h=function($p){return hash("sha256",str_replace("\r\n","\n",file_get_contents($p)));};if($h($argv[1])!==$h($argv[2])){fwrite(STDERR,"ARTICLE_SORT_ASSET_FAILED\n");exit(1);}' "$backup/$asset" "$source/redaktsiya/assets/$asset"
done
code=$(curl -sS --max-time 45 -o "$backup/login.html" -w '%{http_code}' "https://nwdelectricity.ru/redaktsiya/index.php?nwd_release=$commit")
[[ "$code" == 200 ]]
"$phpbin" -r '$h=file_get_contents($argv[1]);if(strpos($h,"Вход в редакцию")===false||strpos($h,"Панель временно недоступна")!==false){exit(1);}echo "ARTICLE_SORT_HTTP_OK\n";' "$backup/login.html"
trap - ERR
echo "ARTICLE_SORT_DEPLOY_OK=$commit"
echo 'PAGE=https://nwdelectricity.ru/redaktsiya/index.php'
