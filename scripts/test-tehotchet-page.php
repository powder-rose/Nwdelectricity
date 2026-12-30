<?php
/** In-memory native migration adapter: no real database or external writes. */
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
define('DIAFAN',true);require __DIR__.'/tehotchet-page.php';
$copy=require dirname(__DIR__).'/custom/energo/themes/tehotchet_content.php';
$state=array();$checks=0;
function labAssert($ok,$label){global $checks;if(!$ok){throw new RuntimeException($label);}$checks++;}
function labReject(callable $fn){try{$fn();}catch(RuntimeException $e){return true;}return false;}
function panelTable($table){return 'fixture_'.$table;}
function panelHtml($text){return htmlspecialchars($text,ENT_QUOTES | ENT_SUBSTITUTE,'UTF-8');}
function panelDb(){return (object)array('insert_id'=>321);}
function panelRows($sql,$args=array()){
 global $state;
 if(strpos($sql,'FROM fixture_rewrite')!==false){return $state['routes'];}
 if(strpos($sql,'FROM fixture_shop_price')!==false){return $state['prices']??array();}
 if(strpos($sql,'FROM fixture_map_index')!==false){return $state['maps'];}
 if(strpos($sql,'FROM fixture_site_parents')!==false){return array(array('parent_id'=>1));}
 throw new RuntimeException('Unexpected list: '.$sql);
}
function panelRow($sql,$args=array()){
 global $state;
 if(strpos($sql,'FROM fixture_shop_price')!==false){foreach(($state['prices']??array()) as $price){if((int)$price['id']===$args[0]){return $price;}}return null;}
 if(strpos($sql,'FROM fixture_redirect')!==false){return $state['redirect'];}
 if(strpos($sql,'JOIN fixture_rewrite')!==false){return array('id'=>10);}
 if(preg_match('/FROM fixture_(site|shop|shop_category) WHERE id=\?/',$sql,$m)){
  labAssert($m[1]===$state['table'] && $args[0]===(int)$state['row']['id'],'read correct native target');return $state['row'];
 }
 throw new RuntimeException('Unexpected single: '.$sql);
}
function panelQuery($sql,$args=array()){
 global $state;
 if(strpos($sql,'UPDATE fixture_map_index')===0){
  foreach($state['maps'] as &$map){if((int)$map['id']===$args[1]){$map['timeedit']=(string)$args[0];}}unset($map);return;
 }
 if(strpos($sql,'UPDATE fixture_shop_price')===0){foreach($state['prices'] as &$price){if((int)$price['id']===$args[1]){$price['price']=$args[0];}}unset($price);return;}
 if(strpos($sql,'UPDATE fixture_')===0){
  preg_match_all('/`(\w+)`=\?/',$sql,$m);foreach($m[1] as $i=>$key){$state['row'][$key]=(string)$args[$i];}$state['writes']++;return;
 }
 if(strpos($sql,'INSERT INTO fixture_map_index')===0){$state['maps']=array(array('id'=>'8','url'=>$args[0],'module_name'=>$args[1],'element_id'=>(string)$args[2],'element_type'=>$args[3]));return;}
 if(strpos($sql,'DELETE FROM fixture_map_index')===0){$state['maps']=array();return;}
 if(strpos($sql,'INSERT INTO fixture_site SET')===0){
  $state['table']='site';$state['row']=array('id'=>'321','name1'=>$args[1],'title_meta1'=>$args[2],'descr1'=>$args[3],'canonical1'=>$args[4],'noindex'=>'0','map_no_show'=>'0','timeedit'=>(string)$args[5],'act1'=>'1','trash'=>'0','access'=>'0','theme'=>'tehotchet.php','text1'=>'');return;
 }
 if(strpos($sql,'INSERT INTO fixture_rewrite')===0){$state['routes']=array(array('module_name'=>'site','element_type'=>'element','element_id'=>'321'));return;}
 if(strpos($sql,'INSERT INTO fixture_site_parents')===0){return;}
 if(strpos($sql,'DELETE FROM fixture_rewrite')===0){$state['routes']=array();return;}
 if(strpos($sql,'DELETE FROM fixture_site_parents')===0){return;}
 if(strpos($sql,'DELETE FROM fixture_site')===0){$state['row']=null;return;}
 throw new RuntimeException('Unexpected write: '.$sql);
}
function fixture($module='shop',$type='cat'){
 global $state;$table=nwdRcdLaboratoryTable($module,$type);
 $state=array('routes'=>array(array('module_name'=>$module,'element_type'=>$type,'element_id'=>'42')),'table'=>$table,'row'=>array('id'=>'42','name1'=>'Старое имя','title_meta1'=>'Старый title','descr1'=>'Старое описание','canonical1'=>'','noindex'=>'0','map_no_show'=>'0','timeedit'=>'10','act1'=>'1','trash'=>'0','access'=>'0','text1'=>'<p>Старое содержимое, другие служебные данные.</p>','theme'=>'module.php','unrelated'=>'unchanged'),'maps'=>array(array('id'=>'9','url'=>'existing-native-sitemap','element_id'=>'42','module_name'=>$module,'element_type'=>$type)),'redirect'=>null,'prices'=>array(),'writes'=>0);
}
putenv('NWD_LOCAL=0');
foreach(array(array('site','element'),array('shop','cat'),array('shop','element')) as $case){
 fixture(...$case);$before=$state;nwdTrpInstall($copy,1,false,true);labAssert($state===$before,'preflight is read-only');
 $record=nwdTrpInstall($copy,1,false,false);
 labAssert($state['row']['id']==='42' && $state['routes']===$before['routes'],'route and identity remain unchanged');
 labAssert($state['row']['text1']===$before['row']['text1'] && $state['row']['unrelated']==='unchanged','legacy source and unrelated native fields retained for rollback');
 labAssert($state['row']['title_meta1']===panelHtml($copy['seoTitle']) && $state['row']['descr1']===panelHtml($copy['description']),'native SEO updated on resolved table');
 labAssert($state['maps']===$before['maps'],'existing sitemap entry preserved');
 labAssert($state['row']['theme']==='tehotchet.php' && $record['before']['theme']==='module.php','native target selects the laboratory shell and backs up the previous theme');
 $current=$state;nwdTrpInstall($copy,1,false,false);labAssert($state===$current,'repeat installation does not change native metadata or time');
 nwdTrpRollback($copy,$record);labAssert($state['row']===$before['row'],'native record restored exactly');
}
fixture();$state['maps']=array();$before=$state;$saved=nwdTrpInstall($copy,1,false,false);labAssert($saved['map_created'] && count($state['maps'])===1,'missing map entry added only for this native route');nwdTrpRollback($copy,$saved);labAssert(!$state['maps'] && $state['row']===$before['row'],'rollback removes only newly added map entry');
fixture();$state['row']['counter']='9';$saved=nwdTrpInstall($copy,1,false,false);$state['row']['counter']='10';nwdTrpRollback($copy,$saved);labAssert($state['row']['counter']==='10','traffic counters do not block metadata rollback or get overwritten');
fixture();$saved=nwdTrpInstall($copy,1,false,false);$state['row']['text1']='Independent editor change';labAssert(labReject(function()use($copy,$saved){nwdTrpRollback($copy,$saved);}), 'post-install editor changes block destructive rollback');
fixture();$state['routes']=array();labAssert(labReject(function()use($copy){nwdTrpInstall($copy,1,false,false);}), 'missing production route is not created');labAssert(labReject(function()use($copy){nwdTrpInstall($copy,1,true,false);}), 'local bootstrap flag rejected in production');
putenv('NWD_LOCAL=1');nwdTrpInstall($copy,1,true,true);labAssert(!$state['routes'],'local bootstrap preflight does not create page');$saved=nwdTrpInstall($copy,1,true,false);labAssert($saved['created'] && $saved['id']===321,'explicit local bootstrap creates intended page');nwdTrpRollback($copy,$saved);labAssert(!$state['routes'] && !$state['row'],'local bootstrap rollback removes created page');
fixture();$state['routes'][]=$state['routes'][0];labAssert(labReject(function()use($copy){nwdTrpInstall($copy,1,false,false);}), 'ambiguous native routes rejected');
fixture();$state['redirect']=array('id'=>3);labAssert(labReject(function()use($copy){nwdTrpInstall($copy,1,false,false);}), 'existing redirect conflict rejected');
foreach(array('act1'=>'0','trash'=>'1','access'=>'1') as $key=>$value){fixture();$state['row'][$key]=$value;labAssert(labReject(function()use($copy){nwdTrpInstall($copy,1,false,false);}), 'private or archived target rejected');}
fixture();unset($state['row']['title_meta1']);labAssert(labReject(function()use($copy){nwdTrpInstall($copy,1,false,false);}), 'incomplete schema blocks updates');
require dirname(__DIR__).'/custom/energo/themes/editorial_pages.php';
foreach(array($copy['path'], '/'.$copy['path'].'/', 'https://nwdelectricity.ru/'.$copy['path'].'/?q=1') as $path){$d=(object)array('_site'=>(object)array('rewrite'=>$path));labAssert(NwdEditorialPages::isTehotchet($d),'laboratory dispatch matches exact page');}
foreach(array('services','services/proverka-uzo',$copy['path'].'/child') as $path){$d=(object)array('_site'=>(object)array('rewrite'=>$path));labAssert(!NwdEditorialPages::isTehotchet($d),'other pages keep their existing dispatch');}
foreach(array(array(array('id'=>'7','price'=>'12000')),array(array('id'=>'7','price'=>'12000'),array('id'=>'8','price'=>'222'))) as $prices){
 fixture('shop','element');$state['prices']=$prices;$before=$state;$saved=nwdTrpInstall($copy,1,false,false);labAssert($state['prices']===$prices,'report page never changes or creates numeric prices');nwdTrpRollback($copy,$saved);labAssert($state['prices']===$prices,'rollback preserves all unrelated native prices');
}
fixture();$state['row']['anons1']='от 121 руб.';$saved=nwdTrpInstall($copy,1,false,false);labAssert($state['row']['anons1']===panelHtml($copy['intro']),'obsolete card teaser replaced');nwdTrpRollback($copy,$saved);labAssert($state['row']['anons1']==='от 121 руб.','old card teaser backed up and restored');
// The new service reuses the native route installer while keeping the old report defaults.
$single=require dirname(__DIR__).'/custom/energo/themes/single_line_content.php';
fixture();$state['row']['keywords1']='obsolete';$before=$state;
nwdTrpInstall($single,1,false,true);labAssert($state===$before,'single-line preflight no writes');
$saved=nwdTrpInstall($single,1,false,false);
labAssert($state['row']['theme']==='single_line.php' && $state['row']['keywords1']==='','new service theme and keywords');
labAssert($state['row']['canonical1']===$single['path'].'/' && $state['row']['text1']===$before['row']['text1'],'native route and legacy body preserved');
nwdTrpRollback($single,$saved);labAssert($state['row']===$before['row'],'single-line metadata rollback');
require __DIR__.'/single-line-price.php';
$first='<tr class="rate"><td><p>Проверка соответствия однолинейной схемы электроустановки</p></td><td>компл.</td><td><strong>10&nbsp;500 руб.</strong></td></tr>';
$second='<tr><td>Разработка однолинейной схемы электроустановки</td><td>компл.</td><td>5100 руб.</td></tr>';
$unrelated='<tr><td>Испытания</td><td>шт.</td><td>10500 руб.</td></tr>';
$prefix='<section><table>'.$unrelated.'</table></section><table><tbody>';
$suffix=$unrelated.'</tbody></table><p>Не изменять</p>';
$original=$prefix.$first.$second.$suffix;
$new=nwdSingleLinePriceCatalog($original);
labAssert(strpos($new,$prefix)===0 && substr($new,-strlen($suffix))===$suffix,'all unrelated price table bytes retained');
labAssert(substr_count($new,'/services/razrabotka-odnolineynoy-shemy/')===1 && strpos($new,'от 2 000 ₽')!==false,'exactly one linked current offer');
labAssert(strpos($new,$first)===false && strpos($new,$second)===false && strpos($new,'class="rate"')!==false,'two legacy offers removed, first row attributes kept');
labAssert(nwdSingleLinePriceCatalog($new)===$new,'price update idempotent');
foreach(array($prefix.$first.$suffix,$prefix.$first.$second.$second.$suffix,$prefix.$first.'</table><table>'.$second.$suffix) as $ambiguous) {
    labAssert(labReject(function()use($ambiguous){nwdSingleLinePriceCatalog($ambiguous);}), 'incomplete or ambiguous price catalogue refuses mutation');
}
require __DIR__.'/registration-etl-price.php';
$registration=require dirname(__DIR__).'/custom/energo/themes/registration_etl_content.php';
fixture();$state['row']['keywords1']='obsolete';$before=$state;
nwdTrpInstall($registration,1,false,true);labAssert($state===$before,'registration preflight no writes');
$saved=nwdTrpInstall($registration,1,false,false);
labAssert($state['row']['theme']==='registration_etl.php' && $state['row']['keywords1']==='','registration theme and metadata');
nwdTrpRollback($registration,$saved);labAssert($state['row']===$before['row'],'registration metadata rollback');
$regPrice=nwdRegistrationEtlPriceCatalog($new);
labAssert(substr_count($regPrice,'/services/registratsiya-elektrolaboratorii/')===1 && strpos($regPrice,'от 30 000 ₽')!==false,'exactly one linked registration offer');
labAssert(nwdRegistrationEtlPriceCatalog($regPrice)===$regPrice,'registration price idempotent');
labAssert(labReject(function()use($regPrice){nwdRegistrationEtlPriceCatalog(str_replace('от 30 000 ₽','от 50 000 ₽',$regPrice));}),'conflicting registration price refused');
labAssert(labReject(function(){nwdRegistrationEtlPriceCatalog('<table></table>');}),'missing anchor refused');
require __DIR__.'/illumination-price.php';
$illumination=require dirname(__DIR__).'/custom/energo/themes/illumination_content.php';
fixture();$state['row']['keywords1']='obsolete';$before=$state;
nwdTrpInstall($illumination,1,false,true);labAssert($state===$before,'illumination preflight no writes');
$saved=nwdTrpInstall($illumination,1,false,false);
labAssert($state['row']['theme']==='illumination.php' && $state['row']['keywords1']==='','illumination theme and metadata');
nwdTrpRollback($illumination,$saved);labAssert($state['row']===$before['row'],'illumination metadata rollback');
$illuminationPrice=nwdIlluminationPriceCatalog($regPrice);
labAssert(substr_count($illuminationPrice,'/services/izmerenie-urovnya-osveschennosti-i-drugikh-svetotehnicheskih-parametrov/')===1 && strpos($illuminationPrice,'от 9 900 ₽')!==false,'exactly one linked illumination offer');
labAssert(nwdIlluminationPriceCatalog($illuminationPrice)===$illuminationPrice,'illumination price idempotent');
labAssert(labReject(function()use($illuminationPrice){nwdIlluminationPriceCatalog(str_replace('от 9 900 ₽','от 50 000 ₽',$illuminationPrice));}),'conflicting illumination price refused');
labAssert(labReject(function(){nwdIlluminationPriceCatalog('<table></table>');}),'missing anchor refused');
require __DIR__.'/industrial-price.php';
$industrial=require dirname(__DIR__).'/custom/energo/themes/industrial_content.php';
fixture();$state['row']['keywords1']='obsolete';$before=$state;
nwdTrpInstall($industrial,1,false,true);labAssert($state===$before,'industrial preflight no writes');
$saved=nwdTrpInstall($industrial,1,false,false);
labAssert($state['row']['theme']==='industrial.php' && $state['row']['keywords1']==='' && $state['row']['name1']===panelHtml($industrial['name']),'industrial metadata and catalogue name');
nwdTrpRollback($industrial,$saved);labAssert($state['row']===$before['row'],'industrial metadata rollback');
$commissioning='<tr id="commissioning"><td>Приемо-сдаточные или эксплуатационные испытания электроустановки с оформлением технического отчета</td><td>компл.</td><td>12000 руб.</td></tr>';
$testPrices='<table>'.$unrelated.$commissioning.$unrelated.'</table>'.$illuminationPrice;
$industryPrice=nwdIndustrialPriceCatalog($testPrices);
labAssert(substr_count($industryPrice,'/services/ispytaniya-promyshlennykh-obektov/')===1 && strpos($industryPrice,'от 30 000 ₽')!==false,'exactly one linked industrial offer');
labAssert(strpos($industryPrice,'12000 руб.')===false && strpos($industryPrice,'от 9 900 ₽')!==false && substr_count($industryPrice,'id="commissioning"')===1,'commissioning price synchronized and ID not duplicated');
labAssert(substr($industryPrice,-strlen($illuminationPrice))===$illuminationPrice,'other table unchanged');
labAssert(nwdIndustrialPriceCatalog($industryPrice)===$industryPrice,'industrial price idempotent');
labAssert(labReject(function()use($industryPrice){nwdIndustrialPriceCatalog(str_replace('от 30 000 ₽','от 50 000 ₽',$industryPrice));}),'conflicting industrial price refused');
labAssert(labReject(function()use($testPrices){nwdIndustrialPriceCatalog(str_replace('12000 руб.','15000 руб.',$testPrices));}),'unexpected commissioning rate refused');
labAssert(labReject(function()use($commissioning){nwdIndustrialPriceCatalog('<table>'.$commissioning.$commissioning.'</table>');}),'duplicate commissioning rows refused');
labAssert(labReject(function(){nwdIndustrialPriceCatalog('<table></table>');}),'missing testing anchor refused');
require dirname(__DIR__).'/custom/energo/themes/services_directory.php';
$directoryFixture='<section class="services"><h1>Услуги</h1><ul class="global-cats"><li><a href="#testing" data-tab="#testing">Тестирование</a></li></ul><ul id="testing"><li><a href="/services/ispytaniya-promyshlennykh-obektov/">Обслуживание промышленных объектов</a></li><li><a href="/services/other/">Обслуживание промышленных объектов</a></li></ul></section>';
$directory=NwdServicesDirectory::render($directoryFixture);
labAssert(strpos($directory,'href="/services/ispytaniya-promyshlennykh-obektov/">Электроизмерения на промышленных предприятиях</a>')!==false,'industrial catalogue anchor renamed');
labAssert(strpos($directory,'href="/services/other/">Обслуживание промышленных объектов</a>')!==false,'unrelated catalogue anchor retained');
require __DIR__.'/cable-repair-price.php';
$cableRepair=require dirname(__DIR__).'/custom/energo/themes/cable_repair_content.php';
fixture();$state['row']['keywords1']='obsolete';$before=$state;
nwdTrpInstall($cableRepair,1,false,true);labAssert($state===$before,'cable repair preflight no writes');
$saved=nwdTrpInstall($cableRepair,1,false,false);
labAssert($state['row']['theme']==='cable_repair.php' && $state['row']['keywords1']==='','cable repair native theme and metadata');
nwdTrpRollback($cableRepair,$saved);labAssert($state['row']===$before['row'],'cable repair metadata rollback');
$repairAnchor='<tr id="socket"><td>Демонтаж/монтаж силовой розетки</td><td>шт.</td><td>1750 руб.</td></tr>';
$repairOriginal='<table>'.$unrelated.$repairAnchor.$unrelated.'</table>'.$industryPrice;
$repairPrice=nwdCableRepairPriceCatalog($repairOriginal);
labAssert(substr_count($repairPrice,'/services/remont-silovogo-kabelya-i-ustanovka-kabelnykh-muft/')===1 && strpos($repairPrice,'Минимальная стоимость заказа')!==false,'exactly one linked cable repair offer');
labAssert(strpos($repairPrice,$repairAnchor)!==false && substr_count($repairPrice,'id="socket"')===1 && substr($repairPrice,-strlen($industryPrice))===$industryPrice,'original socket price and other tables unchanged');
labAssert(nwdCableRepairPriceCatalog($repairPrice)===$repairPrice,'cable repair price idempotent');
labAssert(labReject(function()use($repairPrice){nwdCableRepairPriceCatalog(str_replace('Минимальная стоимость заказа','шт.',$repairPrice));}),'conflicting cable repair offer rejected');
labAssert(labReject(function()use($repairAnchor){nwdCableRepairPriceCatalog('<table>'.$repairAnchor.$repairAnchor.'</table>');}),'duplicate repair anchor rejected');
labAssert(labReject(function(){nwdCableRepairPriceCatalog('<table></table>');}),'missing repair table rejected');
require __DIR__.'/grounding-passport-price.php';
$passport=require dirname(__DIR__).'/custom/energo/themes/grounding_passport_content.php';
fixture();$state['row']['keywords1']='obsolete';$before=$state;
nwdTrpInstall($passport,1,false,true);labAssert($state===$before,'passport preflight no writes');
$saved=nwdTrpInstall($passport,1,false,false);
labAssert($state['row']['theme']==='grounding_passport.php' && $state['row']['keywords1']==='' && $state['row']['name1']===panelHtml($passport['name']),'passport native theme and metadata');
nwdTrpRollback($passport,$saved);labAssert($state['row']===$before['row'],'passport metadata rollback');
$passportPrice=nwdGroundingPassportPriceCatalog($repairPrice);
$passportPath='/services/sostavlenie-pasporta-zazemlyayuschego-ustroystva/';
$passportLabel='Составление паспорта заземляющего устройства с обследованием и проведением электрических измерений';
labAssert(substr_count($passportPrice,$passportPath)===1 && strpos($passportPrice,'<a href="'.$passportPath.'">'.$passportLabel.'</a>')!==false,'exactly one linked grounding passport offer');
labAssert(strpos($passportPrice,$repairAnchor)!==false && strpos($passportPrice,'от 30 000 ₽')!==false,'repair and other rates preserved');
labAssert(nwdGroundingPassportPriceCatalog($passportPrice)===$passportPrice,'passport price idempotent');
labAssert(labReject(function()use($passportPrice,$passportLabel){nwdGroundingPassportPriceCatalog(str_replace($passportLabel,'Составление паспорта заземляющего устройства',$passportPrice));}),'conflicting passport price refused');
labAssert(labReject(function(){nwdGroundingPassportPriceCatalog('<table></table>');}),'missing document table refused');
labAssert(labReject(function()use($repairPrice){nwdGroundingPassportPriceCatalog($repairPrice.$repairPrice); }),'duplicate document table refused');
require __DIR__.'/soil-resistivity-price.php';
$soil=require dirname(__DIR__).'/custom/energo/themes/soil_resistivity_content.php';
fixture();$state['row']['keywords1']='obsolete';$before=$state;
nwdTrpInstall($soil,1,false,true);labAssert($state===$before,'soil preflight no writes');
$saved=nwdTrpInstall($soil,1,false,false);
labAssert($state['row']['theme']==='soil_resistivity.php' && $state['row']['keywords1']==='' && $state['row']['name1']===panelHtml($soil['name']),'soil native theme and metadata');
nwdTrpRollback($soil,$saved);labAssert($state['row']===$before['row'],'soil metadata rollback');
$soilPrice=nwdSoilResistivityPriceCatalog($passportPrice);
$soilPath='/services/izmerenie-udelnogo-soprotivleniya-grunta/';
$soilLabel='Измерение удельного сопротивления грунта с выездом специалиста и оформлением протокола';
labAssert(substr_count($soilPrice,$soilPath)===1 && strpos($soilPrice,'<a href="'.$soilPath.'">'.$soilLabel.'</a>')!==false,'exactly one linked soil resistivity offer');
preg_match_all('~<tr\b[^>]*>.*?</tr\s*>~is',$soilPrice,$soilRows);
$soilOffers=array_values(array_filter($soilRows[0],function($row)use($soilPath){return strpos($row,$soilPath)!==false;}));
labAssert(count($soilOffers)===1 && strpos($soilOffers[0],'от 9 900 ₽')!==false && strpos($soilOffers[0],'Минимальная стоимость заказа')!==false,'soil exact native price and unit');
labAssert(str_replace($soilOffers[0],'',$soilPrice)===$passportPrice,'all other price rows unchanged');
labAssert(nwdSoilResistivityPriceCatalog($soilPrice)===$soilPrice,'soil price idempotent');
labAssert(labReject(function()use($soilPrice,$soilLabel){nwdSoilResistivityPriceCatalog(str_replace($soilLabel,'Измерение удельного сопротивления грунта',$soilPrice));}),'conflicting soil offer refused');
labAssert(labReject(function(){nwdSoilResistivityPriceCatalog('<table></table>');}),'missing testing table refused');
labAssert(labReject(function()use($passportPrice){nwdSoilResistivityPriceCatalog($passportPrice.$passportPrice);}),'duplicate testing table refused');
require __DIR__.'/protection-operation-price.php';
$protection=require dirname(__DIR__).'/custom/energo/themes/protection_operation_content.php';
fixture();$state['row']['keywords1']='obsolete';$before=$state;
nwdTrpInstall($protection,1,false,true);labAssert($state===$before,'protection preflight no writes');
$saved=nwdTrpInstall($protection,1,false,false);
labAssert($state['row']['theme']==='protection_operation.php' && $state['row']['keywords1']==='' && $state['row']['name1']===panelHtml($protection['name']),'protection native theme and metadata');
nwdTrpRollback($protection,$saved);labAssert($state['row']===$before['row'],'protection metadata rollback');
$protectionPrice=nwdProtectionOperationPriceCatalog($soilPrice);
$protectionPath='/services/proverka-srabatyvaniya-zaschity/';
$protectionLabel='Проверка срабатывания защиты в электроустановках до 1 000 В с выездом специалиста и оформлением протокола';
labAssert(substr_count($protectionPrice,$protectionPath)===1 && strpos($protectionPrice,'<a href="'.$protectionPath.'">'.$protectionLabel.'</a>')!==false,'exactly one linked protection offer');
preg_match_all('~<tr\b[^>]*>.*?</tr\s*>~is',$protectionPrice,$protectionRows);
$protectionOffers=array_values(array_filter($protectionRows[0],function($row)use($protectionPath){return strpos($row,$protectionPath)!==false;}));
labAssert(count($protectionOffers)===1 && strpos($protectionOffers[0],'от 9 900 ₽')!==false && strpos($protectionOffers[0],'Минимальная стоимость заказа')!==false,'protection exact native price and unit');
labAssert(str_replace($protectionOffers[0],'',$protectionPrice)===$soilPrice,'all other price rows unchanged');
labAssert(nwdProtectionOperationPriceCatalog($protectionPrice)===$protectionPrice,'protection price idempotent');
labAssert(labReject(function()use($protectionPrice,$protectionLabel){nwdProtectionOperationPriceCatalog(str_replace($protectionLabel,'Проверка срабатывания защиты',$protectionPrice));}),'conflicting protection offer refused');
labAssert(labReject(function(){nwdProtectionOperationPriceCatalog('<table></table>');}),'missing testing table refused');
labAssert(labReject(function()use($soilPrice){nwdProtectionOperationPriceCatalog($soilPrice.$soilPrice);}),'duplicate testing table refused');
$protectionDirectory='<section class="services"><h1>Услуги</h1><ul class="global-cats"><li><a href="#testing" data-tab="#testing">Тестирование</a></li></ul><ul id="testing"><li><a href="'.$protectionPath.'">Проверка устройств срабатывания защиты</a></li><li><a href="/services/other/">Проверка устройств срабатывания защиты</a></li></ul></section>';
$protectionDirectory=NwdServicesDirectory::render($protectionDirectory);
labAssert(strpos($protectionDirectory,'href="'.$protectionPath.'">Проверка срабатывания защиты</a>')!==false && strpos($protectionDirectory,'href="/services/other/">Проверка устройств срабатывания защиты</a>')!==false,'only target catalogue title updated');
require __DIR__.'/phasing-ru-price.php';
$ru=require dirname(__DIR__).'/custom/energo/themes/phasing_ru_content.php';
fixture();$state['row']['keywords1']='obsolete';$before=$state;
nwdTrpInstall($ru,1,false,true);labAssert($state===$before,'RU preflight no writes');
$saved=nwdTrpInstall($ru,1,false,false);
labAssert($state['row']['theme']==='phasing_ru.php' && $state['row']['keywords1']==='' && $state['row']['canonical1']===$ru['path'].'/','RU native route and SEO');
nwdTrpRollback($ru,$saved);labAssert($state['row']===$before['row'],'RU route rollback');
$ruPrice=nwdPhasingRuPriceCatalog($protectionPrice);
$ruPath='/services/proverka-fazirovki-ru-i-ikh-prisoedineniy/';
labAssert(substr_count($ruPrice,$ruPath)===1,'one RU price');
preg_match_all('~<tr\b[^>]*>.*?</tr\s*>~is',$ruPrice,$ruRows);
$ruOffers=array_values(array_filter($ruRows[0],function($row)use($ruPath){return strpos($row,$ruPath)!==false;}));
labAssert(count($ruOffers)===1 && strpos($ruOffers[0],'Проверка фазировки РУ и их присоединений до 1 кВ')!==false && strpos($ruOffers[0],'Услуга')!==false && strpos($ruOffers[0],'от 9 900 ₽')!==false,'RU price qualified by voltage');
labAssert(str_replace($ruOffers[0],'',$ruPrice)===$protectionPrice,'other offers unchanged');
labAssert(nwdPhasingRuPriceCatalog($ruPrice)===$ruPrice,'RU price idempotent');
labAssert(labReject(function()use($ruPrice,$ruPath){nwdPhasingRuPriceCatalog(str_replace($ruPath,'/wrong/',$ruPrice));}),'conflicting RU price rejected');
$d=(object)array('_site'=>(object)array('rewrite'=>$ru['path']));
labAssert(NwdEditorialPages::specializedService($d)==='phasing-ru','distinct RU dispatch');
$d->_site->rewrite='services/proverka-fazirovki';
labAssert(NwdEditorialPages::specializedService($d)==='phasing','original phase-order service unchanged');
require __DIR__.'/occupational-safety-price.php';
$os=require dirname(__DIR__).'/custom/energo/themes/occupational_safety_content.php';
fixture();$state['row']['keywords1']='obsolete';$before=$state;
nwdTrpInstall($os,1,false,true);labAssert($state===$before,'occupational safety preflight no writes');
$saved=nwdTrpInstall($os,1,false,false);
labAssert($state['row']['theme']==='occupational_safety.php' && $state['row']['keywords1']==='' && $state['row']['canonical1']===$os['path'].'/','occupational safety native route and SEO');
nwdTrpRollback($os,$saved);labAssert($state['row']===$before['row'],'occupational safety route rollback');
$osLegacy='<tr class="legacy"><td>Разработка документов по охране труда для одного объекта</td><td>компл.</td><td>5000 руб.</td></tr>';
$osSeparate='<tr><td>Разработка документов по охране труда для неэлектротехнического персонала</td><td>компл.</td><td>1000 руб.</td></tr>';
$osBefore=$ruPrice.'<table>'.$osLegacy.$osSeparate.'</table>';
$osAfter=nwdOccupationalSafetyPriceCatalog($osBefore);
$osExpected='<tr class="legacy"><td><a href="/services/razrabotka-dokumentov-po-ohrane-truda/">Разработка документации по охране труда под ключ с учётом деятельности организации, профессий и выполняемых работ</a></td><td>Комплект</td><td>от 4 900 ₽</td></tr>';
labAssert($osAfter===str_replace($osLegacy,$osExpected,$osBefore),'only the exact occupational safety offer changes');
labAssert(nwdOccupationalSafetyPriceCatalog($osAfter)===$osAfter,'occupational safety price idempotent');
labAssert(labReject(function()use($osBefore){nwdOccupationalSafetyPriceCatalog(str_replace('5000 руб.','6000 руб.',$osBefore));}),'unexpected legacy price rejected');
labAssert(labReject(function()use($osBefore,$osLegacy){nwdOccupationalSafetyPriceCatalog(str_replace($osLegacy,$osLegacy.$osLegacy,$osBefore));}),'duplicate legacy price rejected');
labAssert(labReject(function()use($osBefore,$osSeparate){nwdOccupationalSafetyPriceCatalog(str_replace($osSeparate,'',$osBefore));}),'missing personnel price rejected');
$d=(object)array('_site'=>(object)array('rewrite'=>$os['path']));
labAssert(NwdEditorialPages::specializedService($d)==='occupational-safety','occupational safety dispatch');
require __DIR__.'/fire-safety-price.php';
$fs=require dirname(__DIR__).'/custom/energo/themes/fire_safety_content.php';
fixture();$state['row']['keywords1']='obsolete';$before=$state;
nwdTrpInstall($fs,1,false,true);labAssert($state===$before,'fire safety preflight no writes');
$saved=nwdTrpInstall($fs,1,false,false);
labAssert($state['row']['theme']==='fire_safety.php' && $state['row']['name1']===$fs['menuName'] && $state['row']['keywords1']==='' && $state['row']['canonical1']===$fs['path'].'/','fire safety native route and SEO');
nwdTrpRollback($fs,$saved);labAssert($state['row']===$before['row'],'fire safety route rollback');
$fsLegacy='<tr class="legacy"><td><a href="/services/komplekt-dokumentov-po-pozharnoy-bezopasnosti/">Разработка документов по пожарной безопасности для одного объекта</a></td><td>компл.</td><td>4000 руб.</td></tr>';
$fsBefore=$osAfter.'<table>'.$fsLegacy.'</table>';
$fsAfter=nwdFireSafetyPriceCatalog($fsBefore);
$fsExpected='<tr class="legacy"><td><a href="/services/komplekt-dokumentov-po-pozharnoy-bezopasnosti/">Разработка комплекта документов по пожарной безопасности</a></td><td>Комплект</td><td>от 4 900 ₽</td></tr>';
labAssert($fsAfter===str_replace($fsLegacy,$fsExpected,$fsBefore),'only the exact fire safety offer changes');
labAssert(nwdFireSafetyPriceCatalog($fsAfter)===$fsAfter,'fire safety price idempotent');
labAssert(labReject(function()use($fsBefore){nwdFireSafetyPriceCatalog(str_replace('4000 руб.','6000 руб.',$fsBefore));}),'unexpected legacy price rejected');
labAssert(labReject(function()use($fsBefore,$fsLegacy){nwdFireSafetyPriceCatalog(str_replace($fsLegacy,$fsLegacy.$fsLegacy,$fsBefore));}),'duplicate legacy price rejected');
labAssert(labReject(function()use($fsBefore,$fsLegacy){nwdFireSafetyPriceCatalog(str_replace($fsLegacy,'',$fsBefore));}),'missing fire safety price rejected');
$d=(object)array('_site'=>(object)array('rewrite'=>$fs['path']));
labAssert(NwdEditorialPages::specializedService($d)==='fire-safety','fire safety dispatch');
require __DIR__.'/grounding-loop-price.php';
$gl=require dirname(__DIR__).'/custom/energo/themes/grounding_loop_content.php';
fixture();$state['row']['keywords1']='obsolete';$before=$state;
nwdTrpInstall($gl,1,false,true);labAssert($state===$before,'grounding loop preflight no writes');
$saved=nwdTrpInstall($gl,1,false,false);
labAssert($state['row']['theme']==='grounding_loop.php' && $state['row']['name1']===$gl['menuName'] && $state['row']['keywords1']==='' && $state['row']['canonical1']===$gl['path'].'/','grounding loop native route and SEO');
nwdTrpRollback($gl,$saved);labAssert($state['row']===$before['row'],'grounding loop route rollback');
$glAnchor='<tr class="testing"><td><a href="/services/ispytaniya-promyshlennykh-obektov/">Электроизмерения и испытания электрооборудования промышленных предприятий с организацией работ по участкам и оформлением технического отчёта</a></td><td>Комплекс работ</td><td>от 30 000 ₽</td></tr>';
$glAdjacent='<tr><td><a href="/services/proverka-soprotivleniya-zazemliteley/">Измерение сопротивления заземления</a></td><td>измерение</td><td>500 руб.</td></tr><tr><td><a href="/services/zamer-metallosvyazi/">Проверка металлосвязи</a></td><td>измерение</td><td>300 руб.</td></tr>';
$glExpected='<tr class="testing"><td><a href="/services/kontur-zazemleniya/">Проверка контура заземления</a></td><td>Комплекс работ</td><td>от 9 900 ₽</td></tr>';
$glBefore='<table>'.$glAdjacent.$glAnchor.'</table><table>'.$fsExpected.'</table>';
$glAfter=nwdGroundingLoopPriceCatalog($glBefore);
labAssert($glAfter===str_replace($glAnchor,$glAnchor.$glExpected,$glBefore),'separate grounding loop row, adjacent services unchanged');
labAssert(nwdGroundingLoopPriceCatalog($glAfter)===$glAfter,'grounding loop price idempotent');
$glLegacy=str_replace(array('Проверка контура заземления','от 9 900 ₽'),array('Измерение контура заземления','1000 руб.'),$glExpected);
labAssert(nwdGroundingLoopPriceCatalog(str_replace($glExpected,$glLegacy,$glAfter))===$glAfter,'exact legacy grounding loop row replaced');
labAssert(labReject(function()use($glAfter,$glExpected){nwdGroundingLoopPriceCatalog(str_replace($glExpected,$glExpected.$glExpected,$glAfter));}),'duplicate grounding loop price rejected');
labAssert(labReject(function()use($glBefore,$glAnchor){nwdGroundingLoopPriceCatalog(str_replace($glAnchor,'',$glBefore));}),'missing testing anchor rejected');
$d=(object)array('_site'=>(object)array('rewrite'=>$gl['path']));
labAssert(NwdEditorialPages::specializedService($d)==='grounding-loop','grounding loop dispatch');
require __DIR__.'/touch-step-voltage-price.php';
$tsv=require dirname(__DIR__).'/custom/energo/themes/touch_step_voltage_content.php';
fixture();$state['row']['keywords1']='obsolete';$before=$state;
nwdTrpInstall($tsv,1,false,true);labAssert($state===$before,'voltage preflight no writes');
$saved=nwdTrpInstall($tsv,1,false,false);
labAssert($state['row']['theme']==='touch_step_voltage.php' && $state['row']['name1']===$tsv['menuName'] && $state['row']['keywords1']==='' && $state['row']['canonical1']===$tsv['path'].'/','voltage native route and SEO');
nwdTrpRollback($tsv,$saved);labAssert($state['row']===$before['row'],'voltage route rollback');
$tsvExpected='<tr class="testing"><td><a href="/services/izmerenie-napryazheniya-prikosnoveniya-i-shaga/">Измерение напряжения прикосновения и шага</a></td><td>Комплекс работ</td><td>от 9 900 ₽</td></tr>';
$tsvEmergency='<tr><td><a href="/services/izmerenie-napryazheniya-prikosnoveniya-v-avariynyh-rezhimah/">Напряжение прикосновения в аварийных режимах</a></td><td>Комплекс работ</td><td>По запросу</td></tr>';
$tsvBefore=str_replace($glAnchor,$glAnchor.$tsvEmergency,$glAfter);
$tsvAfter=nwdTouchStepVoltagePriceCatalog($tsvBefore);
labAssert($tsvAfter===str_replace($glAnchor,$glAnchor.$tsvExpected,$tsvBefore),'separate voltage row, grounding and emergency offers unchanged');
labAssert(nwdTouchStepVoltagePriceCatalog($tsvAfter)===$tsvAfter,'voltage price idempotent');
$tsvLegacy=str_replace(array('Комплекс работ','от 9 900 ₽'),array('измерение','1000 руб.'),$tsvExpected);
labAssert(nwdTouchStepVoltagePriceCatalog(str_replace($tsvExpected,$tsvLegacy,$tsvAfter))===$tsvAfter,'exact voltage price row synchronized');
labAssert(labReject(function()use($tsvAfter,$tsvExpected){nwdTouchStepVoltagePriceCatalog(str_replace($tsvExpected,$tsvExpected.$tsvExpected,$tsvAfter));}),'duplicate voltage price rejected');
labAssert(labReject(function()use($tsvBefore,$glAnchor){nwdTouchStepVoltagePriceCatalog(str_replace($glAnchor,'',$tsvBefore));}),'missing testing anchor rejected');
$d=(object)array('_site'=>(object)array('rewrite'=>$tsv['path']));
labAssert(NwdEditorialPages::specializedService($d)==='touch-step-voltage','voltage dispatch');
$d=(object)array('_site'=>(object)array('rewrite'=>'services/izmerenie-napryazheniya-prikosnoveniya-v-avariynyh-rezhimah'));
labAssert(NwdEditorialPages::specializedService($d)!=='touch-step-voltage','emergency route remains separate');
$etv=require dirname(__DIR__).'/custom/energo/themes/emergency_touch_voltage_content.php';
require_once __DIR__.'/emergency-touch-voltage-price.php';
labAssert(NwdEditorialPages::specializedService($d)==='emergency-touch-voltage','expert page dispatch');
fixture();$state['row']['keywords1']='obsolete';$before=$state;
nwdTrpInstall($etv,1,false,true);labAssert($state===$before,'expert preflight read-only');
$saved=nwdTrpInstall($etv,1,false,false);
labAssert($state['row']['theme']==='emergency_touch_voltage.php' && $state['row']['name1']===panelHtml($etv['menuName']) && $state['row']['keywords1']==='','expert theme, title and keywords');
labAssert($state['row']['text1']===$before['row']['text1'] && $state['maps']===$before['maps'],'preserve native content and sitemap identity');
nwdTrpRollback($etv,$saved);labAssert($state['row']===$before['row'],'expert rollback restores native row');
$etvPrice=nwdEmergencyTouchVoltagePriceCatalog($tsvAfter);
labAssert($etvPrice===str_replace($tsvEmergency,'',$tsvAfter),'remove only separate obsolete expert offer');
labAssert(nwdEmergencyTouchVoltagePriceCatalog($etvPrice)===$etvPrice,'expert price cleanup is idempotent');
labAssert(labReject(function()use($tsvAfter,$tsvEmergency){nwdEmergencyTouchVoltagePriceCatalog(str_replace($tsvEmergency,$tsvEmergency.$tsvEmergency,$tsvAfter));}),'reject ambiguous duplicate expert offers');
labAssert(labReject(function()use($tsvAfter,$tsvEmergency){nwdEmergencyTouchVoltagePriceCatalog(str_replace($tsvEmergency,str_replace('Напряжение прикосновения в аварийных режимах','Другая услуга',$tsvEmergency),$tsvAfter));}),'reject unexpected linked offer');
$bpi=require dirname(__DIR__).'/custom/energo/themes/paper_insulated_cable_content.php';
require_once __DIR__.'/paper-insulated-cable-price.php';
$bpiExpected='<tr class="testing"><td><a href="/services/ispytaniya-silovykh-kabeley-s-propitannoy-izolyaciei/">Испытания силовых кабелей с бумажной изоляцией до 1 кВ</a></td><td>Услуга</td><td>от 9 900 ₽</td></tr>';
$bpiPrice=nwdPaperInsulatedCablePriceCatalog($etvPrice);
labAssert($bpiPrice===str_replace($glAnchor,$glAnchor.$bpiExpected,$etvPrice),'BPI scoped price inserted into existing testing table');
labAssert(nwdPaperInsulatedCablePriceCatalog($bpiPrice)===$bpiPrice,'BPI price idempotent');
labAssert(nwdPaperInsulatedCablePriceCatalog(str_replace($bpiExpected,str_replace('от 9 900 ₽','900 руб.',$bpiExpected),$bpiPrice))===$bpiPrice,'BPI legacy price synchronized');
labAssert(labReject(function()use($bpiPrice,$bpiExpected){nwdPaperInsulatedCablePriceCatalog(str_replace($bpiExpected,$bpiExpected.$bpiExpected,$bpiPrice));}),'BPI duplicate offer rejected');
labAssert(labReject(function()use($etvPrice,$glAnchor){nwdPaperInsulatedCablePriceCatalog(str_replace($glAnchor,'',$etvPrice));}),'BPI missing table anchor rejected');
$d=(object)array('_site'=>(object)array('rewrite'=>$bpi['path']));
labAssert(NwdEditorialPages::specializedService($d)==='paper-insulated-cable','BPI native dispatch');
fixture();$state['row']['keywords1']='obsolete';$before=$state;
nwdTrpInstall($bpi,1,false,true);labAssert($state===$before,'BPI preflight read-only');
$saved=nwdTrpInstall($bpi,1,false,false);
labAssert($state['row']['theme']==='paper_insulated_cable.php' && $state['row']['name1']===panelHtml($bpi['menuName']) && $state['row']['keywords1']==='','BPI native theme and metadata');
nwdTrpRollback($bpi,$saved);labAssert($state['row']===$before['row'],'BPI route rollback');
$xlpe=require dirname(__DIR__).'/custom/energo/themes/xlpe_cable_content.php';
require_once __DIR__.'/xlpe-cable-price.php';
$xlpeExpected='<tr class="testing"><td><a href="/services/ispytaniya-silovykh-kabeley-s-izolyatsiey-iz-polietilena/">Испытания силовых кабелей с изоляцией из сшитого полиэтилена до 1 кВ</a></td><td>Услуга</td><td>от 9 900 ₽</td></tr>';
$xlpePrice=nwdXlpeCablePriceCatalog($bpiPrice);
labAssert($xlpePrice===str_replace($glAnchor,$glAnchor.$xlpeExpected,$bpiPrice),'XLPE scoped price inserted into existing testing table');
labAssert(nwdXlpeCablePriceCatalog($xlpePrice)===$xlpePrice,'XLPE price idempotent');
labAssert(nwdXlpeCablePriceCatalog(str_replace($xlpeExpected,str_replace('от 9 900 ₽','900 руб.',$xlpeExpected),$xlpePrice))===$xlpePrice,'XLPE legacy price synchronized');
labAssert(labReject(function()use($xlpePrice,$xlpeExpected){nwdXlpeCablePriceCatalog(str_replace($xlpeExpected,$xlpeExpected.$xlpeExpected,$xlpePrice));}),'XLPE duplicate offer rejected');
labAssert(labReject(function()use($bpiPrice,$glAnchor){nwdXlpeCablePriceCatalog(str_replace($glAnchor,'',$bpiPrice));}),'XLPE missing table anchor rejected');
// Old Docker price snapshots must remain installable without relaxing the production anchor.
$xlpeLocalAnchor='<tr class="testing"><td>Приемо-сдаточные или эксплуатационные испытания электроустановки с оформлением технического отчета</td><td>компл.</td><td>12000 руб.</td></tr>';
$xlpeLocalCatalog='<table><tr><td>Other service</td><td>шт.</td><td>100 руб.</td></tr></table><table>'.$xlpeLocalAnchor.'<tr><td>Тепловизионное обследование электрического оборудования</td><td>компл.</td><td>от 4 900 ₽</td></tr></table>';
$xlpeLocalExpected=str_replace($xlpeLocalAnchor,$xlpeLocalAnchor.$xlpeExpected,$xlpeLocalCatalog);
labAssert(nwdXlpeCablePriceCatalog($xlpeLocalCatalog,true)===$xlpeLocalExpected,'XLPE old local price table exact insertion');
labAssert(nwdXlpeCablePriceCatalog($xlpeLocalExpected,true)===$xlpeLocalExpected,'XLPE old local price idempotent');
labAssert(labReject(function()use($xlpeLocalCatalog){nwdXlpeCablePriceCatalog($xlpeLocalCatalog); }),'XLPE old local anchor rejected in production mode');
labAssert(labReject(function()use($xlpeLocalCatalog,$xlpeLocalAnchor){nwdXlpeCablePriceCatalog(str_replace($xlpeLocalAnchor,$xlpeLocalAnchor.$xlpeLocalAnchor,$xlpeLocalCatalog),true); }),'XLPE duplicate local anchor rejected');
labAssert(labReject(function()use($xlpeLocalCatalog,$xlpeExpected){nwdXlpeCablePriceCatalog('<table>'.$xlpeExpected.'</table>'.$xlpeLocalCatalog,true); }),'XLPE local offer outside testing table rejected');
labAssert(nwdXlpeCablePriceCatalog($bpiPrice.$xlpeLocalCatalog,true)===$xlpePrice.$xlpeLocalCatalog,'XLPE modern anchor retains priority');
$d=(object)array('_site'=>(object)array('rewrite'=>$xlpe['path']));
labAssert(NwdEditorialPages::specializedService($d)==='xlpe-cable','XLPE native dispatch');
fixture();$state['row']['keywords1']='obsolete';$before=$state;
nwdTrpInstall($xlpe,1,false,true);labAssert($state===$before,'XLPE preflight read-only');
$saved=nwdTrpInstall($xlpe,1,false,false);
labAssert($state['row']['theme']==='xlpe_cable.php' && $state['row']['name1']===panelHtml($xlpe['menuName']) && $state['row']['keywords1']==='','XLPE native theme and metadata');
nwdTrpRollback($xlpe,$saved);labAssert($state['row']===$before['row'],'XLPE route rollback');
require_once __DIR__.'/mobile-hv-lab-price.php';
$hv=require dirname(__DIR__).'/custom/energo/themes/mobile_hv_lab_content.php';
$hvPrice=nwdMobileHvLabPriceCatalog($xlpePrice);
labAssert(strpos($hvPrice,'<a href="/services/vysokovoltnaya-laboratoriya-10-kv/">Выезд передвижной высоковольтной лаборатории</a>')!==false && strpos($hvPrice,'<td>Выезд</td><td>По запросу</td>')!==false,'HV price on request');
labAssert(nwdMobileHvLabPriceCatalog($hvPrice)===$hvPrice,'HV price idempotent');
labAssert(nwdMobileHvLabPriceCatalog($xlpeLocalCatalog,true)!==$xlpeLocalCatalog,'HV legacy local catalogue supported');
labAssert(labReject(function()use($xlpeLocalCatalog){nwdMobileHvLabPriceCatalog($xlpeLocalCatalog); }),'HV explicit local migration required');
$d=(object)array('_site'=>(object)array('rewrite'=>$hv['path']));
labAssert(NwdEditorialPages::specializedService($d)==='mobile-hv-lab','HV native dispatch');

