<?php
/** Offline regressions for the fixed, Git-managed public photographs. */
$root = dirname(__DIR__);
$base = '/custom/energo/images/';
$theme = $root.'/custom/energo/themes/';
$checks = 0;

function publicImageCheck($condition, $message)
{
    global $checks;
    if (!$condition) {
        fwrite(STDERR, "PUBLIC_IMAGES_FAILED: ".$message."\n");
        exit(1);
    }
    ++$checks;
}

function publicImageAttr($tag, $attribute)
{
    return preg_match('~(?:^|\s)'.preg_quote($attribute, '~').'="([^"]*)"~', $tag, $m) ? $m[1] : '';
}

$cases = array(
    // Template, original image, candidate stem, physical widths, critical image.
    array('site_start.php', 'home-hero-service-refined.webp', 'home-hero-service-refined', array(480, 768, 1200, 1505), true),
    array('about_content.php', 'about-final-hero.webp', 'about-final-hero', array(480, 768, 1120, 1536), true),
    array('about_content.php', 'about-final-laboratory.webp', 'about-final-laboratory', array(480, 768, 1120, 1448), false),
    array('about_content.php', 'about-final-maintenance.webp', 'about-final-maintenance', array(480, 768, 1120, 1448), false),
    array('about_content.php', 'about-final-responsible.jpg', 'about-final-responsible', array(480, 768, 920), false),
    array('about_content.php', 'about-final-mounting.webp', 'home-hero-service-refined', array(480, 768, 1200, 1505), false),
    array('about_content.php', 'about-final-boykov.webp', 'about-final-boykov', array(480, 640, 854), false),
    array('author_profile_content.php', 'author-profile-portrait.webp', 'author-profile-portrait', array(480, 640, 854), true),
    array('author_profile_content.php', 'author-profile-biography.webp', 'author-profile-biography', array(480, 640, 854), false),
);

publicImageCheck(
    hash_file('sha256', $root.$base.'about-final-mounting.webp') === hash_file('sha256', $root.$base.'home-hero-service-refined.webp'),
    'shared variants must match both original photographs'
);
foreach ($cases as $case) {
    list($template, $original, $stem, $widths, $critical) = $case;
    $html = file_get_contents($theme.$template);
    $url = $base.$original;
    $pattern = '~<img\b[^>]*\ssrc="'.preg_quote($url, '~').'"[^>]*>~';
    publicImageCheck(preg_match_all($pattern, $html, $matches) === 1, $original.' has a single original fallback');
    $img = $matches[0][0];
    $originalFile = $root.$url;
    $dimensions = getimagesize($originalFile);
    publicImageCheck($dimensions && (int)publicImageAttr($img, 'width') === $dimensions[0]
        && (int)publicImageAttr($img, 'height') === $dimensions[1], $original.' intrinsic size');
    publicImageCheck(publicImageAttr($img, 'decoding') === 'async', $original.' async decoding');
    if ($critical) {
        publicImageCheck(publicImageAttr($img, 'fetchpriority') === 'high'
            && publicImageAttr($img, 'loading') !== 'lazy', $original.' first screen is not lazy');
    } else {
        publicImageCheck(publicImageAttr($img, 'loading') === 'lazy'
            && publicImageAttr($img, 'fetchpriority') !== 'high', $original.' below first screen');
    }

    $isJpeg = substr($original, -4) === '.jpg';
    $tag = $img;
    if ($isJpeg) {
        publicImageCheck(preg_match('~<picture>\s*(<source\b[^>]*>)\s*'.preg_quote($img, '~').'\s*</picture>~', $html, $picture) === 1,
            $original.' picture with JPEG fallback');
        $tag = $picture[1];
        publicImageCheck(publicImageAttr($tag, 'type') === 'image/webp', $original.' WebP type');
    }
    publicImageCheck(publicImageAttr($tag, 'sizes') !== '', $original.' responsive sizes');
    $candidates = explode(',', publicImageAttr($tag, 'srcset'));
    publicImageCheck(count($candidates) === count($widths), $original.' candidate count');
    foreach ($widths as $index => $width) {
        $fullFallback = !$isJpeg && $width === $dimensions[0];
        $candidate = $fullFallback ? $url : $base.$stem.'-w'.$width.'.webp';
        publicImageCheck(trim($candidates[$index]) === $candidate.' '.$width.'w', $original.' candidate '.$width);
        $file = $root.$candidate;
        $actual = getimagesize($file);
        publicImageCheck($actual && $actual[0] === $width && $actual['mime'] === 'image/webp'
            && abs($actual[1] - $dimensions[1] * $width / $dimensions[0]) <= 1,
            $candidate.' WebP dimensions and proportions');
        if (!$fullFallback) {
            publicImageCheck(filesize($file) < filesize($originalFile), $candidate.' smaller than original');
        }
    }
}

echo "PUBLIC_IMAGES_OK=".$checks."\n";
