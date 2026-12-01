<?php
require_once __DIR__.'/security.php';
require_login();
if (($_SERVER['REQUEST_METHOD']??'GET')==='POST') { csrf_validate(); }
require_once __DIR__.'/initialize.php';
require_once __DIR__.'/online_catalog.php';
$kind='movie'; $query=''; $artist=''; $results=null; $preview=null; $error='';
foreach ($_SESSION['catalog_previews']??[] as $token=>$saved) {
    if (($saved['expires']??0)<time()) { unset($_SESSION['catalog_previews'][$token]); }
}
try {
    $kind=online_kind($_POST['kind']??$_GET['kind']??'movie');
    $query=online_text($_POST['query']??$_GET['query']??'');
    $artist=online_text($_POST['artist']??'');
    if (is_post_request()) {
        $action=$_POST['action']??'';
        if (!is_string($action)||!in_array($action,['search','preview'],true)) { throw new InvalidArgumentException('Choose Search or Preview.'); }
        if ($action==='search' && microtime(true)-(float)($_SESSION['catalog_last_request']??0)<1) { throw new InvalidArgumentException('Wait a moment before searching again.'); }
        if ($action==='search') { $_SESSION['catalog_last_request']=microtime(true); }
        if ($action==='search') { $results=online_search($kind,$query,$artist); }
        else {
            $provider=online_text($_POST['provider']??'',20); $id=online_text($_POST['external_id']??'',64);
            $record=online_details($provider,$kind,$id);
            $token=bin2hex(random_bytes(32));
            $_SESSION['catalog_previews'][$token]=['expires'=>time()+900,'record'=>$record];
            if (count($_SESSION['catalog_previews'])>10) { array_shift($_SESSION['catalog_previews']); }
            $preview=['token'=>$token,'record'=>$record];
        }
    }
} catch (InvalidArgumentException $failure) { $error=$failure->getMessage(); http_response_code(400); }
catch (RuntimeException $failure) { $error=$failure->getMessage(); http_response_code(503); }
$ready=online_schema_ready($db);
$nav_selected='DISCOVER'; $left_buttons='NO'; include __DIR__.'/nav.php';
?>
<p>Find published movie, person, and song metadata from Wikidata and MusicBrainz. Review a result before an administrator adds it to OMDB. A provider may have missing or incomplete records.</p>
<p class="form-help">This is source lookup, not generative AI. No API key is required. Searches are sent to the selected public source; existing local records remain available offline.</p>
<?php if ($error!=='') { echo ui_notice($error,'error'); } ?>
<form class="form-panel" method="post" action="discover.php">
<?php echo csrf_field(); ?><input type="hidden" name="action" value="search">
<div class="form-group"><label for="lookup-kind">What are you looking for?</label><select class="form-control" id="lookup-kind" name="kind">
<?php foreach (['movie'=>'Movies — Wikidata','person'=>'People — Wikidata','song'=>'Songs — MusicBrainz'] as $value=>$label) { ?><option value="<?php echo h($value); ?>"<?php echo $kind===$value?' selected':''; ?>><?php echo h($label); ?></option><?php } ?></select></div>
<div class="form-group"><label for="lookup-query">Title or name</label><input class="form-control" id="lookup-query" name="query" maxlength="180" minlength="2" required value="<?php echo h($query); ?>" placeholder="e.g. Interstellar, Steven Spielberg, or Imagine"></div>
<div class="form-group"><label for="lookup-artist">Artist (songs only, optional)</label><input class="form-control" id="lookup-artist" name="artist" maxlength="180" value="<?php echo h($artist); ?>" placeholder="e.g. John Lennon"></div>
<button type="submit" class="btn btn-primary">Search online sources</button>
</form>
<?php if ($results!==null) { ?>
<section aria-labelledby="lookup-results"><h2 id="lookup-results"><?php echo h(count($results)); ?> source results</h2>
<?php if (!$results) { ?><p>No matching source records were found. Try another title, a shorter name, or a different record type. A missing source result does not remove local data.</p><?php } else { ?>
<table class="table table-striped"><caption>Review the title, year and contributor to choose the correct version.</caption><thead><tr><th>Title or name</th><th>Year / date</th><th>Description / artist</th><th>Source</th><th>Review</th></tr></thead><tbody>
<?php foreach ($results as $result) { ?><tr><td><?php echo h($result['name']); ?></td><td><?php echo h($result['year']??''); ?></td><td><?php echo h($result['description']??''); ?></td><td><a href="<?php echo h($result['source_url']); ?>" target="_blank" rel="noopener noreferrer"><?php echo h(ucfirst($result['provider'])); ?></a></td><td>
<form method="post" action="discover.php"><?php echo csrf_field(); ?><input type="hidden" name="action" value="preview"><input type="hidden" name="kind" value="<?php echo h($kind); ?>"><input type="hidden" name="provider" value="<?php echo h($result['provider']); ?>"><input type="hidden" name="external_id" value="<?php echo h($result['external_id']); ?>"><button type="submit" class="btn btn-default">Preview</button></form>
</td></tr><?php } ?></tbody></table><?php } ?></section><?php } ?>
<?php if ($preview!==null) { $record=$preview['record']; $limit=['movie'=>180,'person'=>30,'song'=>20][$kind]; $existing=$ready?online_existing($db,$record):null; ?>
<section aria-labelledby="lookup-preview"><h2 id="lookup-preview">Review before importing</h2>
<p><strong>Original source title:</strong> <?php echo h($record['name']); ?></p><p><?php echo h($record['description']??''); ?></p>
<p><a href="<?php echo h($record['source_url']); ?>" target="_blank" rel="noopener noreferrer">View original <?php echo h(ucfirst($record['provider'])); ?> record</a></p>
<?php if (!empty($record['movie_details'])) { ?><ul><?php foreach ($record['movie_details'] as $field=>$value) { ?><li><?php echo h(ucfirst($field).': '.$value); ?></li><?php } ?></ul><?php } ?>
<?php if (isset($record['running_time'])) { ?><p>Running time: <?php echo h($record['running_time']); ?> minutes.</p><?php } ?>
<?php if ($existing!==null) { echo ui_notice('This source or one unambiguous title/year or person-name match already exists locally. Import reuses it and preserves its current fields.','info'); } ?>
<?php if (!empty($record['credits'])) { ?><h3>Available credits</h3><ul><?php foreach ($record['credits'] as $credit) { ?><li><?php echo h($credit['name'].' — '.$credit['role']); ?><?php echo mb_strlen($credit['name'])>30?' (over the local name limit; not imported)':''; ?></li><?php } ?></ul><p class="form-help"><?php echo $kind==='movie'?'Movie previews include up to three directors and ten listed cast members.':'Song previews include the available recording performers.'; ?> Existing unambiguous name matches are reused. The source may not provide every credit or character name.</p><?php } ?>
<?php if (is_admin() && $ready) { ?>
<form class="form-panel" method="post" action="import_discovered.php"><?php echo csrf_field(); ?><input type="hidden" name="preview_token" value="<?php echo h($preview['token']); ?>">
<div class="form-group"><label for="import-name">Local <?php echo $kind==='person'?'stage name':'title'; ?></label><input class="form-control" id="import-name" name="name" maxlength="<?php echo h($limit); ?>" required value="<?php echo h(online_clip($record['name'],$limit)); ?>"><small class="form-help">Up to <?php echo h($limit); ?> characters in the existing schema. If shortened, review this label; the complete original source title remains recorded.</small></div>
<?php if ($kind==='movie') { ?><div class="form-group"><label for="import-year">Release year</label><input class="form-control" type="number" id="import-year" name="year" required min="1901" max="<?php echo h(min(2155,(int)date('Y')+10)); ?>" value="<?php echo h($record['year']); ?>"><small class="form-help">If the source has no usable year, enter a verified release year.</small></div><?php } ?>
<?php if ($kind!=='person') { ?><label><input type="checkbox" name="include_credits" value="1" checked> Include the listed cast/director or performer credits</label><?php } ?>
<p class="form-help">Import adds source tracking and selected credits. It preserves existing metadata. Song lyrics, audio and poster files are not downloaded. The preview expires after 15 minutes.</p>
<button class="btn btn-primary" type="submit">Import into OMDB</button></form>
<?php } elseif (!is_admin()) { echo ui_notice('Only an administrator can import this record. You can browse and preview source results.'); } else { echo ui_notice('A database administrator must apply migration 008_online_catalog before importing. Local browsing is still available.','error'); } ?>
</section><?php } ?>
<?php if ($ready) { $recent=db_query($db,'SELECT provider,kind,external_id,movie_id,people_id,song_id,source_title FROM catalog_sources ORDER BY imported_at DESC,external_id LIMIT 10')->fetch_all(MYSQLI_ASSOC); if ($recent) { ?><section><h2>Recently sourced records</h2><ul><?php foreach ($recent as $row) { $key=['movie'=>'movie_id','person'=>'people_id','song'=>'song_id'][$row['kind']]; $path=['movie'=>'movie_info.php','person'=>'people_info.php','song'=>'song_info.php'][$row['kind']]; ?><li><a href="<?php echo h($path.'?'.$key.'='.$row[$key]); ?>"><?php echo h($row['source_title']); ?></a> — <a href="<?php echo h(online_source_url($row['provider'],$row['kind'],$row['external_id'])); ?>" rel="noopener noreferrer" target="_blank"><?php echo h(ucfirst($row['provider'])); ?></a></li><?php } ?></ul></section><?php } } ?>
<p class="form-help">Sources: <a href="https://www.wikidata.org/wiki/Wikidata:Licensing">Wikidata</a> and <a href="https://musicbrainz.org/doc/About/Data_License">MusicBrainz</a>. Core metadata is available under CC0. Providers set their own coverage and availability; MusicBrainz's free API is for non-commercial use.</p>
<?php include __DIR__.'/footer.php'; ?>