require_once __DIR__.'/hv-testing-price.php';
$hvtest=require dirname(__DIR__).'/custom/energo/themes/hv_testing_content.php';
$hvtestPrice=nwdHvTestingPriceCatalog($hvPrice);
labAssert(strpos($hvtestPrice,'<a href="/services/vysokovoltnye-ispytaniya-6-10-kv/">Высоковольтные испытания электрооборудования 6–10 кВ</a>')!==false && strpos($hvtestPrice,'<td>Комплекс работ</td><td>По запросу</td>')!==false,'HV testing price on request');
labAssert(nwdHvTestingPriceCatalog($hvtestPrice)===$hvtestPrice,'HV testing price idempotent');
labAssert(nwdHvTestingPriceCatalog($xlpeLocalCatalog,true)!==$xlpeLocalCatalog,'HV testing legacy local price');
labAssert(labReject(function()use($xlpeLocalCatalog){nwdHvTestingPriceCatalog($xlpeLocalCatalog); }),'HV testing explicit local migration required');
$d=(object)array('_site'=>(object)array('rewrite'=>$hvtest['path']));
labAssert(NwdEditorialPages::specializedService($d)==='hv-testing','HV testing native dispatch');
fixture();$state['row']['keywords1']='obsolete';$before=$state;
nwdTrpInstall($hvtest,1,false,true);labAssert($state===$before,'HV testing preflight read-only');
$saved=nwdTrpInstall($hvtest,1,false,false);
labAssert($state['row']['theme']==='hv_testing.php' && $state['row']['name1']===panelHtml($hvtest['menuName']) && $state['row']['keywords1']==='','HV testing native theme and metadata');
nwdTrpRollback($hvtest,$saved);labAssert($state['row']===$before['row'],'HV testing route rollback');


