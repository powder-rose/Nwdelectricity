<?php
/** Presentation helpers for the inner pages that use the approved visual style. */
if (!defined('DIAFAN')) { exit; }

class NwdEditorialPages
{
	public static function isPrices($diafan)
	{
		$link = $diafan->_route->link((int) $diafan->_site->id);
		return trim((string) parse_url($link, PHP_URL_PATH), '/') === 'ceny';
	}

	public static function isEditorial($diafan)
	{
		return self::isLibrary($diafan) || self::isAuthorProfile($diafan) || self::isAbout($diafan) || self::isPrices($diafan) || self::isContacts($diafan) || self::isResponsible($diafan) || self::isBlog($diafan) || self::isMaintenance($diafan) || self::isServices($diafan) || (self::specializedService($diafan) !== null);
	}

    public static function isLibrary($diafan)
    {
        $link=(string)$diafan->_site->rewrite;
        if($link===''){$link=$diafan->_route->link((int)$diafan->_site->id);}
        return trim((string)parse_url($link,PHP_URL_PATH),'/')==='biblioteka';
    }

    /** Canonical specialized-service presentation mode; no prefix matching. */
    public static function specializedService($diafan)
    {
        $routes = array(
            'services/izmerenie-petli-faza-nul'=>'phase-neutral',
            'services/proverka-uzo'=>'rcd',
            'services/ispytanie-elektroinstrumenta'=>'power-tools',
            'services/elektroizmeritelnaya-laboratoriya'=>'laboratory',
            'services/zamer-soprotivleniya-izolyatsii'=>'insulation',
            'services/proverka-soprotivleniya-zazemliteley'=>'grounding',
            'services/proverka-avtomaticheskikh-vyklyuchateley'=>'breakers',
            'services/ispytanie-silovykh-kabelnykh-liniy-napryazheniem'=>'cables',
            'services/ekspluatatsionnye-i-priemo-sdatochnye-ispytaniya'=>'commissioning',
            'services/tekhnicheskiy-otchet-po-elektroizmereniyam'=>'tehotchet',
            'services/zamer-metallosvyazi'=>'continuity',
            'services/proverka-sistem-molniezaschity'=>'lightning',
            'services/poisk-mesta-povrezhdeniya-kabelya'=>'cablefault',
            'services/ispytanie-ustroystv-avr'=>'avr',
            'services/proverka-releynoy-apparatury'=>'relay',
            'services/proverka-fazirovki'=>'phasing',
            'services/teplovizionnoe-obsledovanie-elektrooborudovaniya'=>'thermal',
            'services/razrabotka-odnolineynoy-shemy'=>'single-line',
            'services/registratsiya-elektrolaboratorii'=>'registration-etl',
            'services/izmerenie-urovnya-osveschennosti-i-drugikh-svetotehnicheskih-parametrov'=>'illumination',
            'services/ispytaniya-promyshlennykh-obektov'=>'industrial',
            'services/remont-silovogo-kabelya-i-ustanovka-kabelnykh-muft'=>'cable-repair',
            'services/sostavlenie-pasporta-zazemlyayuschego-ustroystva'=>'grounding-passport',
            'services/izmerenie-udelnogo-soprotivleniya-grunta'=>'soil-resistivity',
            'services/proverka-srabatyvaniya-zaschity'=>'protection-operation',
            'services/proverka-fazirovki-ru-i-ikh-prisoedineniy'=>'phasing-ru',
            'services/razrabotka-dokumentov-po-ohrane-truda'=>'occupational-safety',
            'services/komplekt-dokumentov-po-pozharnoy-bezopasnosti'=>'fire-safety',
            'services/kontur-zazemleniya'=>'grounding-loop',
            'services/izmerenie-napryazheniya-prikosnoveniya-i-shaga'=>'touch-step-voltage',
            'services/izmerenie-napryazheniya-prikosnoveniya-v-avariynyh-rezhimah'=>'emergency-touch-voltage',
            'services/ispytaniya-silovykh-kabeley-s-propitannoy-izolyaciei'=>'paper-insulated-cable',
            'services/ispytaniya-silovykh-kabeley-s-izolyatsiey-iz-polietilena'=>'xlpe-cable',
            'services/vysokovoltnaya-laboratoriya-10-kv'=>'mobile-hv-lab',
            'services/vysokovoltnye-ispytaniya-6-10-kv'=>'hv-testing',
            'services/ispytaniya-silovykh-transformatorov'=>'power-transformer',
            'services/ispytanie-izmeritelnykh-transformatorov-toka-i-napryazheniya'=>'instrument-transformer',
            'services/ispytanie-predokhraniteley-napryazheniem-vyshe-1-kv'=>'hv-fuse',
            'services/ispytanie-maslyanykh-vyklyuchateley-v-eu-napryazheniem-do-35kv'=>'oil-breaker',
            'services/ispytanie-kondensatorov'=>'capacitor-testing',
            'services/izmerenie-pokazateley-kachestva-elektroenergii-pke'=>'power-quality',
            'services/izmerenie-raspredeleniya-toka-po-odnozhilnym-kabelyam'=>'current-distribution',
            'services/testirovanie-sks'=>'sks-testing',
            'services/ispytanie-trubchatykh-razryadnikov'=>'tubular-arrester',
        );
        $link = (string) $diafan->_site->rewrite;
        if ($link === '') { $link = $diafan->_route->link((int)$diafan->_site->id); }
        $path = trim((string)parse_url($link, PHP_URL_PATH), '/');
        return $routes[$path] ?? null;
    }

