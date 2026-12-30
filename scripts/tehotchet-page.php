<?php
/** Native record updates are scoped by an existing rewrite, never by a guessed site ID. */
if (!defined('DIAFAN')) { http_response_code(404);exit; }
require_once __DIR__.'/rcd-lab-link.php';
function nwdTrpFingerprint(array $row) {
    // Public reads may increment counters. Protect the edited fields and editorial content,
    // while leaving independent traffic statistics outside the rollback comparison.
    $values=array();foreach($row as $key=>$value){if(preg_match('/^(?:id|theme|parent_id|site_id|name\d+|title_meta\d+|descr\d+|canonical\d+|anons\d+|text\d+|act\d+|noindex|map_no_show|access|trash|timeedit)$/D',$key)){$values[$key]=$value;} elseif (in_array($row['theme']??'',array('single_line.php','registration_etl.php','illumination.php','industrial.php','cable_repair.php','grounding_passport.php','soil_resistivity.php','protection_operation.php','phasing_ru.php','occupational_safety.php','fire_safety.php','grounding_loop.php','touch_step_voltage.php','emergency_touch_voltage.php','paper_insulated_cable.php','xlpe_cable.php','mobile_hv_lab.php','hv_testing.php','power_transformer.php','instrument_transformer.php','hv_fuse.php','oil_breaker.php','capacitor_testing.php','tubular_arrester.php','power_quality.php','current_distribution.php','sks_testing.php'),true) && preg_match('/^keywords\d+$/D',$key)) { $values[$key]=$value; }}
    ksort($values);return hash('sha256',json_encode($values,JSON_UNESCAPED_UNICODE));
}
function nwdTrpRoute($path,$lock=true) {
    $routes=panelRows('SELECT module_name,element_type,element_id FROM '.panelTable('rewrite').' WHERE rewrite IN (?,?,?,?)'.($lock?' FOR UPDATE':''),array($path,$path.'/','/'.$path,'/'.$path.'/'));
    if (count($routes)>1) { throw new RuntimeException('Tehotchet route is ambiguous'); }
    if (!$routes) { return null; }
    $route=$routes[0];$route['table']=nwdRcdLaboratoryTable($route['module_name'],$route['element_type']);
    $route['row']=panelRow('SELECT * FROM '.panelTable($route['table']).' WHERE id=?'.($lock?' FOR UPDATE':''),array((int)$route['element_id']));
    if (!$route['row']) { throw new RuntimeException('Tehotchet route target is missing'); }
    return $route;
}
function nwdTrpTheme(array $copy) {
    $theme=$copy['theme'] ?? 'tehotchet.php';
    if (!in_array($theme,array('tehotchet.php','single_line.php','registration_etl.php','illumination.php','industrial.php','cable_repair.php','grounding_passport.php','soil_resistivity.php','protection_operation.php','phasing_ru.php','occupational_safety.php','fire_safety.php','grounding_loop.php','touch_step_voltage.php','emergency_touch_voltage.php','paper_insulated_cable.php','xlpe_cable.php','mobile_hv_lab.php','hv_testing.php','power_transformer.php','instrument_transformer.php','hv_fuse.php','oil_breaker.php','capacitor_testing.php','tubular_arrester.php','power_quality.php','current_distribution.php','sks_testing.php'),true)) { throw new RuntimeException('Unsupported service theme'); }
    return $theme;
}
function nwdTrpChanges(array $row,array $copy,$lang) {
    $values=array('theme'=>nwdTrpTheme($copy),'name'.$lang=>panelHtml($copy['menuName'] ?? $copy['name']),'title_meta'.$lang=>panelHtml($copy['seoTitle']),'descr'.$lang=>panelHtml($copy['description']),'canonical'.$lang=>$copy['path'].'/','noindex'=>'0','map_no_show'=>'0');
    if (in_array(nwdTrpTheme($copy),array('single_line.php','registration_etl.php','illumination.php','industrial.php','cable_repair.php','grounding_passport.php','soil_resistivity.php','protection_operation.php','phasing_ru.php','occupational_safety.php','fire_safety.php','grounding_loop.php','touch_step_voltage.php','emergency_touch_voltage.php','paper_insulated_cable.php','xlpe_cable.php','mobile_hv_lab.php','hv_testing.php','power_transformer.php','instrument_transformer.php','hv_fuse.php','oil_breaker.php','capacitor_testing.php','tubular_arrester.php','power_quality.php','current_distribution.php','sks_testing.php'),true) && array_key_exists('keywords'.$lang,$row)) { $values['keywords'.$lang]=''; }
    if(array_key_exists('anons'.$lang,$row)){$values['anons'.$lang]=panelHtml($copy['intro']);}
    foreach($values as $key=>$v){if(!array_key_exists($key,$row)){throw new RuntimeException('Native tehotchet schema is incomplete: '.$key);}}
    if (($row['trash']??'1')!=='0' || ($row['act'.$lang]??'0')!=='1' || ($row['access']??'1')!=='0') { throw new RuntimeException('Tehotchet must already be public'); }
    return $values;
}
function nwdTrpWrite($table,$id,array $values) {
    nwdRcdLaboratoryBackupTable(array('table'=>$table));$sets=array();
    foreach($values as $key=>$v){if(!preg_match('/^(?:theme|name\d+|title_meta\d+|descr\d+|keywords\d+|canonical\d+|anons\d+|noindex|map_no_show|timeedit)$/D',$key)){throw new RuntimeException('Invalid tehotchet update field');}$sets[]='`'.$key.'`=?';}
    panelQuery('UPDATE '.panelTable($table).' SET '.implode(',',$sets).' WHERE id=?',array_merge(array_values($values),array((int)$id)));
}
function nwdTrpInstall(array $copy,$lang,$allowLocal,$check) {
    if($allowLocal && getenv('NWD_LOCAL')!=='1'){throw new RuntimeException('Local bootstrap requires NWD_LOCAL=1');}
    $path=$copy['path'];$route=nwdTrpRoute($path);$created=false;
    $redirect=panelRow('SELECT id FROM '.panelTable('redirect').' WHERE redirect IN (?,?,?,?) LIMIT 1',array($path,$path.'/','/'.$path,'/'.$path.'/'));
    if($redirect){throw new RuntimeException('Tehotchet route conflicts with an existing redirect');}
    if(!$route){
        if(!$allowLocal){throw new RuntimeException('Existing tehotchet route not found; production page creation is disabled');}
        $parent=panelRow('SELECT s.id FROM '.panelTable('site')." s JOIN ".panelTable('rewrite')." r ON r.element_id=s.id AND r.module_name='site' AND r.element_type='element' WHERE r.rewrite='services' AND s.trash='0' FOR UPDATE");
        if(!$parent){throw new RuntimeException('Services parent route not found');}
        if($check){if(nwdTrpTheme($copy)==='sks_testing.php'){echo "SKS_TESTING_LOCAL_BOOTSTRAP_READY\n";return null;}if(nwdTrpTheme($copy)==='current_distribution.php'){echo "CURRENT_DISTRIBUTION_LOCAL_BOOTSTRAP_READY\n";return null;}if(nwdTrpTheme($copy)==='power_quality.php'){echo "POWER_QUALITY_LOCAL_BOOTSTRAP_READY\n";return null;}if(nwdTrpTheme($copy)==='tubular_arrester.php'){echo "TUBULAR_ARRESTER_LOCAL_BOOTSTRAP_READY\n";return null;}if(nwdTrpTheme($copy)==='capacitor_testing.php'){echo "CAPACITOR_TESTING_LOCAL_BOOTSTRAP_READY\n";return null;}if(nwdTrpTheme($copy)==='oil_breaker.php'){echo "OIL_BREAKER_LOCAL_BOOTSTRAP_READY\n";return null;}if(nwdTrpTheme($copy)==='hv_fuse.php'){echo "HV_FUSE_LOCAL_BOOTSTRAP_READY\n";return null;}if(nwdTrpTheme($copy)==='instrument_transformer.php'){echo "INSTRUMENT_TRANSFORMER_LOCAL_BOOTSTRAP_READY\n";return null;}if(nwdTrpTheme($copy)==='power_transformer.php'){echo "POWER_TRANSFORMER_LOCAL_BOOTSTRAP_READY\n";return null;}if(nwdTrpTheme($copy)==='hv_testing.php'){echo "HV_TESTING_LOCAL_BOOTSTRAP_READY\n";return null;}if(nwdTrpTheme($copy)==='mobile_hv_lab.php'){echo "MOBILE_HV_LAB_LOCAL_BOOTSTRAP_READY\n";return null;}if(nwdTrpTheme($copy)==='xlpe_cable.php'){echo "XLPE_CABLE_LOCAL_BOOTSTRAP_READY\n";return null;}if(nwdTrpTheme($copy)==='paper_insulated_cable.php'){echo "PAPER_INSULATED_CABLE_LOCAL_BOOTSTRAP_READY\n";return null;}if(nwdTrpTheme($copy)==='emergency_touch_voltage.php'){echo "EMERGENCY_TOUCH_VOLTAGE_LOCAL_BOOTSTRAP_READY\n";return null;}if(nwdTrpTheme($copy)==='touch_step_voltage.php'){echo "TOUCH_STEP_VOLTAGE_LOCAL_BOOTSTRAP_READY\n";return null;}if(nwdTrpTheme($copy)==='grounding_loop.php'){echo "GROUNDING_LOOP_LOCAL_BOOTSTRAP_READY\n";return null;}if(nwdTrpTheme($copy)==='fire_safety.php'){echo "FIRE_SAFETY_LOCAL_BOOTSTRAP_READY\n";return null;}if(nwdTrpTheme($copy)==='occupational_safety.php'){echo "OCCUPATIONAL_SAFETY_LOCAL_BOOTSTRAP_READY\n";return null;}if(nwdTrpTheme($copy)==='phasing_ru.php'){echo "PHASING_RU_LOCAL_BOOTSTRAP_READY\n";return null;}echo (nwdTrpTheme($copy)==='protection_operation.php'?'PROTECTION_OPERATION':(nwdTrpTheme($copy)==='soil_resistivity.php'?'SOIL_RESISTIVITY':(nwdTrpTheme($copy)==='grounding_passport.php'?'GROUNDING_PASSPORT':(nwdTrpTheme($copy)==='cable_repair.php'?'CABLE_REPAIR':(nwdTrpTheme($copy)==='industrial.php'?'INDUSTRIAL':(nwdTrpTheme($copy)==='illumination.php'?'ILLUMINATION':(nwdTrpTheme($copy)==='registration_etl.php'?'REGISTRATION_ETL':(nwdTrpTheme($copy)==='single_line.php'?'SINGLE_LINE':'TEHOTCHET'))))))))."_LOCAL_BOOTSTRAP_READY\n";return null;}
        panelQuery('INSERT INTO '.panelTable('site')." SET parent_id=?,theme='".nwdTrpTheme($copy)."',name$lang=?,title_meta$lang=?,descr$lang=?,text$lang='',act$lang='1',trash='0',access='0',canonical$lang=?,noindex='0',map_no_show='0',timeedit=?,changefreq='monthly'",array((int)$parent['id'],panelHtml($copy['menuName'] ?? $copy['name']),panelHtml($copy['seoTitle']),panelHtml($copy['description']),$path.'/',time()));
        $id=(int)panelDb()->insert_id;
        panelQuery('INSERT INTO '.panelTable('rewrite')." (rewrite,module_name,element_id,element_type) VALUES (?,'site',?,'element')",array($path,$id));
        panelQuery('INSERT INTO '.panelTable('site_parents').' (element_id,parent_id) VALUES (?,?)',array($id,(int)$parent['id']));
        foreach(panelRows('SELECT parent_id FROM '.panelTable('site_parents').' WHERE element_id=?',array((int)$parent['id'])) as $a){if((int)$a['parent_id']!==(int)$parent['id']){panelQuery('INSERT INTO '.panelTable('site_parents').' (element_id,parent_id) VALUES (?,?)',array($id,(int)$a['parent_id']));}}
        $route=nwdTrpRoute($path);$created=true;
    }
    $row=$route['row'];$id=(int)$route['element_id'];$table=$route['table'];
    $values=nwdTrpChanges($row,$copy,$lang);
    $maps=panelRows('SELECT * FROM '.panelTable('map_index').' WHERE module_name=? AND element_type=? AND element_id=? FOR UPDATE',array($route['module_name'],$route['element_type'],$id));
    if(count($maps)>1){throw new RuntimeException('Tehotchet sitemap entry is ambiguous');}
    if($check){return null;}
    $before=array();$different=false;
    foreach($values as $k=>$v){$before[$k]=$row[$k];if((string)$row[$k]!==$v){$different=true;}}
    if($different){$before['timeedit']=$row['timeedit'];$values['timeedit']=time();nwdTrpWrite($table,$id,$values);}
    $mapCreated=false;
    if(!$maps){panelQuery('INSERT INTO '.panelTable('map_index')." (url,module_name,element_id,element_type,timeedit,changefreq,priority,date_start,date_finish) VALUES (?,?,?,?,?,'monthly','0.7',0,0)",array($path.'ROUTE_END',$route['module_name'],$id,$route['element_type'],time()));$mapCreated=true;}
    // A changed transformer page gets a fresh sitemap lastmod; unrelated native records stay intact.
    $mapBefore=null;$mapUpdated=null;
    if($different && !$mapCreated && in_array(nwdTrpTheme($copy),array('power_transformer.php','instrument_transformer.php','hv_fuse.php','oil_breaker.php','capacitor_testing.php','tubular_arrester.php','power_quality.php','current_distribution.php','sks_testing.php'),true) && isset($maps[0]['timeedit'],$maps[0]['id'])) {
        $mapBefore=$maps[0];
        panelQuery('UPDATE '.panelTable('map_index').' SET timeedit=? WHERE id=?',array((int)$values['timeedit'],(int)$mapBefore['id']));
        $updated=panelRows('SELECT * FROM '.panelTable('map_index').' WHERE module_name=? AND element_type=? AND element_id=?',array($route['module_name'],$route['element_type'],$id));
        if(count($updated)!==1 || (int)$updated[0]['timeedit']!==(int)$values['timeedit']){throw new RuntimeException('Transformer sitemap lastmod verification failed');}
        $mapUpdated=$updated[0];
    }
    // Existing native text/media are deliberately preserved for rollback, never displayed by the new theme.
    $after=panelRow('SELECT * FROM '.panelTable($table).' WHERE id=?',array($id));
    return array('path'=>$path,'id'=>$id,'table'=>$table,'module'=>$route['module_name'],'type'=>$route['element_type'],'created'=>$created,'before'=>$before,'after'=>nwdTrpFingerprint($after),'map_created'=>$mapCreated,'map_before_update'=>$mapBefore,'map_after_update'=>$mapUpdated,'map_after'=>$mapCreated?panelRows('SELECT * FROM '.panelTable('map_index').' WHERE module_name=? AND element_type=? AND element_id=?',array($route['module_name'],$route['element_type'],$id)):array());
}
function nwdTrpRollback(array $copy,array $saved) {
    if(($saved['path']??'')!==$copy['path']){throw new RuntimeException('Invalid tehotchet backup');}
    $route=nwdTrpRoute($copy['path']);
    if(!$route || $route['table']!==$saved['table'] || (int)$route['element_id']!==(int)$saved['id'] || !hash_equals($saved['after'],nwdTrpFingerprint($route['row']))){throw new RuntimeException('Tehotchet changed after installation; restore requires review');}
    $id=(int)$saved['id'];$table=$route['table'];
    if($saved['map_created']){
        $maps=panelRows('SELECT * FROM '.panelTable('map_index').' WHERE module_name=? AND element_type=? AND element_id=? FOR UPDATE',array($route['module_name'],$route['element_type'],$id));
        if($maps!==$saved['map_after']){throw new RuntimeException('Tehotchet sitemap changed after installation');}
        panelQuery('DELETE FROM '.panelTable('map_index').' WHERE module_name=? AND element_type=? AND element_id=?',array($route['module_name'],$route['element_type'],$id));
    }
    if(!empty($saved['map_before_update'])){
        $maps=panelRows('SELECT * FROM '.panelTable('map_index').' WHERE module_name=? AND element_type=? AND element_id=? FOR UPDATE',array($route['module_name'],$route['element_type'],$id));
        if(count($maps)!==1 || $maps[0]!==$saved['map_after_update']){throw new RuntimeException('Transformer sitemap changed after installation');}
        panelQuery('UPDATE '.panelTable('map_index').' SET timeedit=? WHERE id=?',array((int)$saved['map_before_update']['timeedit'],(int)$saved['map_before_update']['id']));
    }
    if($saved['created']){
        if(getenv('NWD_LOCAL')!=='1' || $table!=='site'){throw new RuntimeException('Removing a bootstrap page requires local mode');}
        panelQuery('DELETE FROM '.panelTable('rewrite')." WHERE module_name='site' AND element_type='element' AND element_id=? AND rewrite=?",array($id,$copy['path']));
        panelQuery('DELETE FROM '.panelTable('site_parents').' WHERE element_id=?',array($id));panelQuery('DELETE FROM '.panelTable('site').' WHERE id=?',array($id));
    }else{nwdTrpWrite($table,$id,$saved['before']);}
}