require_once __DIR__.'/power-transformer-price.php';
$ptr=require dirname(__DIR__).'/custom/energo/themes/power_transformer_content.php';
$ptrPrice=nwdPowerTransformerPriceCatalog($hvtestPrice);
$ptrHref='/services/ispytaniya-silovykh-transformatorov/';
$ptrRow='<a href="'.$ptrHref.'">Испытания сухих и масляных силовых трансформаторов</a>';
labAssert(substr_count($ptrPrice,$ptrHref)===1 && strpos($ptrPrice,$ptrRow)!==false && strpos($ptrPrice,'<td>Трансформатор</td><td>По запросу</td>')!==false,'Transformer request price and unit');
labAssert(nwdPowerTransformerPriceCatalog($ptrPrice)===$ptrPrice,'Transformer price idempotent');
labAssert(nwdPowerTransformerPriceCatalog($xlpeLocalCatalog,true)!==$xlpeLocalCatalog,'Transformer supports legacy local snapshot');
labAssert(labReject(function()use($xlpeLocalCatalog){nwdPowerTransformerPriceCatalog($xlpeLocalCatalog); }),'Transformer production requires exact approved anchor');
$oldTransformer='<tr id="old-transformer"><td><a href="'.$ptrHref.'">Обслуживание силовых трансформаторов</a></td><td>шт.</td><td>9 900 руб.</td></tr>';
$moved=nwdPowerTransformerPriceCatalog('<table>'.$unrelated.$oldTransformer.'</table>'.$hvtestPrice);
labAssert(strpos($moved,'<table>'.$unrelated.'</table>')===0 && substr_count($moved,$ptrHref)===1 && strpos($moved,'9 900 руб.')===false,'Linked legacy transformer price moved without modifying unrelated table');
labAssert(labReject(function()use($hvtestPrice,$oldTransformer){nwdPowerTransformerPriceCatalog('<table>'.$oldTransformer.$oldTransformer.'</table>'.$hvtestPrice); }),'Duplicate related price refused');
labAssert(labReject(function()use($hvtestPrice){nwdPowerTransformerPriceCatalog('<table><tr><td><a href="/services/another/">Испытания силовых трансформаторов</a></td><td>шт.</td><td>50</td></tr></table>'.$hvtestPrice); }),'Conflicting unrelated offer refused');
$d=(object)array('_site'=>(object)array('rewrite'=>$ptr['path']));
labAssert(NwdEditorialPages::specializedService($d)==='power-transformer','Transformer native dispatch');
fixture();$state['row']['keywords1']='obsolete';$state['maps'][0]['timeedit']='10';$before=$state;
nwdTrpInstall($ptr,1,false,true);labAssert($state===$before,'Transformer preflight read-only');
$saved=nwdTrpInstall($ptr,1,false,false);
labAssert($state['row']['theme']==='power_transformer.php' && $state['row']['name1']===panelHtml($ptr['menuName']) && $state['row']['keywords1']==='','Transformer native theme and metadata');
labAssert((int)$state['maps'][0]['timeedit']>10,'Transformer refreshed sitemap lastmod');
nwdTrpRollback($ptr,$saved);labAssert($state['row']===$before['row'] && $state['maps']===$before['maps'],'Transformer route and sitemap rollback');
$directoryTransformer='<section class="services"><h1>Услуги</h1><ul class="global-cats"><li><a href="#testing" data-tab="#testing">Тестирование</a></li></ul><ul id="testing"><li><a href="'.$ptrHref.'">Обслуживание силовых трансформаторов</a></li></ul></section>';
labAssert(strpos(NwdServicesDirectory::render($directoryTransformer),'href="'.$ptrHref.'">Испытания силовых трансформаторов</a>')!==false,'Transformer directory title synchronized');