    public static function isTehotchet($diafan)
    {
        return self::specializedService($diafan) === 'tehotchet';
    }

    public static function isThermal($diafan)
    {
        return self::specializedService($diafan) === 'thermal';
    }

    public static function isPhasing($diafan)
    {
        return self::specializedService($diafan) === 'phasing';
    }

    public static function isRelay($diafan)
    {
        return self::specializedService($diafan) === 'relay';
    }

    public static function isAvr($diafan)
    {
        return self::specializedService($diafan) === 'avr';
    }

    public static function isCablefault($diafan)
    {
        return self::specializedService($diafan) === 'cablefault';
    }

    public static function isLightning($diafan)
    {
        return self::specializedService($diafan) === 'lightning';
    }

    public static function isContinuity($diafan)
    {
        return self::specializedService($diafan) === 'continuity';
    }

    public static function isCommissioning($diafan)
    {
        return self::specializedService($diafan) === 'commissioning';
    }

    public static function isCables($diafan)
    {
        return self::specializedService($diafan) === 'cables';
    }

    public static function isBreakers($diafan)
    {
        return self::specializedService($diafan) === 'breakers';
    }

    public static function isGrounding($diafan)
    {
        return self::specializedService($diafan) === 'grounding';
    }

    public static function isInsulation($diafan)
    {
        return self::specializedService($diafan) === 'insulation';
    }

    public static function isLaboratory($diafan)
    {
        return self::specializedService($diafan) === 'laboratory';
    }

    public static function isPowerTools($diafan)
    {
        return self::specializedService($diafan) === 'power-tools';
    }

    public static function isRcd($diafan)
    {
        return self::specializedService($diafan) === 'rcd';
    }

	public static function isPhaseNeutral($diafan)
    {
        return self::specializedService($diafan) === 'phase-neutral';
    }

	public static function isServices($diafan)
	{
		$link = (string) $diafan->_site->rewrite;
		if ($link === '') { $link = $diafan->_route->link((int) $diafan->_site->id); }
		return trim((string) parse_url($link, PHP_URL_PATH), '/') === 'services';
	}

	public static function isMaintenance($diafan)
	{
		$link = (string) $diafan->_site->rewrite;
		if ($link === '') { $link = $diafan->_route->link((int) $diafan->_site->id); }
		return trim((string) parse_url($link, PHP_URL_PATH), '/') === 'services/obsluzhivanie-elektroustanovok';
	}

