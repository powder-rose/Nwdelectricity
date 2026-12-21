<?php
/** Exercise the complete public-response gate without network, database or form submissions. */
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
// Use the real native parser and shared page blocks with the existing isolated adapters.
$argv=array(__FILE__,'--html');ob_start();require __DIR__.'/test-thermal-shell.php';$html=ob_get_clean();
if(strpos($html,'<body')===false){throw new RuntimeException('Native shell fixture failed');}
define('NWD_INS_PUBLIC_TEST',true);require __DIR__.'/check-thermal-public.php';
$counter='<div><img src="/tracking-pixel.gif" alt=""></div>';
$withCounter=str_replace('</head>',$counter.'</head>',$html);
// Demonstrate the production failure: HTML4 repair loses explicit body attributes.
$dom=new DOMDocument;$prev=libxml_use_internal_errors(true);$dom->loadHTML($withCounter,LIBXML_NONET);libxml_clear_errors();libxml_use_internal_errors($prev);
if(strpos($dom->getElementsByTagName('body')->item(0)->getAttribute('class'),'page-thermal')!==false){throw new RuntimeException('Tracking-pixel regression fixture no longer reproduces');}
$cases=array(
    array('native desktop',$html,true),
    array('libxml 2.7.8 heading whitespace',preg_replace('~<h1\b[^>]*>.*?</h1>~s','<h1 id="thermal-title">Тепловизионное<br> обследование<br> <span>электро<wbr>оборудования</span></h1>',$html,1),true),
    array('heading line break whitespace',preg_replace('~<h1\b[^>]*>.*?</h1>~s',"<h1>Тепловизионное\n<br>\tобследование<br><span>электрооборудования</span></h1>",$html,1),true),
    array('heading nonbreaking spaces',preg_replace('~<h1\b[^>]*>.*?</h1>~s','<h1>Тепловизионное&nbsp;обследование&nbsp;электрооборудования</h1>',$html,1),true),
    array('joined words without line break',preg_replace('~<h1\b[^>]*>.*?</h1>~s','<h1>Тепловизионное обследование электрооборудования<span>электроустановок</span></h1>',$html,1),false),
    array('changed heading word',preg_replace('~<h1\b[^>]*>.*?</h1>~s','<h1>Измерение<br>напряжения<br><span>заземляющих устройств</span></h1>',$html,1),false),
    array('changed heading order',preg_replace('~<h1\b[^>]*>.*?</h1>~s','<h1>Измерение<br>заземляющих устройств<br><span>сопротивления</span></h1>',$html,1),false),
    array('duplicate heading',preg_replace('~</h1>~','</h1><h1>Тепловизионное обследование электрооборудования</h1>',$html,1),false),
    array('head tracking pixel',$withCounter,true),
    array('head no-script counter',str_replace('</head>','<noscript>'.$counter.'</noscript></head>',$html),true),
    array('client script body literal',str_replace('</head>','<script>var markup="<body class=example>";</script></head>',$html),true),
    array('comment body literal',str_replace('</head>','<!-- <body class="example"> --></head>',$html),true),
    array('missing laboratory class',str_replace('page-thermal','page-old',$withCounter),false),
    array('partial class',str_replace('page-thermal','page-thermal-old',$withCounter),false),
    array('diagnostic body color',str_replace('<body class=','<body style="color:red" class=',$withCounter),false),
    array('duplicate body',str_replace('</body>','<body class="page-thermal"></body></body>',$html),false),
    array('duplicate main',str_replace('</main>','</main><main></main>',$html),false),
    array('missing body with comment imitation',preg_replace('~<body\b[^>]*>~','<!-- <body class="page-thermal"> -->',$html,1),false),
    array('missing body with script imitation',preg_replace('~<body\b[^>]*>~','<script>var markup="<body class=page-thermal>";</script>',$html,1),false),
    array('CMS error',$html.'[ERROR#4]',false),
    array('raw PHP',$html.'<?php echo 1; ?>',false),
    array('wrong H1',preg_replace('~<h1\b[^>]*>.*?</h1>~s','<h1>Wrong</h1>',$html,1),false),
    array('missing section',preg_replace('~<section\b[^>]*>.*?</section>~s','',$html,1),false),
    array('no form',str_replace('data-fn-form','data-absent-form',$html),false),
    array('no consent',str_replace('name="nwd_consent"','name="absent"',$html),false),
    array('missing FAQ',preg_replace('~<details\b[^>]*>.*?</details>~s','',$html,1),false),
    array('old internal link',str_replace('</main>','<a href="/services/teplovizionnyy-kontrol-sostoyaniya-elektrooborudovaniya/">Старая услуга</a></main>',$html),false),
    array('noindex',str_replace('</head>','<meta name="robots" content="noindex"></head>',$html),false),
    array('old price',str_replace('</main>','<p>11 000 руб.</p></main>',$html),false),
    array('legacy building claim',str_replace('</main>','<p>Поиск утечек тепла</p></main>',$html),false),
    array('old free visit',str_replace('</main>','<p>Бесплатный выезд специалиста</p></main>',$html),false),
    array('obsolete tariff table',str_replace('</main>','<table><tr><td>11000</td></tr></table></main>',$html),false),
    array('wrong visible price',preg_replace('~(<p class="thermal-price">).*?</p>~s','$1от 19 900 ₽</p>',$html,1),false),
    array('wrong structured price',str_replace('"minPrice":"4900"','"minPrice":"14900"',$html),false),
    array('wrong included work',str_replace($copy['costIncluded'],'Выезд согласуется отдельно.',$html),false),
    array('wrong canonical',str_replace('rel="canonical"','rel="alternate"',$html),false),
    array('missing structured data',str_replace('application/ld+json','application/json',$html),false),
);
$checked=0;
foreach($cases as $case){
    $accepted=true;
    try {nwdThermalValidatePublicResponse($case[1],$copy);} catch(RuntimeException $error){$accepted=false;}
    if($accepted!==$case[2]){throw new RuntimeException('Public gate failed: '.$case[0]);}
    $checked++;
}
if(!isset($nwdEmbeddedRenderMarker,$nwdEmbeddedShellMarker) || $nwdEmbeddedShellMarker!=='THERMAL_SHELL_OK=desktop'){throw new RuntimeException('Embedded shell check did not finish: thermal');}
echo $nwdEmbeddedRenderMarker."\n".$nwdEmbeddedShellMarker."\n";
echo 'THERMAL_PUBLIC_BEHAVIOR_OK='.$checked."\n";