require_once __DIR__.'/instrument-transformer-price.php';
$it=require dirname(__DIR__).'/custom/energo/themes/instrument_transformer_content.php';
$itPrice=nwdInstrumentTransformerPriceCatalog($ptrPrice);
$itHref='/services/ispytanie-izmeritelnykh-transformatorov-toka-i-napryazheniya/';
$itRow='<a href="'.$itHref.'">Испытания измерительных трансформаторов тока и напряжения</a>';
labAssert(substr_count($itPrice,$itHref)===1 && strpos($itPrice,$itRow)!==false && strpos($itPrice,'<td>Трансформатор</td><td>По запросу</td>')!==false,'Instrument transformer request price and unit');
labAssert(nwdInstrumentTransformerPriceCatalog($itPrice)===$itPrice,'Instrument transformer price idempotent');
labAssert(nwdInstrumentTransformerPriceCatalog($xlpeLocalCatalog,true)!==$xlpeLocalCatalog,'Instrument transformer supports legacy local snapshot');
labAssert(labReject(function()use($xlpeLocalCatalog){nwdInstrumentTransformerPriceCatalog($xlpeLocalCatalog); }),'Instrument transformer production requires exact approved anchor');
$oldInstrumentTransformer='<tr id="old-transformer"><td><a href="'.$itHref.'">Обслуживание трансформаторов тока и напряжения</a></td><td>шт.</td><td>9 900 руб.</td></tr>';
$moved=nwdInstrumentTransformerPriceCatalog('<table>'.$unrelated.$oldInstrumentTransformer.'</table>'.$ptrPrice);
labAssert(strpos($moved,'<table>'.$unrelated.'</table>')===0 && substr_count($moved,$itHref)===1 && strpos($moved,'9 900 руб.')===false,'Linked legacy transformer price moved without modifying unrelated table');
labAssert(labReject(function()use($ptrPrice,$oldInstrumentTransformer){nwdInstrumentTransformerPriceCatalog('<table>'.$oldInstrumentTransformer.$oldInstrumentTransformer.'</table>'.$ptrPrice); }),'Duplicate related price refused');
labAssert(labReject(function()use($ptrPrice){nwdInstrumentTransformerPriceCatalog('<table><tr><td><a href="/services/another/">Испытания трансформаторов тока и напряжения</a></td><td>шт.</td><td>50</td></tr></table>'.$ptrPrice); }),'Conflicting unrelated offer refused');
$d=(object)array('_site'=>(object)array('rewrite'=>$it['path']));
labAssert(NwdEditorialPages::specializedService($d)==='instrument-transformer','Instrument transformer native dispatch');
fixture();$state['row']['keywords1']='obsolete';$state['maps'][0]['timeedit']='10';$before=$state;
nwdTrpInstall($it,1,false,true);labAssert($state===$before,'Instrument transformer preflight read-only');
$saved=nwdTrpInstall($it,1,false,false);
labAssert($state['row']['theme']==='instrument_transformer.php' && $state['row']['name1']===panelHtml($it['menuName']) && $state['row']['keywords1']==='','Instrument transformer native theme and metadata');
labAssert((int)$state['maps'][0]['timeedit']>10,'Instrument transformer refreshed sitemap lastmod');
nwdTrpRollback($it,$saved);labAssert($state['row']===$before['row'] && $state['maps']===$before['maps'],'Instrument transformer route and sitemap rollback');
$directoryInstrumentTransformer='<section class="services"><h1>Услуги</h1><ul class="global-cats"><li><a href="#testing" data-tab="#testing">Тестирование</a></li></ul><ul id="testing"><li><a href="'.$itHref.'">Обслуживание трансформаторов тока и напряжения</a></li></ul></section>';
labAssert(strpos(NwdServicesDirectory::render($directoryInstrumentTransformer),'href="'.$itHref.'">Испытания трансформаторов тока и напряжения</a>')!==false,'Instrument transformer directory title synchronized');