/** Verify publication links and the already approved laboratory catalogue before activation. */
function nwdTrpRelated($lang,$local) {
    $paths=array('services/elektroizmeritelnaya-laboratoriya','services/ekspluatatsionnye-i-priemo-sdatochnye-ispytaniya');
    foreach($paths as $path){
        $route=nwdTrpRoute($path,false);$row=$route['row']??array();
        if(!$route || ($row['trash']??'1')!=='0' || ($row['act'.$lang]??'0')!=='1' || ($row['access']??'1')!=='0'){
            if($local){echo 'TEHOTCHET_LOCAL_RELATED_MISSING='.$path."\n";continue;}
            throw new RuntimeException('Related public route missing: '.$path);
        }
        if($path===$paths[0] && ($row['theme']??'')!=='laboratory.php' && strpos(html_entity_decode($row['text'.$lang]??'',ENT_QUOTES,'UTF-8'),'services/tekhnicheskiy-otchet-po-elektroizmereniyam')===false && !$local){throw new RuntimeException('Publish the approved laboratory catalogue with the tehotchet backlink first');}
    }
    $catalogue=require dirname(__DIR__).'/custom/energo/themes/laboratory_content.php';$backlink=false;
    foreach($catalogue['groups'] as $group){foreach($group['links'] as $item){if($item===array('Технический отчёт по электроизмерениям','/services/tekhnicheskiy-otchet-po-elektroizmereniyam/')){$backlink=true;}}}
    if(!$backlink){throw new RuntimeException('Laboratory source backlink differs');}
}
