<?php
/** Native DIAFAN page creation, no article data changes. CLI only. */
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
error_reporting(E_ALL & ~E_DEPRECATED);
$options=getopt('',array('root:','check','backup:','rollback:','clear-cache'));
$root=realpath($options['root'] ?? dirname(__DIR__));
if(!$root || !is_file($root.'/config.php')){fwrite(STDERR,"LIBRARY_FAILED=Site config not found\n");exit(1);}
define('DIAFAN',true);define('NWD_PANEL',true);define('ABSOLUTE_PATH',$root.'/');
require_once ABSOLUTE_PATH.'redaktsiya/lib/db.php';
function libraryPrivate($path,$root){
    $dir=realpath(dirname($path));
    if(!$dir || strpos($dir.'/',$root.'/')===0 || is_link($path)){throw new RuntimeException('Backup must be outside the web root');}
    return $dir.'/'.basename($path);
}
function libraryClear($root){
    foreach(array('cache','tmp/cache') as $dir){
        $path=$root.'/'.$dir;if(!is_dir($path)||is_link($path)){continue;}
        $it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($path,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
        foreach($it as $file){
            if(!$file->isLink() && $file->isFile() && !in_array($file->getFilename(),array('.htaccess','.gitkeep','index.php'),true)){
                if(!unlink($file->getPathname())){throw new RuntimeException('Cache is not writable');}
            }
        }
    }
    $home=$root.'/index.html';
    if(is_file($home) && !is_link($home) && !unlink($home)){throw new RuntimeException('Homepage cache cannot be refreshed');}
}
function librarySnapshot($id){
    return array(
        'site'=>panelRow('SELECT * FROM '.panelTable('site').' WHERE id=? FOR UPDATE',array($id)),
        'rewrite'=>panelRows('SELECT * FROM '.panelTable('rewrite')." WHERE module_name='site' AND element_type='element' AND element_id=? ORDER BY id FOR UPDATE",array($id)),
        'map'=>panelRows('SELECT * FROM '.panelTable('map_index')." WHERE module_name='site' AND element_type='element' AND element_id=? ORDER BY id FOR UPDATE",array($id))
    );
}
function libraryRoute($lang){
    $routes=panelRows('SELECT * FROM '.panelTable('rewrite')." WHERE rewrite='biblioteka' FOR UPDATE");
    $redirects=panelRows('SELECT id FROM '.panelTable('redirect')." WHERE redirect IN ('biblioteka','biblioteka/') FOR UPDATE");
    if($redirects || count($routes)>1){throw new RuntimeException('Library route is occupied or ambiguous');}
    if(!$routes){return null;}
    $route=$routes[0];
    if($route['module_name']!=='site'||$route['element_type']!=='element'){throw new RuntimeException('Library route is owned by another module');}
    $s=librarySnapshot((int)$route['element_id']);$page=$s['site'];
    if(!$page || $page['theme']!=='panel_library.php' || $page['trash']!=='0' || $page['act'.$lang]!=='1' ||
       $page['access']!=='0' || $page['noindex']!=='0' || $page['name'.$lang]!=='Библиотека' ||
       !NwdDocumentLibrary::metadataRevision($page['title_meta'.$lang],$page['descr'.$lang]) || $page['canonical'.$lang]!=='biblioteka/' ||
       count($s['rewrite'])!==1 || count($s['map'])!==1 || $s['map'][0]['url']!=='bibliotekaROUTE_END'){
        throw new RuntimeException('Existing library differs: refusing to overwrite the native record');
    }
    return $s;
}
$db=null;$stage='initialization';
try{
    $db=panelDb();$lang=panelLanguage();
    if(defined('CACHE_MEMCACHED') && CACHE_MEMCACHED){throw new RuntimeException('Native cache reset is required with Memcached');}
    if(isset($options['clear-cache'])){libraryClear($root);echo "LIBRARY_CACHE_OK\n";exit;}
    require_once ABSOLUTE_PATH.'custom/energo/themes/document_library.php';
    $db->begin_transaction();
    if(isset($options['rollback'])){
        $stage='rollback';$saved=json_decode(file_get_contents(libraryPrivate($options['rollback'],$root)),true,512,JSON_THROW_ON_ERROR);
        if(!is_array($saved)||($saved['feature'] ?? '')!=='document-library'){throw new RuntimeException('Invalid rollback record');}
        if(!empty($saved['created'])){
            $id=(int)$saved['id'];$now=librarySnapshot($id);
            if($now['site']){
                if($now!==$saved['after']){throw new RuntimeException('Library changed since installation; manual rollback required');}
                $child=panelRow('SELECT id FROM '.panelTable('site').' WHERE parent_id=? LIMIT 1',array($id));
                if($child){throw new RuntimeException('Library has child pages; rollback stopped');}
                foreach(array('map_index','rewrite') as $table){
                    panelQuery('DELETE FROM '.panelTable($table)." WHERE module_name='site' AND element_type='element' AND element_id=?",array($id));
                }
                panelQuery('DELETE FROM '.panelTable('site').' WHERE id=?',array($id));
            }
        }elseif(!empty($saved['metadata_before'])){
            $id=(int)$saved['id'];$now=librarySnapshot($id);
            $before=$saved['metadata_before'];$after=$saved['after'];
            if($now!==$before){
                if($now!==$after || (int)($saved['language']??0)!==$lang){throw new RuntimeException('Library changed since metadata update; manual rollback required');}
                panelQuery('UPDATE '.panelTable('site')." SET title_meta$lang=?,descr$lang=? WHERE id=?",array($before['site']['title_meta'.$lang],$before['site']['descr'.$lang],$id));
                if(librarySnapshot($id)!==$before){throw new RuntimeException('Metadata rollback verification failed');}
            }
        }
        $db->commit();libraryClear($root);echo "LIBRARY_ROLLBACK_OK\n";exit;
    }
    $stage='route-preflight';$existing=libraryRoute($lang);
    $stage='catalog-preflight';$docs=NwdDocumentLibrary::all();
    echo 'LIBRARY_DOCUMENTS='.count($docs)."\n";
    foreach(NwdDocumentLibrary::TYPES as $type=>$name){echo 'LIBRARY_'.strtoupper($type).'='.count(array_filter($docs,function($d)use($type){return $d['type']===$type;}))."\n";}
    if(isset($options['check'])){$db->rollback();echo "LIBRARY_PREFLIGHT_OK\n";exit;}
    if(empty($options['backup'])){throw new RuntimeException('Private --backup file is required');}
    $stage='create';$backup=libraryPrivate($options['backup'],$root);$metadataBefore=null;
    if($existing){
        $id=(int)$existing['site']['id'];$created=false;$after=$existing;
        if(NwdDocumentLibrary::metadataRevision($existing['site']['title_meta'.$lang],$existing['site']['descr'.$lang])==='legacy'){
            $metadataBefore=$existing;
            panelQuery('UPDATE '.panelTable('site')." SET title_meta$lang=?,descr$lang=? WHERE id=?",array(panelHtml(NwdDocumentLibrary::SEO_TITLE),panelHtml(NwdDocumentLibrary::DESCRIPTION),$id));
            $after=libraryRoute($lang);
            if(!$after || NwdDocumentLibrary::metadataRevision($after['site']['title_meta'.$lang],$after['site']['descr'.$lang])!=='current'){throw new RuntimeException('Metadata update verification failed');}
            echo "LIBRARY_METADATA_UPDATED\n";
        }
    }else{
        $now=time();$created=true;
        panelQuery('INSERT INTO '.panelTable('site')." SET parent_id=0,theme='panel_library.php',name$lang=?,title_meta$lang=?,descr$lang=?,text$lang='',act$lang='1',canonical$lang='biblioteka/',noindex='0',map_no_show='0',timeedit=?,changefreq='weekly'",
            array('Библиотека',panelHtml(NwdDocumentLibrary::SEO_TITLE),panelHtml(NwdDocumentLibrary::DESCRIPTION),$now));
        $id=(int)$db->insert_id;
        panelQuery('INSERT INTO '.panelTable('rewrite')." (rewrite,module_name,element_id,element_type) VALUES ('biblioteka','site',?,'element')",array($id));
        panelQuery('INSERT INTO '.panelTable('map_index')." (url,module_name,element_id,element_type,timeedit,changefreq,priority,date_start,date_finish) VALUES ('bibliotekaROUTE_END','site',?,'element',?,'weekly','0.7',0,0)",array($id,$now));
        $after=libraryRoute($lang);
    }
    $stage='backup';$record=panelJson(array('feature'=>'document-library','created'=>$created,'id'=>$id,'after'=>$after,'metadata_before'=>$metadataBefore,'language'=>$lang));
    $handle=fopen($backup,'x');if(!$handle){throw new RuntimeException('Cannot create private rollback record');}
    chmod($backup,0600);$written=fwrite($handle,$record);fclose($handle);
    if($written!==strlen($record)){throw new RuntimeException('Incomplete rollback record');}
    $db->commit();$stage='cache';libraryClear($root);
    echo "LIBRARY_PAGE_ID=$id\nLIBRARY_DATABASE_OK\n";
}catch(Throwable $e){
    if($db){try{$db->rollback();}catch(Throwable $ignored){}}
    $message=$e instanceof mysqli_sql_exception?'Database operation failed MYSQL_CODE='.(int)$e->getCode():$e->getMessage();
    fwrite(STDERR,'LIBRARY_FAILED='.$message.' STAGE='.$stage."\n");exit(1);
}