require_once __DIR__.'/hv-fuse-price.php';
$hvf=require dirname(__DIR__).'/custom/energo/themes/hv_fuse_content.php';
$hvfPrice=nwdHvFusePriceCatalog($itPrice);
$hvfHref='/services/ispytanie-predokhraniteley-napryazheniem-vyshe-1-kv/';
$hvfRow='<a href="'.$hvfHref.'">Испытания предохранителей напряжением выше 1 кВ</a>';
labAssert(substr_count($hvfPrice,$hvfHref)===1 && strpos($hvfPrice,$hvfRow)!==false && strpos($hvfPrice,'<td>Предохранитель</td><td>По запросу</td>')!==false,'HV fuse request price and unit');
labAssert(nwdHvFusePriceCatalog($hvfPrice)===$hvfPrice,'HV fuse price idempotent');
labAssert(nwdHvFusePriceCatalog($xlpeLocalCatalog,true)!==$xlpeLocalCatalog,'HV fuse supports legacy local snapshot');
labAssert(labReject(function()use($xlpeLocalCatalog){nwdHvFusePriceCatalog($xlpeLocalCatalog); }),'HV fuse production requires exact approved anchor');
$oldHvFuse='<tr id="old-transformer"><td><a href="'.$hvfHref.'">Испытание предохранителей напряжением выше 1 кВ</a></td><td>шт.</td><td>9 900 руб.</td></tr>';
$moved=nwdHvFusePriceCatalog('<table>'.$unrelated.$oldHvFuse.'</table>'.$itPrice);
labAssert(strpos($moved,'<table>'.$unrelated.'</table>')===0 && substr_count($moved,$hvfHref)===1 && strpos($moved,'9 900 руб.')===false,'Linked legacy transformer price moved without modifying unrelated table');
labAssert(labReject(function()use($itPrice,$oldHvFuse){nwdHvFusePriceCatalog('<table>'.$oldHvFuse.$oldHvFuse.'</table>'.$itPrice); }),'Duplicate related price refused');
labAssert(labReject(function()use($itPrice){nwdHvFusePriceCatalog('<table><tr><td><a href="/services/another/">Испытания высоковольтных предохранителей</a></td><td>шт.</td><td>50</td></tr></table>'.$itPrice); }),'Conflicting unrelated offer refused');
$d=(object)array('_site'=>(object)array('rewrite'=>$hvf['path']));
labAssert(NwdEditorialPages::specializedService($d)==='hv-fuse','HV fuse native dispatch');
fixture();$state['row']['keywords1']='obsolete';$state['maps'][0]['timeedit']='10';$before=$state;
nwdTrpInstall($hvf,1,false,true);labAssert($state===$before,'HV fuse preflight read-only');
$saved=nwdTrpInstall($hvf,1,false,false);
labAssert($state['row']['theme']==='hv_fuse.php' && $state['row']['name1']===panelHtml($hvf['menuName']) && $state['row']['keywords1']==='','HV fuse native theme and metadata');
labAssert((int)$state['maps'][0]['timeedit']>10,'HV fuse refreshed sitemap lastmod');
nwdTrpRollback($hvf,$saved);labAssert($state['row']===$before['row'] && $state['maps']===$before['maps'],'HV fuse route and sitemap rollback');
$directoryHvFuse='<section class="services"><h1>Услуги</h1><ul class="global-cats"><li><a href="#testing" data-tab="#testing">Тестирование</a></li></ul><ul id="testing"><li><a href="'.$hvfHref.'">Испытание предохранителей напряжением выше 1 кВ</a></li></ul></section>';
labAssert(strpos(NwdServicesDirectory::render($directoryHvFuse),'href="'.$hvfHref.'">Испытания высоковольтных предохранителей</a>')!==false,'HV fuse directory title synchronized');



