<?php
require_once __DIR__ . '/catalog.php';

// Provider records are facts to review, never generated SQL or model-written metadata.
function online_kind($value): string {
    if (!is_string($value) || !in_array($value,['movie','person','song'],true)) {
        throw new InvalidArgumentException('Choose movies, people, or songs.');
    }
    return $value;
}
function online_text($value, int $limit=180): string {
    if (!is_string($value) || !mb_check_encoding($value,'UTF-8') || mb_strlen($value)>$limit) {
        throw new InvalidArgumentException('Enter plain text within the field length limit.');
    }
    return trim($value);
}
function online_clip($value, int $limit): string {
    return mb_substr(is_string($value) ? $value : '',0,$limit,'UTF-8');
}
function online_source_url(string $provider,string $kind,string $id): string {
    online_kind($kind);
    if ($provider==='wikidata' && preg_match('/^Q[1-9][0-9]{0,14}$/D',$id)) {
        return 'https://www.wikidata.org/wiki/'.$id;
    }
    if ($provider==='musicbrainz' && in_array($kind,['song','person'],true)
        && preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D',$id)) {
        return 'https://musicbrainz.org/'.($kind==='song'?'recording/':'artist/').$id;
    }
    throw new InvalidArgumentException('Choose a valid provider record.');
}
function online_http(string $provider,string $path,array $params=[],?callable $transport=null): array {
    $bases=['wikidata'=>'https://www.wikidata.org/w/api.php','musicbrainz'=>'https://musicbrainz.org/ws/2/'];
    if (!isset($bases[$provider]) || ($provider==='wikidata' && $path!=='')
        || ($provider==='musicbrainz' && !preg_match('~^(?:recording|artist)(?:/[a-f0-9-]{36})?$~D',$path))) {
        throw new InvalidArgumentException('Unsupported catalog source.');
    }
    if ($transport!==null) { return $transport($provider,$path,$params); }
    if (!function_exists('curl_init')) { throw new RuntimeException('Online lookup needs the PHP cURL extension.'); }
    $url=$bases[$provider].$path.'?'.http_build_query($params,'','&',PHP_QUERY_RFC3986);
    // Cache and provider-wide pacing are shared across sessions, outside the web root.
    $directory=sys_get_temp_dir().DIRECTORY_SEPARATOR.'omdb-online-catalog-v1';
    if (!is_dir($directory) && !@mkdir($directory,0700,true) && !is_dir($directory)) {
        throw new RuntimeException('Online lookup is temporarily unavailable.');
    }
    $file=$directory.DIRECTORY_SEPARATOR.hash('sha256',$url).'.json';
    $lock=fopen($directory.DIRECTORY_SEPARATOR.$provider.'.lock','c+');
    if (!$lock || !flock($lock,LOCK_EX)) { throw new RuntimeException('Online lookup is busy. Try again shortly.'); }
    try {
        if (is_file($file) && filemtime($file)>time()-900) {
            $cached=json_decode((string)file_get_contents($file),true);
            if (is_array($cached)) { return $cached; }
        }
        rewind($lock); $last=(float)stream_get_contents($lock);
        $delay=1.1-(microtime(true)-$last);
        if ($delay>0) { usleep((int)($delay*1000000)); }
        $body=''; $curl=curl_init($url);
        curl_setopt_array($curl,[CURLOPT_RETURNTRANSFER=>false,CURLOPT_FOLLOWLOCATION=>false,
            CURLOPT_CONNECTTIMEOUT=>5,CURLOPT_TIMEOUT=>15,CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS,
            CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2,
            CURLOPT_USERAGENT=>'OMDB2/1.1 (https://github.com/sjasthi/omdb2)',
            CURLOPT_HTTPHEADER=>['Accept: application/json'],
            CURLOPT_WRITEFUNCTION=>static function($handle,$chunk) use (&$body): int {
                if (strlen($body)+strlen($chunk)>2097152) { return 0; }
                $body.=$chunk; return strlen($chunk);
            }]);
        $ok=curl_exec($curl); $status=(int)curl_getinfo($curl,CURLINFO_HTTP_CODE); $curlError=curl_errno($curl); curl_close($curl);
        rewind($lock); ftruncate($lock,0); fwrite($lock,(string)microtime(true)); fflush($lock);
        if ($ok===false || $status!==200) {
            error_log('OMDB catalog source '.$provider.' HTTP '.$status.'; transport status '.$curlError);
            throw new RuntimeException('The catalog source is unavailable or busy. Try again later; local browsing still works.');
        }
        $data=json_decode($body,true);
        if (!is_array($data) || isset($data['error'])) { throw new RuntimeException('The source returned an unreadable response. Try again later.'); }
        file_put_contents($file,$body,LOCK_EX);
        // Expire older search caches without retaining an unbounded search history.
        $files=glob($directory.DIRECTORY_SEPARATOR.'*.json') ?: [];
        usort($files,static fn($a,$b)=>filemtime($a)<=>filemtime($b));
        foreach ($files as $index=>$old) {
            if (filemtime($old)<time()-86400 || $index<count($files)-200) { @unlink($old); }
        }
        return $data;
    } finally { flock($lock,LOCK_UN); fclose($lock); }
}
function online_entities(array $ids,?callable $transport=null,bool $includeClaims=true): array {
    $ids=array_values(array_unique(array_filter($ids,static fn($id)=>is_string($id)&&preg_match('/^Q[1-9][0-9]{0,14}$/D',$id))));
    if (!$ids) { return []; }
    $data=online_http('wikidata','',['action'=>'wbgetentities','ids'=>implode('|',array_slice($ids,0,40)),
        'props'=>$includeClaims?'labels|descriptions|claims':'labels|descriptions','languages'=>'en','languagefallback'=>1,'format'=>'json'],$transport);
    return is_array($data['entities']??null) ? $data['entities'] : [];
}
function online_claims(array $entity,string $property): array {
    $values=[];
    foreach ($entity['claims'][$property]??[] as $claim) {
        if (($claim['rank']??'')!=='deprecated' && isset($claim['mainsnak']['datavalue']['value'])) {
            $values[]=$claim['mainsnak']['datavalue']['value'];
        }
    }
    return $values;
}
function online_claim_ids(array $entity,string $property): array {
    return array_values(array_filter(array_map(static fn($v)=>is_array($v)?($v['id']??null):null,online_claims($entity,$property))));
}
function online_wikidata_record(array $entity,string $kind): ?array {
    $id=$entity['id']??''; $name=$entity['labels']['en']['value']??'';
    if (!is_string($name)||$name===''||!preg_match('/^Q[1-9][0-9]{0,14}$/D',$id)) { return null; }
    $description=online_clip($entity['descriptions']['en']['value']??'',400);
    $types=online_claim_ids($entity,'P31');
    $human=in_array('Q5',$types,true);
    if ($kind==='person' && !$human) { return null; }
    if ($kind==='movie' && ($human || (!in_array('Q11424',$types,true) && !preg_match('/\b(?:film|movie)\b/i',$description)))) { return null; }
    $year='';
    foreach (online_claims($entity,'P577') as $date) {
        if (is_array($date) && ($date['precision']??0)>=9 && preg_match('/^\+(\d{4})-/', $date['time']??'', $match)) { $year=$match[1]; break; }
    }
    return ['provider'=>'wikidata','kind'=>$kind,'external_id'=>$id,'name'=>online_clip($name,500),
        'description'=>$description,'year'=>$year,'source_url'=>online_source_url('wikidata',$kind,$id),'credits'=>[]];
}
function online_search(string $kind,string $query,string $artist='',?callable $transport=null): array {
    online_kind($kind); $query=online_text($query); $artist=online_text($artist);
    if (mb_strlen($query)<2) { throw new InvalidArgumentException('Enter at least two characters to search.'); }
    if ($kind==='song') {
        $quote=static fn($s)=>'"'.str_replace(['\\','"'],['\\\\','\\"'],$s).'"';
        $q='recording:'.$quote($query).($artist!==''?' AND artist:'.$quote($artist):'');
        $data=online_http('musicbrainz','recording',['query'=>$q,'fmt'=>'json','limit'=>10],$transport);
        $records=[];
        foreach ($data['recordings']??[] as $recording) {
            $id=$recording['id']??'';
            try { $url=online_source_url('musicbrainz','song',$id); } catch (InvalidArgumentException $e) { continue; }
            if (!is_string($recording['title']??null)||$recording['title']==='') { continue; }
            $performers=[];
            foreach (array_slice($recording['artist-credit']??[],0,10) as $credit) {
                $person=$credit['artist']??[];
                try { $personUrl=online_source_url('musicbrainz','person',$person['id']??''); } catch (InvalidArgumentException $e) { continue; }
                if (!is_string($person['name']??null)||$person['name']==='') { continue; }
                $performers[]=['provider'=>'musicbrainz','kind'=>'person','external_id'=>$person['id'],
                    'name'=>online_clip($person['name'],500),'source_url'=>$personUrl,'role'=>'Performer','credits'=>[]];
            }
            $records[]=['provider'=>'musicbrainz','kind'=>'song','external_id'=>$id,'name'=>online_clip($recording['title'],500),
                'year'=>online_clip($recording['first-release-date']??'',10),'description'=>implode(', ',array_column($performers,'name')).
                (empty($recording['disambiguation'])?'':' — '.online_clip($recording['disambiguation'],200)),
                'source_url'=>$url,'credits'=>$performers];
        }
        return $records;
    }
    $data=online_http('wikidata','',['action'=>'wbsearchentities','search'=>$query,'language'=>'en','type'=>'item','limit'=>20,'format'=>'json'],$transport);
    $entities=online_entities(array_column($data['search']??[],'id'),$transport); $records=[];
    foreach ($data['search']??[] as $result) {
        $entity=$entities[$result['id']??'']??[];
        $record=online_wikidata_record($entity,$kind);
        if ($record!==null) { $records[]=$record; }
        if (count($records)===10) { break; }
    }
    return $records;
}
function online_details(string $provider,string $kind,string $id,?callable $transport=null): array {
    online_source_url($provider,$kind,$id);
    if ($provider==='musicbrainz') {
        if ($kind!=='song') { throw new InvalidArgumentException('Choose a song from the results.'); }
        $data=online_http('musicbrainz','recording/'.$id,['inc'=>'artist-credits','fmt'=>'json'],$transport);
        // Reuse search normalization without making another request.
        $records=online_search('song','preview','',static fn()=>['recordings'=>[$data]]);
        if (!$records || $records[0]['external_id']!==$id) { throw new RuntimeException('This source record is no longer available.'); }
        return $records[0];
    }
    $entity=online_entities([$id],$transport)[$id]??[];
    $record=online_wikidata_record($entity,$kind);
    if ($record===null) { throw new InvalidArgumentException('This source record is not the selected type.'); }
    if ($kind==='movie') {
        $roles=[];
        foreach (array_slice(online_claim_ids($entity,'P57'),0,3) as $person) { $roles[$person][]='Director'; }
        foreach (array_slice(online_claim_ids($entity,'P161'),0,10) as $person) { $roles[$person][]='Cast'; }
        $details=[];
        foreach (['P136'=>'genre','P495'=>'country','P364'=>'language'] as $property=>$field) {
            $ids=online_claim_ids($entity,$property); if ($ids) { $details[$field]=$ids[0]; }
        }
        $people=online_entities(array_merge(array_keys($roles),array_values($details)),$transport,false);
        foreach ($roles as $person=>$credits) {
            $name=$people[$person]['labels']['en']['value']??'';
            $contributor=is_string($name)&&$name!==''?['provider'=>'wikidata','kind'=>'person','external_id'=>$person,
                'name'=>online_clip($name,500),'source_url'=>online_source_url('wikidata','person',$person),'credits'=>[]]:null;
            if ($contributor!==null) { foreach ($credits as $role) { $record['credits'][]=$contributor+['role'=>$role]; } }
        }
        $record['movie_details']=[];
        foreach ($details as $field=>$item) {
            $label=$people[$item]['labels']['en']['value']??'';
            $property=$field==='country'?'P297':($field==='language'?'P218':'');
            $codes=$property!==''?online_claims($people[$item]??[],$property):[];
            $value=is_string($codes[0]??null)?$codes[0]:$label;
            if ($field==='genre') { $value=preg_replace('/ film$/i','',$value); }
            $record['movie_details'][$field]=online_clip($value,['genre'=>15,'country'=>20,'language'=>10][$field]);
        }
        foreach (online_claims($entity,'P2047') as $runtime) {
            if (is_array($runtime)&&($runtime['unit']??'')==='http://www.wikidata.org/entity/Q7727'
                && is_numeric($runtime['amount']??null)&&(float)$runtime['amount']>0&&(float)$runtime['amount']<=999) {
                $record['running_time']=(int)round((float)$runtime['amount']); break;
            }
        }
    }
    return $record;
}
function online_schema_ready(mysqli $db): bool {
    return db_query($db,"SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='catalog_sources'")->num_rows===1;
}
function online_existing(mysqli $db,array $record): ?int {
    $kind=online_kind($record['kind']); $columns=['movie'=>'movie_id','person'=>'people_id','song'=>'song_id'];
    $mapped=db_query($db,'SELECT '.$columns[$kind].' FROM catalog_sources WHERE provider=? AND kind=? AND external_id=?',
        [$record['provider'],$kind,$record['external_id']])->fetch_row();
    if ($mapped) { return (int)$mapped[0]; }
    if ($kind==='movie' && ctype_digit((string)($record['year']??''))) {
        $matches=db_query($db,"SELECT m.movie_id FROM movies m WHERE (m.native_name=? OR m.english_name=?) AND m.year_made=? AND NOT EXISTS
            (SELECT 1 FROM catalog_sources s WHERE s.movie_id=m.movie_id AND s.provider=? AND s.external_id<>?) LIMIT 2",
            [$record['name'],$record['name'],(int)$record['year'],$record['provider'],$record['external_id']])->fetch_all(MYSQLI_NUM);
    } elseif ($kind==='person' && mb_strlen($record['name'])<=30) {
        $matches=db_query($db,"SELECT p.people_id FROM people p WHERE p.stage_name=? AND NOT EXISTS
            (SELECT 1 FROM catalog_sources s WHERE s.people_id=p.people_id AND s.provider=? AND s.external_id<>?) LIMIT 2",
            [$record['name'],$record['provider'],$record['external_id']])->fetch_all(MYSQLI_NUM);
    } else { return null; }
    return count($matches)===1 ? (int)$matches[0][0] : null;
}
function online_import_one(mysqli $db,array $record,array $values): array {
    $provider=$record['provider']; $kind=online_kind($record['kind']); $id=$record['external_id'];
    $url=online_source_url($provider,$kind,$id);
    $column=['movie'=>'movie_id','person'=>'people_id','song'=>'song_id'][$kind];
    $mapped=db_query($db,'SELECT '.$column.' FROM catalog_sources WHERE provider=? AND kind=? AND external_id=? FOR UPDATE',[$provider,$kind,$id])->fetch_row();
    if ($mapped) { return ['id'=>(int)$mapped[0],'new'=>false,'already'=>true]; }
    $existing=online_existing($db,$record);
    if ($existing!==null) { $local=$existing; }
    elseif ($kind==='movie') { $local=catalog_insert_movie($db,$values); }
    elseif ($kind==='person') { $local=catalog_insert_person($db,$values); }
    else { $local=catalog_insert_song($db,$values); }
    db_query($db,'INSERT INTO catalog_sources (provider,kind,external_id,'.$column.',source_title,source_url) VALUES (?,?,?,?,?,?)',
        [$provider,$kind,$id,$local,online_clip($record['name'],500),$url]);
    return ['id'=>$local,'new'=>$existing===null,'already'=>false];
}
function online_import(mysqli $db,array $record,array $input): array {
    require_admin_write();
    if (!online_schema_ready($db)) { throw new InvalidArgumentException('The online-catalog database update must be installed first.'); }
    $kind=online_kind($record['kind']??null);
    // Validate reviewed fields before any insert, even when a source is already present.
    if ($kind==='movie') {
        $values=['native_name'=>$input['name']??'','english_name'=>$input['name']??'','year'=>$input['year']??'']; catalog_movie_values($values);
    } elseif ($kind==='person') {
        $values=['stage_name'=>catalog_text($input,'name',30,true)];
    } else { $values=['title'=>catalog_text($input,'name',20,true),'lyrics'=>'','theme'=>'']; }
    $lockName='omdb_online_'.substr(hash('sha256',DB_NAME),0,32);
    $locked=(int)db_query($db,'SELECT GET_LOCK(?,3)',[$lockName])->fetch_row()[0];
    if (!$locked) { throw new InvalidArgumentException('Another import is finishing. Try again shortly.'); }
    try {
        return db_transaction($db,function() use($db,$record,$values,$kind,$input): array {
            $result=online_import_one($db,$record,$values); $result['credits_added']=0; $result['credits_skipped']=0;
            if ($kind==='movie' && !empty($result['new']) && !empty($record['movie_details'])) {
                $details=$record['movie_details'];
                db_query($db,'INSERT INTO movie_data (movie_id,tag_line,language,country,genre,plot) VALUES (?,?,?,?,?,?)',
                    [$result['id'],'',$details['language']??'',$details['country']??'',$details['genre']??'','']);
            }
            if ($kind==='movie' && !empty($result['new']) && isset($record['running_time'])) {
                db_query($db,'UPDATE movie_numbers SET running_time=? WHERE movie_id=?',[(int)$record['running_time'],$result['id']]);
            }
            if (!empty($input['include_credits']) && $kind!=='person') {
                foreach (array_slice($record['credits']??[],0,16) as $person) {
                    if (mb_strlen($person['name']??'')>30 || empty($person['name'])) { $result['credits_skipped']++; continue; }
                    $role=$person['role']??'';
                    if (!in_array($role,$kind==='movie'?['Director','Cast']:['Performer'],true)) { throw new InvalidArgumentException('Unsupported source credit.'); }
                    $contributor=online_import_one($db,$person,['stage_name'=>$person['name']]);
                    $table=$kind==='movie'?'movie_people':'song_people'; $key=$kind==='movie'?'movie_id':'song_id';
                    $params=[$result['id'],$contributor['id'],$role];
                    $extra=$kind==='movie'?",screen_name":''; $placeholder=$kind==='movie'?",?":'';
                    if ($kind==='movie') { $params[]=''; }
                    db_query($db,"INSERT INTO `$table` (`$key`,people_id,role$extra) VALUES (?,?,?$placeholder) ON DUPLICATE KEY UPDATE role=VALUES(role)",$params);
                    $result['credits_added']++;
                }
            }
            return $result+['kind'=>$kind];
        });
    } finally { db_query($db,'SELECT RELEASE_LOCK(?)',[$lockName]); }
}
function online_attribution(mysqli $db,string $kind,int $id): string {
    $column=['movie'=>'movie_id','person'=>'people_id','song'=>'song_id'][online_kind($kind)];
    if (!online_schema_ready($db)) { return ''; }
    $rows=db_query($db,'SELECT provider,external_id,source_title FROM catalog_sources WHERE '.$column.'=?',[$id])->fetch_all(MYSQLI_ASSOC);
    if (!$rows) { return ''; }
    $html='<section class="help-panel"><h2>Catalog sources</h2><ul>';
    foreach ($rows as $row) { $html.='<li><a rel="noopener noreferrer" target="_blank" href="'.h(online_source_url($row['provider'],$kind,$row['external_id'])).'">'.h(ucfirst($row['provider']).': '.$row['source_title']).'</a></li>'; }
    return $html.'</ul><p>Provider metadata was reviewed during import. Local edits may differ from the original source.</p></section>';
}
