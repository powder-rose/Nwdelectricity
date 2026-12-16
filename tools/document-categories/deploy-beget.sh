#!/usr/bin/env bash
set -Eeuo pipefail
umask 077
commit=${1:-}
[[ "$commit" =~ ^[a-f0-9]{40}$ ]] || { echo 'DOCUMENT_CATEGORIES_FAILED=Supply merged GitHub commit'; exit 1; }
site=${NWD_SITE:-/home/i/infonwt4/nwdelectricity.ru/public_html}
[[ -f "$site/config.php" ]] || { echo 'DOCUMENT_CATEGORIES_FAILED=Site not found'; exit 1; }
site=$(cd "$site" && pwd -P)
private="$HOME/.nwd-production"
mkdir -p "$private"
exec 9>"$private/deployment.lock"
flock -n 9 || { echo 'DOCUMENT_CATEGORIES_FAILED=Another deployment is active'; exit 1; }
backup=$(mktemp -d "$private/document-categories-XXXXXXXX")
echo "DOCUMENT_CATEGORIES_BACKUP=$backup"
phpbin=''
for p in /usr/local/php7.3/bin/php /usr/local/bin/php7.3 /opt/php73/bin/php /opt/php/7.3/bin/php php7.3 php73 /usr/local/php-cgi/7.3/bin/php /usr/local/php/7.3/bin/php php; do
  if command -v "$p" >/dev/null 2>&1 && "$p" -r 'exit(PHP_MAJOR_VERSION===7 && PHP_MINOR_VERSION===3?0:1);' 2>/dev/null; then phpbin=$p;break;fi
done
[[ -n "$phpbin" ]] || { echo 'DOCUMENT_CATEGORIES_FAILED=PHP 7.3 required'; exit 1; }
source="$backup/source"
step=github
rollback() {
  code=$?;trap - ERR;set +e
  echo "DOCUMENT_CATEGORIES_FAILED=$code STEP=$step"
  if [[ -f "$backup/database.json" ]]; then
    "$phpbin" "$source/scripts/install-library.php" --root="$site" --rollback="$backup/database.json" || { echo "DOCUMENT_CATEGORIES_MANUAL_ROLLBACK_REQUIRED=$backup"; exit "$code"; }
  fi
  if [[ -f "$backup/activated.json" ]]; then
    "$phpbin" "$source/tools/document-categories/files.php" restore "$source" "$site" "$backup" || { echo "DOCUMENT_CATEGORIES_MANUAL_ROLLBACK_REQUIRED=$backup"; exit "$code"; }
    "$phpbin" "$source/scripts/install-library.php" --root="$site" --clear-cache
  fi
  exit "$code"
}
trap rollback ERR
curl -fsSL --retry 2 --max-time 45 "https://api.github.com/repos/powder-rose/Nwdelectricity/commits/$commit/check-runs" -o "$backup/checks.json"
"$phpbin" -r '$j=json_decode(file_get_contents($argv[1]),true);foreach(array("Git contents and secrets","PHP 7.3 syntax") as $name){$ok=false;foreach($j["check_runs"]??array() as $r){if($r["name"]===$name&&$r["status"]==="completed"&&$r["conclusion"]==="success"){$ok=true;}}if(!$ok){fwrite(STDERR,"GITHUB_CHECK_NOT_READY=".$name."\n");exit(1);}}echo "GITHUB_CHECKS_OK\n";' "$backup/checks.json"
curl -fsSL --retry 2 --max-time 180 "https://codeload.github.com/powder-rose/Nwdelectricity/tar.gz/$commit" -o "$backup/source.tgz"
mkdir "$source"
tar -xzf "$backup/source.tgz" -C "$source" --strip-components=1
step=source-preflight
"$phpbin" "$source/tools/document-categories/files.php" preflight "$source" "$site" "$backup"
while IFS= read -r path; do "$phpbin" -n -l "$source/$path"; done < <("$phpbin" -r '$j=json_decode(file_get_contents($argv[1]),true);foreach($j["files"] as $f){if(substr($f["path"],-4)===".php")echo $f["path"]."\n";}' "$source/tools/document-categories/release.json")
step=php-checks
"$phpbin" "$source/scripts/test-document-views.php"
"$phpbin" "$source/scripts/test-document-library.php"
"$phpbin" "$source/scripts/test-document-library-index.php"
"$phpbin" "$source/scripts/test-document-request.php"
step=database
# Additive tables only. Retain them during file rollback, including any genuine views.
"$phpbin" "$source/scripts/install-document-views.php" --root="$site" --install
step=activate
"$phpbin" "$source/tools/document-categories/files.php" install "$source" "$site" "$backup"
"$phpbin" "$source/tools/document-categories/files.php" verify "$source" "$site" "$backup"
step=library-database
"$phpbin" "$source/scripts/install-library.php" --root="$site" --check
"$phpbin" "$source/scripts/install-library.php" --root="$site" --backup="$backup/database.json"
step=public-check
base=https://nwdelectricity.ru
fetch() { curl -fsS --retry 2 --max-time 45 -H 'Cache-Control: no-cache' "$1" -o "$2"; }
fetch "$base/biblioteka/?nwd_release=$commit" "$backup/library.html"
link_catalog=$("$phpbin" "$source/scripts/check-library-public.php" main "$backup/library.html")
link=$("$phpbin" "$source/scripts/check-document-views-public.php" library "$backup/library.html" "$backup/counts-request.json")
[[ "$link_catalog" == "$link" ]]
echo "LIBRARY_PUBLIC_MAIN_OK"
for category in iot job production protocol journal order; do
  fetch "$base/biblioteka/?type=$category&nwd_release=$commit" "$backup/filter-$category.html"
  "$phpbin" "$source/scripts/check-library-public.php" filtered "$backup/filter-$category.html" "$category"
  echo "LIBRARY_CATEGORY_PUBLIC_OK=$category"
done
fetch "$base${link%%#*}?nwd_release=$commit" "$backup/article.html"
"$phpbin" "$source/scripts/check-document-views-public.php" article "$backup/article.html" "$backup/counts-request.json"
"$phpbin" "$source/scripts/check-library-public.php" article "$backup/article.html" "${link#*#}"
fetch "$base/articles/?nwd_release=$commit" "$backup/blog.html"
"$phpbin" "$source/scripts/check-library-public.php" blog "$backup/blog.html"
# Check the production endpoint without adding a view.
curl -fsS --max-time 30 -H "Origin: $base" -H 'Sec-Fetch-Site: same-origin' -H 'Content-Type: application/json' --data-binary "@$backup/counts-request.json" "$base/redaktsiya/document-views.php" -o "$backup/counts.json"
"$phpbin" -r '$p=json_decode(file_get_contents($argv[1]),true)["documents"][0];$r=json_decode(file_get_contents($argv[2]),true);$v=$r["counts"][$p["article"].":".$p["document"]]??null;if(!is_int($v)||$v<0)exit(1);echo "DOCUMENT_VIEWS_PUBLIC_COUNTS_OK\n";' "$backup/counts-request.json" "$backup/counts.json"
for asset in redaktsiya/assets/document-views.css redaktsiya/assets/document-views.js; do
  fetch "$base/$asset?nwd_release=$commit" "$backup/asset"
  "$phpbin" -r '$h=function($p){return hash("sha256",str_replace("\r\n","\n",file_get_contents($p)));};if($h($argv[1])!==$h($argv[2]))exit(1);' "$backup/asset" "$source/$asset"
done
trap - ERR
echo "DOCUMENT_CATEGORIES_DEPLOY_OK=$commit"
echo 'PAGE=https://nwdelectricity.ru/biblioteka/'