require_once __DIR__.'/oil-breaker-price.php';
$ocb=require dirname(__DIR__).'/custom/energo/themes/oil_breaker_content.php';
$ocbPrice=nwdOilBreakerPriceCatalog($hvfPrice);
$ocbHref='/services/ispytanie-maslyanykh-vyklyuchateley-v-eu-napryazheniem-do-35kv/';
$ocbRow='<a href="'.$ocbHref.'">Испытания масляных выключателей 6–10 кВ</a>';
labAssert(substr_count($ocbPrice,$ocbHref)===1 && strpos($ocbPrice,$ocbRow)!==false && strpos($ocbPrice,'<td>Выключатель</td><td>По запросу</td>')!==false,'Oil breaker request price and unit');
labAssert(nwdOilBreakerPriceCatalog($ocbPrice)===$ocbPrice,'Oil breaker price idempotent');
labAssert(nwdOilBreakerPriceCatalog($xlpeLocalCatalog,true)!==$xlpeLocalCatalog,'Oil breaker supports legacy local snapshot');
labAssert(labReject(function()use($xlpeLocalCatalog){nwdOilBreakerPriceCatalog($xlpeLocalCatalog); }),'Oil breaker production requires exact approved anchor');
$oldOilBreaker='<tr id="old-transformer"><td><a href="'.$ocbHref.'">Обслуживание масляных выключателей</a></td><td>шт.</td><td>9 900 руб.</td></tr>';
$moved=nwdOilBreakerPriceCatalog('<table>'.$unrelated.$oldOilBreaker.'</table>'.$hvfPrice);
labAssert(strpos($moved,'<table>'.$unrelated.'</table>')===0 && substr_count($moved,$ocbHref)===1 && strpos($moved,'9 900 руб.')===false,'Linked legacy breaker price moved without modifying unrelated table');
labAssert(labReject(function()use($hvfPrice,$oldOilBreaker){nwdOilBreakerPriceCatalog('<table>'.$oldOilBreaker.$oldOilBreaker.'</table>'.$hvfPrice); }),'Duplicate related price refused');
labAssert(labReject(function()use($hvfPrice){nwdOilBreakerPriceCatalog('<table><tr><td><a href="/services/another/">Испытания масляных выключателей</a></td><td>шт.</td><td>50</td></tr></table>'.$hvfPrice); }),'Conflicting unrelated offer refused');
$d=(object)array('_site'=>(object)array('rewrite'=>$ocb['path']));
labAssert(NwdEditorialPages::specializedService($d)==='oil-breaker','Oil breaker native dispatch');
fixture();$state['row']['keywords1']='obsolete';$state['maps'][0]['timeedit']='10';$before=$state;
nwdTrpInstall($ocb,1,false,true);labAssert($state===$before,'Oil breaker preflight read-only');
$saved=nwdTrpInstall($ocb,1,false,false);
labAssert($state['row']['theme']==='oil_breaker.php' && $state['row']['name1']===panelHtml($ocb['menuName']) && $state['row']['keywords1']==='','Oil breaker native theme and metadata');
labAssert((int)$state['maps'][0]['timeedit']>10,'Oil breaker refreshed sitemap lastmod');
nwdTrpRollback($ocb,$saved);labAssert($state['row']===$before['row'] && $state['maps']===$before['maps'],'Oil breaker route and sitemap rollback');
$directoryOilBreaker='<section class="services"><h1>Услуги</h1><ul class="global-cats"><li><a href="#testing" data-tab="#testing">Тестирование</a></li></ul><ul id="testing"><li><a href="'.$ocbHref.'">Обслуживание масляных выключателей</a></li></ul></section>';
labAssert(strpos(NwdServicesDirectory::render($directoryOilBreaker),'href="'.$ocbHref.'">Испытания масляных выключателей</a>')!==false,'Oil breaker directory title synchronized');




