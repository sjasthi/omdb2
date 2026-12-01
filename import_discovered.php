<?php
require_once __DIR__.'/security.php';
require_admin_write();
require_once __DIR__.'/initialize.php';
require_once __DIR__.'/online_catalog.php';
try {
    $token=$_POST['preview_token']??null;
    if (!is_string($token)||!preg_match('/^[a-f0-9]{64}$/D',$token)) { throw new InvalidArgumentException('Preview a source record before importing.'); }
    $preview=$_SESSION['catalog_previews'][$token]??null;
    if (!is_array($preview)||($preview['expires']??0)<time()||!is_array($preview['record']??null)) {
        throw new InvalidArgumentException('This preview expired. Search and preview the record again.');
    }
    $result=online_import($db,$preview['record'],$_POST);
    $message=$result['already']?'This source record is already in OMDB.':($result['new']?'Source record imported.':'Existing record reused; its current fields were preserved.');
    $message.=' '.$result['credits_added'].' source credits processed.';
    if ($result['credits_skipped']) { $message.=' '.$result['credits_skipped'].' credits exceeded the local name limit.'; }
    ui_set_notice($message);
    $key=['movie'=>'movie_id','person'=>'people_id','song'=>'song_id'][$result['kind']];
    $path=['movie'=>'movie_info.php','person'=>'people_info.php','song'=>'song_info.php'][$result['kind']];
    redirect_to($path.'?'.$key.'='.$result['id']);
} catch (InvalidArgumentException $failure) { security_fail(400,$failure->getMessage()); }
catch (Throwable $failure) { error_log('OMDB source import failed: '.$failure); security_fail(500,'The import could not be saved. No partial records were added. Try again later.'); }