	public static function isBlog($diafan)
	{
		$path=trim((string)parse_url((string)$diafan->_site->rewrite,PHP_URL_PATH),'/');
		if ($path==='') { $path=trim((string)parse_url($diafan->_route->link((int)$diafan->_site->id),PHP_URL_PATH),'/'); }
		return (bool)preg_match('~^articles(?:/|$)~',$path);
	}

	public static function isResponsible($diafan)
	{
		// A shop category belongs to /services/, but its active rewrite is the full service URL.
		$link = (string) $diafan->_site->rewrite;
		if ($link === '') { $link = $diafan->_route->link((int) $diafan->_site->id); }
		return trim((string) parse_url($link, PHP_URL_PATH), '/') === 'services/otvetstvennyy-za-elektrokhozyaystvo';
	}

	public static function isContacts($diafan)
	{
		$link = $diafan->_route->link((int) $diafan->_site->id);
		return trim((string) parse_url($link, PHP_URL_PATH), '/') === 'kontakty';
	}

    public static function isAuthorProfile($diafan)
    {
        $link = $diafan->_route->link((int)$diafan->_site->id);
        return trim((string)parse_url($link, PHP_URL_PATH), '/') === 'author/nikolay-boykov';
    }

	public static function isAbout($diafan)
	{
		$link = $diafan->_route->link((int) $diafan->_site->id);
		return trim((string) parse_url($link, PHP_URL_PATH), '/') === 'o-nas';
	}

	public static function aboutContent($html)
	{
		$replaced = false;
		return preg_replace_callback('~<img\b[^>]*>~i', function ($match) use (&$replaced) {
			if ($replaced || !preg_match('~\bsrc\s*=\s*(["\'])(.*?)\1~i', $match[0], $source)) {
				return $match[0];
			}
			$path = parse_url(html_entity_decode($source[2], ENT_QUOTES, 'UTF-8'), PHP_URL_PATH);
			if (ltrim((string) $path, '/') !== 'custom/energo/images/pic-single-article-2.jpg') {
				return $match[0];
			}
			$replaced = true;
			$image = htmlspecialchars(BASE_PATH . Custom::path('images/about-detail-editorial.png'), ENT_QUOTES, 'UTF-8');
			return '<figure class="about-visual"><img class="about-visual__image" src="' . $image . '" width="1086" height="1448" alt="Обслуживание электрооборудования" fetchpriority="high" decoding="async"></figure>';
		}, $html);
	}

	public static function priceContent($html)
	{
		if (!preg_match('~<ul\b[^>]*\bclass=["\'][^"\']*\bglobal-cats--price\b[^"\']*["\'][^>]*>.*?</ul>~is', $html, $navigation, PREG_OFFSET_CAPTURE)) {
			return $html;
		}
		$nav = $navigation[0][0];
		$nav = preg_replace_callback('~<a\b[^>]*>~i', function ($match) {
			if (!preg_match('~\bdata-tab=["\'](#[A-Za-z][A-Za-z0-9_-]*)["\']~', $match[0], $target)) {
				return $match[0];
			}
			return preg_replace('~\bhref=["\'][^"\']*["\']~i', 'href="' . $target[1] . '"', $match[0]);
		}, $nav);
		$offset = $navigation[0][1];
		$intro = substr($html, 0, $offset);
		$action = '<a class="price-intro__action button" href="#modal" data-fancybox data-src="#modal">Заявка на обслуживание<span aria-hidden="true">↗</span></a>';
		$intro = preg_replace('~</section>~i', $action . '</section>', $intro, 1);
		$tables = substr($html, $offset + strlen($navigation[0][0]));
		$tables = preg_replace('~<th(\s*>)~i', '<th scope="col"$1', $tables);
		return $intro . '<div class="price-catalog">' . $nav . $tables . '</div>';
	}
}