require_once __DIR__.'/capacitor-testing-price.php';
$cap=require dirname(__DIR__).'/custom/energo/themes/capacitor_testing_content.php';
$capPrice=nwdCapacitorTestingPriceCatalog($ocbPrice);
$capHref='/services/ispytanie-kondensatorov/';
$capRow='<a href="'.$capHref.'">Испытания силовых конденсаторов и конденсаторных установок</a>';
labAssert(substr_count($capPrice,$capHref)===1 && strpos($capPrice,$capRow)!==false && strpos($capPrice,'<td>Конденсатор / установка</td><td>По запросу</td>')!==false,'Capacitor testing request price and unit');
labAssert(nwdCapacitorTestingPriceCatalog($capPrice)===$capPrice,'Capacitor testing price idempotent');
labAssert(nwdCapacitorTestingPriceCatalog($xlpeLocalCatalog,true)!==$xlpeLocalCatalog,'Capacitor testing supports legacy local snapshot');
labAssert(labReject(function()use($xlpeLocalCatalog){nwdCapacitorTestingPriceCatalog($xlpeLocalCatalog); }),'Capacitor testing production requires exact approved anchor');
$oldCapacitorTesting='<tr id="old-capacitor"><td><a href="'.$capHref.'">Обслуживание конденсаторов</a></td><td>шт.</td><td>9 900 руб.</td></tr>';
$moved=nwdCapacitorTestingPriceCatalog('<table>'.$unrelated.$oldCapacitorTesting.'</table>'.$ocbPrice);
labAssert(strpos($moved,'<table>'.$unrelated.'</table>')===0 && substr_count($moved,$capHref)===1 && strpos($moved,'9 900 руб.')===false,'Linked legacy capacitor price moved without modifying unrelated table');
labAssert(labReject(function()use($ocbPrice,$oldCapacitorTesting){nwdCapacitorTestingPriceCatalog('<table>'.$oldCapacitorTesting.$oldCapacitorTesting.'</table>'.$ocbPrice); }),'Duplicate related price refused');
labAssert(labReject(function()use($ocbPrice){nwdCapacitorTestingPriceCatalog('<table><tr><td><a href="/services/another/">Испытания силовых конденсаторов и конденсаторных установок</a></td><td>шт.</td><td>50</td></tr></table>'.$ocbPrice); }),'Conflicting unrelated offer refused');
$d=(object)array('_site'=>(object)array('rewrite'=>$cap['path']));
labAssert(NwdEditorialPages::specializedService($d)==='capacitor-testing','Capacitor testing native dispatch');
fixture();$state['row']['keywords1']='obsolete';$state['maps'][0]['timeedit']='10';$before=$state;
nwdTrpInstall($cap,1,false,true);labAssert($state===$before,'Capacitor testing preflight read-only');
$saved=nwdTrpInstall($cap,1,false,false);
labAssert($state['row']['theme']==='capacitor_testing.php' && $state['row']['name1']===panelHtml($cap['menuName']) && $state['row']['keywords1']==='','Capacitor testing native theme and metadata');
labAssert((int)$state['maps'][0]['timeedit']>10,'Capacitor testing refreshed sitemap lastmod');
nwdTrpRollback($cap,$saved);labAssert($state['row']===$before['row'] && $state['maps']===$before['maps'],'Capacitor testing route and sitemap rollback');
$directoryCapacitorTesting='<section class="services"><h1>Услуги</h1><ul class="global-cats"><li><a href="#testing" data-tab="#testing">Тестирование</a></li></ul><ul id="testing"><li><a href="'.$capHref.'">Обслуживание конденсаторов</a></li></ul></section>';
labAssert(strpos(NwdServicesDirectory::render($directoryCapacitorTesting),'href="'.$capHref.'">Испытания конденсаторов и конденсаторных установок</a>')!==false,'Capacitor testing directory title synchronized');






require_once __DIR__.'/tubular-arrester-price.php';
$ta=require dirname(__DIR__).'/custom/energo/themes/tubular_arrester_content.php';
$taHref='/services/ispytanie-trubchatykh-razryadnikov/';
labAssert(nwdTubularArresterPriceCatalog($capPrice)===$capPrice,'Tubular arrester never adds an offer');
labAssert(nwdTubularArresterPriceCatalog($xlpeLocalCatalog,true)===$xlpeLocalCatalog,'Tubular arrester leaves legacy absent price intact');
$oldTa='<tr id="old-ta"><td><a href="'.$taHref.'">Испытание трубчатых разрядников</a></td><td>шт.</td><td>9 900 руб.</td></tr>';
$legacyTa='<table>'.$unrelated.$oldTa.'</table>'.$capPrice;
$taPrice=nwdTubularArresterPriceCatalog($legacyTa);
$expectedTa='<tr id="old-ta"><td><a href="'.$taHref.'">Проверка трубчатых разрядников</a></td><td>шт.</td><td>По результатам рассмотрения технического задания</td></tr>';
labAssert($taPrice==='<table>'.$unrelated.$expectedTa.'</table>'.$capPrice,'Existing price synced in place, unit and neighbors preserved');
labAssert(nwdTubularArresterPriceCatalog($taPrice)===$taPrice,'Tubular arrester price idempotent');
labAssert(labReject(function()use($capPrice,$oldTa){nwdTubularArresterPriceCatalog('<table>'.$oldTa.$oldTa.'</table>'.$capPrice); }),'Duplicate related price refused');
labAssert(labReject(function()use($capPrice){nwdTubularArresterPriceCatalog('<table><tr><td><a href="/services/another/">Испытание трубчатых разрядников</a></td><td>шт.</td><td>50</td></tr></table>'.$capPrice); }),'Conflicting related link refused');
$d=(object)array('_site'=>(object)array('rewrite'=>$ta['path']));
labAssert(NwdEditorialPages::specializedService($d)==='tubular-arrester','Tubular arrester native dispatch');
fixture();$state['row']['keywords1']='obsolete';$state['maps'][0]['timeedit']='10';$before=$state;
nwdTrpInstall($ta,1,false,true);labAssert($state===$before,'Tubular arrester preflight read-only');
$saved=nwdTrpInstall($ta,1,false,false);
labAssert($state['row']['theme']==='tubular_arrester.php' && $state['row']['name1']===panelHtml($ta['menuName']) && $state['row']['keywords1']==='','Tubular arrester native theme and metadata');
labAssert((int)$state['maps'][0]['timeedit']>10,'Tubular arrester refreshed sitemap lastmod');
nwdTrpRollback($ta,$saved);labAssert($state['row']===$before['row'] && $state['maps']===$before['maps'],'Tubular arrester route and sitemap rollback');
$directoryTa='<section class="services"><h1>Услуги</h1><ul class="global-cats"><li><a href="#testing" data-tab="#testing">Тестирование</a></li></ul><ul id="testing"><li><a href="'.$taHref.'">Испытание трубчатых разрядников</a></li></ul></section>';
labAssert(strpos(NwdServicesDirectory::render($directoryTa),'href="'.$taHref.'">Проверка трубчатых разрядников</a>')!==false,'Tubular arrester directory title synchronized');


require_once __DIR__.'/power-quality-price.php';
$pq=require dirname(__DIR__).'/custom/energo/themes/power_quality_content.php';
$pqHref='/services/izmerenie-pokazateley-kachestva-elektroenergii-pke/';
$pqPrice=nwdPowerQualityPriceCatalog($capPrice);
labAssert(substr_count($pqPrice,$pqHref)===1 && strpos($pqPrice,'Измерение показателей качества электроэнергии (ПКЭ)</a></td><td>Услуга</td><td>от 9 900 ₽')!==false,'Power quality offer added exactly once');
labAssert(nwdPowerQualityPriceCatalog($pqPrice)===$pqPrice,'Power quality price idempotent');
$oldPq='<tr id="old-pq"><td><a href="'.$pqHref.'">Измерение качества электроэнергии (ПКЭ)</a></td><td>шт.</td><td>1 руб.</td></tr>';
$legacyPq='<table>'.$unrelated.$oldPq.'</table>'.$capPrice;
labAssert(substr_count(nwdPowerQualityPriceCatalog($legacyPq),$pqHref)===1,'Linked offer moves without duplication');
labAssert(labReject(function()use($capPrice,$oldPq){nwdPowerQualityPriceCatalog('<table>'.$oldPq.$oldPq.'</table>'.$capPrice); }),'Duplicate power quality price refused');
labAssert(labReject(function()use($capPrice){nwdPowerQualityPriceCatalog('<table><tr><td><a href="/services/another/">Измерение качества электроэнергии (ПКЭ)</a></td><td>шт.</td><td>50</td></tr></table>'.$capPrice); }),'Conflicting related link refused');
$d=(object)array('_site'=>(object)array('rewrite'=>$pq['path']));
labAssert(NwdEditorialPages::specializedService($d)==='power-quality','Power quality native dispatch');
fixture();$state['row']['keywords1']='obsolete';$state['maps'][0]['timeedit']='10';$before=$state;
nwdTrpInstall($pq,1,false,true);labAssert($state===$before,'Power quality preflight read-only');
$saved=nwdTrpInstall($pq,1,false,false);
labAssert($state['row']['theme']==='power_quality.php' && $state['row']['name1']===panelHtml($pq['menuName']) && $state['row']['keywords1']==='','Power quality native theme and metadata');
labAssert((int)$state['maps'][0]['timeedit']>10,'Power quality refreshed sitemap lastmod');
nwdTrpRollback($pq,$saved);labAssert($state['row']===$before['row'] && $state['maps']===$before['maps'],'Power quality route and sitemap rollback');
$directoryPq='<section class="services"><h1>Услуги</h1><ul class="global-cats"><li><a href="#testing" data-tab="#testing">Тестирование</a></li></ul><ul id="testing"><li><a class="sub-gl-cats__link" href="'.$pqHref.'">Измерение показателей качества электроэнергии (ПКЭ)</a></li><li><a class="sub-gl-cats__link" href="/services/illumination/">Замер освещенности помещений</a></li></ul></section>';
$renderedPq=NwdServicesDirectory::render($directoryPq);
labAssert(substr_count($renderedPq,$pqHref)===1 && strpos($renderedPq,'<li><a class="sub-gl-cats__link" href="'.$pqHref.'">Измерение качества электроэнергии (ПКЭ)</a></li>')!==false
    && strpos($renderedPq,'<li><a class="sub-gl-cats__link" href="/services/illumination/">Замер освещенности помещений</a></li>')!==false
    && strpos($renderedPq,'service-directory-quality-')===false
    && strpos($renderedPq,'от 9 900 ₽')===false,'Power quality directory uses the same native title-only card as neighboring services');

$cd=require dirname(__DIR__).'/custom/energo/themes/current_distribution_content.php';
$d->_site->rewrite=$cd['path'];
labAssert(NwdEditorialPages::specializedService($d)==='current-distribution','Technical current distribution native dispatch');
fixture();$state['row']['keywords1']='obsolete';$state['maps'][0]['timeedit']='10';$before=$state;
nwdTrpInstall($cd,1,false,true);labAssert($state===$before,'Current distribution preflight read-only');
$saved=nwdTrpInstall($cd,1,false,false);
labAssert($state['row']['theme']==='current_distribution.php' && $state['row']['canonical1']===$cd['path'].'/' && $state['row']['keywords1']==='','Current distribution native theme and canonical');
labAssert((int)$state['maps'][0]['timeedit']>10 && $state['prices']===$before['prices'],'Current distribution sitemap updated without price writes');
nwdTrpRollback($cd,$saved);labAssert($state['row']===$before['row'] && $state['maps']===$before['maps'],'Current distribution scoped rollback');

require_once __DIR__.'/sks-testing-price.php';
$sks=require dirname(__DIR__).'/custom/energo/themes/sks_testing_content.php';
$sksHref='/services/testirovanie-sks/';
$sksPrice=nwdSksTestingPriceCatalog($pqPrice);
labAssert(substr_count($sksPrice,$sksHref)===1 && strpos($sksPrice,'Тестирование структурированных кабельных систем (СКС)</a></td><td>Услуга</td><td>от 9 900 ₽')!==false,'SKS offer added exactly once');
labAssert(nwdSksTestingPriceCatalog($sksPrice)===$sksPrice,'SKS price idempotent');
$oldSks='<tr id="old-sks"><td><a href="'.$sksHref.'">Тестирование СКС</a></td><td>порт</td><td>1 руб.</td></tr>';
$legacySks='<table>'.$unrelated.$oldSks.'</table>'.$pqPrice;
$updatedSks=nwdSksTestingPriceCatalog($legacySks);
labAssert(substr_count($updatedSks,$sksHref)===1 && strpos($updatedSks,'<table>'.$unrelated.'</table>')===0,'SKS linked offer moves without duplication or unrelated edits');
labAssert(labReject(function()use($pqPrice,$oldSks){nwdSksTestingPriceCatalog('<table>'.$oldSks.$oldSks.'</table>'.$pqPrice); }),'Duplicate SKS price refused');
labAssert(labReject(function()use($pqPrice){nwdSksTestingPriceCatalog('<table><tr><td><a href="/services/another/">Тестирование СКС</a></td><td>порт</td><td>1</td></tr></table>'.$pqPrice); }),'Conflicting SKS price link refused');
$d->_site->rewrite=$sks['path'];
labAssert(NwdEditorialPages::specializedService($d)==='sks-testing','SKS native dispatch');
fixture();$state['row']['keywords1']='obsolete';$state['maps'][0]['timeedit']='10';$before=$state;
nwdTrpInstall($sks,1,false,true);labAssert($state===$before,'SKS preflight read-only');
$saved=nwdTrpInstall($sks,1,false,false);
labAssert($state['row']['theme']==='sks_testing.php' && $state['row']['name1']===panelHtml($sks['menuName']) && $state['row']['keywords1']==='','SKS native theme and metadata');
labAssert((int)$state['maps'][0]['timeedit']>10 && count($sks['faq'])===14,'SKS refreshed sitemap lastmod and FAQ inventory');
nwdTrpRollback($sks,$saved);labAssert($state['row']===$before['row'] && $state['maps']===$before['maps'],'SKS route and sitemap rollback');

echo 'TEHOTCHET_PAGE_OK='.$checks."\n";
